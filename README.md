# একসাথে কেনাবেচা ও পাইকারি

Raw PHP ও MySQL দিয়ে তৈরি কেনাবেচা মার্কেটপ্লেস এবং পাইকারি ও সরবরাহ চেইন ব্যবস্থা। এতে PDO, Bootstrap 5 এবং সাধারণ JavaScript ব্যবহার করা হয়েছে।

## সুবিধাসমূহ
- পণ্য দেখা, নাম/বিক্রেতা/এলাকা খোঁজা, ক্যাটাগরি ও দামসীমা filter এবং জনপ্রিয়/নতুন/দামের ক্রমে সাজানো
- হোমপেজে জনপ্রিয় ক্যাটাগরি, আগ্রহভিত্তিক পণ্য, সক্রিয় সরবরাহকারী, কুপন, প্রকাশিত পাইকারি সুযোগ এবং নিরাপদ কেনাবেচার তথ্য
- লগইন করা ক্রেতার কার্ট, পছন্দের তালিকা ও অর্ডারের ক্যাটাগরি থেকে প্রাসঙ্গিক পণ্যের সুপারিশ
- JPG, PNG অথবা WEBP ছবি দিয়ে পণ্যের বিজ্ঞাপন তৈরি; সর্বোচ্চ ৩ এমবি
- পণ্যের বিষয়ে আগ্রহ জানানো ও নিজের পাঠানো ইনকোয়ারি দেখা
- বিক্রেতার বিজ্ঞাপন সম্পাদনা, মজুত ও পাইকারি দাম হালনাগাদ; মূল পণ্যের তথ্য বদলালে পুনরায় প্রশাসনিক যাচাই
- ক্রেতা ও বিক্রেতার কার্যক্রমের সারাংশসহ ব্যক্তিগত ড্যাশবোর্ড
- কার্টে পণ্য রাখা এবং পছন্দের তালিকা সংরক্ষণ
- ডেলিভারির ঠিকানা, ক্যাশ অন ডেলিভারি অথবা বিকাশ Send Money (TrxID জমা ও অ্যাডমিন যাচাই) দিয়ে অর্ডার
- স্টক নিয়ন্ত্রণ, অর্ডারের অবস্থা, বিক্রেতা/অ্যাডমিন পরিচালনা এবং প্রিন্টযোগ্য ইনভয়েস
- পাইকারি MOQ, ৫০+/২০০+/৫০০+ স্বয়ংক্রিয় মূল্য, RFQ/quotation তুলনা এবং গ্রহণে stock-backed অর্ডার
- সম্পন্ন অর্ডারের যাচাইকৃত পণ্য-মতামত, বিক্রেতার উত্তর, পণ্য/অর্ডারভিত্তিক বার্তা এবং নোটিফিকেশন
- Chart.js অ্যাডমিন ড্যাশবোর্ড, ব্যবহারকারী/ক্যাটাগরি/কুপন পরিচালনা এবং filter করা অর্ডার CSV
- পাইকারি ক্রয় অথবা সরবরাহের অনুরোধ জমা দেওয়া
- বিজ্ঞাপন যাচাই এবং পাইকারি অনুরোধ পর্যবেক্ষণের প্রশাসনিক পৃষ্ঠা
- নিবন্ধন, প্রবেশ, CSRF সুরক্ষা এবং সেশন ব্যবস্থাপনা
- প্রথমবার চালালে ছয়টি নমুনা পণ্য এবং দুটি নমুনা পাইকারি অনুরোধ
- ৬০টি demo বিজ্ঞাপনে পণ্যভিত্তিক নমুনা ছবি; নতুন বিজ্ঞাপনে বিক্রেতার বাস্তব ছবি বাধ্যতামূলক

## প্রয়োজনীয় উপকরণ
- PHP 8.1 বা পরবর্তী সংস্করণ
- MySQL 8 অথবা সামঞ্জস্যপূর্ণ MariaDB
- PHP-এর `pdo_mysql` এবং `mbstring` এক্সটেনশন
- Apache/Nginx অথবা PHP-এর স্থানীয় সার্ভার

