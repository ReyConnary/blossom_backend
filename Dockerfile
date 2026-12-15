
FROM php:8.4-fpm

# --------------------------------------------------
# 1. Install system packages and Nginx
# --------------------------------------------------
RUN apt-get update && apt-get install -y \
    nginx \
    unzip \
    git \
    libicu-dev \
    libzip-dev \
    libonig-dev \
    && rm -rf /var/lib/apt/lists/*

# --------------------------------------------------
# 2. Install Composer
# --------------------------------------------------
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# --------------------------------------------------
# 3. Install PHP extensions
# --------------------------------------------------
RUN docker-php-ext-install -j"$(nproc)" \
    intl \
    mbstring \
    mysqli \
    zip \
    opcache \
    bcmath \
    pcntl

# --------------------------------------------------
# 4. Set application directory
# --------------------------------------------------
WORKDIR /app

# --------------------------------------------------
# 5. Copy application
# --------------------------------------------------
COPY . .

# --------------------------------------------------
# 6. Install production dependencies
# --------------------------------------------------
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --prefer-dist

# --------------------------------------------------
# 7. Create CodeIgniter writable directories
# --------------------------------------------------
RUN mkdir -p \
    writable/cache \
    writable/logs \
    writable/session \
    writable/uploads

# --------------------------------------------------
# 8. Set correct permissions
# --------------------------------------------------
RUN chown -R www-data:www-data writable \
    && chmod -R 775 writable

# --------------------------------------------------
# 9. Configure Nginx
# --------------------------------------------------
RUN rm -f /etc/nginx/sites-enabled/default

RUN printf '%s\n' \
    'server {' \
    '    listen 3000;' \
    '    listen [::]:3000;' \
    '    root /app/public;' \
    '    index index.php index.html;' \
    '    charset utf-8;' \
    '    server_tokens off;' \
    '    location / {' \
    '        try_files $uri $uri/ /index.php?$query_string;' \
    '    }' \
    '    location ~ \.php$ {' \
    '        try_files $uri =404;' \
    '        include fastcgi_params;' \
    '        fastcgi_pass 127.0.0.1:9000;' \
    '        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;' \
    '        fastcgi_index index.php;' \
    '    }' \
    '    location ~ /\.(?!well-known).* {' \
    '        deny all;' \
    '    }' \
    '}' \
    > /etc/nginx/conf.d/default.conf

# --------------------------------------------------
# 10. Configure PHP-FPM
# --------------------------------------------------
RUN sed -i \
    's/^;*clear_env = .*/clear_env = no/' \
    /usr/local/etc/php-fpm.d/www.conf

# --------------------------------------------------
# 11. Start PHP-FPM and Nginx
# --------------------------------------------------
RUN printf '%s\n' \
    '#!/bin/sh' \
    'set -e' \
    'php-fpm -D' \
    'exec nginx -g "daemon off;"' \
    > /usr/local/bin/start.sh \
    && chmod +x /usr/local/bin/start.sh

# --------------------------------------------------
# 12. Production settings
# --------------------------------------------------
ENV CI_ENVIRONMENT=production

EXPOSE 3000

CMD ["/usr/local/bin/start.sh"]
