FROM debian:13-slim
RUN apt-get update && apt-get install -y --no-install-recommends imagemagick nginx php8.4-cli php8.4-fpm php8.4-pgsql php8.4-xml php8.4-mbstring php8.4-zip php8.4-curl php8.4-gd curl && unlink /etc/nginx/sites-enabled/default && ln -sf /dev/stdout /var/log/nginx/access.log && ln -sf /dev/stderr /var/log/nginx/error.log && ln -sf /dev/stderr /var/log/php8.4-fpm.log && mkdir -p /run/php
WORKDIR /srv/jdoss
COPY . .
RUN test -f vendor/autoload.php && test -f public/build/manifest.json && chmod -R a+rX . && chown -R www-data storage bootstrap/cache && sed 's/127.0.0.1:8080/8080/' deploy/nginx.conf >/etc/nginx/conf.d/jdoss.conf && \
    echo "clear_env = no" >>/etc/php/8.4/fpm/pool.d/www.conf && printf "expose_php=Off\nupload_max_filesize=24M\npost_max_size=26M\n" >/etc/php/8.4/fpm/conf.d/99-jdoss.ini
CMD ["bash","deploy/container.sh"]
