<?php

declare(strict_types=1);

namespace RivetMSP\Mail;

/**
 * Mail intake settings. Stored in mail_intake_settings (key/value) rather than as `settings` columns, because the
 * settings table is close to MariaDB's row-size limit. Anything not saved falls back to DEFAULTS.
 */
final class MailSettings
{
    public const DEFAULTS = [
        'rate_cap_per_hour'          => '20',    // inbound messages per sender per hour before quarantine
        'poison_max_attempts'        => '3',     // failures before a message is moved to quarantine
        'max_attachment_mb'          => '25',    // per file
        'max_message_attachments_mb' => '50',    // per message
        'inline_cid_max_kb'          => '1024',  // inline images larger than this become attachments
        'clamav_enabled'             => '0',     // scan attachments with clamdscan when installed
        'alert_email'                => '',      // blank: all admin users
        'alert_dedupe_hours'         => '6',
        'mailbox_fail_threshold'     => '3',     // consecutive failed polls before an alert
        'poller_silent_minutes'      => '15',
        'outbound_rate_per_min'      => '120',
        // MSP-DATA-1: what to do with mail whose sender the provider's Authentication-Results header does not vouch for.
        // off = ignore it, warn = file as before but mark/skip watchers on a positive failure, enforce = hold for review.
        // A mailbox can override the mode with sender_auth_mode_mb_<mailbox id> (off|warn|enforce).
        'sender_auth_mode'           => 'warn',
        'sender_auth_authserv_ids'   => '',      // trusted Authentication-Results authserv-ids (blank: the provider default per mailbox type)
    ];

    /** Keys that hold whole numbers, with inclusive bounds, for validation of admin input. */
    public const NUMERIC = [
        'rate_cap_per_hour' => [1, 100000], 'poison_max_attempts' => [1, 50], 'max_attachment_mb' => [1, 1024],
        'max_message_attachments_mb' => [1, 4096], 'inline_cid_max_kb' => [0, 102400], 'clamav_enabled' => [0, 1],
        'alert_dedupe_hours' => [1, 720], 'mailbox_fail_threshold' => [1, 1000], 'poller_silent_minutes' => [5, 10080],
        'outbound_rate_per_min' => [1, 100000],
    ];

    /** @var array<string, string>|null */
    private static ?array $cache = null;
    private static ?\mysqli $cacheFor = null;

