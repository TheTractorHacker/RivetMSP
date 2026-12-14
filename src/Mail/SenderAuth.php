<?php

declare(strict_types=1);

namespace RivetMSP\Mail;

/**
 * MSP-DATA-1: who is this message really from?
 *
 * The From header is written by the sender. The only trustworthy evidence is the verdict the RECEIVING provider stamped in an
 * Authentication-Results header (RFC 8601). A sender can write such a header too, so only the TOPMOST one is read (the one the last
 * hop, i.e. our provider, prepended), and only when its authserv-id is one we trust. Everything is parsed defensively: quoted strings
 * and comments are stripped before the header is split (a value the sender controls, such as smtp.mailfrom, cannot smuggle in a
 * "; dmarc=pass"), every segment of a method must agree, and spf/dkim only count when their domain aligns with the From domain.
 *
 * Status: 'verified'   provider says dmarc=pass, or an aligned spf/dkim pass
 *         'unverified' provider header present and trusted, but no aligned pass (spoofed / unaligned / forwarded)
 *         'unknown'    no usable provider header (IMAP behind a forwarder, id not trusted, header missing)
 */
final class SenderAuth
{
    public const MODES = ['off', 'warn', 'enforce'];

    /** authserv-ids trusted per mailbox type when the admin has not listed any ('' = the id-less header Exchange Online writes). */
    private const DEFAULT_IDS = [
        'google_oauth'    => ['mx.google.com'],
        'microsoft_oauth' => ['', '*.protection.outlook.com', '*.outlook.com', 'mx.microsoft.com'],
    ];

    /** Effective mode for one mailbox: its own override, else the global default, else 'warn'. */
    public static function modeFor(\mysqli $db, int $mailboxId): string
    {
        $all = MailSettings::all($db);
        $own = strtolower((string) ($all['sender_auth_mode_mb_' . $mailboxId] ?? ''));
        if (in_array($own, self::MODES, true)) {
            return $own;
        }
        $global = strtolower((string) ($all['sender_auth_mode'] ?? 'warn'));
        return in_array($global, self::MODES, true) ? $global : 'warn';
    }

    /** Assess one normalised message (MessageNormalizer shape) for the mailbox it arrived in. */
    public static function assessForMailbox(\mysqli $db, int $mailboxId, array $norm, string $fromEmail): array
    {
        $mode = self::modeFor($db, $mailboxId);
        if ($mode === 'off') {
            return ['mode' => 'off', 'status' => 'unknown', 'detail' => 'verification off'];
        }
        $type = 'standard_imap';
        if ($mailboxId > 0) {
            $stmt = $db->prepare('SELECT mailbox_type FROM mailboxes WHERE mailbox_id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $mailboxId);
                $stmt->execute();
                $stmt->bind_result($t);
                if ($stmt->fetch() && $t) {
                    $type = (string) $t;
                }
                $stmt->close();
            }
        }
        // RT1121-R4: a mailbox's own list (sender_auth_authserv_ids_mb_<id>) replaces the global list for that mailbox, so ids trusted for one mailbox
        // are not trusted on all of them. A mailbox without its own list uses the global one, as before.
        $all = MailSettings::all($db);
        $ids = (string) ($all['sender_auth_authserv_ids_mb_' . $mailboxId] ?? '');
        if (strtolower(trim($ids)) === 'none') {
            $ids = '';   // round 5: the word "none" opts this mailbox OUT of the global list (only the built-in provider ids apply)
        } elseif (trim($ids) === '') {
            $ids = (string) ($all['sender_auth_authserv_ids'] ?? '');
        }
        $r = self::assess((array) ($norm['headers'] ?? []), $type, $ids, $fromEmail);
        $r['mode'] = $mode;
        return $r;
    }

