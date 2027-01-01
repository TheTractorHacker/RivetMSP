# What to do when the server is gone

Read this first, then follow the steps in order. Nothing here needs the old server.
`helpdesk.example.com`, file names and paths are examples: use your own.

## Do this today, while the server still works

- Keep backup files somewhere other than this server. The off-site copy set in Admin > Backup sends the zips;
  `deploy/backup.sh` has its own (`/etc/itflow/offsite.conf`, see the [recovery runbook](RECOVERY_RUNBOOK.md#5-off-site-copies-of-the-encrypted-backup)).
- Keep the backup passphrases (the one in Admin > Backup, and the passphrase file `backup.sh` uses) somewhere that is not this server.
- For `.tar.gz.enc` archives, copy each `.settings-key` file off the server too, stored apart from the archive. The off-site
  copy does **not** send it. If `/etc/rivetmsp/keys.json` exists, keep an offline copy of it as well.
- Write down the branch this server follows (Admin > Update shows "follows origin/..."), and keep the login for your DNS.
  Keep a copy of this page with those notes.

## What you need at hand

| Item | Which backups need it |
|---|---|
| The backup file: `backup-*.tar.gz.enc` (from `deploy/backup.sh`) or `itflow_*.zip` (from Admin > Backup) | one of the two is enough |
| The backup passphrase that was in use **when that backup was taken** | both |
| The `.settings-key` file with the same name as the archive | `.tar.gz.enc` |
| Your offline copy of the key file (`keys.json`), if the old server had one (`/etc/rivetmsp/keys.json`; the installer makes one) | both. A backup never contains it |
| A new Ubuntu server (26.04 or 24.04), root access, and the DNS name | both |

If you have both kinds, use the `.tar.gz.enc`: it is one command. For a zip, do steps 1 and 2, then
[A zip from Admin > Backup](#a-zip-from-admin--backup), then step 3.

If the old server still runs, stop its web service and cron first, so two copies do not work on the same data.

## 1. Put the files on the new server

```bash
sudo mkdir -m 700 /root/restore
# copy the backup file, its .settings-key file and keys.json into /root/restore
```

For a `.tar.gz.enc` archive, also write the passphrase to a file. Keep the `.settings-key` file next to the archive, with
the same name (`backup-x.tar.gz.enc` and `backup-x.settings-key`). The restore finds it there, and only accepts it when it
is owned by root with mode 600:

```bash
sudo install -m 600 /dev/null /root/restore/passphrase
sudo nano /root/restore/passphrase          # type the passphrase, one line
sudo chown root:root /root/restore/*.settings-key
sudo chmod 600 /root/restore/*.settings-key
```

## 2. Install the software

Use the branch the old server followed: `master` (stable) or `beta`. If you do not know, start with `master`: a restore
refuses a backup that is newer than the installed code, changes nothing, and names both database versions. In that case
use `beta` and install again. Newer code with an older backup is fine.

```bash
git clone --branch master https://github.com/TheTractorHacker/RivetMSP.git     # or: --branch beta
cd RivetMSP
sudo deploy/install.sh --domain=helpdesk.example.com --email=you@example.com
sudo bash "$PWD"/deploy/install-trusted-tooling.sh --web-user=www-data    # the copy you just cloned
```

`sudo deploy/install.sh --help` lists every option, including `--proxy-mode` (behind your own reverse proxy) and
`--skip-tls`, which replace `--email`. The account and company the installer asks for are replaced by the restore.
The app folder is `/var/www/<domain>` unless you chose another with `--app-dir`.

**Stop the scheduled jobs before restoring.** The restored database still holds your mail and integration settings, and
the installer has already scheduled the jobs that use them. They would start by themselves within minutes:

```bash
sudo systemctl disable --now cron
```

This stops every scheduled job on the new server. You start it again in step 3, after you have checked the result.

## Restore an encrypted archive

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

Go on with step 3.

## A zip from Admin > Backup

`deploy/install.sh` and `deploy/restore.sh` do not take this zip. It is restored on the setup page of the new install, which
the installer has closed. Open it again as follows (steps 1 and 2 done first).

**1. Let only your own address reach the site.** Until the restore finishes, anyone who can open the site can use the setup
page. Replace `203.0.113.5` with your public address (with `--proxy-mode`, or another firewall, limit access there instead):

```bash
sudo ufw delete allow 443/tcp
sudo ufw allow from 203.0.113.5 to any port 443 proto tcp
```

**2. Open the setup page.** This removes the temporary account the installer made:

```bash
cd /var/www/helpdesk.example.com
sudo -u www-data sed -i '/^\$config_enable_setup = 0;/d' config.php
grep '^\$database ' config.php                              # the database name, used below
sudo mariadb helpdesk_example_com -e "DELETE FROM users"
```

**3. Only if the zip is larger than 100 MB,** raise the upload limits (here to 2 GB; `/tmp` needs free space of about
three times the zip's size). A file over the limit is not restored and the page may just hang:

```bash
printf 'upload_max_filesize = 2G\npost_max_size = 2G\n' | sudo tee /etc/php/8.5/fpm/conf.d/zz-restore-upload.ini
sudo sed -i 's/client_max_body_size 500M;/client_max_body_size 2G;/' /etc/nginx/sites-available/helpdesk.example.com.conf
sudo nginx -t && sudo systemctl restart php8.5-fpm && sudo systemctl reload nginx
```

**4. Restore.** Open `https://helpdesk.example.com/setup/?restore`, choose the zip, enter its backup passphrase and press
"Restore Backup". Success is a page headed "Backup restored" with "Settings key: Applied". A message that starts with
"Nothing was restored" says what to correct; send the zip again after that.

**5. Finish.** Put the key file back (if the old server had one), update the database, and open the site again:

```bash
sudo install -m 640 -o root -g www-data /root/restore/keys.json /etc/rivetmsp/keys.json
cd /var/www/helpdesk.example.com/scripts && sudo -u www-data php update_cli.php --update_db
sudo rm -f /etc/php/8.5/fpm/conf.d/zz-restore-upload.ini && sudo systemctl restart php8.5-fpm
sudo ufw allow 443/tcp
sudo ufw delete allow from 203.0.113.5 to any port 443 proto tcp
```

## 3. Check that it worked

1. Sign in with an administrator account **from the old server**.
2. Open a stored password (a client credential). It must show the real value, not blank.
3. Open a ticket or document that has an attachment, and download it. The logo and other uploads should show.
4. If Administration > Audit trail says the anchor is missing, use "Re-anchor" there. This is expected after a restore.

Then read steps 10 and 11 of the [recovery runbook](RECOVERY_RUNBOOK.md#6-full-recovery-order): mail that was waiting when
the backup was taken is still queued, and syncs will talk to your live systems. Check you want that. Then start the
scheduled jobs again:

```bash
sudo systemctl enable --now cron
```

Take a new backup (Admin > Backup) and set up the off-site copy again if it is not there. The new server has no scheduled
`deploy/backup.sh` run until you set one up ([runbook, section 5](RECOVERY_RUNBOOK.md#installing-the-timers)). Then delete
`/root/restore`.

## If it stops with an error

A wrong or missing passphrase is refused before anything changes: correct it and try again. "Newer than the installed code":
see step 2. "Settings key: NOT applied": see "Settings key and two-factor after a restore" in `deploy/README.md`. For
anything else, read the message and see the [recovery runbook](RECOVERY_RUNBOOK.md).

## What has been tested

Both restores were run on release 26.10.55 in a throwaway Ubuntu 26.04 container with a few test records and a key file:
`install.sh`, then `restore.sh` for one and the setup page (the form sent with `curl`) for the other. Afterwards the old
administrator password, an encrypted mail password and an attached file were all there. Each restore took under a minute.

**Not** tested: a real server (systemd, Let's Encrypt, DNS), Ubuntu 24.04, opening the credential vault in a browser, and
large amounts of data. A real recovery takes longer. Run the quarterly drill in the
[recovery runbook](RECOVERY_RUNBOOK.md#7-quarterly-drill-checklist) so you know your own time.
