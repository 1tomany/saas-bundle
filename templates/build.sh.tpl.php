<?= "#!/usr/bin/env bash\n"; ?>

set -euo pipefail

cd "$(dirname "$0")"

# Install libraries
if [[ -f package.json ]]; then
    npm install --no-save --no-audit --no-fund
fi

composer install --no-interaction --no-progress --no-scripts

# Recreate the databases and build the application
exec php bin/console saas:build "$@"
