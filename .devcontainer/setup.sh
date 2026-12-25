#!/usr/bin/env bash
# Prepares the site inside GitHub Codespaces. On your own computer use: composer start
set -euo pipefail

composer install --no-interaction --prefer-dist --no-progress
composer prepare-site

# The browser reaches a codespace at its own https address, not at localhost.
if [ -n "${CODESPACE_NAME:-}" ]; then
    url="https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
    grep -q '^APP_PUBLIC_URL=' .env || printf '\nAPP_PUBLIC_URL=%s\n' "$url" >> .env
fi
