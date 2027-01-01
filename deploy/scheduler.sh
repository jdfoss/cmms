#!/bin/bash
# Finish a running task on TERM, interrupt idle waits immediately.
set -u
stopping=0
sleeper=
finish(){
    stopping=1
    if [[ -n $sleeper ]]; then kill "$sleeper" 2>/dev/null || true; fi
}
trap finish TERM INT
while (( !stopping )); do
    php artisan schedule:run || echo "Scheduler command failed" >&2
    (( stopping )) && break
    sleep "$((60 - $(date +%s) % 60))" &
    sleeper=$!
    if (( stopping )); then finish; fi
    wait "$sleeper" || true
    sleeper=
done
exit 0
