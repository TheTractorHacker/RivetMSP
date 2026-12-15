# Key rotation and escrow

## What this is for

This page is for the person who runs the server. It covers where the encryption key file lives, how to create it, how to rotate keys, how to move the credential vault to the v3 format, what to keep in escrow, and what is lost if a key is lost. The background is in [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md).

## Before you start

- A shell on the RivetMSP server with `sudo` (root), and the application folder path. The examples write it as `<app-dir>`.
- A fresh database dump. Rewrap changes stored values.
- A place to keep an offline copy of the key file that is not the server, not the database dump and not the backup passphrase.
- Cron running, and the database update applied (`php scripts/update_cli.php --update_db`).
- Docker: keep `/etc/rivetmsp` on a volume before you create a key file. A key file that disappears with the container makes every `v3:` secret unreadable. Without a key file a container keeps working on the `config.php` key. The shipped `docker-compose.yml` and `docker/` files do not mount `/etc/rivetmsp` or set `RIVETMSP_KEYFILE`, so with the default setup a key file created inside the container is lost with it. Add the volume yourself.

## Where the key file lives and who may read it

| Item | Standard |
|---|---|
| Key file | `/etc/rivetmsp/keys.json`. Changed by `$config_keyfile` in `config.php` (an empty string switches the file lookup off), or by the `RIVETMSP_KEYFILE` constant or environment variable |
| Directory | `/etc/rivetmsp`, mode 0755 (or `root:www-data` 0750). A `root:root` 0750 directory hides the file from the web server |
| File | owner `root`, group `www-data`, mode 0640 |
| Other files there | `redis.env` may live in the same directory with the same rule |
| Format | JSON with a `keys` object by key id and an `active` id. Each key is 64 hex characters or `base64:` plus 32 bytes |

The web server user must be able to enter the directory and read the file. Two cases differ:

- If it cannot traverse the directory, RivetMSP behaves as if there were no key file: it falls back to the `config.php` key, writes `ENC2:` values, and reads `v3:` values as empty.
- If it can enter the directory but cannot read or parse the file, the key state is an error (`file-error`). The v3 stage stays on, saving any secret is refused ("Refusing to store a secret: The key file ... cannot be used"), `v3:` values read as empty, and `ENC2:` values still open with the `config.php` key. Nothing is written as `ENC2:`.

`keys_cli.php status` prints **KEY FILE NOT REACHABLE** and the fix. The **Encryption keys** card shows a red "key file not reachable" badge and the same fix text.

A key file that anyone can write to is refused as unusable. A world-readable one or one inside the web folder gives a warning. The web group is found from `www-data`, `apache`, `nginx` or `http`; `$config_web_group` in `config.php` overrides it.

## Check where you are

1. Run:
   ```
   sudo php <app-dir>/scripts/keys_cli.php status --inventory
   ```
2. Read the first lines. **Key source** is `file`, `legacy` (config.php key only), `file-error` or `none`. Then see the key ids, fingerprints, ages and, with `--inventory`, how many stored values use each key.

Nothing prints key material. `--json` gives the same as JSON.

## Create the key file (an existing install)

1. Dump the database.
2. Create the file as root:
   ```
   sudo php <app-dir>/scripts/keys_cli.php generate
   ```
   It creates the directory (0755) if missing and the file as `root:www-data` 0640, and prints a warning for anything the web group still cannot reach. Your existing `config.php` key becomes key `k1`, so nothing stored is lost and the backup fingerprint is unchanged. `--fresh` starts from a new random key instead (see what can go wrong); `--path=` chooses another path. It refuses to overwrite an existing file.
3. Copy the file offline now.
4. Move stored values to v3 (optional; it also happens as values are read):
   ```
   sudo -u www-data php <app-dir>/scripts/rewrap_cli.php --dry-run
   sudo -u www-data php <app-dir>/scripts/rewrap_cli.php
   ```
   Which user to run rewrap as is not stated in the code. The examples use the web server user because the **Encryption keys** card runs the rewrap as that user and uses the same state folder (`backups/crypto-state` in the application folder, or `$config_crypto_state_dir`).

A new install made by the installer or setup script tries to do step 2 itself. It usually cannot create a folder under `/etc` and prints the command to run.

**Check it worked.** `keys_cli.php status` shows `Key source: file` with the path and mode, and `status --inventory` shows `v3:k1` counts rising and `legacy:` counts falling.

**Undo.** Set `$config_crypto_v3_settings = false;` in `config.php`: new writes are `ENC2:` again and v3 values stay readable. Code older than this release cannot read v3 values, so before a downgrade move them back or restore the pre-change dump.

## Rotate the key

Rotate when the panel warns that the active key is 12 months old, or after a suspected leak of the key file.

