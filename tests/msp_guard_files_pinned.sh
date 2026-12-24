#!/usr/bin/env bash
# The tracked guard files under uploads/ and backups/ must not change until the release after next (docs/RELEASING.md): the installer of 26.10.54
# left some of them emptied or deleted, and an update is run by the updater already installed, which cannot put them back yet.
# Run: bash tests/msp_guard_files_pinned.sh
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
list() { git ls-files -s -- uploads backups | awk '$4 ~ /(^|\/)(index\.php|\.htaccess)$/ {print $2, $4}'; }
pinned="$(cat <<'PIN'
fc43dc9f347b81b8735701a3a21fa3ad5b255524 backups/.htaccess
6264d323424d66672f6780225041350c9ebbe2f3 uploads/.htaccess
e69de29bb2d1d6434b8b29ae775ad8c2e48c5391 uploads/clients/index.php
e69de29bb2d1d6434b8b29ae775ad8c2e48c5391 uploads/custom/index.php
8b137891791fe96927ad78e64b0aad7bded08bdc uploads/document_templates/index.php
8b137891791fe96927ad78e64b0aad7bded08bdc uploads/documents/index.php
8b137891791fe96927ad78e64b0aad7bded08bdc uploads/expenses/index.php
8b137891791fe96927ad78e64b0aad7bded08bdc uploads/index.php
42049ed92ba69fc2dbeb54a31ebc613508bb826f uploads/mail_requests/index.php
8b137891791fe96927ad78e64b0aad7bded08bdc uploads/recurring_tickets/index.php
8b137891791fe96927ad78e64b0aad7bded08bdc uploads/settings/index.php
8b137891791fe96927ad78e64b0aad7bded08bdc uploads/ticket_templates/index.php
e69de29bb2d1d6434b8b29ae775ad8c2e48c5391 uploads/tickets/index.php
e69de29bb2d1d6434b8b29ae775ad8c2e48c5391 uploads/tmp/index.php
8b137891791fe96927ad78e64b0aad7bded08bdc uploads/users/index.php
PIN
)"
now="$(list)"
if [[ "$now" == "$pinned" ]]; then
    echo "ok   the guard files under uploads/ and backups/ are as released"
else
    echo "FAIL a guard file under uploads/ or backups/ was changed, added or removed; see docs/RELEASING.md"
    diff <(echo "$pinned") <(echo "$now")
    exit 1
fi
