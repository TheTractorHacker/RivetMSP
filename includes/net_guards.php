<?php

/*
 * Outbound-request guards that need no database or request context.
 */

/**
 * MSP-DS-107: the vetted addresses of a host, or [] when the host does not resolve or ANY of its addresses is not public. "Public" is RivetCore's
 * UrlPolicy::isPublicIp(): beyond the PHP FILTER_FLAG_NO_PRIV/NO_RES flags it also refuses CGNAT 100.64/10, 198.18/15, NAT64 and 6to4 (and the IPv4 they embed).
 * A caller that goes on to connect must connect to one of THESE addresses, not re-resolve the name (DNS rebinding).
 *
 * @return list<string>
 */
function publicIpsForHost($host): array
{
    $host = trim((string) $host, '[]');
    if ($host === '') {
        return [];
    }
    if (!class_exists('RivetCore\\Webhooks\\UrlPolicy')) {
        if (function_exists('rivetEnsureAutoload')) {
            rivetEnsureAutoload();
        }
        if (!class_exists('RivetCore\\Webhooks\\UrlPolicy') && is_file(__DIR__ . '/../vendor/autoload.php')) {
            require_once __DIR__ . '/../vendor/autoload.php';
        }
    }
    $ips = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
    } else {
        foreach ((array) @dns_get_record($host, DNS_A + DNS_AAAA) as $rec) {
            if (!empty($rec['ip'])) {
                $ips[] = $rec['ip'];
            } elseif (!empty($rec['ipv6'])) {
                $ips[] = $rec['ipv6'];
            }
        }
    }
    if (!$ips) {
        return [];
    }
    foreach ($ips as $ip) {
        if (!\RivetCore\Webhooks\UrlPolicy::isPublicIp($ip)) {
            return [];
        }
    }
    return array_values($ips);
}

// True only when every A/AAAA address of the host (or the literal IP) is public. Unresolvable hosts return false.
function hostResolvesOnlyToPublicIps($host)
{
    return publicIpsForHost($host) !== [];
}

/**
 * MSP-DATA-2: admin-supplied outbound URLs (S3 endpoint, AI provider, RMM and UniFi controllers).
 *
 * Each integration has its own "allow a private (LAN) address" switch, OFF by default, kept in platform_settings under
 * outbound_allow_private_<integration>. With it off the host must resolve only to public addresses (RivetCore UrlPolicy, the same vetting
 * webhooks use). With it on, LAN and loopback addresses are accepted (MinIO, UniFi and on-prem Tactical legitimately live there) but never
 * link-local / cloud-metadata, this-network, multicast or reserved ranges.
 *
 * The check runs when a value is SAVED or TESTED. A value that is already stored and unchanged is not re-judged, so integrations that
 * point at a LAN address today keep working after the upgrade without the switch being touched.
 */
