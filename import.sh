#!/usr/bin/env sh
set -eu

MYSQL_USER="${MYSQL_USER:-root}"
MYSQL_DATABASE="${MYSQL_DATABASE:-eksathe_bangladesh}"
MYSQL_BIN="${MYSQL_BIN:-mysql}"
MYSQL_LOGIN_PATH="${MYSQL_LOGIN_PATH:-}"

case "$MYSQL_DATABASE" in
    ''|*[!A-Za-z0-9_]*)
        printf '%s\n' 'MYSQL_DATABASE must contain only ASCII letters, numbers, and underscores.' >&2
        exit 2
        ;;
esac

run_mysql() {
    if [ -n "$MYSQL_LOGIN_PATH" ]; then
        "$MYSQL_BIN" --login-path="$MYSQL_LOGIN_PATH" --default-character-set=utf8mb4 -u "$MYSQL_USER" "$@"
    else
        "$MYSQL_BIN" --default-character-set=utf8mb4 -u "$MYSQL_USER" "$@"
    fi
}

run_mysql -e "CREATE DATABASE IF NOT EXISTS \`$MYSQL_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
run_mysql "$MYSQL_DATABASE" -e "source schema.sql"

for sql_file in \
    marketplace/database-marketplace.sql \
    marketplace/upgrade-wholesale-visibility.sql \
    migrations/001_cart_wishlist.sql \
    migrations/002_orders_checkout.sql \
    migrations/003_wholesale_rfq_pricing.sql \
    migrations/004_reviews_messaging_notifications.sql \
    migrations/005_admin_coupons_categories.sql \
    migrations/006_audit_log_compat.sql \
    migrations/007_inquiry_rate_limit_index.sql \
    migrations/008_demo_seed_tracking.sql \
    migrations/009_utf8mb4_charset.sql \
    migrations/010_auth_and_payment_safety.sql \
    migrations/011_marketplace_query_indexes.sql
do
    run_mysql "$MYSQL_DATABASE" -e "source $sql_file"
done

if [ "${APP_ALLOW_DEMO_SEED:-0}" = "1" ]; then
    run_mysql "$MYSQL_DATABASE" -e "source seed/seed_demo.sql"
fi

printf '%s\n' 'Database SQL import completed.'