![A flow chart of rotation: add a key, rewrap until nothing is left on the old key, keep the old key for one backup cycle, then retire it only when no value uses it](../concepts/diagrams/d04b-key-rotation.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2, 3 | scripts/keys_cli.php (add-key); src/Crypto/KeyAdmin.php, function addKey |
| 4, 5 | scripts/rewrap_cli.php; src/Crypto/RewrapService.php, function run |
| 6 | scripts/rewrap_cli.php (exit status, status output); scripts/keys_cli.php (status --inventory) |
| 8, 9, 10 | scripts/keys_cli.php (retire); src/Crypto/KeyAdmin.php, function retire |
| 11 | src/Crypto/KeyAdmin.php, function replace (numbered .bak copies) |

</details>

### The same flow as text

1. **You:** Dump the database and take an offline copy of the key file → go to step 2.
2. **You:** keys_cli add-key: a new key is added and made active → go to step 3.
3. **RivetMSP:** New values are sealed with the new key; old values still open → go to step 4.
4. **You:** rewrap_cli --dry-run: see what would move → go to step 5.
5. **RivetMSP:** rewrap_cli moves values to the new key in batches, with one audit entry per column → go to step 6.
6. **You:** Did it finish clean and does status --inventory show every value on the new key? → no: run again: go to step 5; yes: go to step 7.
7. **You:** Take a fresh offline copy; keep the old key for one backup cycle → go to step 8.
8. **RivetMSP:** retire: does any stored value still use this key? (security check) → yes: go to step 9; no: go to step 10.
9. **RivetMSP:** Refused. With --force those values become unreadable
10. **RivetMSP:** The old key is removed from the key file → go to step 11.
11. **You:** Take another offline copy; delete the keys.json.bak files

1. Dump the database and copy the key file offline.
2. Add the key. It becomes active at once; `--no-activate` adds it without activating:
   ```
   sudo php <app-dir>/scripts/keys_cli.php add-key
   ```
   Each change keeps the previous file as `keys.json.bak-1`, `-2` and so on, with the same owner and mode.
3. See what would move, then move it. The run repeats up to 5 passes (`--passes`, at most 20) until a pass changes nothing; it is safe to stop and rerun, and a row edited meanwhile is left for the next pass:
   ```
   sudo -u www-data php <app-dir>/scripts/rewrap_cli.php --dry-run
   sudo -u www-data php <app-dir>/scripts/rewrap_cli.php
   ```
   Exit status 0 is clean, 1 means failures or conflicts remain (run it again), 2 is a refusal. Other options: `--only=settings.config_smtp_password` (one column or table), `--status`, `--batch=`, `--max-batches=`, `--actor=`, `--json`.
4. Confirm every value is on the new key:
   ```
   sudo php <app-dir>/scripts/keys_cli.php status --inventory
   ```
5. Take a fresh offline copy. Keep the old key for one backup cycle, so a restored older backup still opens.
6. Retire the old key (the id comes from `status`):
   ```
   sudo php <app-dir>/scripts/keys_cli.php retire <kid>
   ```
   It is refused while any stored value still uses that key, and the active key cannot be retired.
7. Take another offline copy. Delete the `keys.json.bak-N` copies once you have confirmed everything works; they hold key material, including retired keys.

`set-active <kid>` chooses which key seals new values. `fingerprint [<kid>]` prints the public fingerprint of a key, the value a backup records.

The **Encryption keys** card (Administration, Settings, Security) shows the same list and can run **Rewrap: dry run** and **Rewrap to the active key**. It can add, activate and retire keys only if the web server may write the key file's directory, which it normally should not.

**Undo.** `set-active <old kid>` makes the old key active again. A wrongly retired key comes back by restoring the offline copy or the `keys.json.bak-N` file. `retire --force` removes a key that values still use; those values become unreadable until the key is restored.

## Convert the vault to v3 (optional)

The credential vault keeps its older format until you switch it. The flag **config_vault_v3_enabled** is off by default and an update never changes it. Do this in a maintenance window, after a dump.

1. Create the key file and finish the rewrap above.
2. Make sure the canonical vault key exists: Administration, Settings, Security, **Vault Encryption**, **Establish from my session**. Prepare refuses without it.
3. Create the vault data key, wrapped by the key file:
   ```
   sudo -u www-data php <app-dir>/scripts/vault_v3_cli.php prepare
   ```
4. Move the credentials:
   ```
   sudo -u www-data php <app-dir>/scripts/rewrap_cli.php --vault --dry-run
   sudo -u www-data php <app-dir>/scripts/rewrap_cli.php --vault
   ```
   Without step 3 the script stops with an uncaught error that names the prepare command (the exit status is not 0, 1 or 2, unlike the `Refused:` messages).
5. Switch it on:
   ```
   sudo -u www-data php <app-dir>/scripts/vault_v3_cli.php enable
   ```
   `enable` is refused until step 3 is done; it does not check that step 4 finished, so check `status` first.

**Check it worked.** `vault_v3_cli.php status` shows the flag, whether the data key is prepared, whether the canonical key is present, and counts of v3 and legacy credential passwords and user wraps. User wraps move to the new format at each person's next password sign-in, so legacy counts fall over time.

**Undo.** `vault_v3_cli.php disable` turns it off. Fields already written as v3 stay readable for sessions that hold the data key.

**What changes for people.** Mobile app tokens issued before the switch must sign in again to read v3 fields. Share links keep their own key. The Outlook calendar tokens and UniFi sync still use the older key. Retiring the legacy vault key is a later step that this guide does not cover.

## Escrow: what to keep and where

Backups are only as recoverable as the keys that open them. Keep these apart from the backups and from each other:

| Item | Why | In the backup archive? |
|---|---|---|
| The key file `keys.json`, copied offline | Opens every `v3:` secret | Never. The backup manifest lists key ids and fingerprints only |
| `config.php`, or at least `$config_settings_enc_key` and `$installation_id` | Opens `ENC2:` values, and the audit chain key is derived from it | Not in older zips; see [System settings and maintenance](../36-system-settings-maintenance.md) |
| Backup encryption passphrase | Opens the backup | No |
| Vault master key (Administration, Maintenance, Backup, **Encryption Key Backup**, **Reveal**) | Opens credentials restored from a backup | Reveal asks for your account password (5 tries per 5 minutes) and is logged. A successful reveal sends an in-app notification to all active agent users; failed attempts are logged without a notification |
| `config/audit_chain_head.json` and its companion `config/audit_chain_head.json.era` | Avoids a Re-anchor after a restore. Without the `.era` file a recovery alert is raised and the dates of all rows are checked | Not stated in code; keep both with `config.php` |
| `<archive>.settings-key` (written by `deploy/backup.sh` next to each encrypted archive; holds `config_settings_enc_key`) | `deploy/restore.sh` reads it (`--settings-key-file` or the sidecar). The manifest records only the key's fingerprint | Never: it is deliberately outside the archive. Store it apart from the archive and the passphrase |

Keep two copies in two places readable by two people, and make someone other than the usual administrator fetch the keys during a restore drill. Write down the fingerprints printed by `keys_cli.php fingerprint` beside the copy so a wrong copy is noticed. The full disaster recovery order and the drill checklist are in the recovery runbook (`docs/RECOVERY_RUNBOOK.md`).

**Restoring.** `deploy/restore.sh --key-file=<offline copy>` installs the key file after the import (0640, directory 0755); `--key-file-dest` changes the target. The setup wizard restore cannot write under `/etc`: it compares the backup's key ids with the file here and tells you which are missing and where the file goes. The nightly restore drill checks that this server's key file holds every key the backup names and opens a v3 sample secret. It runs only when the drill is enabled (Administration, Backup, restore drill; it needs a dedicated database account), and a missing or different key gives a warning, not a failure.

## What is lost if a key is lost

| What is lost | Effect |
|---|---|
| The key file, `config.php` still has its key | A key made by `generate` without `--fresh` has `k1` equal to the `config.php` key, so values sealed with `k1` still open. Values sealed with any key you added later read as empty. With `--fresh`, no v3 value opens. New writes go back to `ENC2:` while the file is gone |
| The `config.php` key, key file intact | Values still in `ENC2:` or `ENC:` form cannot be read, and the audit chain cannot be verified (Key missing or Key changed) |
| Both | Every stored secret is unreadable: mail and API passwords, webhook and OAuth secrets, 2FA seeds, the canonical vault key. Integrations must be entered again. What happens to a person's two-factor setup is not verified here |
| A person's password, vault only | Their vault key is rebuilt from the canonical key at their next password sign-in, if one was established. Without a canonical key and without any other user's session, the legacy vault cannot be unlocked |
| The backup passphrase | The backup cannot be opened |

Retired keys count too: restoring an older backup needs every key it was sealed with, which is why you keep the old key for one backup cycle. Where a value cannot be read, RivetMSP shows it as empty and logs one error per kind of failure per request; it never shows the stored text.

## What can go wrong

| Symptom | Cause and fix |
|---|---|
| **KEY FILE NOT REACHABLE** (CLI) or a "key file not reachable" badge (card) | The directory is not traversable by the web server user. `sudo chmod 0755 /etc/rivetmsp` and `sudo chown root:www-data /etc/rivetmsp/keys.json && sudo chmod 0640 /etc/rivetmsp/keys.json` |
| `key file cannot be used` | The file is world-writable or not valid JSON. Fix the mode, or restore the offline copy |
| `Refused: ... v3 settings stage is off` | `$config_crypto_v3_settings` is false (this overrides an existing key file, so it also happens after the Undo step above), or there is no key file. Remove the flag or set it to true, or create the key file |
| `The directory of the key file is not writable by this user` | Run `keys_cli.php` as the file owner (root) |
| `retire` refused | Values still use that key. Rewrap again and check `status --inventory` |
| Rewrap exit status 1 | A value failed or a row changed meanwhile. Run again; a value whose key is missing needs the key restored |
| Many `unreadable` values in the plan | The key they were sealed with is not in the file. Restore the offline copy before anything else |

## Related guides

- [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md)
- [The audit log and its chain](../concepts/06-audit-log-and-chain.md)
- [Credentials and the vault](../14-credentials-and-vault.md)
- [System settings and maintenance](../36-system-settings-maintenance.md)
- [Users, roles and sign-in security](../34-users-roles-security.md#security-settings)
- [Reference: operations and maintenance](../reference/10-operations-and-maintenance.md)
- [Reference: users, roles and security](../reference/04-users-roles-and-security.md)
