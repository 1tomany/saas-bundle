#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"

if [[ -f package.json ]]; then
    npm install --no-save --no-audit --no-fund
fi

composer install --no-interaction --no-progress --no-scripts
exec php bin/console saas:build "$@"