function rivetOutboundAllowPrivate($db, string $integration): bool
{
    try {
        $db = $db ?? ($GLOBALS['mysqli'] ?? null);
        if (!$db) {
            return false;
        }
        $key = 'outbound_allow_private_' . preg_replace('/[^a-z0-9_]/', '', strtolower($integration));
        $stmt = $db->prepare('SELECT setting_value FROM platform_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $stmt->bind_result($v);
        $found = $stmt->fetch();
        $stmt->close();
        return $found && (string) $v === '1';
    } catch (\Throwable $e) {
        return false;
    }
}

function rivetSetOutboundAllowPrivate($db, string $integration, bool $on): void
{
    $key = 'outbound_allow_private_' . preg_replace('/[^a-z0-9_]/', '', strtolower($integration));
    $val = $on ? '1' : '0';
    $stmt = $db->prepare('INSERT INTO platform_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    if ($stmt) {
        $stmt->bind_param('ss', $key, $val);
        $stmt->execute();
        $stmt->close();
    }
}

function rivetOutboundNormalizeUrl(string $url): string
{
    return strtolower(rtrim(trim($url), '/'));
}

/**
 * RT1121-R5: the address itself plus every IPv4 an IPv6 form embeds (IPv4-mapped, deprecated IPv4-compatible, NAT64, 6to4, RFC 8215 local NAT64,
 * Teredo, SIIT). Shared by the never-allowed list and the OIDC loopback refusal so both judge the same candidates.
 * @return list<string>
 */
function rivetOutboundIpCandidates(string $ip): array
{
    $candidates = [$ip];
    $bin = @inet_pton($ip);
    if ($bin !== false && strlen($bin) === 16) {
        $zero10 = str_repeat("\0", 10);
        if (str_starts_with($bin, $zero10 . "\xff\xff") || (str_starts_with($bin, str_repeat("\0", 12)) && $bin !== str_repeat("\0", 15) . "\x01")) {
            $candidates[] = (string) inet_ntop(substr($bin, 12));                      // ::ffff:a.b.c.d and the deprecated ::a.b.c.d
        }
        if (str_starts_with($bin, "\x00\x64\xff\x9b" . str_repeat("\0", 8))) {
            $candidates[] = (string) inet_ntop(substr($bin, 12));                      // 64:ff9b::/96 NAT64
        }
        if (str_starts_with($bin, "\x20\x02")) {
            $candidates[] = (string) inet_ntop(substr($bin, 2, 4));                    // 6to4
        }
        if (str_starts_with($bin, "\x00\x64\xff\x9b\x00\x01")) {
            // R7: 64:ff9b:1::/48 is a local-use prefix whose operator picks any RFC 6052 layout (RFC 8215), so EVERY reading is a candidate and all are judged (fails
            // closed): the low 4 bytes (/96), and the IPv4 in bytes 6-7+9-10 (/48), 7+9-11 (/56) or 9-12 (/64). The u byte (8) and the suffix are reserved and
            // ignored by translators, so they are NOT required to be zero. An all-zero reading is never added (it would read as 0.0.0.0 for every address).
            // The one exception: an address with bytes 8-11 all zero and a non-zero low word is a /96 sub-prefix (64:ff9b:1:e000::/96), whose prefix bytes
            // must not be read as some unrelated IPv4 (224.0.0.0).
            $low = substr($bin, 12, 4);
            $readings = [$low];
            if (!($low !== "\0\0\0\0" && substr($bin, 8, 4) === "\0\0\0\0")) {
                $readings[] = substr($bin, 6, 2) . substr($bin, 9, 2);                 // /48
                $readings[] = substr($bin, 7, 1) . substr($bin, 9, 3);                 // /56
                $readings[] = substr($bin, 9, 4);                                      // /64
            }
            foreach ($readings as $r) {
                if ($r !== "\0\0\0\0") {
                    $candidates[] = (string) inet_ntop($r);
                }
            }
        }
        if (str_starts_with($bin, "\x20\x01\x00\x00")) {
            $candidates[] = (string) inet_ntop(~substr($bin, 12));                     // Teredo: obfuscated (bit-inverted) client IPv4
        }
        if (str_starts_with($bin, str_repeat("\0", 8) . "\xff\xff\x00\x00")) {
            $candidates[] = (string) inet_ntop(substr($bin, 12));                      // SIIT ::ffff:0:a.b.c.d
        }
    }
    return $candidates;
}

/**
 * RT1121-R2: addresses no outbound integration may ever reach, even with the LAN switch on: this-network, link-local (cloud metadata
 * 169.254.169.254, fe80::), multicast, reserved, and the other clouds' metadata endpoints (AWS IPv6 IMDS fd00:ec2::254, Alibaba
 * 100.100.100.200, Oracle 192.0.0.192, Azure wire server 168.63.129.16). IPv6 forms that embed an IPv4 (IPv4-mapped ::ffff:/96,
 * IPv4-compatible ::/96, NAT64 64:ff9b::/96 and 64:ff9b:1::/48, 6to4 2002::/16, Teredo, SIIT) are judged as the IPv4 they carry.
 * RT1121-R3: this list is enforced for every integration whether or not its LAN switch is on.
 */
function rivetOutboundIpNeverAllowed(string $ip): bool
{
    if (!class_exists('RivetCore\\Webhooks\\NetworkList')) {
        return false;
    }
    $never = ['0.0.0.0/8', '169.254.0.0/16', '224.0.0.0/4', '240.0.0.0/4', '100.100.100.200/32', '192.0.0.192/32', '168.63.129.16/32',
        '::/128', 'fe80::/10', 'ff00::/8', 'fd00:ec2::254/128', 'fd20:ce::254/128',
        '2001::/32', '::ffff:0:0:0/96'];   // RFC 8215 local NAT64, Teredo and SIIT carry arbitrary IPv4 and are never legitimate integration targets
    $candidates = rivetOutboundIpCandidates($ip);
    foreach ($candidates as $c) {
        if (\RivetCore\Webhooks\NetworkList::contains($never, $c)) {
            return true;
        }
    }
    return false;
}

/** All A/AAAA addresses of a host name (no vetting); an IP literal is returned as is. @return list<string> */
function rivetOutboundHostIps(string $host): array
{
    $host = trim($host, '[]');
    if ($host === '') {
        return [];
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return [$host];
    }
    $ips = [];
    foreach ((array) @dns_get_record($host, DNS_A + DNS_AAAA) as $rec) {
        if (!empty($rec['ip'])) {
            $ips[] = $rec['ip'];
        } elseif (!empty($rec['ipv6'])) {
            $ips[] = $rec['ipv6'];
        }
    }
    return array_values(array_unique($ips));
}

/**
 * RT1121-R2: S3 virtual-hosted addressing connects to <bucket>.<endpoint host>, a name nobody vetted (a wildcard DNS record under the
 * endpoint's domain reaches loopback or metadata). Judge that host too. It is accepted when it passes the normal policy, or when it resolves
 * only to addresses the (already vetted or grandfathered) endpoint host itself resolves to. Null = fine / not applicable.
 */
function rivetS3VirtualHostProblem($db, string $endpoint, string $bucket, bool $pathStyle, ?bool $allowPrivate = null): ?string
{
    $endpoint = trim($endpoint);
    if ($endpoint === '' || $pathStyle) {
        return null;
    }
    $p = parse_url($endpoint);
    $host = is_array($p) ? strtolower((string) ($p['host'] ?? '')) : '';
    $https = strtolower((string) ($p['scheme'] ?? 'https')) === 'https';
    // Mirror the SDK (RulesetStandardLibrary::isVirtualHostableS3Bucket) exactly: the bucket as typed (upper case is always path-style), 3-63
    // characters, not an IPv4 literal; over https a single DNS label (no dots); over http dotted names are virtual-hosted only when EVERY
    // dot-separated label is itself 3-63 characters and a valid host label (RT1121-R4: 'my.backups', 'co.backups', 'a.b' are path-style).
    $label_ok = static fn (string $l): bool => strlen($l) >= 3 && strlen($l) <= 63 && strtolower($l) === $l && preg_match('/^(?!-)[a-zA-Z\d-]{1,63}(?<!-)$/', $l) === 1;
    $dns = strlen($bucket) >= 3 && strlen($bucket) <= 63 && strtolower($bucket) === $bucket && !preg_match('/^(?:[0-9]{1,3}\.){3}[0-9]{1,3}$/', $bucket);
    if ($dns) {
        $dns = $https ? $label_ok($bucket) : !in_array(false, array_map($label_ok, explode('.', $bucket)), true);
    }
    if ($host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) || !$dns) {
        return null;   // an IP-literal endpoint or a bucket name the SDK does not virtual-host is addressed path-style
    }
    $vh = $bucket . '.' . $host;
    $url = ($p['scheme'] ?? 'https') . '://' . $vh . (isset($p['port']) ? ':' . (int) $p['port'] : '');
    if (rivetOutboundUrlProblem($db, 's3', $url, null, false, $allowPrivate) === null) {
        return null;
    }
    $base = rivetOutboundHostIps($host);
    $derived = rivetOutboundHostIps($vh);
    if ($derived && !array_diff($derived, $base)) {
        return null;
    }
    return 'The bucket address (<bucket>.<endpoint host>) must resolve to a public host too. Turn on "Path style" for this endpoint, or use an endpoint whose bucket sub-domains are public.';
}

