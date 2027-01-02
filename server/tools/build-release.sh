#!/usr/bin/env bash
# Puts together the folder the test site serves: the built web app, the PHP
# API and its libraries. The host only copies files, so everything is ready
# here. Needs `npm ci` and composer.
#
#   server/tools/build-release.sh <empty folder>
set -euo pipefail
out="$(mkdir -p "$1" && cd "$1" && pwd)"
cd "$(dirname "$0")/../.."
[ -z "$(ls -A "${out}")" ] || { echo "${out} is not empty" >&2; exit 1; }

VITE_API_BASE_URL=/api npm run build -w web_app
cp -r web_app/dist/. "${out}/"
find "${out}" -name '*.map' -delete

mkdir "${out}/app"
mkdir "${out}/app/tools"
cp server/tools/copy-live.php "${out}/app/tools/"
cp -r server/src server/data server/migrations server/composer.json server/composer.lock "${out}/app/"
composer install --working-dir="${out}/app" --no-dev --no-interaction --no-progress --classmap-authoritative
rm "${out}/app/composer.json" "${out}/app/composer.lock"
echo 'Require all denied' > "${out}/app/.htaccess"

cp server/public/index.php "${out}/api.php"
cp server/release/test-site.htaccess "${out}/.htaccess"
