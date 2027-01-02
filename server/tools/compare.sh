#!/usr/bin/env bash
# Starts the Node API and the PHP API on two empty databases, sends both the
# same requests, and fails if any answer differs. Then it copies everything Node
# holds with copy-live.php and reads that copy through PHP. Needs `npm ci`,
# `composer install`, and a MariaDB user that may create databases:
#
#   MYSQL_PORT=3306 MYSQL_USER=root MYSQL_PASSWORD=... server/tools/compare.sh
set -euo pipefail
cd "$(dirname "$0")/../.."

export MYSQL_HOST="${MYSQL_HOST:-127.0.0.1}" MYSQL_PORT="${MYSQL_PORT:-3306}" MYSQL_SSL=false
export YVP_APP_KEY=compare-key YVP_API_BASE_URL=http://127.0.0.1:8003
export MYSQL_USER MYSQL_PASSWORD CHAT_PUBLIC_WEB_ORIGIN=https://web.example.test
scratch="$(mktemp -d)"
pids=()
trap 'kill "${pids[@]}" 2>/dev/null || true; rm -rf "${scratch}"' EXIT

php -r '
  $db = new PDO(sprintf("mysql:host=%s;port=%d", getenv("MYSQL_HOST"), getenv("MYSQL_PORT")), getenv("MYSQL_USER"), getenv("MYSQL_PASSWORD"));
  foreach (["chat_compare_node_test", "chat_compare_php_test", "chat_compare_copy_test"] as $name) {
      $db->exec("DROP DATABASE IF EXISTS {$name}");
      $db->exec("CREATE DATABASE {$name} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
  }'

node server/tools/fake-bible.mjs 8003 &
pids+=($!)
MYSQL_DATABASE=chat_compare_node_test DATABASE_PATH="${scratch}/chat.sqlite" PORT=8001 \
  node_modules/.bin/tsx api/src/index.ts >"${scratch}/node.log" 2>&1 &
pids+=($!)
MYSQL_DATABASE=chat_compare_php_test PHP_CLI_SERVER_WORKERS=4 \
  php -S 127.0.0.1:8002 server/public/index.php >"${scratch}/php.log" 2>&1 &
pids+=($!)

for port in 8001 8002; do
  if ! curl -sf --retry 30 --retry-delay 1 --retry-connrefused -o /dev/null "http://127.0.0.1:${port}/api/health/ready"; then
    tail -20 "${scratch}"/*.log
    exit 1
  fi
done
node server/tools/compare.mjs http://127.0.0.1:8001 http://127.0.0.1:8002 "${scratch}/cookies.json"

# Sharing needs a confirmed address, and there is no mail here to confirm one.
php -r '
  $db = new PDO(sprintf("mysql:host=%s;port=%d;dbname=chat_compare_node_test", getenv("MYSQL_HOST"), getenv("MYSQL_PORT")), getenv("MYSQL_USER"), getenv("MYSQL_PASSWORD"));
  $db->exec("UPDATE users SET email_verified_at = UTC_TIMESTAMP() WHERE registered_at IS NOT NULL");'
node server/tools/compare-copy.mjs fill http://127.0.0.1:8001 "${scratch}/cookies.json"
for side in node copy; do
  printf 'MYSQL_HOST=%s\nMYSQL_PORT=%s\nMYSQL_USER=%s\nMYSQL_PASSWORD=%s\nMYSQL_DATABASE=chat_compare_%s_test\n' \
    "${MYSQL_HOST}" "${MYSQL_PORT}" "${MYSQL_USER}" "${MYSQL_PASSWORD}" "${side}" >"${scratch}/${side}.env"
done
php server/tools/copy-live.php "${scratch}/chat.sqlite" "${scratch}/node.env" "${scratch}/copy.env"
MYSQL_DATABASE=chat_compare_copy_test php -S 127.0.0.1:8004 server/public/index.php >"${scratch}/copy.log" 2>&1 &
pids+=($!)
curl -sf --retry 30 --retry-delay 1 --retry-connrefused -o /dev/null http://127.0.0.1:8004/api/health/ready
node server/tools/compare-copy.mjs read http://127.0.0.1:8001 "${scratch}/cookies.json" http://127.0.0.1:8004
