FROM php:8.3-apache

ARG HOST_UID=1000
ARG HOST_GID=1000

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libicu-dev \
    libzip-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libwebp-dev \
    libxml2-dev \
    default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mysqli \
        intl \
        gd \
        zip \
        exif \
        opcache \
    && a2enmod rewrite headers expires deflate \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Align www-data with host UID/GID for clean Linux bind-mount ownership
RUN groupmod -g ${HOST_GID} www-data \
    && usermod -u ${HOST_UID} -g ${HOST_GID} www-data

COPY docker/apache/vhost.conf /etc/apache2/sites-available/000-default.conf

RUN { \
    echo 'memory_limit = 512M'; \
    echo 'max_execution_time = 240'; \
    echo 'max_input_vars = 2000'; \
    echo 'upload_max_filesize = 64M'; \
    echo 'post_max_size = 64M'; \
    echo 'expose_php = Off'; \
    echo 'display_errors = Off'; \
} > /usr/local/etc/php/conf.d/typo3.ini

WORKDIR /var/www/html
