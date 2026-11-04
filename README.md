# একসাথে কেনাবেচা ও পাইকারি

Raw PHP ও MySQL দিয়ে তৈরি কেনাবেচা মার্কেটপ্লেস এবং পাইকারি ও সরবরাহ চেইন ব্যবস্থা। এতে PDO, Bootstrap 5 এবং সাধারণ JavaScript ব্যবহার করা হয়েছে।

## সুবিধাসমূহ
- পণ্য দেখা, খোঁজা, বিভাগ অনুযায়ী বাছাই এবং দামের ক্রমে সাজানো
- JPG, PNG অথবা WEBP ছবি দিয়ে পণ্যের বিজ্ঞাপন তৈরি; সর্বোচ্চ ৩ এমবি
- পণ্যের বিষয়ে আগ্রহ জানানো এবং নিজের বিজ্ঞাপন দেখা
- কার্টে পণ্য রাখা এবং পছন্দের তালিকা সংরক্ষণ
- ডেলিভারির ঠিকানা, ক্যাশ অন ডেলিভারি বা TrxID-সহ যাচাইযোগ্য মোবাইল পেমেন্টের মাধ্যমে অর্ডার
- স্টক নিয়ন্ত্রণ, অর্ডারের অবস্থা, বিক্রেতা/অ্যাডমিন পরিচালনা এবং প্রিন্টযোগ্য ইনভয়েস
- পাইকারি MOQ, ৫০+/২০০+/৫০০+ স্বয়ংক্রিয় মূল্য, RFQ/quotation তুলনা এবং গ্রহণে stock-backed অর্ডার
- সম্পন্ন অর্ডারের যাচাইকৃত পণ্য-মতামত, বিক্রেতার উত্তর, পণ্য/অর্ডারভিত্তিক বার্তা এবং নোটিফিকেশন
- Chart.js অ্যাডমিন ড্যাশবোর্ড, ব্যবহারকারী/ক্যাটাগরি/কুপন পরিচালনা এবং filter করা অর্ডার CSV
- পাইকারি ক্রয় অথবা সরবরাহের অনুরোধ জমা দেওয়া
- বিজ্ঞাপন যাচাই এবং পাইকারি অনুরোধ পর্যবেক্ষণের প্রশাসনিক পৃষ্ঠা
- নিবন্ধন, প্রবেশ, CSRF সুরক্ষা এবং সেশন ব্যবস্থাপনা
- প্রথমবার চালালে ছয়টি নমুনা পণ্য এবং দুটি নমুনা পাইকারি অনুরোধ

## প্রয়োজনীয় উপকরণ
- PHP 8.1 বা পরবর্তী সংস্করণ
- MySQL 8 অথবা সামঞ্জস্যপূর্ণ MariaDB
- PHP-এর `pdo_mysql` এবং `mbstring` এক্সটেনশন
- Apache/Nginx অথবা PHP-এর স্থানীয় সার্ভার

## স্থানীয়ভাবে চালু করা
1. প্রথমে সাধারণ অ্যাকাউন্টের ছক, তারপর মার্কেটপ্লেসের ছক আমদানি করুন:
   ```bash
   mysql -u root < schema.sql
   mysql -u root eksathe_bangladesh < marketplace/database-marketplace.sql
   mysql -u root eksathe_bangladesh < marketplace/upgrade-wholesale-visibility.sql
   mysql -u root eksathe_bangladesh < migrations/001_cart_wishlist.sql
   mysql -u root eksathe_bangladesh < migrations/002_orders_checkout.sql
   mysql -u root eksathe_bangladesh < migrations/003_wholesale_rfq_pricing.sql
   mysql -u root eksathe_bangladesh < migrations/004_reviews_messaging_notifications.sql
   mysql -u root eksathe_bangladesh < migrations/005_admin_coupons_categories.sql
   mysql -u root eksathe_bangladesh < migrations/006_audit_log_compat.sql
   mysql -u root eksathe_bangladesh < migrations/007_inquiry_rate_limit_index.sql
   mysql -u root eksathe_bangladesh < migrations/008_demo_seed_tracking.sql
   ```
   MySQL root অ্যাকাউন্টে পাসওয়ার্ড থাকলে কমান্ডে `-p` যোগ করুন।
2. `config.php` ফাইলে `DB_HOST`, `DB_NAME`, `DB_USER` এবং `DB_PASS` ঠিক করুন।
   বিকাশ ও নগদ ম্যানুয়াল পেমেন্ট চালু করতে একই ফাইলে `MP_BKASH_NUMBER` এবং `MP_NAGAD_NUMBER` সেট করুন। খালি থাকলে ওই পদ্ধতিটি চেকআউটে চালু হবে না।
3. ছবি আপলোডের জন্য PHP-কে `uploads/marketplace/` ফোল্ডারে লেখার অনুমতি দিন।
4. প্রকল্পের ফোল্ডার থেকে স্থানীয় সার্ভার চালু করুন:
   ```bash
   php -S localhost:8000
   ```
5. ব্রাউজারে `http://localhost:8000` খুলুন।

নতুন migration-গুলোতে `CREATE TABLE IF NOT EXISTS` ব্যবহার করা হয়েছে। এগুলো আমদানি করলে আগে থেকে থাকা তথ্য মুছে যায় না। পুরোনো সেবা-সংক্রান্ত ছক থাকলে সেগুলোও স্বয়ংক্রিয়ভাবে মোছা হবে না। নমুনা বিক্রেতা স্থগিত অ্যাকাউন্ট; সে প্রবেশ করতে পারে না, কিন্তু তার নমুনা পণ্যগুলো দেখা যায়।

