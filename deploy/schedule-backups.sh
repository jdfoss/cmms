#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")/.."
case "${1:-}" in
 native) script=backup.sh ;;
 docker) script=docker-backup.sh ;;
 *) echo 'Choose native or docker'; exit 1 ;;
esac
[[ $PWD =~ ^/[a-zA-Z0-9_./-]+$ && -f .env && -f deploy/$script && $(id -u) = 0 ]]
install -d -m 700 /var/backups/jdoss
sed "s|/srv/jdoss|$PWD|;s|deploy/backup.sh|deploy/$script|" deploy/jdoss-backup.service >/etc/systemd/system/jdoss-backup.service
install -m 644 deploy/jdoss-backup.timer /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now jdoss-backup.timer