/**
 * A short, fixed reason $url may not be used for $integration, or null when it may. $currentUrl is the value already stored (if any): an
 * unchanged value is accepted as is (see above). Never reflects resolver, SDK or curl text.
 */
function rivetOutboundUrlProblem($db, string $integration, string $url, ?string $currentUrl = null, bool $httpsOnly = false, ?bool $allowPrivate = null): ?string
{
    $url = trim($url);
    if ($url === '') {
        return null;
    }
    if ($currentUrl !== null && $currentUrl !== '' && rivetOutboundNormalizeUrl($currentUrl) === rivetOutboundNormalizeUrl($url)) {
        return null;
    }
    if (!class_exists('RivetCore\\Webhooks\\UrlPolicy') && function_exists('rivetEnsureAutoload')) {
        rivetEnsureAutoload();
    }
    if (!class_exists('RivetCore\\Webhooks\\UrlPolicy') && is_file(__DIR__ . '/../vendor/autoload.php')) {
        require_once __DIR__ . '/../vendor/autoload.php';
    }
    $allowPrivate = $allowPrivate ?? rivetOutboundAllowPrivate($db, $integration);
    if (rivetOutboundHostHasTrailingDot($url)) {
        return 'That address is not allowed: the host name must not end with a dot.';
    }
    $target = (new \RivetCore\Webhooks\UrlPolicy($allowPrivate))->vet($url, !$httpsOnly);
    if ($target === null) {
        return $allowPrivate
            ? 'That address is not allowed (it must be a valid http(s) address that resolves).'
            : 'That address is not allowed: it must be a public host. For a server on your own network, turn on "Allow a private (LAN) address" for this integration first.';
    }
    // never link-local (cloud metadata 169.254.169.254, fe80::), this-network, multicast, reserved or another cloud's metadata endpoint,
    // with the LAN switch on or off. Fail closed when the list cannot be evaluated.
    if (!class_exists('RivetCore\\Webhooks\\NetworkList')) {
        return 'That address cannot be checked right now.';
    }
    foreach ($target['ips'] as $ip) {
        if ($integration === 'oidc' && rivetOutboundIsLoopback($ip)) {
            return 'That address is not allowed: an identity provider cannot be on this server itself (loopback).';
        }
        if (rivetOutboundIpNeverAllowed($ip)) {
            return 'That address is not allowed (link-local, multicast, reserved and cloud metadata addresses can never be used).';
        }
    }
    return null;
}

