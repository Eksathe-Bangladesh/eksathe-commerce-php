# EKsathe Bangladesh – Project Rules

Stack: raw PHP 8.1+, MySQL via PDO, Bootstrap 5, vanilla JS. No frameworks.
UI language: Bangla (all labels, messages, validation errors). Currency: ৳.

Structure: root contains config/auth pages and schema; `includes/` contains auth,
encoding and shared header/footer; `marketplace/` contains marketplace pages,
shared helpers, local assets and base SQL; `migrations/` contains ordered schema
changes 001–011; `seed/` contains opt-in demo/repair tools; `tests/` contains CLI
tests; `assets/` contains shared local CSS/JS/fonts; user uploads are in
`uploads/marketplace/`; private backups belong under `storage/backups/`.

Existing tables: users, mp_products, mp_inquiries, mp_wholesale_requests,
mp_categories, mp_product_wholesale_pricing, mp_wholesale_rfqs,
mp_wholesale_quotes, mp_cart_items, mp_wishlist_items, addresses, orders,
order_items, order_status_history, mp_product_reviews,
mp_conversation_threads, mp_conversation_messages, mp_notifications,
mp_coupons, mp_coupon_redemptions, mp_order_coupon_discounts, audit_logs,
seed_demo_records, login_rate_limits, and mp_payment_transactions.

Reuse helpers; do not duplicate them. `config.php`: `db()`, `e()`,
`csrf_token()`, `verify_csrf()`, `current_user()`, `require_login()`,
`require_admin()`, `redirect()`. `includes/auth.php`: login rate limiting.
`includes/encoding.php`: `app_looks_garbled()` and repair detection.
`marketplace/helpers.php`: `mp_upload()`, `mp_categories()`,
`mp_require_seller()`, cart/wishlist helpers. `marketplace/order_helpers.php`:
checkout, coupon, order state and audit helpers.

Rules:
1. Never break or delete existing features or data.
2. Every schema change goes in migrations/NNN_name.sql, idempotent and safe to rerun.
3. All SQL uses PDO prepared statements. All output uses e(). All POST forms use CSRF.
4. Check role and ownership on every new page.
5. Use DB transactions for stock, orders, and money.
6. Log admin and money actions in audit_logs.
7. Match the existing code style and folder structure. Keep files small; put shared logic in includes/ or marketplace/lib/.
8. Never commit `config.local.php`, `.env`, private uploads or database backups.
9. Demo seeding is opt-in (`--seed`, `-IncludeDemoSeed`, or
   `APP_ALLOW_DEMO_SEED=1`). Never use demo credentials as production accounts.
10. After each task, list the files created/changed and exact test commands.
