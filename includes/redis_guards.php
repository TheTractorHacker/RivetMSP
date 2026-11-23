<?php

/*
 * Redis-backed guards, through RivetCore: one-at-a-time locks (cron scripts, long operations) and abuse rate limits (sign-in, API).
 * Every guard FAILS OPEN: if Redis is down or the module is off, the work simply goes ahead as it did before these guards existed.
 */

require_once __DIR__ . '/event_bus.php';

function rivetRedisKeyPrefix(): string
{
    return class_exists('\RivetMSP\Core\CoreBridge') ? 'rivetmsp:' : 'rivetit:';
}

function rivetRedisGuardsOn(): bool
{
    return class_exists(\RivetCore\Redis\LockManager::class) && rivetCoreModuleOn('core.redis.enabled');
}

function rivetRedisProvider(): \RivetCore\Redis\RedisClientProviderInterface
{
    $class = rivetCoreAdapterNs() . '\Redis\GlobalRedisClientProvider';

    return new $class();
}

function rivetLocks(): ?\RivetCore\Redis\LockManager
{
    static $m = false;
    if ($m === false) {
        $m = rivetRedisGuardsOn() ? new \RivetCore\Redis\LockManager(rivetRedisProvider(), rivetRedisKeyPrefix()) : null;
    }

    return $m;
}

/** Exit quietly if another copy of this cron job is already running; the lock is released when the script ends (or expires after $ttl). */
function rivetCronGuard(string $job, int $ttlSeconds = 900): void
{
    $locks = rivetLocks();
    if ($locks === null) {
        return;
    }
    $lock = $locks->acquire('cron:' . $job, $ttlSeconds);
    if (!$lock->held()) {
        echo "$job is already running. Exiting.\n";
        exit(0);
    }
    register_shutdown_function(static fn () => $lock->release());
}

/** Run $fn only if nobody else holds $name. @return array{0:bool,1:mixed} [ran, value] */
function rivetWithLock(string $name, int $ttlSeconds, callable $fn): array
{
    $locks = rivetLocks();
    if ($locks === null) {
        return [true, $fn()];
    }

    return $locks->run($name, $ttlSeconds, $fn);
}

/** @return array{allowed:bool, remaining:int, retry_after:int} always allowed when Redis is unavailable */
function rivetRateLimit(string $bucket, int $limit, int $windowSeconds): array
{
    static $limiter = false;
    if ($limiter === false) {
        $limiter = rivetRedisGuardsOn() && class_exists(\RivetCore\Redis\RateLimiter::class) ? new \RivetCore\Redis\RateLimiter(rivetRedisProvider(), rivetRedisKeyPrefix()) : null;
    }
    if ($limiter === null) {
        return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
    }
    try {
        return $limiter->hit($bucket, $limit, $windowSeconds);
    } catch (\Throwable $e) {
        return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
    }
}

// ------------------------------------------------------------------------------------------------------------------------------
// Failed-password counters (MSP-AUTH-2 / -5 / -8, red-team 2026-11-21): ONE scheme for the web sign-in and the mobile API sign-in.
//
// Two kinds of counter, never mixed:
//   1. PASSWORD-GUESS counters (here, Redis). Per channel ('web' or 'api'), failures only, keyed on the normalised identifier hash:
//        <channel>:aip:<hash>:<ip>  failures from ONE address against ONE account (small ceiling, e.g. 10 or 5 per 5 minutes)
//        <channel>:acct:<hash>      failures against ONE account from anywhere (high ceiling: only a distributed guess reaches it)
//      They are keyed on the identifier text, not on a users row, so an unknown address behaves exactly like a real account (no
//      existence oracle), and an attacker cannot fill a bucket that belongs to another address, so one address cannot lock a real
//      user out of their own sign-in. Because the channels have separate buckets, API junk never touches the web sign-in.
//   2. The ACCOUNT SECOND-FACTOR counter (users.user_failed_login_count, database, atomic): the web MFA step, a code sent with the
//      password, password re-authentication (secReauthPassword) and the API's code step. It is only ever incremented AFTER the
//      password was proven (or from a signed-in session), so a caller who does not hold the password cannot lock anybody out of them.
// Like every guard here the Redis counters fail open when Redis is down; the database counter in (2) does not depend on Redis.
// ------------------------------------------------------------------------------------------------------------------------------

function rivetFailClient(): ?\Predis\Client
{
    try {
        if (rivetRedisGuardsOn()) {
            return rivetRedisProvider()->client();
        }
        if (!function_exists('getRedisClient') && is_file(__DIR__ . '/redis_functions.php')) {
            require_once __DIR__ . '/redis_functions.php';
        }

        return function_exists('getRedisClient') ? getRedisClient() : null;
    } catch (\Throwable $e) {
        return null;
    }
}