/** Round 4: 127.0.0.0/8, ::1 and their IPv4-mapped forms (the OIDC issuer fetch is made by the sign-in page: it must never reach this server's own loopback services, LAN switch or not). */
function rivetOutboundIsLoopback(string $ip): bool
{
    // RT1121-R5: judge every embedded-IPv4 form too (::127.0.0.1, 64:ff9b::7f00:1, 2002:7f00:1::1, ...), not just the literal and ::ffff:a.b.c.d
    foreach (rivetOutboundIpCandidates($ip) as $c) {
        $bin = @inet_pton($c);
        if ($bin === false) {
            continue;
        }
        if ($bin === str_repeat("\0", 15) . "\x01") {
            return true;
        }
        if (strlen($bin) === 4 && $bin[0] === "\x7f") {
            return true;
        }
    }
    return false;
}

/** Round 4: does the URL's host end in a dot ('idp.example.com.')? curl ignores a CURLOPT_RESOLVE pin for such a host (the pin is keyed without the dot), so it is refused. */
function rivetOutboundHostHasTrailingDot(string $url): bool
{
    $h = parse_url(trim($url), PHP_URL_HOST);

    return is_string($h) && str_ends_with(trim($h, '[]'), '.');
}

/**
 * RT1121-R3: the target a fetch-time caller must connect to, or null when it may not be fetched. Re-vets $url (https only) when the request
 * is made, not only when the setting was saved, and returns the vetted address list so the caller can pin it (CURLOPT_RESOLVE). A
 * DNS change after the save-time check (rebinding) is therefore judged again. The never-allowed list applies with the LAN switch on or off.
 *
 * @return array{host:string,port:int,ips:list<string>}|null
 */
