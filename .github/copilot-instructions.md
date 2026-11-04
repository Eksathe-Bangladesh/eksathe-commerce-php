# EKsathe Bangladesh – Project Rules

Stack: raw PHP 8.1, MySQL via PDO, Bootstrap 5, vanilla JS. No frameworks.
UI language: Bangla (all labels, messages, validation errors). Currency: ৳.

Existing helpers (reuse, never duplicate): config.php → db(), e(), csrf_token(),
verify_csrf(), current_user(), require_login(), redirect(); marketplace/helpers.php →
mp_upload(), mp_categories(), mp_require_seller().

Existing tables: users, mp_products, mp_inquiries, mp_wholesale_requests.

Rules:
1. Never break or delete existing features or data.
2. Every schema change goes in migrations/NNN_name.sql, idempotent (CREATE TABLE IF NOT EXISTS, safe ALTER).
3. All SQL uses PDO prepared statements. All output uses e(). All POST forms use CSRF.
4. Check role and ownership on every new page.
5. Use DB transactions for stock, orders, and money.
6. Log admin and money actions in audit_logs.
7. Match the existing code style and folder structure. Keep files small; put shared logic in includes/ or marketplace/lib/.
8. After each task, list the files created/changed and how to test.