/** @return array{0:int,1:int} [failures counted, seconds until the window ends]; [0,0] when Redis is unavailable */
function rivetFailPeek(string $bucket): array
{
    $c = rivetFailClient();
    if (!$c) {
        return [0, 0];
    }
    try {
        $key = rivetRedisKeyPrefix() . 'fail:' . $bucket;
        $n = (int) $c->get($key);

        return [$n, $n > 0 ? max(1, (int) $c->ttl($key)) : 0];
    } catch (\Throwable $e) {
        return [0, 0];
    }
}

/** Count one failure in a fixed window (counter and expiry set in one Lua call, like the rate limiter). Silent when Redis is down. */
function rivetFailAdd(string $bucket, int $windowSeconds): void
{
    $c = rivetFailClient();
    if (!$c) {
        return;
    }
    try {
        $c->eval("local n = redis.call('incr', KEYS[1]) if n == 1 then redis.call('expire', KEYS[1], ARGV[1]) end return n", 1, rivetRedisKeyPrefix() . 'fail:' . $bucket, (string) max(1, $windowSeconds));
    } catch (\Throwable $e) {
    }
}

function rivetFailClear(string $bucket): void
{
    $c = rivetFailClient();
    if ($c) {
        try {
            $c->del([rivetRedisKeyPrefix() . 'fail:' . $bucket]);
        } catch (\Throwable $e) {
        }
    }
}

/** The two password-guess bucket names for one identifier (email or API username) on one channel from one address. */
function rivetAuthFailBuckets(string $channel, string $identifier, string $ip): array
{
    $h = hash('sha256', strtolower(trim($identifier)));

    return ['aip' => $channel . ':aip:' . $h . ':' . $ip, 'acct' => $channel . ':acct:' . $h];
}

/** Seconds to wait (0 = go ahead) before a password may be tried for this identifier. Looks only; it never counts. */
function rivetAuthFailGate(string $channel, string $identifier, string $ip, int $perAddress = 10, int $perAccount = 40): int
{
    $b = rivetAuthFailBuckets($channel, $identifier, $ip);
    [$n1, $t1] = rivetFailPeek($b['aip']);
    [$n2, $t2] = rivetFailPeek($b['acct']);
    $wait = 0;
    if ($n1 >= $perAddress) {
        $wait = max($wait, $t1);
    }
    if ($n2 >= $perAccount) {
        $wait = max($wait, $t2);
    }

    return $wait;
}

/** A wrong password (or an unknown identifier: the same call, so the two cannot be told apart). */
function rivetAuthFailRecord(string $channel, string $identifier, string $ip): void
{
    $b = rivetAuthFailBuckets($channel, $identifier, $ip);
    rivetFailAdd($b['aip'], 300);
    rivetFailAdd($b['acct'], 600);
}

/** A correct password: forget this address's failures (the account-wide counter is left to expire). */
function rivetAuthFailClear(string $channel, string $identifier, string $ip): void
{
    rivetFailClear(rivetAuthFailBuckets($channel, $identifier, $ip)['aip']);
}

/**
 * Sign-in throttle for the web form. 30 attempts per address every 5 minutes (counts every attempt, it is the attacker's own bucket),
 * then the failures-only gates above (10 per address+account, 40 per account). Open if Redis is down; the per-address lockout from
 * the logs table in login.php still applies. @return int 0 when allowed, otherwise seconds to wait
 */
function rivetLoginThrottle(string $email, string $ip): int
{
    $byIp = rivetRateLimit('login:ip:' . $ip, 30, 300);
    if (!$byIp['allowed']) {
        return max(1, (int) $byIp['retry_after']);
    }

    return rivetAuthFailGate('web', $email, $ip, 10, 40);
}

/** Constant-time floor for a FAILED sign-in (MSP-AUTH-7): sleeps until $seconds have passed since $startedAt (microtime(true)). */
function rivetLoginFailFloor(float $startedAt, float $seconds = 0.4): void
{
    $left = $seconds - (microtime(true) - $startedAt);
    if ($left > 0) {
        usleep((int) ($left * 1000000));
    }
}

/**
 * Claim a "do this once per window" slot (SET NX EX): true for the first caller in the window, false for the rest, null when Redis is
 * unavailable (the caller then decides from the database instead of failing either way).
 */
function rivetFailClaim(string $key, int $windowSeconds): ?bool
{
    $c = rivetFailClient();
    if (!$c) {
        return null;
    }
    try {
        return $c->set(rivetRedisKeyPrefix() . 'claim:' . $key, '1', 'EX', max(1, $windowSeconds), 'NX') !== null;
    } catch (\Throwable $e) {
        return null;
    }
}
