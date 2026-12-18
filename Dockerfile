FROM php:8.2-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite expires headers

RUN { \
        echo 'upload_max_filesize=8M'; \
        echo 'post_max_size=10M'; \
        echo 'date.timezone=Europe/Belgrade'; \
        echo 'expose_php=Off'; \
    } > /usr/local/etc/php/conf.d/sofra.ini

WORKDIR /var/www/html
COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html/data /var/www/html/logs /var/www/html/receipts /var/www/html/uploads

RUN { \
        echo '<Directory /var/www/html>'; \
        echo '    Options -Indexes +FollowSymLinks'; \
        echo '    AllowOverride All'; \
        echo '    Require all granted'; \
        echo '</Directory>'; \
        echo ''; \
        echo '<Directory /var/www/html/config>'; \
        echo '    Require all denied'; \
        echo '</Directory>'; \
        echo ''; \
        echo '<Directory /var/www/html/includes>'; \
        echo '    Require all denied'; \
        echo '</Directory>'; \
        echo ''; \
        echo 'ServerTokens Prod'; \
        echo 'ServerSignature Off'; \
        echo ''; \
        echo 'Header always set X-Content-Type-Options "nosniff"'; \
        echo 'Header always set X-Frame-Options "SAMEORIGIN"'; \
        echo 'Header always set Referrer-Policy "strict-origin-when-cross-origin"'; \
        echo ''; \
        echo '<LocationMatch "^/(assets|uploads/menu)/">'; \
        echo '    ExpiresActive On'; \
        echo '    Header set Cache-Control "public, max-age=604800"'; \
        echo '</LocationMatch>'; \
    } > /etc/apache2/conf-available/sofra.conf \
    && a2enconf sofra

CMD ["sh", "-c", "PORT=${PORT:-80}; sed -Ei \"s/^Listen [0-9]+/Listen ${PORT}/\" /etc/apache2/ports.conf; sed -Ei \"s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${PORT}>/\" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
