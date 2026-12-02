#!/usr/bin/env bash
# Выгрузка базы и загруженных файлов в stdout. Общая для ночной копии на
# сервере (scripts/server/backup.sh) и копии на Яндекс Диск
# (scripts/server/rezerv-dump.sh). Подключать из /opt/tender-radar.

# База PostgreSQL, сжатая gzip.
dump_db() {
    docker compose exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' | gzip
}

# Файлы, которые не вернуть из ЕИС: шаблон КП, загруженный владельцем.
# Документацию и сметы тендеров приложение скачает заново — владелец решил
# 02.12.2026 их не копировать (1,4 ГБ при 4,4 ГБ свободных на Диске).
dump_files() {
    tar -C storage/app/private -czf - kp
}