## স্থানীয়ভাবে চালু করা
1. MySQL ও PHP-এর XAMPP service চালু করে PowerShell-এ প্রকল্পের root folder-এ যান। UTF-8 নিরাপদে সব SQL সঠিক ক্রমে আমদানির সুপারিশকৃত উপায়:
   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\import.ps1
   ```
   এটি `schema.sql`, `marketplace/database-marketplace.sql`, `marketplace/upgrade-wholesale-visibility.sql`, এরপর migration `001` থেকে `011` চালায়। কোনো password থাকলে একবার `mysql_config_editor set --login-path=eksathe --host=localhost --user=root --password` চালিয়ে নিন, তারপর `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\import.ps1 -LoginPath eksathe` ব্যবহার করুন। ডেমো অ্যাকাউন্ট/ডেটা স্পষ্টভাবে চাইলে তবেই `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\import.ps1 -IncludeDemoSeed` চালান। Bypass শুধু এই import process-এর জন্য; Windows-এর execution policy স্থায়ীভাবে বদলায় না।
2. প্রতিটি SQL ফাইল আলাদাভাবে আমদানির প্রয়োজন হলে, PowerShell-এ XAMPP MySQL executable ব্যবহার করুন; প্রতিটি `source` একইভাবে utf8mb4 character set-এ চলে:
   ```powershell
   $mysql = 'C:\xampp\mysql\bin\mysql.exe'
   & $mysql --default-character-set=utf8mb4 -u root -e "CREATE DATABASE IF NOT EXISTS eksathe_bangladesh CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source schema.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source marketplace/database-marketplace.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source marketplace/upgrade-wholesale-visibility.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/001_cart_wishlist.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/002_orders_checkout.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/003_wholesale_rfq_pricing.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/004_reviews_messaging_notifications.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/005_admin_coupons_categories.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/006_audit_log_compat.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/007_inquiry_rate_limit_index.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/008_demo_seed_tracking.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/009_utf8mb4_charset.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/010_auth_and_payment_safety.sql"
   & $mysql --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source migrations/011_marketplace_query_indexes.sql"
   ```
   সব command-এ `--default-character-set=utf8mb4` রাখুন; SQL কখনো pipe বা output redirection দিয়ে পাঠাবেন না। এই তালিকায় demo account seed নেই।
3. DB credentials, payment নম্বর, URL ও environment settings `config.php`-তে নয়, `config.local.php` অথবা environment variable-এ দিন। শুরুতে `config.example.php` কপি করে `config.local.php` বানিয়ে নিজের সেটিংস বসান; এই local file git-এ track হয় না। বিকাশ/নগদ নম্বর না দিলে সেই payment method checkout-এ বন্ধ থাকবে। bKash/Nagad manual payment অ্যাডমিন যাচাই করেন; স্বয়ংক্রিয় gateway/API যুক্ত নয়।
4. ছবি আপলোডের জন্য PHP-কে `uploads/marketplace/` ফোল্ডারে লেখার অনুমতি দিন।
   Apache-এ `uploads/.htaccess` PHP execution বন্ধ করে; Nginx-এ `/storage/` পুরোপুরি বন্ধ এবং upload-এর PHP extension deny করুন:
   ```nginx
   location ^~ /storage/ { deny all; }
   location ~* ^/uploads/.*\.(php[0-9]?|phtml|phar)$ { deny all; }
   ```
   নমুনা ক্যাটাগরি ও demo পণ্যের ছবির একমাত্র উৎস `marketplace/assets/product-images/`। ছবির উৎস, আলোকচিত্রী ও লাইসেন্সের তথ্য `marketplace/assets/product-images/listings/`-এর ক্রেডিট ফাইলগুলোতে আছে।
5. প্রকল্পের ফোল্ডার থেকে স্থানীয় সার্ভার চালু করুন:
   ```bash
   C:\xampp\php\php.exe -S 127.0.0.1:8000 dev-router.php
   ```
6. ব্রাউজারে `http://127.0.0.1:8000` খুলুন।

নতুন migration-গুলোতে `CREATE TABLE IF NOT EXISTS` ব্যবহার করা হয়েছে। এগুলো আমদানি করলে আগে থেকে থাকা তথ্য মুছে যায় না। পুরোনো সেবা-সংক্রান্ত ছক থাকলে সেগুলোও স্বয়ংক্রিয়ভাবে মোছা হবে না। নমুনা বিক্রেতা স্থগিত অ্যাকাউন্ট; সে প্রবেশ করতে পারে না, কিন্তু তার নমুনা পণ্যগুলো দেখা যায়।

`marketplace/upgrade-wholesale-visibility.sql` idempotent-ভাবে চালানো যায়; নতুন wholesale অনুরোধ মালিক সম্মতি না দেওয়া পর্যন্ত ব্যক্তিগত থাকে।

## ডেমো মার্কেটপ্লেস ডেটা
বাংলাদেশি demo account, পণ্য, inquiry ও wholesale request তৈরি করতে migration 008-এর পর চালান:

```bash
C:\xampp\php\php.exe seed\seed_demo.php --seed
```

