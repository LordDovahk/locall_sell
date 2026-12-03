FROM php:8.2-apache

# Instalar extensiones necesarias para MySQL y habilitar mod_rewrite / headers
RUN docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers

# Apuntar Apache a /var/www/html/public y permitir .htaccess (AllowOverride All)
RUN sed -i 's|/var/www/html|/var/www/html/public|g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html/public>\n\tOptions -Indexes +FollowSymLinks\n\tAllowOverride All\n\tRequire all granted\n</Directory>\n' > /etc/apache2/conf-available/locall-sell.conf \
    && a2enconf locall-sell

# Copiar codigo de la aplicacion
WORKDIR /var/www/html
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80

# Adaptar puerto dinamico ($PORT en Render/Railway) e iniciar Apache
CMD ["sh", "-c", "sed -i \"s/80/${PORT:-80}/g\" /etc/apache2/sites-available/000-default.conf /etc/apache2/ports.conf && apache2-foreground"]