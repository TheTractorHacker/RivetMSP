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
//   1. PASSWORD-GUESS counters (here, Redis). Per channel ("web" or "api"), keyed on the RESOLVED account (or a folded hash of an unknown name):
//        <channel>:aip:<key>:<ip>  attempts from ONE address (IPv6: its /64) against ONE account (small ceiling, 10 web / 5 API per 5 minutes)
//        <channel>:acct:<key>      attempts against ONE account from anywhere (ceiling 40 per 10 minutes; one address adds at most half of its
//                                  allowance, so it takes many addresses to reach it, and a trusted client is let past it on the web)
//      <key> is the resolved users row ('u<id>'), so every spelling the database treats as that account (accents, case, display name,
//      e-mail) shares ONE bucket; an unknown name gets a folded hash ('n<hash>') and behaves the same (no existence oracle). An attempt is
//      RESERVED atomically before the password is checked (Lua) and given back when it was right. An attacker cannot fill a bucket that
//      belongs to another address. Because the channels have separate buckets, API junk never touches the web sign-in. Keys carry an
//      install scope, so installs sharing one Redis database do not share lockouts.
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

/**
 * Round 2 (new defect: fail keys not install-scoped): the install a fail:/claim: key belongs to. Two installs that share one Redis database index (beta and prod on one host)
 * no longer share lockouts or "once per window" claims for the same e-mail or address. Derived from installation_id (or the database name); empty
 * when neither is known (a CLI context), which keeps one scope. Existing counters reset once on upgrade, which is harmless.
 */
function rivetFailScope(): string
{
    static $s = null;
    if ($s === null) {
        $id = (string) ($GLOBALS['installation_id'] ?? $GLOBALS['database'] ?? '');
        $s = $id === '' ? '' : substr(hash('sha256', 'rivet-fail-scope|' . $id), 0, 8) . ':';
    }

    return $s;
}

function rivetFailKey(string $bucket): string
{
    return rivetRedisKeyPrefix() . 'fail:' . rivetFailScope() . $bucket;
}

/**
 * The address a per-address counter is keyed on: the address itself for IPv4, the /64 for IPv6 (one host or one customer holds a whole /64, so
 * it cannot be rotated to get fresh buckets).
 */
