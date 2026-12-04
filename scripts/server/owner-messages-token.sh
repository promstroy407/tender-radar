#!/usr/bin/env bash
# Токен для сообщений и напоминаний от Claude: записывает OWNER_MESSAGES_TOKEN в .env,
# присылает его владельцу ботом и перезапускает контейнеры, чтобы они его увидели.
# Запуск из веб-консоли (без символов с Shift): bash /opt/tender-radar/scripts/server/owner-messages-token.sh
# Заменить существующий: bash /opt/tender-radar/scripts/server/owner-messages-token.sh --force
set -euo pipefail

cd /opt/tender-radar

docker compose run --rm --no-deps app php artisan owner-messages:token "$@"
docker compose up -d