    /** @return array<string, string> every key with its effective value */
    public static function all(\mysqli $db): array
    {
        if (self::$cache !== null && self::$cacheFor === $db) {
            return self::$cache;
        }
        $values = self::DEFAULTS;
        try {
            $res = $db->query('SELECT setting_key, setting_value FROM mail_intake_settings');
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    if (array_key_exists($row['setting_key'], self::DEFAULTS) || self::isMailboxModeKey((string) $row['setting_key']) || self::isMailboxAuthservKey((string) $row['setting_key'])) {
                        $values[$row['setting_key']] = (string) $row['setting_value'];
                        if ($row['setting_key'] === 'sender_auth_authserv_ids') {
                            // RT1121-R7: a global list saved before "none" was refused (R6) must neither be trusted as a server name nor block every save of the form
                            $values['sender_auth_authserv_ids'] = implode(',', array_filter(preg_split('/[\s,;]+/', strtolower((string) $row['setting_value'])) ?: [], fn ($i) => $i !== '' && $i !== 'none'));
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // Table missing (update not run yet): defaults.
        }
        self::$cache = $values;
        self::$cacheFor = $db;
        return $values;
    }

    public static function get(\mysqli $db, string $key): string
    {
        return self::all($db)[$key] ?? (self::DEFAULTS[$key] ?? '');
    }

    public static function int(\mysqli $db, string $key): int
    {
        return (int) self::get($db, $key);
    }

    public static function isMailboxModeKey(string $key): bool
    {
        return (bool) preg_match('/^sender_auth_mode_mb_\d{1,10}$/', $key);
    }

    /** RT1121-R4: a mailbox may carry its own trusted authserv-id list (replaces the global list for that mailbox; the provider defaults still apply). */
    public static function isMailboxAuthservKey(string $key): bool
    {
        return (bool) preg_match('/^sender_auth_authserv_ids_mb_\d{1,10}$/', $key);
    }

    /** RT1121-R5: validate-only form of the authserv-id list check (callers validate before they write anything else). @throws \InvalidArgumentException */
    public static function normaliseAuthservIds(string $value, bool $perMailbox = false): string
    {
        $ids = preg_split('/[\s,;]+/', strtolower(trim($value)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // Round 6: "none" is not a server name. As the WHOLE value of one mailbox's list it means "ignore the global list for this mailbox"; anywhere else it would make
        // a forged 'Authentication-Results: none; dmarc=pass ...' header trusted, so it is refused in the global list and when combined with other ids.
        if (in_array('none', $ids, true) && !($perMailbox && count($ids) === 1)) {
            throw new \InvalidArgumentException('"none" is not a server name: it can only be the whole value of one mailbox\'s list (to ignore the global list)');
        }
        foreach ($ids as $id) {
            if (!preg_match('/^(\*\.)?[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $id)) {
                throw new \InvalidArgumentException("Invalid authserv-id: $id");
            }
        }
        return implode(',', $ids);
    }

    /** RT1121-R7: validate and normalise one value without writing anything. @throws \InvalidArgumentException for an unknown key or a bad value */
    public static function validate(string $key, string $value): string
    {
        if (!array_key_exists($key, self::DEFAULTS) && !self::isMailboxModeKey($key) && !self::isMailboxAuthservKey($key)) {
            throw new \InvalidArgumentException("Unknown mail intake setting: $key");
        }
        $value = trim($value);
        if ($key === 'sender_auth_mode' || self::isMailboxModeKey($key)) {
            $value = strtolower($value);
            if (!in_array($value, ['off', 'warn', 'enforce'], true)) {
                throw new \InvalidArgumentException('Sender verification must be off, warn or enforce');
            }
        } elseif ($key === 'sender_auth_authserv_ids' || self::isMailboxAuthservKey($key)) {
            $value = self::normaliseAuthservIds($value, self::isMailboxAuthservKey($key));
        } elseif (isset(self::NUMERIC[$key])) {
            if (!preg_match('/^\d+$/', $value)) {
                throw new \InvalidArgumentException("$key must be a whole number");
            }
            [$lo, $hi] = self::NUMERIC[$key];
            $value = (string) max($lo, min($hi, (int) $value));
        } elseif ($key === 'alert_email' && $value !== '') {
            foreach (preg_split('/[\s,;]+/', $value) ?: [] as $addr) {
                if ($addr !== '' && !filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                    throw new \InvalidArgumentException("Invalid alert email address: $addr");
                }
            }
            $value = implode(',', array_filter(preg_split('/[\s,;]+/', $value) ?: []));
        }
        return $value;
    }

    /** Validate and store; returns the stored value. Throws \InvalidArgumentException for an unknown key or bad number. */
    public static function set(\mysqli $db, string $key, string $value): string
    {
        $value = self::validate($key, $value);
        self::write($db, $key, $value);
        return $value;
    }

    /**
     * RT1121-R7: save several settings all-or-nothing: every value is validated first (nothing is written when one is refused), then all are written in one transaction.
     * @param array<string, string> $posted key => raw value
     * @return array<string, string> key => stored value
     * @throws \InvalidArgumentException
     */
    public static function setMany(\mysqli $db, array $posted): array
    {
        $clean = [];
        foreach ($posted as $k => $v) {
            $clean[(string) $k] = self::validate((string) $k, (string) $v);
        }
        $db->begin_transaction();
        try {
            foreach ($clean as $k => $v) {
                self::write($db, $k, $v);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            self::$cache = null;
            throw $e;
        }
        return $clean;
    }

    private static function write(\mysqli $db, string $key, string $value): void
    {
        $stmt = $db->prepare('INSERT INTO mail_intake_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
        $stmt->close();
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
        self::$cacheFor = null;
    }
}
