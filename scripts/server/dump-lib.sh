#!/usr/bin/env bash
# Выгрузка базы и загруженных файлов в stdout. Общая для ночной копии на
# сервере (scripts/server/backup.sh) и копии на Яндекс Диск
# (scripts/server/rezerv-dump.sh). Подключать из /opt/tender-radar.

# База PostgreSQL, сжатая gzip.
dump_db() {
    docker compose exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' | gzip
}

# Загруженные файлы (шаблон КП, сметы, документация тендеров) — tar.gz storage/app.
dump_files() {
    tar -C storage -czf - app
}
