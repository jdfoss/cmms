#!/bin/bash
# Assemble only committed source plus freshly resolved locked dependencies.
set -euo pipefail
umask 022
cd "$(dirname "$0")/.."
out=$(realpath "${1:-..}")
release=JDOSS-CMMS-1.0.6
stage=$(mktemp -d)
# Only the private staging directory created by this invocation is disposable.
trap 'rm -rf -- "${stage:?}"' EXIT
mkdir "$stage/$release"
git archive HEAD | tar -x -C "$stage/$release"
cd "$stage/$release"
npm ci
npm run build
composer install --no-dev --optimize-autoloader --no-interaction
mkdir -p notices
node --input-type=module <<'JS'
import fs from 'node:fs'
const lock=JSON.parse(fs.readFileSync('package-lock.json'))
const licenses=[]
for(const [path,info] of Object.entries(lock.packages)){
 if(!path||!fs.existsSync(path))continue
 licenses.push(path+' '+info.version+' '+info.license)
 for(const file of fs.readdirSync(path).filter(n=>/^(licen[cs]e|notice)(\.|$)/i.test(n))){
   if(fs.statSync(path+'/'+file).isFile()) licenses.push(fs.readFileSync(path+'/'+file,'utf8'))
 }
}
fs.writeFileSync('notices/frontend.txt',licenses.join('\n\n'))
JS
cd "$stage"
chmod -R a+rX "$release"
tar --exclude=node_modules --exclude='bootstrap/cache/*.php' --exclude='*.log' -czf "$out/$release.tar.gz" "$release"
cd "$out"
sha256sum "$release.tar.gz" > "$release.sha256"
