#!/bin/sh

if ! git pull origin deploy --no-edit --no-rebase; then
  echo "Not finished pulling"
  exit 1
fi
echo "Pulling Complete"

set -e

# Cached config lists service providers. Clear it first, or removing a package breaks artisan.
rm -f bootstrap/cache/*.php

composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize
