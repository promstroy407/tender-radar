#!/usr/bin/env bash
# Запускается таймером systemd от пользователя deploy.
# Если в ветке production появилась новая версия (а туда она попадает только
# после зелёного CI), обновляет код и выкладывает его.
set -euo pipefail

cd /opt/tender-radar

# Почтовый ящик сообщений владельцу от Claude (ветка soobshcheniya): только данные —
# тексты и вложения; приложение заносит их в очередь (owner-messages:import).
# Сбой ящика не мешает выкладке.
sync_owner_inbox() {
    git fetch --quiet origin soobshcheniya || return 0
    rm -rf .owner-inbox.new
    mkdir -p .owner-inbox.new
    git archive FETCH_HEAD inbox | tar -x -C .owner-inbox.new
    rm -rf .owner-inbox
    mv .owner-inbox.new .owner-inbox
}
sync_owner_inbox 2>/dev/null || echo "Ящик сообщений владельцу не обновлён"

git fetch --quiet origin production

LOCAL="$(git rev-parse HEAD)"
REMOTE="$(git rev-parse origin/production)"
MARKER=storage/app/.deployed-revision

if [ "${LOCAL}" = "${REMOTE}" ] && [ "$(cat "${MARKER}" 2>/dev/null)" = "${REMOTE}" ]; then
    exit 0
fi

echo "Новая версия: ${REMOTE}"
git reset --quiet --hard "${REMOTE}"

bash scripts/server/deploy.sh

echo "${REMOTE}" > "${MARKER}"
