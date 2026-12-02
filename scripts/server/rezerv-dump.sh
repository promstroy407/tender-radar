#!/usr/bin/env bash
# Копия Тендер-Радара для резерва на Яндекс Диске (репозиторий
# promstroy407/rezerv: /opt/rezerv/run.sh находит этот файл сам). Кладёт в
# папку $1 базу, загруженные файлы и .env; шифрует и отправляет программа резерва.
# .env нужен именно этот: секреты из страницы настроек зашифрованы его APP_KEY.
set -euo pipefail

out="${1:?Укажите папку для копии}"
cd "$(dirname "$0")/../.."
# shellcheck source=scripts/server/dump-lib.sh
source scripts/server/dump-lib.sh

dump_db > "$out/db.sql.gz"
dump_files > "$out/files.tar.gz"
cp .env "$out/env"
