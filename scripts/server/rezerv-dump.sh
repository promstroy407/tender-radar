#!/usr/bin/env bash
# Копия Тендер-Радара для резерва на Яндекс Диске (репозиторий
# promstroy407/rezerv: /opt/rezerv/run.sh находит этот файл сам). Кладёт в
# папку $1 базу, .env и шаблон КП (без документации тендеров — её приложение
# скачает из ЕИС заново); шифрует и отправляет программа резерва.
# .env нужен именно этот: секреты из страницы настроек зашифрованы его APP_KEY.
set -euo pipefail

out="${1:?Укажите папку для копии}"
cd "$(dirname "$0")/../.."
# shellcheck source=scripts/server/dump-lib.sh
source scripts/server/dump-lib.sh

dump_db > "$out/db.sql.gz"
if [ -d storage/app/private/kp ]; then
    dump_files > "$out/files.tar.gz"
fi
cp .env "$out/env"
