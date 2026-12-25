# Debian 13 has PHP 8.4 ready-made, so nothing is compiled and the first start is quick.
FROM mcr.microsoft.com/devcontainers/base:trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends composer unzip php-cli php-curl php-intl php-mbstring php-sqlite3 php-xml php-zip \
    && rm -rf /var/lib/apt/lists/*
