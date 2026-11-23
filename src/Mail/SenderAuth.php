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
        $ids = (string) (MailSettings::all($db)['sender_auth_authserv_ids'] ?? '');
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
        $fromDomain = $at === false ? '' : self::domain(substr($fromEmail, $at + 1));
        if ($fromDomain === '') {
            return ['status' => 'unknown', 'detail' => 'no sender domain'];
        }

        $list = $headers['authentication-results'] ?? [];
        if (!$list) {
            return ['status' => 'unknown', 'detail' => 'no Authentication-Results header'];
        }

        $trusted = [];
        foreach (preg_split('/[\s,;]+/', strtolower($trustedIds), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $id) {
            $trusted[] = $id;
        }
        if (!$trusted) {
            $trusted = self::DEFAULT_IDS[$mailboxType] ?? [];
        }
        if (!$trusted) {
            return ['status' => 'unknown', 'detail' => 'no trusted authserv-id configured for this mailbox'];
        }

        // Only the topmost header: it is the one the receiving provider added last. Anything below it was written upstream.
        $parsed = self::parse((string) $list[0]);
        if ($parsed === null) {
            return ['status' => 'unknown', 'detail' => 'Authentication-Results header could not be parsed'];
        }
        if (!self::idTrusted($parsed['id'], $trusted)) {
            return ['status' => 'unknown', 'detail' => 'topmost Authentication-Results is not from a trusted server'];
        }

        $m = $parsed['methods'];
        $dmarc = $m['dmarc'] ?? [];
        if ($dmarc) {
            $allPass = true;
            foreach ($dmarc as $seg) {
                $allPass = $allPass && $seg['result'] === 'pass';
            }
            if ($allPass) {
                $hf = '';
                foreach ($dmarc as $seg) {
                    $hf = $seg['props']['header.from'] ?? $hf;
                }
                if ($hf === '' || self::aligned(self::domain($hf), $fromDomain)) {
                    return ['status' => 'verified', 'detail' => 'dmarc=pass'];
                }
            } else {
                return ['status' => 'unverified', 'detail' => 'dmarc=' . $dmarc[0]['result']];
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
            if ($seg === '' || !preg_match('/^([a-z][a-z0-9-]*)(?:\/\d+)?\s*=\s*([a-z]+)\b(.*)$/is', $seg, $mm)) {
                continue;
            }
            $props = [];
            if (preg_match_all('/\b([a-z][a-z0-9-]*\.[a-z][a-z0-9_-]*)\s*=\s*([^\s;]+)/i', $mm[3], $pm, PREG_SET_ORDER)) {
                foreach ($pm as $p) {
                    $props[strtolower($p[1])] = $p[2];
                }
            }
            $methods[strtolower($mm[1])][] = ['result' => strtolower($mm[2]), 'props' => $props];
        }
        return ['id' => $id, 'methods' => $methods];
    }

    /** Removes RFC 5322 comments (nested) and quoted strings; null when they do not balance (a malformed or hostile header). */
    private static function stripCommentsAndQuotes(string $s): ?string
    {
        $out = '';
        $depth = 0;
        $inQuote = false;
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            $c = $s[$i];
            if ($c === '\\' && ($depth > 0 || $inQuote)) {
                $i++;
                continue;
            }
            if ($inQuote) {
                if ($c === '"') {
                    $inQuote = false;
                }
                continue;
            }
            if ($c === '"' && $depth === 0) {
                $inQuote = true;
                $out .= ' ';
                continue;
            }
            if ($c === '(') {
                $depth++;
                $out .= $depth === 1 ? ' ' : '';
                continue;
            }
            if ($c === ')') {
                if ($depth === 0) {
                    return null;
                }
                $depth--;
                continue;
            }
            if ($depth === 0) {
                $out .= $c;
            }
        }
        return ($depth !== 0 || $inQuote) ? null : $out;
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
        return $a === $b || str_ends_with($a, '.' . $b) || str_ends_with($b, '.' . $a);
    }
}
