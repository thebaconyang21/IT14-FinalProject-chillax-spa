#!/bin/sh
set -e

if [ ! -f .env ]; then
  cp .env.example .env
fi

if ! grep -q "^APP_KEY=base64" .env; then
  php artisan key:generate --force
fi

echo "Waiting for the database..."
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); } catch (Exception $e) { exit(1); }'; do
  sleep 2
done

php artisan migrate --force --seed
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload