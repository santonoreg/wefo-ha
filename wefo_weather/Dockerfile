FROM php:8.3-cli-alpine

# curl, pdo_sqlite, sqlite3, mbstring and openssl are already built into the official PHP image
COPY app /var/www/wefo
COPY run.sh /run.sh
RUN chmod a+x /run.sh

EXPOSE 8099
CMD ["/run.sh"]
