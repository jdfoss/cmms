#!/bin/bash
# Invoked after local verification. Rotate only snapshots explicitly managed here.
set -euo pipefail
umask 077
out=$(realpath "${1:?Verified snapshot required}")
keep=${BACKUP_KEEP:-14}
[[ $keep =~ ^[1-9][0-9]{0,3}$ && -f $out/SHA256SUMS ]]
if [[ -n ${BACKUP_REMOTE:-} ]]; then
    [[ $BACKUP_REMOTE =~ ^[a-zA-Z0-9_][a-zA-Z0-9_.@-]*:/[a-zA-Z0-9_./-]+$ ]] || { echo "Invalid backup destination" >&2;exit 1; }
    rsync -a --checksum -e 'ssh -o BatchMode=yes -o StrictHostKeyChecking=yes' -- "$out" "${BACKUP_REMOTE%/}/"
fi
touch "$out/.jdoss-managed"
shopt -s nullglob
snapshots=()
export LC_ALL=C
for dir in "$(dirname "$out")"/jdoss-????????-??????;do
    [[ $dir =~ /jdoss-[0-9]{8}-[0-9]{6}$ && ! -L $dir && -f $dir/.jdoss-managed ]] && snapshots+=("$dir")
done
for ((i=0;i<${#snapshots[@]}-keep;i++));do
    dir=${snapshots[i]}
    [[ $dir != "$out" ]] || continue
    for file in data.dump files.tar.gz SHA256SUMS .jdoss-managed;do
        unlink "$dir/$file"
    done
    rmdir "$dir"
done
