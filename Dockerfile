FROM php:8.2-apache

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Copy application files to Apache web root
COPY inventory-management-system/ /var/www/html/

# Ensure uploaded item images directory is writable by Apache
RUN mkdir -p /var/www/html/data/item_images \
    && chown -R www-data:www-data /var/www/html/data

# Configure Apache to listen on Render's dynamic $PORT (defaults to 80 locally)
CMD sh -c "sed -i \"s/Listen 80/Listen ${PORT:-80}/g\" /etc/apache2/ports.conf && sed -i \"s/:80/:${PORT:-80}/g\" /etc/apache2/sites-available/000-default.conf && apache2-foreground"
