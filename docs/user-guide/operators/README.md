# Running RivetMSP: install, upgrade, back up, recover

For the person who runs the server: installing, hardening, upgrading and rolling back, backups and disaster recovery, keys, the command-line tools and every configuration option.

| Page | What it covers |
|---|---|
| [Install with Docker Compose](01-install-docker.md) | This page is for the person who wants a running RivetMSP quickly, on a laptop, a test server or a small self-hosted box. |
| [Install on a server (bare metal)](02-install-baremetal.md) | This page is for the person who sets up a production RivetMSP on an Ubuntu or Debian server with `deploy/install.sh`. |
| [Hardening and web routes](03-hardening-and-web-routes.md) | This page is for the person who runs the server. |
| [Upgrade and rollback](04-upgrade-and-rollback.md) | RivetMSP updates in two parts. |
| [Backup and disaster recovery](05-backup-and-disaster-recovery.md) | A backup is only useful if it can be opened and restored by someone who is not you, on a server that is not this one. |
| [CLI reference](06-cli-reference.md) | This page lists every command-line script that ships with RivetMSP: what it is for, its options, an example and when to use it. |
| [Key rotation and escrow](07-key-rotation-and-escrow.md) | This page is for the person who runs the server. |
| [Config file and environment variables](08-config-and-env-reference.md) | This page lists everything an operator can set outside the application's own Settings screens: the values in `config.php`, the constants you may add to it, the `RIVETMSP_*` environment variables, and the files under `/etc/rivetmsp`. |
| [Customisation](09-customisation.md) | This page is for the person who runs the server and wants to add their own pages or react to events with their own PHP code, or change how RivetMSP looks, without editing files that updates replace. |
| [Monitoring, Redis and cron](10-monitoring-redis-and-cron.md) | This page is for the person who runs the server. |
| [Build and release the agent: rings, rollout and the build host](11-agent-build-and-rings.md) | The endpoint agent is updated from your own server. |
---

This page is generated from the pages in this folder by `tools/build-section-indexes.py` (11 pages). Do not edit it by hand.
