# What to do when the server is gone

Read this first, then follow one of the three procedures. Nothing here needs the old server.
`helpdesk.example.com`, file names and paths are examples: use your own.

## What you need at hand

| Item | Which backups need it |
|---|---|
| The backup file: `backup-*.tar.gz.enc` (from `deploy/backup.sh`) | the procedures below |
| The backup passphrase that was in use **when that backup was taken** | all |
| The `.settings-key` file with the same name as the archive | `.tar.gz.enc` |
| Your offline copy of the key file (`keys.json`), if the old server had one (`/etc/rivetmsp/keys.json`; the installer makes one) | all. A backup never contains it |
| A new server, root access, and the DNS name | all |

Only have a zip from Admin > Backup (`itflow_*.zip`)? Read [that section](#a-zip-from-admin--backup) first.

If the old server still runs, stop its web service and cron first, so two copies do not work on the same data.

## 1. Put the files on the new server

```bash
sudo mkdir -m 700 /root/restore
# copy the archive and its .settings-key file into /root/restore
sudo install -m 600 /dev/null /root/restore/passphrase
sudo nano /root/restore/passphrase          # type the passphrase, one line
```

Keep the `.settings-key` file next to the archive, with the same name (`backup-x.tar.gz.enc` and
`backup-x.settings-key`). The restore finds it there, and only accepts it when it is owned by root with mode 600:

```bash
sudo chown root:root /root/restore/*.settings-key
sudo chmod 600 /root/restore/*.settings-key
```

## 2. Get the software

```bash
git clone https://github.com/TheTractorHacker/RivetMSP.git
cd RivetMSP
```

Then follow **one** procedure. `sudo deploy/install.sh --help` lists every option, including
`--proxy-mode` (behind your own reverse proxy) and `--skip-tls`, which replace `--email`.

## Procedure A: install, then restore

Install a fresh instance. The account and company it asks for are replaced by the restore.

```bash
sudo deploy/install.sh --domain=helpdesk.example.com --email=you@example.com
sudo deploy/install-trusted-tooling.sh --web-user=www-data
```

Restore. The app folder is `/var/www/<domain>` unless you chose another with `--app-dir`.

```bash
sudo /usr/local/lib/rivetmsp-deploy/restore.sh \
  --app-dir=/var/www/helpdesk.example.com \
  --backup=/root/restore/backup-NAME.tar.gz.enc \
  --passphrase-file=/root/restore/passphrase \
  --confirm-restore --no-pre-restore-backup-confirmed
```

If the old server had a key file, add `--key-file=/root/restore/keys.json` to that command.

`--no-pre-restore-backup-confirmed` skips the safety copy of what is on the server now. That is right only on a fresh
install like this one.

Then bring the database up to date (safe to run either way):

```bash
cd /var/www/helpdesk.example.com/scripts
sudo -u www-data php update_cli.php --update_db
```

## Procedure B: one command

```bash
sudo deploy/install.sh --domain=helpdesk.example.com --email=you@example.com \
  --restore-from=/root/restore/backup-NAME.tar.gz.enc \
  --restore-passphrase-file=/root/restore/passphrase
```

If the old server had a key file, add `--restore-key-file=/root/restore/keys.json`.

## A zip from Admin > Backup

`deploy/install.sh` and `deploy/restore.sh` do not take this zip. It is meant to be restored through the browser setup
page, but **in this version that restore does not complete**: it stops with "uploads.zip failed validation and was not
restored", after the database has already been replaced. Do not treat the server as recovered if you see that message.

Use an encrypted `deploy/backup.sh` archive (above) if you have one anywhere, including off-site. If the zip is all you
have, keep it, its passphrase and the key file safe and unchanged, and ask for help before going further.

To avoid this, run the encrypted backup on a schedule: see the [recovery runbook](RECOVERY_RUNBOOK.md).

## 3. After the restore

The restored system still holds your mail and integration settings. Before you let it sync or send anything, read steps 10
and 11 of the [recovery runbook](RECOVERY_RUNBOOK.md#6-full-recovery-order).

## 4. Check that it worked

1. Sign in with an administrator account **from the old server**.
2. Open a stored password (a client credential). It must show the real value, not blank.
3. Open a ticket or document that has an attachment, and download it. The logo and other uploads should show.
4. Admin > Backup: take a new backup, and set up the off-site copy again if it is not there.

Then delete `/root/restore/passphrase`.

## If it stops with an error

A wrong or missing passphrase is refused: correct the passphrase file and run the command again. For anything else, read the message and see the [recovery runbook](RECOVERY_RUNBOOK.md).

## How long it takes, and what has been tested

The recovery drill has **not** been run on RivetMSP yet. The commands above were checked against RivetMSP's own scripts.
The timings and the end-to-end verification come from a drill of the sister product, RivetIT, on fresh machines with a
small amount of test data: `install.sh` took 35 to 45 seconds (some packages were already installed) and the restore
about 10 seconds. A real server takes longer: installing everything from nothing, copying the backup, DNS and
certificates all add time, and the restore grows with the amount of data.
