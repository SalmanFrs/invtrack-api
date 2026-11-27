FROM php:8.3-apache

# Install system dependencies & PHP extensions for PostgreSQL + Laravel
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libpq-dev \
    libzip-dev \
    && docker-php-ext-install pdo pdo_pgsql pgsql zip bcmath opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Enable Apache mod_rewrite, set DocumentRoot to /public, and use port 7860 (HF Spaces)
RUN a2enmod rewrite
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -i 's/Listen 80/Listen 7860/g' /etc/apache2/ports.conf \
    && sed -i 's/:80/:7860/g' /etc/apache2/sites-available/000-default.conf

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

# Install PHP dependencies (production only)
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Adjust permissions for non-root execution on Hugging Face Spaces
RUN chmod -R 777 storage bootstrap/cache /var/run/apache2 /var/log/apache2 /var/lock/apache2 \
    && chmod +x /var/www/html/docker-entrypoint.sh

EXPOSE 7860
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]