    /**
     * @param array<string, string[]> $headers RawHeaders::parse() output (lower-case names, values in message order, topmost first)
     * @param string $trustedIds comma/space separated authserv-ids the admin trusts; '' = the provider default for the mailbox type
     * @return array{status:string, detail:string}
     */
    public static function assess(array $headers, string $mailboxType, string $trustedIds, string $fromEmail): array
    {
        $at = strrpos($fromEmail, '@');
        $rawDomain = $at === false ? '' : substr($fromEmail, $at + 1);
        // RT1121-R2: an internationalised sender domain (non-ASCII, or an xn-- A-label) is where look-alike domains live (victím.example). It
        // cannot be proven to be the contact's domain from a header the provider checked for ITS OWN domain, so it is never 'verified',
        // whatever the provider says (the attacker's look-alike domain passes its own SPF/DKIM/DMARC).
        if ($rawDomain !== '' && (preg_match('/[^\x00-\x7f]/', $rawDomain) || preg_match('/(^|\.)xn--/i', $rawDomain))) {
            return ['status' => 'unverified', 'detail' => 'internationalised (look-alike capable) sender domain'];
        }
        $fromDomain = self::domain($rawDomain);
        if ($fromDomain === '') {
            return ['status' => 'unknown', 'detail' => 'no sender domain'];
        }

        $list = $headers['authentication-results'] ?? [];
        if (!$list) {
            return ['status' => 'unknown', 'detail' => 'no Authentication-Results header'];
        }

        $trusted = [];
        foreach (preg_split('/[\s,;]+/', strtolower($trustedIds), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $id) {
            if ($id === 'none') {
                continue;   // round 6: "none" is the opt-out word, never a server name (an older stored list may still contain it; a forged 'Authentication-Results: none; ...' must not be trusted)
            }
            $trusted[] = $id;
        }
        // RT1121-R2: the admin list ADDS to the provider defaults of this mailbox type (it never replaces them), so entering an IMAP
        // server's id cannot make Google/Microsoft mailboxes lose their verdicts.
        $trusted = array_values(array_unique(array_merge(self::DEFAULT_IDS[$mailboxType] ?? [], $trusted)));
        if (!$trusted) {
            return ['status' => 'unknown', 'detail' => 'no trusted authserv-id configured for this mailbox'];
        }

        // Only the topmost header: it is the one the receiving provider added last. Anything below it was written upstream.
        $parsed = self::parse((string) $list[0]);
        if ($parsed === null) {
            // RT1121-R2: fail closed once the header is known to come from our provider. The authserv-id is the first token before the first
            // ';' and is never inside a comment, so it is read without the comment parser (which a hostile quoted value can defeat).
            // Round 4: the id is the first token, read with one anchored pattern, so a comment right after it ("mx.google.com (trusted)") no longer makes the
            // fallback give up; a first token that is a property ("a=b"), quoted or empty yields no id.
            $rawId = preg_match('/^\s*([^\s;(="]+)(?=[\s(;]|$)/', (string) $list[0], $idm) === 1 ? strtolower($idm[1]) : '';
            if (self::idTrusted($rawId, $trusted)) {
                return ['status' => 'unverified', 'detail' => 'unparseable Authentication-Results from a trusted server'];
            }
            return ['status' => 'unknown', 'detail' => 'Authentication-Results header could not be parsed'];
        }
        if (!self::idTrusted($parsed['id'], $trusted)) {
            return ['status' => 'unknown', 'detail' => 'topmost Authentication-Results is not from a trusted server'];
        }

        $m = $parsed['methods'];
        $dmarc = $m['dmarc'] ?? [];
        if ($dmarc) {
            // RT1121-R2: only an explicit 'fail' ends the assessment. none / bestguesspass / temperror / permerror (a domain without a DMARC
            // record, a DNS hiccup) say nothing about alignment, so the aligned SPF/DKIM evidence below decides; an unaligned dmarc=pass
            // (header.from of another domain) falls through the same way.
            $allPass = true;
            foreach ($dmarc as $seg) {
                if ($seg['result'] === 'fail') {
                    return ['status' => 'unverified', 'detail' => 'dmarc=fail'];
                }
                $allPass = $allPass && $seg['result'] === 'pass';
            }
            if ($allPass) {
                $hf = '';
                foreach ($dmarc as $seg) {
                    $hf = $seg['props']['header.from'] ?? $hf;
                }
                // header.from is required: a dmarc=pass that does not say which domain it is about proves nothing about this From
                if ($hf !== '' && self::aligned(self::domain($hf), $fromDomain)) {
                    return ['status' => 'verified', 'detail' => 'dmarc=pass'];
                }
            }
        }

        $spf = $m['spf'] ?? [];
        if ($spf) {
            $allPass = true;
            $okAligned = false;
            foreach ($spf as $seg) {
                $allPass = $allPass && $seg['result'] === 'pass';
                $mf = (string) ($seg['props']['smtp.mailfrom'] ?? '');
                $mfDomain = self::domain(($p = strrpos($mf, '@')) === false ? $mf : substr($mf, $p + 1));
                $okAligned = $okAligned || ($seg['result'] === 'pass' && $mfDomain !== '' && self::aligned($mfDomain, $fromDomain));
            }
            if ($allPass && $okAligned) {
                return ['status' => 'verified', 'detail' => 'spf=pass (aligned)'];
            }
        }

        foreach ($m['dkim'] ?? [] as $seg) {
            if ($seg['result'] !== 'pass') {
                continue;
            }
            $d = self::domain((string) ($seg['props']['header.d'] ?? ''));
            if ($d === '') {
                $i = (string) ($seg['props']['header.i'] ?? '');
                $d = self::domain(($p = strrpos($i, '@')) === false ? $i : substr($i, $p + 1));
            }
            if ($d !== '' && self::aligned($d, $fromDomain)) {
                return ['status' => 'verified', 'detail' => 'dkim=pass (aligned)'];
            }
        }

        $bits = [];
        foreach (['dmarc', 'spf', 'dkim'] as $meth) {
            if (!empty($m[$meth])) {
                $bits[] = $meth . '=' . $m[$meth][0]['result'];
            }
        }
        return ['status' => 'unverified', 'detail' => $bits ? implode(' ', $bits) : 'no spf/dkim/dmarc result'];
    }

    /** @return array{id:string, methods:array<string, array<int, array{result:string, props:array<string,string>}>>}|null */
    public static function parse(string $value): ?array
    {
        $clean = self::stripCommentsAndQuotes($value);
        if ($clean === null || preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $clean)) {
            return null;
        }
        $segments = explode(';', $clean);
        $first = trim((string) array_shift($segments));
        $id = '';
        if ($first !== '' && strpos($first, '=') === false) {
            $id = strtolower((string) (preg_split('/\s+/', $first)[0] ?? ''));   // "mx.google.com 1": the id is the first token
        } elseif ($first !== '') {
            array_unshift($segments, $first);   // Exchange Online omits the authserv-id and starts with the first result
        }
        $methods = [];
        foreach ($segments as $seg) {
            $seg = trim($seg);
            if ($seg === '') {
                continue;
            }
            if (!preg_match('/^([a-z][a-z0-9-]*)(?:\/\d+)?\s*=\s*([a-z]+)\b(.*)$/is', $seg, $mm)) {
                if (strpos($seg, '=') !== false) {
                    return null;   // round 7: a result segment that does not start with method=result but carries properties (an orphaned smtp.mailfrom= left by an early ')') is a smuggling shape, not noise
                }
                continue;
            }
            $props = [];
            if (preg_match_all('/\b([a-z][a-z0-9-]*\.[a-z][a-z0-9_-]*)\s*=\s*([^\s;]+)/i', $mm[3], $pm, PREG_SET_ORDER)) {
                foreach ($pm as $p) {
                    $k = strtolower($p[1]);
                    if (isset($props[$k])) {
                        return null;   // RT1121-R2: one smtp.mailfrom / header.from / header.d per result; two is a smuggling attempt
                    }
                    $props[$k] = $p[2];
                }
            }
            $methods[strtolower($mm[1])][] = ['result' => strtolower($mm[2]), 'props' => $props];
        }
        return ['id' => $id, 'methods' => $methods];
    }