`marketplace/upgrade-wholesale-visibility.sql` বর্তমান নমুনা import-এর পরেও নিরাপদে চালানো যায়; আগের অনুরোধগুলো ব্যক্তিগতই থাকবে, শুধু নমুনা অনুরোধ প্রকাশিত হবে। নতুন অনুরোধও মালিক সম্মতি না দেওয়া পর্যন্ত ব্যক্তিগত থাকবে।

## ডেমো মার্কেটপ্লেস ডেটা
বাংলাদেশি demo account, পণ্য, inquiry ও wholesale request তৈরি করতে migration 008-এর পর চালান:

```bash
php seed/seed_demo.php
```

সব demo account-এর পাসওয়ার্ড `Demo@12345678`; super admin হলো `admin@eksathe.test`। আটটি seller ও দশটি buyer-এর ঠিকানা/ইমেইল, reset এবং SQL import-এর নিয়ম [seed/README_BN.md](seed/README_BN.md)-এ আছে। PHP CLI-তে GD extension পাওয়া গেলে script স্থানীয়ভাবে পণ্যের JPG-ও তৈরি করে। Seed script বারবার চালানো নিরাপদ; `php seed/seed_demo.php --reset` শুধু seed registry-তে চিহ্নিত, অন্য data দ্বারা ব্যবহৃত নয় এমন demo row সরায়।

## প্রথম প্রশাসক তৈরি
নিবন্ধনে নতুন অ্যাকাউন্ট সক্রিয় সাধারণ ব্যবহারকারী হিসেবে তৈরি হয়; পণ্যের বিজ্ঞাপন প্রকাশের আগে প্রশাসনিক যাচাই হয়। প্রথম প্রশাসক তৈরি করতে MySQL-এ চালান:

```sql
UPDATE users
SET role = 'super_admin', status = 'active'
WHERE email = 'your-admin-email@example.com';
```

`your-admin-email@example.com`-এর জায়গায় নিবন্ধিত ইমেইল লিখুন। উন্মুক্ত প্রশাসক-তৈরির পৃষ্ঠা প্রকাশ করবেন না।

## প্রকাশের আগে
- দুইটি SQL ফাইল একই ডেটাবেসে আমদানি করে `config.php`-তে সঠিক সংযোগের তথ্য দিন।
- কার্ট/উইশলিস্ট ও অর্ডারের জন্য `migrations/001_cart_wishlist.sql` এবং `migrations/002_orders_checkout.sql` ক্রমানুসারে চালান।
- পাইকারি pricing/RFQ workflow চালু করতে `migrations/003_wholesale_rfq_pricing.sql` চালান। Seller পণ্যের MOQ/tier `marketplace/wholesale-pricing.php`-এ নির্ধারণ করেন; buyer quotation গ্রহণ করলে stock transaction-এ কমিয়ে অর্ডার তৈরি হয়।
- যাচাইকৃত review, buyer-seller messaging এবং notification চালু করতে `migrations/004_reviews_messaging_notifications.sql` চালান। মতামত কেবল completed order-এর ক্রেতা দিতে পারেন।
- `migrations/005_admin_coupons_categories.sql` চালালে category management, checkout-wide percentage/fixed coupon এবং admin reporting চালু হবে। Dashboard completed sales দেখায়; কমিশনের অনুমোদিত হার দেওয়া হয়নি বলে কমিশন অনুমান করে দেখায় না।
- `migrations/006_audit_log_compat.sql` পুরোনো `audit_logs` ছক থাকলেও তার রেকর্ড অক্ষত রেখে নতুন admin action logging-এর প্রয়োজনীয় কলাম যোগ করে; `migrations/007_inquiry_rate_limit_index.sql` inquiry limit query-র index যোগ করে।
- HTTPS চালু করে অ্যাকাউন্ট সক্রিয়করণ, পণ্য যাচাই, পণ্যের বিষয়ে আগ্রহ এবং পাইকারি অনুরোধ পরীক্ষা করুন।
- অর্ডারের ধাপ: অপেক্ষমাণ → নিশ্চিত → প্যাকেট → পাঠানো → পৌঁছেছে → সম্পন্ন। ক্রেতা অপেক্ষমাণ অবস্থায় সম্পূর্ণ checkout বাতিল করতে পারেন; অ্যাডমিন অপেক্ষমাণ/নিশ্চিত অর্ডার বাতিল করতে এবং পৌঁছানো অর্ডার সম্পন্ন বা ফেরত করতে পারেন। বিক্রেতা নিশ্চিত → প্যাকেট → পাঠানো → পৌঁছেছে ধাপ এগিয়ে নিতে পারেন।
- ম্যানুয়াল পেমেন্ট যাচাইকৃত অর্ডারের বাতিল/ফেরত-অর্থ আলাদাভাবে অ্যাডমিনকে সমন্বয় করতে হবে; অ্যাপ স্বয়ংক্রিয় refund চালায় না।
- এটি নমুনা প্রকল্প; মোবাইল পেমেন্টের স্বয়ংক্রিয় gateway, ফেরত-অর্থ প্রদান, ডেলিভারি অনুসরণ, বিক্রেতা পরিচয় যাচাই, অনুরোধের সীমা এবং সার্ভার পর্যবেক্ষণ আলাদাভাবে তৈরি ও পরীক্ষা করতে হবে।
- Bootstrap 5.3.3 এবং Inter/Noto Sans Bengali ফন্ট `assets/vendor/` থেকে লোড হয়; স্থানীয় ফাইল না পাওয়া গেলে Bootstrap CSS/JS CDN fallback ব্যবহার হয়।
"# eksathe-commerce-php" 
