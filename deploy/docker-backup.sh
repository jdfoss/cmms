#!/bin/bash
# Compose project with secrets in .env. Stop writers only for the snapshot.
set -euo pipefail
umask 077
out=$(realpath "${1:?Supply a private backup directory}")/jdoss-$(date +%Y%m%d-%H%M%S)
cd "$(dirname "$0")/.."
test -s .env
mkdir -m 700 "$out"
running=$(docker compose ps --services --status running)
services=()
for service in scheduler web; do
    if grep -qx "$service" <<<"$running"; then services+=("$service"); fi
done
resume() {
    if (( ${#services[@]} )); then docker compose start "${services[@]}"; fi
}
trap resume EXIT
for service in "${services[@]}"; do docker compose stop -t 90 "$service"; done
docker compose exec -T db pg_dump -U postgres -Fc jdoss >"$out/data.dump"
docker compose run --rm --no-deps -T -v "$PWD/.env:/srv/jdoss/.env:ro" web tar -czf - .env storage/app/private >"$out/files.tar.gz"
resume
trap - EXIT
docker compose exec -T db pg_restore --exit-on-error --file=/dev/null <"$out/data.dump"
(cd "$out" && tar -tzf files.tar.gz .env storage/app/private/ >/dev/null &&
 sha256sum data.dump files.tar.gz >SHA256SUMS && sha256sum -c SHA256SUMS)
bash deploy/archive-backup.sh "$out"
echo "$out"