function rivetOutboundFetchTarget($db, string $integration, string $url, ?bool $allowPrivate = null): ?array
{
    if (!class_exists('RivetCore\\Webhooks\\UrlPolicy') && function_exists('rivetEnsureAutoload')) {
        rivetEnsureAutoload();
    }
    if (!class_exists('RivetCore\\Webhooks\\UrlPolicy') && is_file(__DIR__ . '/../vendor/autoload.php')) {
        require_once __DIR__ . '/../vendor/autoload.php';
    }
    if (!class_exists('RivetCore\\Webhooks\\UrlPolicy') || !class_exists('RivetCore\\Webhooks\\NetworkList')) {
        return null;
    }
    $allowPrivate = $allowPrivate ?? rivetOutboundAllowPrivate($db, $integration);
    if (rivetOutboundHostHasTrailingDot($url)) {
        return null;   // round 4: UrlPolicy strips the dot, so the CURLOPT_RESOLVE pin ('host:port') is not applied by curl to 'host.' and the name would be resolved unpinned
    }
    $t = (new \RivetCore\Webhooks\UrlPolicy($allowPrivate))->vet(trim($url), false);
    if ($t === null) {
        return null;
    }
    foreach ($t['ips'] as $ip) {
        if (($integration === 'oidc' && rivetOutboundIsLoopback($ip)) || rivetOutboundIpNeverAllowed($ip)) {
            return null;
        }
    }
    return $t;
}

/**
 * Called right before curl_exec by every client whose address an administrator typed in (RMM, UniFi, Comet, AI). The save form judged
 * the address once; DNS may have changed since (rebinding, a taken-over domain). Judge it again, refuse the never-allowed addresses
 * (cloud metadata, link-local, ...) and pin the connection to what was judged. LAN and loopback stay as the save form left them.
 * A refused handle is pointed at a name that cannot resolve, so the caller's own curl error handling reports it.
 */
function rivetGuardOutboundCurl($ch): bool
{
    if (!class_exists('RivetCore\\Webhooks\\UrlPolicy') && is_file(__DIR__ . '/../vendor/autoload.php')) {
        require_once __DIR__ . '/../vendor/autoload.php';
    }
    $url = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $target = rivetOutboundHostHasTrailingDot($url) ? null : (new \RivetCore\Webhooks\UrlPolicy(true))->vet($url);
    foreach ($target['ips'] ?? [] as $ip) {
        if (rivetOutboundIpNeverAllowed($ip)) {
            $target = null;
            break;
        }
    }
    if ($target === null) {
        error_log('outbound request refused: the address is not allowed');
        curl_setopt($ch, CURLOPT_URL, 'http://blocked.invalid/');

        return false;
    }
    $ips = array_map(static fn ($ip) => str_contains($ip, ':') ? '[' . $ip . ']' : $ip, $target['ips']);
    curl_setopt($ch, CURLOPT_RESOLVE, [$target['host'] . ':' . $target['port'] . ':' . implode(',', $ips)]);

    return true;
}

/**
 * The text an integration "test connection" may show an administrator: a fixed sentence per failure class, never the SDK/curl/remote
 * body text (that would let a crafted URL read back what it reached). The real error goes to the server log.
 */
function rivetSafeIntegrationError($e): string
{
    $msg = $e instanceof \Throwable ? $e->getMessage() : (string) $e;
    error_log('integration error: ' . substr($msg, 0, 500));
    if (preg_match('/\b(401|403)\b|unauthori[sz]ed|forbidden|invalid.*(key|token|credential)/i', $msg)) {
        return 'The server refused the credentials. Check the API key or token.';
    }
    if (preg_match('/\bHTTP\s*(\d{3})\b/i', $msg, $m)) {
        return 'The server answered with HTTP ' . $m[1] . '. Check the address and that this is the right service.';
    }
    if (preg_match('/ssl|certificate|tls/i', $msg)) {
        return 'A secure connection could not be established. Check the address and the certificate.';
    }
    return 'Could not connect. Check the address, the port and that the server is reachable from this host.';
}

/** The switch as the admin just posted it (the form sends a hidden marker so an old cached form cannot switch it off), else as stored. */
function rivetOutboundPostedToggle($db, string $integration): bool
{
    return isset($_POST['outbound_allow_private_present']) ? isset($_POST['outbound_allow_private']) : rivetOutboundAllowPrivate($db, $integration);
}

/** Persist the posted switch (call only after the URL has passed). */
function rivetOutboundSavePostedToggle($db, string $integration): void
{
    if (isset($_POST['outbound_allow_private_present'])) {
        rivetSetOutboundAllowPrivate($db, $integration, isset($_POST['outbound_allow_private']));
    }
}
