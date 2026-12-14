# 后台后端 saas-admin-api —— Laravel 9 + nginx + php-fpm，多阶段构建

# 阶段1：composer 安装依赖（只拷 composer 文件，利用缓存）
# 用 php:8.2-cli-alpine 与运行阶段保持一致（避免 composer:2 漂移到 8.3/8.4），
# 并补齐 gd/bcmath/pdo_mysql 等扩展，否则 composer install 会因缺 ext-gd 失败。
FROM php:8.2-cli-alpine AS vendor
RUN apk add --no-cache git unzip libpng-dev libjpeg-turbo-dev freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql bcmath gd opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --prefer-dist --optimize-autoloader

# 阶段2：运行环境（php-fpm + nginx，用 supervisord 同时拉起）
FROM php:8.2-fpm-alpine
RUN apk add --no-cache nginx supervisor \
        libpng-dev libjpeg-turbo-dev freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql bcmath gd opcache

WORKDIR /var/www
COPY . .
COPY --from=vendor /app/vendor ./vendor

# storage / cache 目录写权限
RUN chown -R www-data:www-data storage bootstrap/cache

# nginx + supervisord 配置
COPY nginx.conf /etc/nginx/http.d/default.conf
COPY supervisord.conf /etc/supervisor/conf.d/supervisord.conf

EXPOSE 80
CMD ["/usr/bin/supervisord", "-n", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
