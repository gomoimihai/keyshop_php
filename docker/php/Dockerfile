# Alpine's own PHP packages, not the official php image: ext-grpc (needed by the Temporal
# client) comes prebuilt here, and compiling it takes many minutes and gigabytes of memory.
FROM alpine:3.24

RUN apk add --no-cache \
        php85 php85-fpm php85-phar php85-openssl php85-curl php85-mbstring php85-dom \
        php85-xml php85-xmlwriter php85-simplexml php85-tokenizer php85-ctype php85-iconv \
        php85-intl php85-pcntl php85-posix php85-sockets php85-sodium php85-session php85-pdo_pgsql php85-pdo_sqlite \
        php85-pecl-redis php85-pecl-grpc php85-pecl-protobuf \
    && ln -sf /usr/bin/php85 /usr/bin/php

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
# RoadRunner is a Go program that connects to Temporal and passes the work to PHP processes.
COPY --from=ghcr.io/roadrunner-server/roadrunner:3.5.1 /usr/bin/rr /usr/local/bin/rr
COPY php.ini /etc/php85/conf.d/99-keyshop.ini
COPY www.conf /etc/php85/php-fpm.d/www.conf

# Files written to the bind mount (vendor/, var/) belong to this user. On Linux it must
# match the host user, so CI passes its own id.
ARG APP_UID=1000
RUN adduser -D -u "${APP_UID}" app
USER app
WORKDIR /app

CMD ["php-fpm85", "--nodaemonize"]