function rivetIpKey(string $ip): string
{
    if (strpos($ip, ':') === false) {
        return $ip;
    }
    $bin = @inet_pton($ip);
    if ($bin === false || strlen($bin) !== 16) {
        return $ip;
    }
    if (str_starts_with($bin, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) {   // IPv4-mapped (::ffff:a.b.c.d) is an IPv4 address
        return implode('.', array_map('ord', str_split(substr($bin, 12))));
    }

    return bin2hex(substr($bin, 0, 8)) . '/64';
}

/** @return array{0:int,1:int} [failures counted, seconds until the window ends]; [0,0] when Redis is unavailable */
function rivetFailPeek(string $bucket): array
{
    $c = rivetFailClient();
    if (!$c) {
        return [0, 0];
    }
    try {
        $key = rivetFailKey($bucket);
        $n = (int) $c->get($key);

        return [$n, $n > 0 ? max(1, (int) $c->ttl($key)) : 0];
    } catch (\Throwable $e) {
        return [0, 0];
    }
}

/**
 * Count one failure in a fixed window (counter and expiry set in one Lua call, like the rate limiter).
 * @return int|null the new count, null when Redis is down (the caller then decides from something else; it is never a silent "zero")
 */
function rivetFailAdd(string $bucket, int $windowSeconds): ?int
{
    $c = rivetFailClient();
    if (!$c) {
        return null;
    }
    try {
        return (int) $c->eval("local n = redis.call('incr', KEYS[1]) if n == 1 then redis.call('expire', KEYS[1], ARGV[1]) end return n", 1, rivetFailKey($bucket), (string) max(1, $windowSeconds));
    } catch (\Throwable $e) {
        return null;
    }
}

function rivetFailClear(string $bucket): void
{
    $c = rivetFailClient();
    if ($c) {
        try {
            $c->del([rivetFailKey($bucket)]);
        } catch (\Throwable $e) {
        }
    }
}

/**
 * The identity a password-guess bucket is keyed on (round 2): the RESOLVED account when the identifier is one ('u<user_id>', so every spelling the
 * database treats as that account, accents, case, display name or e-mail, shares ONE bucket), otherwise a folded hash of the typed text ('n<hash>').
 * The two kinds give the same response for the same number of failures, so the gate is no existence oracle.
 */
function rivetAuthIdentityKey(?int $userId, string $identifier): string
{
    if ($userId !== null && $userId > 0) {
        return 'u' . $userId;
    }
    $t = trim($identifier);
    $t = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
    if (class_exists('Normalizer')) {
        $d = \Normalizer::normalize($t, \Normalizer::FORM_KD);
        $t = is_string($d) ? (preg_replace('/\p{Mn}+/u', '', $d) ?? $t) : $t;
    }

    return 'n' . hash('sha256', $t);
}

/** The two password-guess bucket names for one identity (rivetAuthIdentityKey) on one channel from one address. */
function rivetAuthFailBuckets(string $channel, string $identityKey, string $ip): array
{
    return ['aip' => $channel . ':aip:' . $identityKey . ':' . rivetIpKey($ip), 'acct' => $channel . ':acct:' . $identityKey];
}

/**
 * Reserve ONE password attempt, atomically (one Lua script, so parallel guesses cannot overshoot a ceiling). Refused when this address has used its
 * $perAddress attempts, or the account has had $perAccount attempts from anywhere (not checked when $skipAccount). An address adds to the account-wide count
 * only for its first $accountShare attempts, so reaching the account ceiling takes ceil($perAccount / $accountShare) different addresses, not a handful.
 * A correct password then calls rivetAuthFailRefund(); a wrong one needs nothing more. Open (allowed, nothing counted) when Redis is down.
 * @return array{wait:int, by:string, contributed:bool} wait seconds (0 = allowed), by = 'addr' | 'acct' | '' , contributed = the account count went up
 */
function rivetAuthFailReserve(string $channel, string $identityKey, string $ip, int $perAddress, int $perAccount, int $accountShare, bool $skipAccount = false): array
{
    $open = ['wait' => 0, 'by' => '', 'contributed' => false];
    $c = rivetFailClient();
    if (!$c) {
        return $open;
    }
    $b = rivetAuthFailBuckets($channel, $identityKey, $ip);
    $lua = "local a = tonumber(redis.call('get', KEYS[1]) or '0') local c = tonumber(redis.call('get', KEYS[2]) or '0') "
        . "local pa, pc, sh, skip = tonumber(ARGV[1]), tonumber(ARGV[2]), tonumber(ARGV[3]), tonumber(ARGV[6]) "
        . "if a >= pa then return {1, redis.call('ttl', KEYS[1])} end "
        . "if skip == 0 and c >= pc then return {2, redis.call('ttl', KEYS[2])} end "
        . "a = redis.call('incr', KEYS[1]) if a == 1 then redis.call('expire', KEYS[1], ARGV[4]) end "
        . "local k = 0 if skip == 0 and a <= sh then c = redis.call('incr', KEYS[2]) if c == 1 then redis.call('expire', KEYS[2], ARGV[5]) end k = 1 end "
        . "return {0, 0, k}";
    try {
        $r = $c->eval($lua, 2, rivetFailKey($b['aip']), rivetFailKey($b['acct']), (string) $perAddress, (string) $perAccount, (string) $accountShare, '300', '600', $skipAccount ? '1' : '0');
    } catch (\Throwable $e) {
        return $open;
    }
    if (!is_array($r)) {
        return $open;
    }
    if ((int) $r[0] !== 0) {
        return ['wait' => max(1, (int) $r[1]), 'by' => (int) $r[0] === 1 ? 'addr' : 'acct', 'contributed' => false];
    }

    return ['wait' => 0, 'by' => '', 'contributed' => !empty($r[2])];
}

/** A correct password: this address's attempts are forgotten and the account-wide count gives back the one this attempt added. */
function rivetAuthFailRefund(string $channel, string $identityKey, string $ip, bool $contributed): void
{
    $b = rivetAuthFailBuckets($channel, $identityKey, $ip);
    rivetFailClear($b['aip']);
    if ($contributed) {
        $c = rivetFailClient();
        if ($c) {
            try {
                $c->eval("local n = tonumber(redis.call('get', KEYS[1]) or '0') if n > 0 then return redis.call('decr', KEYS[1]) end return 0", 1, rivetFailKey($b['acct']));
            } catch (\Throwable $e) {
            }
        }
    }
}

/**
 * Sign-in throttle for the web form. 30 attempts per address (the /64 for IPv6) every 5 minutes (counts every attempt, it is the attacker's own
 * bucket), then the atomic per-address and per-account reservation above (10 and 40). When only the ACCOUNT-wide ceiling refuses and $bypass()
 * says this request comes from a trusted client (a valid remember-me cookie, an address with an earlier sign-in), the request is let through on the
 * per-address limit alone, so a distributed attacker who fills the ceiling cannot keep the owner out. Open if Redis is down; the per-address
 * lockout from the logs table in login.php still applies.
 * @return array{wait:int, by:string, contributed:bool} wait = 0 when allowed
 */
function rivetLoginThrottle(string $identityKey, string $ip, ?callable $bypass = null): array
{
    $byIp = rivetRateLimit('login:ip:' . rivetIpKey($ip), 30, 300);
    if (!$byIp['allowed']) {
        return ['wait' => max(1, (int) $byIp['retry_after']), 'by' => 'ip', 'contributed' => false];
    }
    $r = rivetAuthFailReserve('web', $identityKey, $ip, 10, 40, 5);
    if ($r['wait'] > 0 && $r['by'] === 'acct' && $bypass !== null && $bypass()) {
        $r = rivetAuthFailReserve('web', $identityKey, $ip, 10, 40, 5, true);
        $r['by'] = $r['wait'] > 0 ? $r['by'] : 'bypass';
    }

    return $r;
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
        return $c->set(rivetRedisKeyPrefix() . 'claim:' . rivetFailScope() . $key, '1', 'EX', max(1, $windowSeconds), 'NX') !== null;
    } catch (\Throwable $e) {
        return null;
    }
}
