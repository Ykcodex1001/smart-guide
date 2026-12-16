# Smart Furniture server: Laravel API + 3D viewer, Python design engine,
# scan finishing, and (optional) Blender for realistic photos.
FROM public.ecr.aws/docker/library/php:8.3-cli-bookworm

ARG WITH_RENDER=1
ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=1 \
    PHP_INI_SCAN_DIR=:/srv/app/backend/php

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
        python3 python3-venv python3-pip default-mysql-client \
        libgl1 libglib2.0-0 libxi6 libxrender1 libxkbcommon0 libsm6 \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip gd bcmath pcntl \
    && rm -rf /var/lib/apt/lists/*
COPY --from=public.ecr.aws/docker/library/composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /srv/app
# Python: scan finishing (+ experimental local reconstruction) and, optionally, Blender.
COPY scan-processing/requirements.txt scan-processing/requirements.txt
RUN python3 -m venv scan-processing/.venv \
    && scan-processing/.venv/bin/pip install --no-cache-dir -r scan-processing/requirements.txt
RUN if [ "$WITH_RENDER" = "1" ]; then python3 -m venv /opt/blender-venv \
    && /opt/blender-venv/bin/pip install --no-cache-dir "bpy==5.0.*"; fi

COPY backend/composer.json backend/composer.lock backend/
RUN cd backend && composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN cd backend && composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod +x /srv/app/docker/entrypoint.sh

WORKDIR /srv/app/backend
EXPOSE 8000
ENTRYPOINT ["/srv/app/docker/entrypoint.sh"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
