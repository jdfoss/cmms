#!/bin/bash
# Fresh Debian 13 host. Run from an unpacked binary release.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ $(id -u) = 0 && -f vendor/autoload.php && -f public/build/manifest.json && ! -e .env && ! -e .git && -f .env.example ]] || { echo 'Requires root, a clean release'; exit 1; }
marker=/srv/.jdoss-install
if [[ -e /srv/jdoss || -L /srv/jdoss || -e $marker ]]; then
    [[ -f $marker && ! -L $marker && $(stat -c %u:%a "$marker") = 0:600 && ! -L /srv/jdoss ]] || { echo 'Refusing to overwrite an existing installation.'; exit 1; }
fi
apt-get update
apt-get install -y imagemagick nginx postgresql-17 php8.4-{cli,fpm,pgsql,xml,mbstring,zip,curl,gd} openssl
if [[ $(readlink -f /etc/nginx/sites-enabled/default || true) = /etc/nginx/sites-available/default ]]; then
    unlink /etc/nginx/sites-enabled/default
fi
systemctl enable --now postgresql php8.4-fpm nginx
umask 077
sql=(runuser -u postgres -- psql -X -v ON_ERROR_STOP=1 -At)
if [[ ! -f $marker ]]; then
    existing=$("${sql[@]}" -c "SELECT 1 FROM pg_roles WHERE rolname='jdoss' UNION SELECT 1 FROM pg_database WHERE datname='jdoss'")
    [[ -z $existing ]] || { echo 'Database or role already exists'; exit 1; }
    openssl rand -hex 32 >"$marker"
fi
secret=$(cat "$marker")
[[ $secret =~ ^[a-f0-9]{64}$ ]]
"${sql[@]}" <<SQL
SELECT format('CREATE ROLE jdoss LOGIN PASSWORD %L', '$secret') WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname='jdoss') \gexec
SELECT 'CREATE DATABASE jdoss OWNER jdoss' WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname='jdoss') \gexec
SQL
umask 027
install -d -m 750 -g www-data /srv/jdoss
if [[ ! -f /srv/jdoss/.env ]]; then
    cp -R . /srv/jdoss/
    cd /srv/jdoss
    chown -R root:www-data .
    chmod -R u=rwX,g=rX,o= .
    chown -R www-data storage bootstrap/cache
    sed "s/^DB_PASSWORD=.*/DB_PASSWORD=$secret/;s|^APP_URL=.*|APP_URL=http://localhost:8080|;s/COOKIE=true/COOKIE=false/" .env.example >.env.tmp
    chown root:www-data .env.tmp
    mv .env.tmp .env
fi
cd /srv/jdoss
chown -R www-data:www-data bootstrap/cache storage
if grep -qx 'APP_KEY=' .env; then
    key=$(runuser -u www-data -- php artisan key:generate --show --no-ansi)
    [[ $key =~ ^base64:[A-Za-z0-9+/]{43}=$ ]]
    sed -i "s|^APP_KEY=$|APP_KEY=$key|" .env
fi
chown root:www-data .env
chmod 640 .env
runuser -u www-data -- php artisan migrate --force
installed=$("${sql[@]}" -d jdoss -c "SELECT count(*) FROM organisation")
if [[ $installed = 0 ]]; then runuser -u www-data -- php artisan jdoss:setup "$@"; fi
if [[ " $* " != *" --browser "* ]]; then runuser -u www-data -- php artisan jdoss:verify; fi
install -m 644 deploy/nginx.conf /etc/nginx/conf.d/jdoss.conf
printf "expose_php=Off\nupload_max_filesize=24M\npost_max_size=26M\n" >/etc/php/8.4/fpm/conf.d/99-jdoss.ini
systemctl reload php8.4-fpm
nginx -t
systemctl reload nginx
install -m 644 deploy/jdoss.service /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now jdoss.service
unlink "$marker"
echo "JDOSS listens on loopback port 8080. Use an SSH tunnel or configure TLS before external access."
