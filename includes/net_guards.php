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
    $target = (new \RivetCore\Webhooks\UrlPolicy($allowPrivate))->vet($url, !$httpsOnly);
    if ($target === null) {
        return $allowPrivate
            ? 'That address is not allowed (it must be a valid http(s) address that resolves).'
            : 'That address is not allowed: it must be a public host. For a server on your own network, turn on "Allow a private (LAN) address" for this integration first.';
    }
    if ($allowPrivate && class_exists('RivetCore\\Webhooks\\NetworkList')) {
        // never link-local (cloud metadata 169.254.169.254, fe80::), this-network, multicast or reserved, even with the switch on
        $never = ['0.0.0.0/8', '169.254.0.0/16', '224.0.0.0/4', '240.0.0.0/4', '::/128', 'fe80::/10', 'ff00::/8'];
        foreach ($target['ips'] as $ip) {
            $bin = @inet_pton($ip);
            if ($bin !== false && strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
                $ip = (string) inet_ntop(substr($bin, 12));   // ::ffff:a.b.c.d is judged as the IPv4 it carries
            }
            if (\RivetCore\Webhooks\NetworkList::contains($never, $ip)) {
                return 'That address is not allowed (link-local, multicast and reserved addresses can never be used).';
            }
        }
    }
    return null;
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
