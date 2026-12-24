<?= "#!/usr/bin/env bash\n"; ?>

set -uo pipefail

if [[ $# -gt 0 && ! -f "$1" ]]; then
    echo "The database dump file '$1' does not exist."
    exit 1
fi

DBDUMP="${1:+$(realpath "$1")}"
DBSUDO="${DBSUDO:-$(whoami)}"
DBHOST="${DBHOST:-127.0.0.1}"

# These must match the values in phinx.php
DBUSER="<?= $project; ?>"
DBNAME="<?= $project; ?>"

# Ensures the migrations are run on the same host
export PHINX_DB_HOST="$DBHOST"

cd "$(dirname "$0")" || exit 1

function main {
    if command -v symfony > /dev/null; then
        stop_symfony_server
    fi

    # Install libraries
    if [[ -f package.json ]]; then
        install_js_packages
    fi

    install_php_packages

    # Create the databases
    drop_database "$DBNAME"
    drop_database "${DBNAME}_test"
    drop_database_user
    create_database_user
    create_database "$DBNAME"
    create_database "${DBNAME}_test"

    if [[ -d vendor/symfony/redis-messenger ]]; then
        delete_transports
    fi

    # Warmup caches
    delete_cache_files
    warmup_cache "dev"
    warmup_cache "test"

    CONSOLE_COMMANDS="$(php bin/console list --raw --env=dev)" || exit 1

    if has_command "tailwind:build"; then
        build_assets
    fi

    install_assets

    # Import database dump
    if [[ -n "$DBDUMP" ]]; then
        import_database
    fi

    # Migrate databases
    migrate_database "dev"
    migrate_database "test"

    if has_command "messenger:setup-transports"; then
        setup_transports
    fi

    if [[ -z "$DBDUMP" ]] && has_command "doctrine:fixtures:load"; then
        load_fixtures
    fi

    # Final cleanup
    delete_log_files
}

function stop_symfony_server {
    run_command symfony server:stop
}

function install_js_packages {
    run_command npm install --no-save --no-audit --no-fund --loglevel=error
}

function install_php_packages {
    run_command composer install --no-ansi --no-interaction --no-progress --no-scripts
}

function drop_database {
    run_command dropdb --if-exists --force --no-password --host="$DBHOST" --username="$DBSUDO" "$1"
}

function drop_database_user {
    run_command dropuser --if-exists --no-password --host="$DBHOST" --username="$DBSUDO" "$DBUSER"
}

function create_database_user {
    run_command createuser --no-password --host="$DBHOST" --username="$DBSUDO" --createdb --createrole --inherit --login --superuser "$DBUSER"
}

function create_database {
    run_command createdb --no-password --host="$DBHOST" --username="$DBUSER" --encoding="UTF-8" --owner="$DBUSER" "$1"
}

function delete_transports {
    run_command redis-cli del "$DBNAME.commands" "$DBNAME.events" "$DBNAME.failures"
}

function delete_cache_files {
    mkdir -p var

    # Keep the Tailwind binary so it isn't downloaded each time
    run_command find var -mindepth 1 -maxdepth 1 ! -name ".*" ! -name "tailwind" -exec rm -rf {} +
}

function warmup_cache {
    run_command php bin/console cache:warmup --no-interaction --env="$1"
}

function build_assets {
    run_command php bin/console tailwind:build --no-interaction --env=dev
}

function install_assets {
    run_command php bin/console assets:install public --no-interaction --env=dev
}

function import_database {
    run_command psql --no-psqlrc --quiet --no-password --set=ON_ERROR_STOP=1 --host="$DBHOST" --username="$DBUSER" --dbname="$DBNAME" --file="$DBDUMP"
}

function migrate_database {
    run_command php vendor/bin/phinx migrate --no-interaction --environment="$1"
}

function setup_transports {
    run_command php bin/console messenger:setup-transports --no-interaction --env=dev
}

function load_fixtures {
    run_command php bin/console doctrine:fixtures:load --append --no-interaction --env=dev
}

function delete_log_files {
    run_command rm -f var/log/*
}

function has_command {
    [[ "$CONSOLE_COMMANDS" == *"$1 "* ]]
}

function run_command {
    local name="${FUNCNAME[1]}"
    local separator
    local output

    # Pad the line to 60 characters with [SUCCESS] or [FAILURE]
    printf -v separator "%*s" "$((60 - ${#name} - 9))" ""

    echo -en "\033[36m${name}\033[0m ${separator// /.} "

    if ! output="$("$@" 2>&1)"; then
        echo -e "[\033[1m\033[31mFAILURE\033[0m]\n"
        echo -e "  \033[33m$*\033[0m\n"
        echo "$output"
        exit 1
    fi

    echo -e "[\033[32mSUCCESS\033[0m]"
}

main
