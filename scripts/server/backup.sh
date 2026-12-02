#!/usr/bin/env bash
# Ночная копия базы на этом же сервере: /opt/backups/db-ГГГГ-ММ-ДД.sql.gz,
# 14 дней (cron, см. setup.sh). Защищает от ошибки в данных, но не от потери
# сервера: наружу, на Яндекс Диск, копию каждую ночь отправляет программа
# резерва через scripts/server/rezerv-dump.sh.
set -euo pipefail

cd "$(dirname "$0")/../.."
# shellcheck source=scripts/server/dump-lib.sh
source scripts/server/dump-lib.sh

dump_db > "/opt/backups/db-$(date +%F).sql.gz"
find /opt/backups -name 'db-*.sql.gz' -mtime +14 -delete
