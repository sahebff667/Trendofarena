FROM php:8.3-apache
ENV PORT=10000
COPY index.html otp.php favicon.png sitemap.xml /var/www/html/
CMD sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf && sed -i "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf && apache2-foreground
