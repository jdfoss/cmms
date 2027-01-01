#!/bin/bash
set -eu
php-fpm8.4 -F &
php_pid=$!
nginx -g 'daemon off;' &
web_pid=$!
stop() {
    kill -QUIT "$web_pid" "$php_pid" 2>/dev/null || true
    wait || true
}
trap 'stop; exit 0' TERM INT
wait -n || true
echo 'A web process stopped unexpectedly. Restarting the container.' >&2
stop
exit 1
