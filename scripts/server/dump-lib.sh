#!/usr/bin/env bash
# Выгрузка базы и загруженных файлов в stdout. Общая для ночной копии на
# сервере (scripts/server/backup.sh) и копии на Яндекс Диск
# (scripts/server/rezerv-dump.sh). Подключать из /opt/tender-radar.

# База PostgreSQL, сжатая gzip.
dump_db() {
    docker compose exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' | gzip
}

# Файлы, которые не вернуть из ЕИС: шаблон КП, загруженный владельцем, и
# вложения ещё не отправленных напоминаний владельцу (после отправки удаляются).
# Документацию и сметы тендеров приложение скачает заново — владелец решил
# 02.12.2026 их не копировать (1,4 ГБ при 4,4 ГБ свободных на Диске).
FILE_DIRS=(kp owner-messages)

# Есть ли что копировать (папки создаются при первой загрузке).
has_files() {
    local dir
    for dir in "${FILE_DIRS[@]}"; do
        [ -d "storage/app/private/$dir" ] && return 0
    done
    return 1
}

dump_files() {
    local dir existing=()
    for dir in "${FILE_DIRS[@]}"; do
        [ -d "storage/app/private/$dir" ] && existing+=("$dir")
    done
    tar -C storage/app/private -czf - "${existing[@]}"
}