    /**
     * Removes RFC 5322 comments (nested) and quoted strings; null when they do not balance (a malformed or hostile header).
     * Round 7: a quoted string INSIDE a comment (a provider echoing the envelope sender, google.com: "domain of "a b"@x designates ...") is judged PER COMMENT and by SHAPE
     * instead of counting runs per header: at most one run per comment, and its closing quote must be followed by '@<host>' and whitespace or ')' (the echoed local-part)
     * or the run must be the whole comment (rspamd-style (key "k1")-less form: ("text")). Every injection through a provider that un-escapes the quoted-pair needs a
     * quote that closes early, and an early close is followed by text of the attacker's choosing, not '@host'. A backslash inside a comment, and ANY quoted string at depth
     * 0 once a comment has carried a quoted run (the depth-0 "absorb the provider's closing quote" variant), are refused. Everything refused here reads as 'unverified'.
     */
    private static function stripCommentsAndQuotes(string $s): ?string
    {
        $out = '';
        $depth = 0;
        $inQuote = false;
        $cQuote = false;
        $commentRuns = 0;       // quoted runs seen inside comments, whole header
        $echoRuns = 0;          // runs of the '"local"@host' echo shape: ONE per header (a second needs an early close plus a new comment, the injection)
        $runsInComment = 0;     // ... in the comment (depth 1) that is open now
        $onlyQuote = true;      // the open depth-1 comment holds nothing but whitespace before its first run
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            $c = $s[$i];
            if ($c === '\\' && $depth > 0) {
                return null;
            }
            if ($c === '\\' && $inQuote) {
                $i++;
                continue;
            }
            if ($c === '"' && $depth > 0) {
                if (!$cQuote) {
                    if (++$runsInComment > 1) {
                        return null;
                    }
                    $cQuote = true;
                    continue;
                }
                // closing quote of a run inside a comment: judge what follows
                $cQuote = false;
                $commentRuns++;
                $rest = substr($s, $i + 1, 300);
                $isEcho = preg_match('/^@[A-Za-z0-9][A-Za-z0-9.-]*[A-Za-z0-9](?:[\s)]|$)/', $rest) === 1;
                $isWhole = $onlyQuote && preg_match('/^\s*\)/', $rest) === 1;
                if ((!$isEcho && !$isWhole) || ($isEcho && ++$echoRuns > 1)) {
                    return null;
                }
                continue;
            }
            if ($cQuote && $depth > 0) {
                if (preg_match('/[\x00-\x1f\x7f]/', $c)) {
                    return null;
                }
                continue;
            }
            if ($inQuote) {
                if ($c === '"') {
                    $inQuote = false;
                }
                continue;
            }
            if ($c === '"' && $depth === 0) {
                if ($commentRuns > 0) {
                    // a quoted local-part in a property value (smtp.mailfrom="a b"@x.com) is the one genuine shape: it follows '=' and is followed by '@host' and then the end,
                    // a ';' or the next property. Anything else (text such as "designates ...") is the absorbed-closing-quote variant of the comment injection.
                    $close = strpos($s, '"', $i + 1);
                    $tail = $close === false ? '' : substr($s, $close + 1, 300);
                    if ($i === 0 || $s[$i - 1] !== '=' || $close === false || strpos(substr($s, $i + 1, $close - $i - 1), '\\') !== false
                        || preg_match('/^@[A-Za-z0-9][A-Za-z0-9.-]*[A-Za-z0-9](?:\s*$|;|\s+[a-z][a-z0-9-]*\.[a-z][a-z0-9_-]*\s*=|\s*\()/i', $tail) !== 1) {
                        return null;
                    }
                }
                $inQuote = true;
                $out .= ' ';
                continue;
            }
            if ($c === '(') {
                $depth++;
                if ($depth === 1) {
                    $runsInComment = 0;
                    $onlyQuote = true;
                    $out .= ' ';
                } else {
                    $onlyQuote = false;
                }
                continue;
            }
            if ($c === ')') {
                if ($depth === 0) {
                    return null;
                }
                $depth--;
                continue;
            }
            if ($depth > 0 && !ctype_space($c)) {
                $onlyQuote = false;   // text in the comment before (or after) its run
            }
            if ($depth === 0) {
                $out .= $c;
            }
        }
        return ($depth !== 0 || $inQuote || $cQuote) ? null : $out;
    }

    /** Round 4: common two-label public suffixes (a built-in subset; the full list is not shipped). */
    private const PUBLIC_SUFFIXES = [
        'co.uk' => 1, 'org.uk' => 1, 'me.uk' => 1, 'ltd.uk' => 1, 'plc.uk' => 1, 'ac.uk' => 1, 'gov.uk' => 1, 'net.uk' => 1, 'sch.uk' => 1,
        'com.au' => 1, 'net.au' => 1, 'org.au' => 1, 'edu.au' => 1, 'gov.au' => 1, 'co.nz' => 1, 'net.nz' => 1, 'org.nz' => 1,
        'co.jp' => 1, 'ne.jp' => 1, 'or.jp' => 1, 'co.in' => 1, 'net.in' => 1, 'org.in' => 1, 'co.za' => 1, 'org.za' => 1,
        'com.br' => 1, 'net.br' => 1, 'org.br' => 1, 'com.mx' => 1, 'com.ar' => 1, 'com.cn' => 1, 'net.cn' => 1, 'org.cn' => 1,
        'com.tr' => 1, 'com.sg' => 1, 'com.hk' => 1, 'co.kr' => 1, 'or.kr' => 1, 'co.il' => 1, 'com.pl' => 1, 'co.id' => 1,
        'github.io' => 1, 'herokuapp.com' => 1, 'appspot.com' => 1, 'blogspot.com' => 1, 'azurewebsites.net' => 1,
        'pages.dev' => 1, 'workers.dev' => 1, 'onmicrosoft.com' => 1, 'vercel.app' => 1, 'netlify.app' => 1, 'web.app' => 1, 'firebaseapp.com' => 1,
        'cloudfront.net' => 1, 'amazonaws.com' => 1, 'azureedge.net' => 1, 'cloudapp.net' => 1, 'trafficmanager.net' => 1, 'sharepoint.com' => 1,
        'azurestaticapps.net' => 1, 'myshopify.com' => 1, 'r2.dev' => 1, 'duckdns.org' => 1, 'co.com' => 1, 'k12.ca.us' => 1, 'k12.ny.us' => 1, 'k12.tx.us' => 1, 'k12.fl.us' => 1, 'us.com' => 1, 'eu.org' => 1, 'ngrok.io' => 1, 'ngrok-free.app' => 1, 'cloudflare.net' => 1, 'wixsite.com' => 1, 'webflow.io' => 1, 'bubbleapps.io' => 1, 'pythonanywhere.com' => 1, 'selfhost.eu' => 1, 'dyndns.org' => 1, 'no-ip.org' => 1, 'ddns.net' => 1, 'hopto.org' => 1, 'zapto.org' => 1, 'cloudapp.azure.com' => 1, 'blob.core.windows.net' => 1, 's3.amazonaws.com' => 1, 'run.app' => 1, 'cloudfunctions.net' => 1, 'googleusercontent.com' => 1, 'gitlab.io' => 1, 'fly.dev' => 1, 'onrender.com' => 1, 'repl.co' => 1, 'glitch.me' => 1, 'surge.sh' => 1,
    ];

    /** Round 6: organisational domains that look like a second-level registry to the pattern in isPublicSuffix() but are not public suffixes. */
    private const REGISTRABLE_EXCEPTIONS = ['go.to' => 1, 'net.hr' => 1, 'or.to' => 1, 'ne.to' => 1];

    /**
     * Round 5: is $d a public suffix (never an organisational domain)? The built-in list plus a pattern for the generic second-level registries of country
     * domains (co.xx, com.xx, ac.xx, gov.xx ... under any two-letter ccTLD, e.g. ac.jp, co.ke, gov.pl) and for shared-hosting / tenant domains an attacker can
     * register a name under (pages.dev, onmicrosoft.com ...). The full public suffix list is not shipped; a suffix this misses only widens alignment between
     * two domains that already share an authenticated parent.
     */
    private static function isPublicSuffix(string $d): bool
    {
        if (isset(self::PUBLIC_SUFFIXES[$d])) {
            return true;
        }
        // Round 6: real, registrable names the pattern below would swallow (go.to, net.hr): mail from them was shown 'unverified' for no reason
        if (isset(self::REGISTRABLE_EXCEPTIONS[$d])) {
            return false;
        }

        return preg_match('/^(com?|org?|net|gov|gob|gouv|edu|ac|ne|or|go|mil|sch|ltd|plc|nom)\.[a-z]{2}$/', $d) === 1;
    }

    private static function idTrusted(string $id, array $trusted): bool
    {
        foreach ($trusted as $t) {
            if ($t === $id) {
                return true;
            }
            if (strncmp($t, '*.', 2) === 0 && $id !== '' && str_ends_with($id, substr($t, 1))) {
                return true;
            }
        }
        return false;
    }

    private static function domain(string $d): string
    {
        $d = strtolower(trim($d, " \t\r\n.<>"));
        return preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $d) && strpos($d, '.') !== false ? $d : '';
    }

    /** Relaxed DMARC alignment: the same domain, or one is a subdomain of the other. */
    private static function aligned(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        // Round 4: a parent that is a PUBLIC SUFFIX (co.uk, com.au ...) is not an organisational domain: "co.uk" is not aligned with "victim.co.uk".
        if (self::isPublicSuffix($a) || self::isPublicSuffix($b)) {
            return false;
        }
        return str_ends_with($a, '.' . $b) || str_ends_with($b, '.' . $a);
    }
}
