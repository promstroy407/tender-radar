#!/usr/bin/env bash
# Сообщение, файл или напоминание владельцу в Telegram — для Claude из любого чата.
# Кладёт inbox/<id>.json (и вложение в inbox/files/) в ветку soobshcheniya; сервер
# Тендер-Радара забирает её при проверке обновлений (раз в 2 минуты) и отправляет ботом.
#
#   scripts/claude/to-owner.sh "Текст" [--at 2026-12-05T09:30:00+03:00] [--file путь] [--name "Имя.pdf"]
#   scripts/claude/to-owner.sh --cancel <id>
#
# Время — ISO 8601 с часовым поясом; без --at — сразу. Файл — до 45 МБ.
set -euo pipefail

REPO="https://github.com/promstroy407/tender-radar.git"
BRANCH=soobshcheniya
text="" at="" file="" name="" cancel=""
while [ $# -gt 0 ]; do
    case "$1" in
        --at) at="$2"; shift 2 ;;
        --file) file="$2"; shift 2 ;;
        --name) name="$2"; shift 2 ;;
        --cancel) cancel="$2"; shift 2 ;;
        *) text="$1"; shift ;;
    esac
done
if [ -z "$text" ] && [ -z "$file" ] && [ -z "$cancel" ]; then
    echo "Нужен текст, --file или --cancel" >&2
    exit 1
fi
if [ -n "$file" ] && [ ! -f "$file" ]; then
    echo "Файл не найден: $file" >&2
    exit 1
fi

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
if git ls-remote --exit-code --heads "$REPO" "$BRANCH" >/dev/null 2>&1; then
    git clone --quiet --depth 1 --branch "$BRANCH" "$REPO" "$work/r"
else
    git init --quiet "$work/r"
    git -C "$work/r" checkout --quiet --orphan "$BRANCH"
    git -C "$work/r" remote add origin "$REPO"
fi
cd "$work/r"
mkdir -p inbox/files

id="$(TZ=Europe/Moscow date +%Y%m%d-%H%M%S)-$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"
export TEXT="$text" AT="$at" NAME="$name" CANCEL="$cancel" STORED=""
if [ -n "$file" ]; then
    ext="${file##*.}"
    STORED="files/${id}.${ext}"
    cp "$file" "inbox/$STORED"
    [ -n "$name" ] || name="$(basename "$file")"
    # Без расширения Telegram показывает файл «непонятным» — дописываем расширение исходника.
    case "$name" in
        *."$ext") ;;
        *) name="${name}.${ext}" ;;
    esac
    export NAME="$name"
fi
export STORED
python3 - "inbox/${id}.json" <<'PY'
import json, os, sys
e = os.environ
data = {'cancel': e['CANCEL']} if e['CANCEL'] else {
    k: v for k, v in {'text': e['TEXT'] or None, 'send_at': e['AT'] or None,
                      'file': e['STORED'] or None, 'file_name': e['NAME'] or None}.items() if v}
json.dump(data, open(sys.argv[1], 'w', encoding='utf-8'), ensure_ascii=False)
PY
git add inbox
git -c user.name="Claude" -c user.email="noreply@anthropic.com" commit --quiet -m "Сообщение владельцу ${id}"
git push --quiet origin "$BRANCH"
echo "Поставлено: ${id}"
