FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
    && apt-get install -y --no-install-recommends apache2 libapache2-mod-php8.3 php8.3-pgsql php8.3-gd php8.3-mbstring postgresql-16 supervisor curl ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && a2dissite 000-default \
    && printf '%s\n' '<VirtualHost *:80>' '    DocumentRoot /var/www/localmarket/public' '    <Directory /var/www/localmarket/public>' '        Require all granted' '        AllowOverride None' '        Options -Indexes' '    </Directory>' '    ErrorLog ${APACHE_LOG_DIR}/error.log' '    LogFormat "%t %m %H %>s %b" localmarket_safe' '    CustomLog ${APACHE_LOG_DIR}/access.log localmarket_safe' '</VirtualHost>' > /etc/apache2/sites-available/localmarket.conf \
    && a2ensite localmarket \
    && printf '%s\n' '<IfModule mpm_prefork_module>' '    StartServers 2' '    MinSpareServers 1' '    MaxSpareServers 2' '    MaxRequestWorkers 4' '</IfModule>' > /etc/apache2/conf-available/localmarket-prefork.conf \
    && a2enconf localmarket-prefork \
    && printf '%s\n' 'memory_limit = 96M' 'upload_max_filesize = 8M' 'post_max_size = 9M' 'session.save_handler = files' 'session.save_path = /var/lib/localmarket/sessions' 'expose_php = Off' > /etc/php/8.3/apache2/conf.d/99-localmarket.ini \
    && mkdir -p /var/lib/localmarket/uploads /var/lib/localmarket/sessions /var/run/postgresql \
    && chown www-data:www-data /var/lib/localmarket/uploads /var/lib/localmarket/sessions \
    && chmod 0700 /var/lib/localmarket/uploads /var/lib/localmarket/sessions \
    && chown postgres:postgres /var/run/postgresql

# Omit request headers and automatic PHP exception dumps from Apache logs.
RUN a2disconf other-vhosts-access-log \
    && printf '%s\n' 'LogLevel warn' 'ErrorLogFormat "[%t] [%m:%l] [pid %P] %M"' > /etc/apache2/conf-enabled/localmarket-errors.conf \
    && printf '%s\n' 'display_errors = Off' 'log_errors = Off' 'zend.exception_ignore_args = On' >> /etc/php/8.3/apache2/conf.d/99-localmarket.ini \
    && install -d -o www-data -g www-data -m 0700 /var/log/localmarket

COPY public/ /var/www/localmarket/public/
COPY src/ /var/www/localmarket/src/
COPY database/ /opt/localmarket/database/
COPY infrastructure/provision-db.sh /opt/localmarket/infrastructure/provision-db.sh
COPY infrastructure/supervisord.conf /etc/supervisor/conf.d/localmarket.conf
COPY infrastructure/container-start.sh /usr/local/bin/localmarket-start
RUN chmod 0755 /usr/local/bin/localmarket-start /opt/localmarket/infrastructure/provision-db.sh

EXPOSE 80
HEALTHCHECK --interval=10s --timeout=3s --start-period=30s --retries=3 \
    CMD curl --fail --silent --max-time 2 http://127.0.0.1/health.php >/dev/null && pg_isready -h 127.0.0.1 -p 5432 -q || exit 1
ENTRYPOINT ["/usr/local/bin/localmarket-start"]