সব demo account-এর পাসওয়ার্ড `Demo@12345678`; super admin হলো `admin@eksathe.test`। আটটি seller ও দশটি buyer-এর ঠিকানা/ইমেইল, reset এবং SQL import-এর নিয়ম [seed/README_BN.md](seed/README_BN.md)-এ আছে। Seed script কেবল `--seed` বা `APP_ALLOW_DEMO_SEED=1` দিয়ে চালানো যায় এবং bundled sample image-ই ব্যবহার করে; আলাদা upload copy তৈরি করে না।

## প্রথম প্রশাসক তৈরি
নিবন্ধনে নতুন অ্যাকাউন্ট সক্রিয় সাধারণ ব্যবহারকারী হিসেবে তৈরি হয়; পণ্যের বিজ্ঞাপন প্রকাশের আগে প্রশাসনিক যাচাই হয়। প্রথম প্রশাসক তৈরি করতে MySQL-এ চালান:

```sql
UPDATE users
SET role = 'super_admin', status = 'active'
WHERE email = 'your-admin-email@example.com';
```

`your-admin-email@example.com`-এর জায়গায় নিবন্ধিত ইমেইল লিখুন। উন্মুক্ত প্রশাসক-তৈরির পৃষ্ঠা প্রকাশ করবেন না।

## প্রকাশের আগে
- `config.local.php` অথবা environment variable-এ সঠিক সংযোগের তথ্য দিন; `config.php` সম্পাদনা করবেন না।
- কার্ট/উইশলিস্ট ও অর্ডারের জন্য `migrations/001_cart_wishlist.sql` এবং `migrations/002_orders_checkout.sql` ক্রমানুসারে চালান।
- পাইকারি pricing/RFQ workflow চালু করতে `migrations/003_wholesale_rfq_pricing.sql` চালান। Seller পণ্যের MOQ/tier `marketplace/wholesale-pricing.php`-এ নির্ধারণ করেন; buyer quotation গ্রহণ করলে stock transaction-এ কমিয়ে অর্ডার তৈরি হয়।
- যাচাইকৃত review, buyer-seller messaging এবং notification চালু করতে `migrations/004_reviews_messaging_notifications.sql` চালান। মতামত কেবল completed order-এর ক্রেতা দিতে পারেন।
- `migrations/005_admin_coupons_categories.sql` চালালে category management, checkout-wide percentage/fixed coupon এবং admin reporting চালু হবে। Dashboard completed sales দেখায়; কমিশনের অনুমোদিত হার দেওয়া হয়নি বলে কমিশন অনুমান করে দেখায় না।
- `migrations/006_audit_log_compat.sql` পুরোনো `audit_logs` ছক থাকলেও তার রেকর্ড অক্ষত রেখে নতুন admin action logging-এর প্রয়োজনীয় কলাম যোগ করে; `migrations/007_inquiry_rate_limit_index.sql` inquiry limit query-র index যোগ করে।
- `migrations/009_utf8mb4_charset.sql` বর্তমান ডেটাবেসের database/table/column collation পরীক্ষা করে প্রয়োজন হলেই `utf8mb4_unicode_ci`-তে রূপান্তর করে। `migrations/010_auth_and_payment_safety.sql` login rate-limit ও payment TrxID registry তৈরি করে; `migrations/011_marketplace_query_indexes.sql` home/category/wholesale তালিকার index idempotent-ভাবে যোগ করে।
- HTTPS চালু করে অ্যাকাউন্ট সক্রিয়করণ, পণ্য যাচাই, পণ্যের বিষয়ে আগ্রহ এবং পাইকারি অনুরোধ পরীক্ষা করুন।
- আলাদা test database তৈরি ও সব স্বয়ংক্রিয় test চালাতে PowerShell-এ `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\import.ps1 -Database eksathe_test`, তারপর `C:\xampp\php\php.exe tests\run.php` চালান। Runner শুধু `_test` suffix-যুক্ত database-এ লিখতে পারে। CI-তে `php -l`, test runner এবং সব migration MySQL service-এ দুবার চলে।
- লগইন করা অ্যাকাউন্টের `marketplace/dashboard.php`-তে ক্রেতা ও বিক্রেতা—দুই ধরনের সারাংশ দেখুন। `আমার বিজ্ঞাপন` থেকে নিজের পণ্য সম্পাদনা পরীক্ষা করুন; নাম, বিবরণ, ক্যাটাগরি, এলাকা বা ছবি বদলালে পণ্য আবার যাচাইাধীন হবে।
- অর্ডারের ধাপ: অপেক্ষমাণ → নিশ্চিত → প্যাকেট → পাঠানো → পৌঁছেছে → সম্পন্ন। ক্রেতা অপেক্ষমাণ অবস্থায় সম্পূর্ণ checkout বাতিল করতে পারেন; অ্যাডমিন অপেক্ষমাণ/নিশ্চিত অর্ডার বাতিল করতে এবং পৌঁছানো অর্ডার সম্পন্ন বা ফেরত করতে পারেন। বিক্রেতা নিশ্চিত → প্যাকেট → পাঠানো → পৌঁছেছে ধাপ এগিয়ে নিতে পারেন।
- ম্যানুয়াল পেমেন্ট যাচাইকৃত অর্ডারের বাতিল/ফেরত-অর্থ আলাদাভাবে অ্যাডমিনকে সমন্বয় করতে হবে; অ্যাপ স্বয়ংক্রিয় refund চালায় না।
- এটি নমুনা প্রকল্প; মোবাইল পেমেন্টের স্বয়ংক্রিয় gateway, ফেরত-অর্থ প্রদান, ডেলিভারি অনুসরণ, বিক্রেতা পরিচয় যাচাই, অনুরোধের সীমা এবং সার্ভার পর্যবেক্ষণ আলাদাভাবে তৈরি ও পরীক্ষা করতে হবে।
- Bootstrap 5.3.3 এবং Inter/Noto Sans Bengali ফন্ট `assets/vendor/` থেকে স্থানীয়ভাবে লোড হয়; Chart.js-এর pinned CDN resource-এ SRI যাচাই ব্যবহৃত হয়।

