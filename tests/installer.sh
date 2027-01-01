#!/usr/bin/env bash
# Install a packaged release on a clean Debian 13 system running systemd.
# Usage: JDOSS_TEST_ONLY=yes bash tests/installer.sh path/to/JDOSS-CMMS-x.y.z.tar.gz
set -euo pipefail
[[ ${JDOSS_TEST_ONLY:-} == yes && -f ${1:-} ]] || {
    echo 'Give a release archive on a disposable Docker host with JDOSS_TEST_ONLY=yes.' >&2
    exit 1
}
archive=$(realpath "$1")
name=jdoss-installer-$(openssl rand -hex 6)
password="Ci-$(openssl rand -hex 12)"
trap 'docker rm -f "$name" >/dev/null 2>&1 || true' EXIT
docker build -q -t jdoss-installer-test - >/dev/null <<'IMAGE'
FROM debian:13
RUN apt-get update && apt-get install -y --no-install-recommends systemd systemd-sysv curl ca-certificates
CMD ["/sbin/init"]
IMAGE
docker run -d --name "$name" --privileged --cgroupns=private --tmpfs /run --tmpfs /run/lock \
    -v "$archive:/release.tar.gz:ro" jdoss-installer-test >/dev/null
inside() { docker exec -i "$name" "$@"; }
ready() {
    local state=
    for _ in $(seq 60); do
        # "degraded" is usual in a container and makes systemctl exit non-zero.
        state=$(inside systemctl is-system-running 2>&1 || true)
        [[ $state == running || $state == degraded ]] && return
        sleep 1
    done
    echo "systemd did not start: $state" >&2
    inside systemctl list-jobs --no-pager >&2 || docker logs --tail 30 "$name" >&2
    return 1
}
check() {
    inside systemctl is-active postgresql php8.4-fpm nginx jdoss
    inside curl -fsS --retry 15 --retry-delay 1 --retry-connrefused http://127.0.0.1:8080/up >/dev/null
    inside curl -fsS http://127.0.0.1:8080/login | grep -qi jdoss
    inside runuser -u www-data -- php /srv/jdoss/artisan jdoss:verify
}
ready
inside bash -ec 'mkdir /root/release && tar -xzf /release.tar.gz -C /root/release --strip-components=1'
printf 'Test company\nTest site\nadmin@example.test\n%s\n%s\n' "$password" "$password" |
    inside bash /root/release/deploy/install.sh --demo
check
docker restart "$name" >/dev/null
ready
check
echo 'Clean installation and restart passed.'
