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
        // Round 3: install-scoped like the fail:/claim: keys (two installs on one Redis database no longer share a bucket)
        return $limiter->hit(rivetFailScope() . $bucket, $limit, $windowSeconds);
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

/** Give one count back (never below zero), atomically: a request that was counted up front turned out to be fine. */
function rivetFailGiveBack(string $bucket): void
{
    $c = rivetFailClient();
    if ($c) {
        try {
            $c->eval("local n = tonumber(redis.call('get', KEYS[1]) or '0') if n > 0 then return redis.call('decr', KEYS[1]) end return 0", 1, rivetFailKey($bucket));
        } catch (\Throwable $e) {
        }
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
function rivetAuthIdentityKey(?int $userId, string $identifier, ?\mysqli $db = null): string
{
    if ($userId !== null && $userId > 0) {
        return 'u' . $userId;
    }
    $t = trim($identifier);
    // Round 3: with a database, an unknown identifier is folded by the DATABASE's own collation (the one users.user_email / user_name use), so every spelling the
    // database would have matched to an account (full-width letters, the German sharp s, accents ...) lands in the same bucket whether or not the account exists. A
    // PHP-side fold can never equal a collation exactly, and any difference between the two tells accounts from non-accounts.
    if ($db !== null) {
        static $coll = null;
        try {
            if ($coll === null) {
                $r = @mysqli_query($db, "SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'user_email' LIMIT 1");
                $c = $r ? (string) (mysqli_fetch_row($r)[0] ?? '') : '';
                $coll = preg_match('/^[a-z0-9_]+$/D', $c) ? $c : '';
            }
            if ($coll !== '') {
                $st = $db->prepare("SELECT HEX(WEIGHT_STRING(CONVERT(? USING utf8mb4) COLLATE $coll))");
                if ($st) {
                    $st->bind_param('s', $t);
                    $st->execute();
                    $w = $st->get_result()->fetch_row();
                    $st->close();
                    if (is_array($w) && (string) $w[0] !== '') {
                        return 'n' . hash('sha256', 'dbfold|' . $coll . '|' . $w[0]);
                    }
                }
            }
        } catch (\Throwable $e) {
            // fall through to the PHP fold
        }
    }
    $t = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
    if (class_exists('Normalizer')) {
        $d = \Normalizer::normalize($t, \Normalizer::FORM_KD);
        $t = is_string($d) ? (preg_replace('/\p{Mn}+/u', '', $d) ?? $t) : $t;
    }

    return 'n' . hash('sha256', $t);
}

/**
 * Round 3: the address aggregate the ACCOUNT-wide contribution is counted on: the address for IPv4, the /48 for IPv6 (a customer or a VPS holds a /48 or
 * a /56 of 65 536 or 256 different /64s; counting per /64 let one host reach the account ceiling alone). The per-address attempt limit stays per /64.
 */
function rivetIpAggregateKey(string $ip): string
{
    $k = rivetIpKey($ip);
    if (!str_ends_with($k, '/64')) {
        return $k;
    }

    return substr($k, 0, 12) . '/48';   // the first 12 hex digits of the /64 key are the /48
}

/** The three password-guess bucket names for one identity (rivetAuthIdentityKey) on one channel from one address. */
function rivetAuthFailBuckets(string $channel, string $identityKey, string $ip): array
{
    return ['aip' => $channel . ':aip:' . $identityKey . ':' . rivetIpKey($ip), 'acct' => $channel . ':acct:' . $identityKey, 'agg' => $channel . ':agg:' . $identityKey . ':' . rivetIpAggregateKey($ip)];
}

/**
 * Reserve ONE password attempt, atomically (one Lua script, so parallel guesses cannot overshoot a ceiling). Refused when this address has used its
 * $perAddress attempts, or the account has had $perAccount attempts from anywhere (not checked when $skipAccount). An address adds to the account-wide count
 * only for its first $accountShare attempts, so reaching the account ceiling takes ceil($perAccount / $accountShare) different address aggregates (IPv4
 * address or IPv6 /48, round 3), not a handful. ACCEPTED, by design: the ceiling is SOFT. Attempts past an address's share are checked but not counted
 * toward it (that is what keeps a flood from a few addresses from locking the owner out), and the web and API channels keep separate account buckets (API
 * junk must never touch web sign-in). The real number of password checks per account per 10 minutes is therefore about
 * (perAccount / accountShare) * perAddress per channel, not perAccount; the per-address and per-/48 limits and the 30-per-5-minute address limiter bound it further.
 * Round 4: the per-aggregate (IPv4 address / IPv6 /48) count is also a REFUSAL limit ($aggCeiling, default 2 x $perAddress per 300 s, by = 'addr'): one /48
 * holds 65 536 /64s and rotating them gave unlimited guesses with no account-wide 429 (the per-address limit is per /64). It refuses only that /48, never the
 * owner (round 5: it is answered as by = 'agg' and the trusted-client bypass skips it like the account ceiling), and for IPv4 it equals the per-address key so it can never trip first.
 * A correct password then calls rivetAuthFailRefund(); a wrong one needs nothing more. Open (allowed, nothing counted) when Redis is down.
 * @return array{wait:int, by:string, contributed:bool, agg_added:bool} wait seconds (0 = allowed), by = 'addr' (this /64) | 'agg' (this /48, trusted clients are let through) | 'acct' | '' , contributed = the account count went up, agg_added = the /48 count went up
 */
function rivetAuthFailReserve(string $channel, string $identityKey, string $ip, int $perAddress, int $perAccount, int $accountShare, bool $skipAccount = false, ?int $aggCeiling = null): array
{
    $open = ['wait' => 0, 'by' => '', 'contributed' => false, 'agg_added' => false];
    $c = rivetFailClient();
    if (!$c) {
        return $open;
    }
    $b = rivetAuthFailBuckets($channel, $identityKey, $ip);
    $lua = "local a = tonumber(redis.call('get', KEYS[1]) or '0') local c = tonumber(redis.call('get', KEYS[2]) or '0') "
        . "local pa, pc, sh, skip = tonumber(ARGV[1]), tonumber(ARGV[2]), tonumber(ARGV[3]), tonumber(ARGV[6]) "
        . "local ag = tonumber(redis.call('get', KEYS[3]) or '0') local cap = tonumber(ARGV[7]) "
        . "if a >= pa then return {1, redis.call('ttl', KEYS[1])} end "
        . "if skip == 0 and cap > 0 and ag >= cap then return {3, redis.call('ttl', KEYS[3])} end "
        . "if skip == 0 and c >= pc then return {2, redis.call('ttl', KEYS[2])} end "
        . "a = redis.call('incr', KEYS[1]) if a == 1 then redis.call('expire', KEYS[1], ARGV[4]) end "
        . "local k = 0 if skip == 0 then local g = redis.call('incr', KEYS[3]) if g == 1 then redis.call('expire', KEYS[3], ARGV[4]) end "
        . "if g <= sh then c = redis.call('incr', KEYS[2]) if c == 1 then redis.call('expire', KEYS[2], ARGV[5]) end k = 1 end end "
        . "return {0, 0, k, 1 - skip}";
    try {
        $r = $c->eval($lua, 3, rivetFailKey($b['aip']), rivetFailKey($b['acct']), rivetFailKey($b['agg']), (string) $perAddress, (string) $perAccount, (string) $accountShare, '300', '600', $skipAccount ? '1' : '0', (string) ($aggCeiling ?? 2 * $perAddress));
    } catch (\Throwable $e) {
        return $open;
    }
    if (!is_array($r)) {
        return $open;
    }
    if ((int) $r[0] !== 0) {
        return ['wait' => max(1, (int) $r[1]), 'by' => [1 => 'addr', 2 => 'acct', 3 => 'agg'][(int) $r[0]] ?? 'addr', 'contributed' => false, 'agg_added' => false];
    }

    return ['wait' => 0, 'by' => '', 'contributed' => !empty($r[2]), 'agg_added' => !empty($r[3])];
}

/** A correct password: this address's attempts are forgotten and the account-wide count gives back the one this attempt added. */
function rivetAuthFailRefund(string $channel, string $identityKey, string $ip, bool $contributed, ?bool $aggAdded = null): void
{
    // Round 5: the /48 (or IPv4) aggregate is a REFUSAL limit now, and EVERY reserved attempt incremented it (not only the first few that also counted toward the
    // account), so a success gives back that one increment whether or not it 'contributed'; $aggAdded null = same as $contributed (the pre-round-5 callers).
    $aggAdded = $aggAdded ?? $contributed;
    $b = rivetAuthFailBuckets($channel, $identityKey, $ip);
    rivetFailClear($b['aip']);
    if ($contributed || $aggAdded) {
        $c = rivetFailClient();
        if ($c) {
            try {
                $dec = "local n = tonumber(redis.call('get', KEYS[1]) or '0') if n > 0 then return redis.call('decr', KEYS[1]) end return 0";
                if ($contributed) {
                    $c->eval($dec, 1, rivetFailKey($b['acct']));
                }
                if ($aggAdded) {
                    $c->eval($dec, 1, rivetFailKey($b['agg']));
                }
            } catch (\Throwable $e) {
            }
        }
    }
}

/**
 * Round 5: identity-INDEPENDENT failure bucket per IPv6 /48 (one /48 holds 65 536 /64s; the per-/64 limiters and the logs lockout let a /48 spray unlimited accounts
 * with 20 guesses each). Counts attempts, is given back on a success, and (web) is a no-op for IPv4 (login-ip already bounds an IPv4 address at 30 per 5 minutes).
 * Round 6: on the API channel the bucket also covers an IPv4 address (the only other bound there is the request limiter, 30 per minute, which allowed 150 guesses
 * over many identities per 5 minutes). Returns [count, wait seconds]; [0, 0] when Redis is down.
 * @return array{0:int,1:int}
 */
function rivetIp48Add(string $channel, string $ip): array
{
    $agg = rivetIpAggregateKey($ip);
    if (!str_ends_with($agg, '/48') && $channel !== 'api') {
        return [0, 0];
    }
    $n = rivetFailAdd($channel . '-ip48:' . $agg, 300);

    return $n === null ? [0, 0] : [$n, $n > 0 ? max(1, rivetFailPeek($channel . '-ip48:' . $agg)[1]) : 0];
}

function rivetIp48Refund(string $channel, string $ip): void
{
    $agg = rivetIpAggregateKey($ip);
    if (str_ends_with($agg, '/48') || $channel === 'api') {
        rivetFailGiveBack($channel . '-ip48:' . $agg);
    }
}

/**
 * Round 6: "this client has signed in to this account before" as a Redis marker (30 days) under its OWN prefix ('rivetmsp:trust:'), so the admin's "Clear
 * rate-limit counters" (which wipes 'rivetmsp:fail:*' and 'rivetmsp:claim:*') no longer removes every owner's trust. Set ONLY after a complete sign-in
 * (password, second factor and policy), never by a password alone; cleared for an account by rivetTrustClearForUser() on a password change.
 * Round 7: TWO levels. 'exact' (the address for IPv4, the /64 for IPv6) is the strong one: it skips the per-identity /48 cap and the account ceiling as well. 'net'
 * (the whole /48) is weak, because any stranger in a shared /48 (carrier, VPN, hosting, campus) shares it: it exempts ONLY the identity-independent /48 bucket
 * (the neighbour-spray lockout it exists for), never the per-account ceilings. Both keys are listed in a per-account index set, so clearing one account's trust
 * does not depend on a bounded SCAN.
 */
function rivetTrustKey(string $channel, string $identityKey, string $ip, bool $net = false): string
{
    return rivetRedisKeyPrefix() . 'trust:' . rivetFailScope() . $channel . ':' . $identityKey . ':' . ($net ? rivetIpAggregateKey($ip) : rivetIpKey($ip));
}

function rivetTrustIndexKey(string $identityKey): string
{
    return rivetRedisKeyPrefix() . 'trustidx:' . rivetFailScope() . $identityKey;
}

function rivetTrustSet(string $channel, string $identityKey, string $ip): void
{
    $c = rivetFailClient();
    if ($c) {
        try {
            $idx = rivetTrustIndexKey($identityKey);
            foreach ([false, true] as $net) {
                $k = rivetTrustKey($channel, $identityKey, $ip, $net);
                $c->set($k, '1', 'EX', 30 * 86400);
                $c->sadd($idx, [$k]);
            }
            $c->expire($idx, 31 * 86400);
        } catch (\Throwable $e) {
        }
    }
}

/** True when this client is trusted for the account: $net = false: the exact address (IPv6: /64); $net = true: the exact address OR anywhere in its /48. */
function rivetTrustHas(string $channel, string $identityKey, string $ip, bool $net = false): bool
{
    $c = rivetFailClient();
    if (!$c) {
        return false;
    }
    try {
        return (int) $c->exists(rivetTrustKey($channel, $identityKey, $ip, $net)) > 0;
    } catch (\Throwable $e) {
        return false;
    }
}

/** Forget every trust marker of one account (web and API, every address): a password change, an account disable or a second-factor reset must not leave trusted addresses behind. */
function rivetTrustClearForUser(int $userId): void
{
    $c = rivetFailClient();
    if (!$c || $userId <= 0) {
        return;
    }
    try {
        $idx = rivetTrustIndexKey('u' . $userId);
        $keys = $c->smembers($idx);
        foreach (array_chunk(is_array($keys) ? $keys : [], 200) as $chunk) {
            $c->del($chunk);
        }
        $c->del([$idx]);
        // belt and braces for markers written without the index
        $pattern = rivetRedisKeyPrefix() . 'trust:' . rivetFailScope() . '*:u' . $userId . ':*';
        $cursor = '0';
        $guard = 0;
        do {
            $res = $c->scan($cursor, ['MATCH' => $pattern, 'COUNT' => 500]);
            $cursor = (string) ($res[0] ?? '0');
            $found = $res[1] ?? [];
            if ($found) {
                $c->del($found);
            }
        } while ($cursor !== '0' && ++$guard < 200);
    } catch (\Throwable $e) {
    }
}

/**
 * Sign-in throttle for the web form. 30 attempts per address (the /64 for IPv6) every 5 minutes (counts every attempt, it is the attacker's own
 * bucket), then the atomic per-address and per-account reservation above (10 and 40). When only the ACCOUNT-wide ceiling refuses and $bypass()
 * says this request comes from a trusted client (a valid remember-me cookie, an address with an earlier sign-in), the request is let through on the
 * per-address limit alone (round 5: also when only the /48 ceiling or the /48 bucket refuses), so a distributed attacker who fills the ceiling cannot keep the owner out. Open if Redis is down; the per-address
 * lockout from the logs table in login.php still applies.
 * @return array{wait:int, by:string, contributed:bool} wait = 0 when allowed
 */
function rivetLoginThrottle(string $identityKey, string $ip, ?callable $bypass = null): array
{
    // Round 4: this counter is GIVEN BACK on a successful sign-in (rivetLoginAddressRefund), so it counts attempts that did not end in a sign-in: an office behind one
    // NAT no longer locks itself out with its own successful sign-ins, and malformed posts have their own small bucket (login.php) instead of burning this one.
    $nIp = rivetFailAdd('login-ip:' . rivetIpKey($ip), 300);
    if ($nIp !== null && $nIp > 30) {
        return ['wait' => max(1, rivetFailPeek('login-ip:' . rivetIpKey($ip))[1]), 'by' => 'ip', 'contributed' => false, 'agg_added' => false];
    }
    // Round 5: the trusted-client answer is computed at most once per request. Round 7: it is a LEVEL: 0 = not trusted, 1 = trusted in this /48 only (weak: exempts
    // the identity-independent /48 bucket and nothing else), 2 = a valid remember-me cookie or the exact address/ /64 (also skips the per-identity /48 cap and the
    // account ceiling). A bypass callable may still return a bool (true = 2).
    $level = null;
    $trustLevel = static function () use (&$level, $bypass): int {
        return $level ??= ($bypass === null ? 0 : (($v = $bypass()) === true ? 2 : (int) $v));   // a bool true is level 2, as documented
    };
    // Round 5: failure-only bucket per IPv6 /48, independent of the identity (a /48 rotating /64s and identities sprayed unlimited accounts).
    [$n48, $w48] = rivetIp48Add('login', $ip);
    $isOver48 = $n48 > 100;
    $over48 = $isOver48 && $trustLevel() < 1;
    if ($over48) {
        // Round 6: a request this bucket refuses itself never reached a password check, so it is not counted (the window is fixed, so this only keeps the number honest)
        rivetIp48Refund('login', $ip);

        return ['wait' => $w48, 'by' => 'agg', 'contributed' => false, 'agg_added' => false, 'over48' => true];
    }
    $r = rivetAuthFailReserve('web', $identityKey, $ip, 10, 40, 5);
    if ($r['wait'] > 0 && ($r['by'] === 'acct' || $r['by'] === 'agg') && $trustLevel() >= 2) {
        $r = rivetAuthFailReserve('web', $identityKey, $ip, 10, 40, 5, true);
        $r['by'] = $r['wait'] > 0 ? $r['by'] : 'bypass';
    }
    $r['over48'] = $isOver48;

    return $r;
}

/** Round 4: a successful sign-in gives its attempt back to the per-address limiter (see rivetLoginThrottle). */
function rivetLoginAddressRefund(string $ip): void
{
    rivetFailGiveBack('login-ip:' . rivetIpKey($ip));
    rivetIp48Refund('login', $ip);
}

/**
 * Constant-time floor for a FAILED sign-in (MSP-AUTH-7): sleeps until $seconds have passed since $startedAt (microtime(true)).
 * Round 3: 1.0 s, above three legacy bcrypt-12 rows (about 0.8 to 1.0 s under load) which is the most a failure can cost; EVERY refusal that
 * follows a password check (unknown account, wrong password, portal off, wrong sign-in method) uses it, so a correct password cannot be told
 * from a wrong one by a faster answer.
 */
function rivetLoginFailFloor(float $startedAt, float $seconds = 1.0): void
{
    // Round 8: a small random jitter (0-80 ms) on top of the floor, shared with the uniform refusals below, so a fixed 1.000 s is not itself a signature
    $seconds += random_int(0, 80) / 1000;
    $left = $seconds - (microtime(true) - $startedAt);
    if ($left > 0) {
        usleep((int) ($left * 1000000));
    }
}

/** Give back a slot taken with rivetFailClaim() (the claim was taken but the action it guards was not done). */
function rivetFailRelease(string $key): void
{
    $c = rivetFailClient();
    if (!$c) {
        return;
    }
    try {
        $c->del([rivetRedisKeyPrefix() . 'claim:' . rivetFailScope() . $key]);
    } catch (\Throwable $e) {
    }
}

/**
 * Round 8: a refusal that never reached a password check (the /48 bucket, the account ceiling) is answered with the SAME minimum latency as a wrong password,
 * whether or not the account is trusted, so response time says nothing about trust. To keep that floor from tying up PHP workers, at most $cap floored refusals
 * per /48 and channel wait at once; past the cap the refusal is answered immediately (that only leaks under attack load). Without Redis there is no bound, so it
 * never sleeps. The slot is always released.
 */
function rivetLoginRefusalFloor(float $startedAt, string $ip, string $channel, int $cap = 8): void
{
    $c = rivetFailClient();
    if (!$c) {
        return;
    }
    $key = rivetFailKey('refuse-inflight:' . $channel . ':' . rivetIpAggregateKey($ip));
    try {
        $n = (int) $c->eval("local n = redis.call('incr', KEYS[1]) redis.call('expire', KEYS[1], 10) return n", 1, $key);
    } catch (\Throwable $e) {
        return;
    }
    try {
        if ($n <= $cap) {
            rivetLoginFailFloor($startedAt);
        }
    } finally {
        try {
            $c->eval("local n = redis.call('decr', KEYS[1]) if n <= 0 then redis.call('del', KEYS[1]) end return n", 1, $key);
        } catch (\Throwable $e) {
        }
    }
}

/**
 * Round 3: finish a FAILED sign-in that happened after the password was already checked (a correct password with a refused outcome: the portal is off,
 * the contact's method is not local). The wrong-password path pads to a fixed number of hashes and then to the floor; this does the same remaining hash work
 * (only on the password step, where $hashesDone is known) and then the floor, so the refusal takes as long as a wrong password.
 */
function rivetLoginFailFinish(float $startedAt, ?int $hashesDone, int $hashBudget, string $password, string $dummyHash): void
{
    if ($hashesDone !== null) {
        for (; $hashesDone < $hashBudget; $hashesDone++) {
            password_verify($password, $dummyHash);
        }
    }
    rivetLoginFailFloor($startedAt);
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


/**
 * Round 3: rows of `logs` that match $where AND come from the same ADDRESS KEY as $ip (rivetIpKey: the address for IPv4, the /64 for IPv6), so a
 * client that rotates addresses inside one /64 cannot dodge a per-address rule that is meant to be per /64. $where is trusted SQL written by the
 * caller (no user text). IPv4 is one exact-match COUNT; IPv6 reads the (few) matching rows' addresses and compares their /64 in PHP.
 * @param int $cap rows read per page for IPv6 (up to $maxPages <= 20 pages); $stopAt stop counting at this many matches (0 = count all)
 */
function rivetLogCountByIpKey(mysqli $mysqli, string $ip, string $where, int $cap = 500, int $stopAt = 0, int $maxPages = 20): int
{
    if (!str_ends_with(rivetIpKey($ip), '/64')) {
        $e = mysqli_real_escape_string($mysqli, $ip);
        $r = mysqli_query($mysqli, "SELECT COUNT(log_id) FROM logs WHERE $where AND log_ip = '$e'");

        return (int) (($r ? mysqli_fetch_row($r)[0] : 0) ?? 0);
    }
    $key = rivetIpKey($ip);
    $n = 0;
    // Round 4: scanned in pages of $cap rows (newest first), up to 20 pages, and stopped early once $stopAt matches are found, so IPv6 noise from other /64s
    // (500 rows of someone else's failures) can no longer push this /64's own rows out of the window and keep it below a threshold.
    $before = 0;
    for ($page = 0; $page < max(1, min(20, $maxPages)); $page++) {
        $lt = $before > 0 ? " AND log_id < $before" : '';
        $r = mysqli_query($mysqli, "SELECT log_id, log_ip FROM logs WHERE $where AND log_ip LIKE '%:%'$lt ORDER BY log_id DESC LIMIT " . max(1, $cap));
        $rows = 0;
        while ($r && ($row = mysqli_fetch_row($r))) {
            $rows++;
            $before = (int) $row[0];
            if (rivetIpKey((string) $row[1]) === $key) {
                $n++;
            }
        }
        if ($rows < max(1, $cap) || ($stopAt > 0 && $n >= $stopAt)) {
            break;
        }
    }

    return $n;
}

/**
 * Round 3: "may a log row be written for this event key now?": true at most once per $windowSeconds per key. Redis (claim) when available; otherwise
 * APCu; otherwise one of 256 marker files per purpose and install in the system temp directory (a shard per key hash, so an attacker's key rotation can write at most 256 rows per
 * window per purpose and cannot fill the directory). Never false-forever: any failure of the fallbacks answers false (no row), so a refusal stays free of
 * database writes.
 */
function rivetLogOnce(string $key, int $windowSeconds): bool
{
    $claim = rivetFailClaim('logonce:' . $key, $windowSeconds);
    if ($claim !== null) {
        return $claim;
    }
    if (function_exists('apcu_add') && function_exists('apcu_enabled') && apcu_enabled()) {
        return (bool) @apcu_add('rivet_logonce:' . rivetFailScope() . $key, 1, $windowSeconds);
    }
    // Round 4: 256 shards PER PURPOSE (the text before the first colon) AND per install, so a flood of one kind of event, or another install on this host, no longer
    // suppresses every other kind of log row; still bounded (256 x the number of purposes marker files, never one per key).
    $purpose = preg_replace('/[^a-z0-9-]/', '', strtolower(explode(':', $key, 2)[0])) ?: 'x';
    // Round 6: the marker files live in a private (0700) directory of this install under the system temp directory, not loose in /tmp where any local user could
    // pre-create or touch them; when the directory cannot be made, the failure is logged once and the answer stays "no row" (a refusal must not write to the database).
    $dir = rtrim(sys_get_temp_dir(), '/') . '/rivet_logonce_' . substr(hash('sha256', rivetFailScope() . '|' . (string) ($GLOBALS['database'] ?? '')), 0, 12);
    if (!is_dir($dir)) {
        @mkdir($dir, 0700);
    }
    if (!is_dir($dir) || is_link($dir) || (function_exists('posix_geteuid') && @fileowner($dir) !== posix_geteuid())) {
        static $warned = false;
        if (!$warned) {
            $warned = true;
            error_log('rivetLogOnce: no private marker directory available (' . $dir . '); rate-limited failure rows are suppressed while Redis and APCu are down');
        }

        return false;
    }
    $file = $dir . '/' . substr($purpose, 0, 24) . '_' . substr(hash('sha256', $key), 0, 2);
    $mt = @filemtime($file);
    if ($mt !== false && time() - $mt < $windowSeconds) {
        return false;
    }
    if (!@touch($file)) {
        static $touchWarned = false;   // round 7: once per process (a failing directory used to write an error_log line per call)
        if (!$touchWarned) {
            $touchWarned = true;
            error_log('rivetLogOnce: cannot write ' . $file);
        }

        return false;
    }

    return true;
}