## বাংলা লেখা ভাঙা দেখালে
যদি বাংলা শব্দের বদলে `Ó`, `ª`, `¬`, `º`, `░`, `¦`-এর মতো চিহ্ন দেখা যায়, সাধারণত SQL import-এর সময় UTF-8 bytes ভুল codepage দিয়ে পড়া হয়েছে। SQL import-এ সবসময় `--default-character-set=utf8mb4` ব্যবহার করুন এবং `import.ps1` অথবা উপরের `source` কমান্ড ব্যবহার করুন; shell pipe বা `>` redirection দিয়ে SQL পাঠাবেন না।

বর্তমান database মেরামতের আগে PowerShell-এ root folder থেকে এই ক্রম অনুসরণ করুন। ব্যাকআপটি আগে তৈরি করুন, তারপর dry-run-এর তালিকা পড়ে যাচাই না করে `--apply` দেবেন না:

```powershell
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
New-Item -ItemType Directory -Force storage\backups | Out-Null
C:\xampp\mysql\bin\mysqldump.exe --default-character-set=utf8mb4 -u root --result-file="storage\backups\before-encoding-$stamp.sql" eksathe_bangladesh
C:\xampp\php\php.exe seed\repair_encoding.php
# dry-run output-এ table, primary key, column, before/after এবং codepage যাচাই করুন
C:\xampp\php\php.exe seed\repair_encoding.php --apply
C:\xampp\php\php.exe seed\repair_encoding.php
```

MySQL root password থাকলে `mysqldump`-এ `-p` যোগ করুন। Repair script প্রথমে প্রভাবিত টেবিলের নিজস্ব backup `storage/backups/encoding-YYYYmmdd-HHMMSS.sql`-এ লেখে, তারপর transaction-এ পরিবর্তন করে এবং `audit_logs`-এ কাজটি নথিভুক্ত করে। Apache-এ `storage/` `.htaccess` দিয়ে বন্ধ; Nginx deployment-এ `/storage/`-এর জন্য `deny all` location rule যোগ করুন। Dry-run-এ মেলেনি এমন মান স্বয়ংক্রিয়ভাবে পরিবর্তন করা হয় না। নমুনা বিক্রেতা, পণ্য ও পাইকারি অনুরোধ পুনরায় আমদানির আগে `php seed\reset_sample_data.php` দিয়ে dry-run দেখুন; রেফারেন্স থাকা listing/order অক্ষত থাকবে। তালিকা যাচাইয়ের পরেই, প্রয়োজন হলে `php seed\reset_sample_data.php --apply` চালান।

GitHub Actions-এ SQL import, PHP lint এবং application test স্বয়ংক্রিয়ভাবে চলে।

Repair-এর পরে ব্রাউজারে `/marketplace/index.php`-এর পাইকারি কার্ড, ক্যাটাগরি ও বিক্রেতা; product details; cart; checkout; orders; invoice; admin pages; এবং CSV export যাচাই করুন। CSV Excel-এ খুলে দেখুন—export বর্তমানে UTF-8 BOM দেয়।
"# eksathe-commerce-php" 
