#!/bin/bash
# For trusted native backups. A checksum checks integrity, not provenance.
set -euo pipefail
cd -- "${1:?Supply the backup directory}"
# Compare the two expected entries exactly, without following paths from a manifest.
sha256sum data.dump files.tar.gz | cmp - SHA256SUMS
pg_restore --exit-on-error --file=/dev/null data.dump
gzip -t files.tar.gz
tar -tzf files.tar.gz .env storage/app/private/ >/dev/null
echo 'Backup checksums, database archive and private files archive verified.'
