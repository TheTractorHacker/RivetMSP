#!/usr/bin/env bash
# CI: the changelog matches includes/app_version.php, and no released section still holds the RELEASE_VERSION placeholder
# (entries under [Unreleased] use it for the tag name, which is only known when the release is cut; see docs/RELEASING.md).
set -u
cd "$(dirname "${BASH_SOURCE[0]}")/../.." || exit 2

version="$(sed -n -E 's/^DEFINE\("APP_VERSION", "([^"]+)"\);.*/\1/p' includes/app_version.php)"
[[ -n "$version" ]] || { echo "includes/app_version.php: no APP_VERSION found"; exit 1; }

rc=0
grep -q -F "## [$version]" CHANGELOG.md || { echo "CHANGELOG.md has no \"## [$version]\" section"; rc=1; }

left="$(awk '/^## /{ released = ($0 !~ /^## \[Unreleased\]/) } released && /RELEASE_VERSION/ { print FNR": "$0 }' CHANGELOG.md)"
if [[ -n "$left" ]]; then
    echo "CHANGELOG.md: replace RELEASE_VERSION with the version in these released lines:"
    echo "$left"
    rc=1
fi
[[ $rc -eq 0 ]] && echo "release $version: changelog ok"
exit $rc
