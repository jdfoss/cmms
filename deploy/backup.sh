#!/bin/bash
# Run as root on the native installation, with a private destination directory.
set -euo pipefail
umask 077
cd /srv/jdoss
out=$(realpath "${1:?Supply a backup directory}")/jdoss-$(date +%Y%m%d-%H%M%S)
mkdir -m 700 "$out"
runuser -u postgres -- pg_dump -Fc jdoss >"$out/data.dump"
tar -czf "$out/files.tar.gz" .env storage/app/private
(cd "$out" && sha256sum data.dump files.tar.gz >SHA256SUMS)
bash deploy/verify-backup.sh "$out" >&2
bash deploy/archive-backup.sh "$out"
echo "$out"
