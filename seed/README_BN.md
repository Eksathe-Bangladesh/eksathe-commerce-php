# ডেমো মার্কেটপ্লেস ডেটা

## প্রয়োজন

- `schema.sql`, `marketplace/database-marketplace.sql`, wholesale upgrade এবং
  `migrations/001`–`008` ক্রমানুসারে চালানো থাকতে হবে।
- PHP CLI-তে `pdo_mysql`, `mbstring` এবং ছবি তৈরির জন্য GD extension থাকতে হবে।
  XAMPP-এর `php_gd.dll` পাওয়া গেলে script নিজে থেকে সেটি চালুর চেষ্টা করে;
  অন্যথায় CLI `php.ini`-তে GD চালু করুন।
- `uploads/marketplace/`-এ PHP-এর লেখার অনুমতি দিন। Apache ব্যবহার করলে
  `uploads/.htaccess`-ও কার্যকর রাখুন।

## ডেমো ডেটা তৈরি

প্রকল্পের root folder থেকে চালান:

```bash
php seed/seed_demo.php
```

স্ক্রিপ্টটি প্রস্তুতকারকের registry দিয়ে শুধু নিজস্ব demo rows চেনে। বারবার চালালে
duplicate user, product, inquiry বা wholesale request তৈরি হয় না। নতুন করে তৈরি
পণ্যগুলোর তারিখ গত ৬০ দিনের মধ্যে ছড়ানো থাকে; প্রতিটি পণ্যের জন্য স্থানীয়ভাবে
৮০০×৬০০ JPG তৈরি হয়। `seed/fonts/NotoSansBengali-Regular.ttf` না থাকলে category
রঙের plain gradient তৈরি হবে। স্ক্রিপ্ট শেষে নতুন এবং মোট চিহ্নিত row-এর সংখ্যা
দেখায়।

আগে SQL seed প্রয়োগ করতে চাইলে:

```bash
mysql -u root eksathe_bangladesh < seed/seed_demo.sql
php seed/seed_demo.php
```

প্রথমে `migrations/008_demo_seed_tracking.sql` চালানো আবশ্যক। SQL file-টিও
idempotent; এটি database rows তৈরি করে, আর PHP script ছবিগুলো তৈরি/সংযুক্ত করে।
MySQL root password থাকলে client command-এ `-p` যোগ করুন।

## ডেমো অ্যাকাউন্ট

সব অ্যাকাউন্টের পাসওয়ার্ড:

```text
Demo@12345678
```

- Super admin: `admin@eksathe.test`
- বিক্রেতা/পাইকার: `seller.dhaka@eksathe.test`,
  `seller.chattogram@eksathe.test`, `seller.rajshahi@eksathe.test`,
  `seller.khulna@eksathe.test`, `seller.sylhet@eksathe.test`,
  `seller.barishal@eksathe.test`, `seller.rangpur@eksathe.test`,
  `seller.cumilla@eksathe.test`
- ক্রেতা: `buyer01@eksathe.test` থেকে `buyer10@eksathe.test`

অ্যাকাউন্টগুলো কেবল স্থানীয় development/demo ব্যবহারের জন্য। Public production
server-এ seed চালাবেন না।

## Demo rows সরানো

```bash
php seed/seed_demo.php --reset
```

Reset কেবল `seed_demo_records`-এ চিহ্নিত row মুছে। কোনো demo product বা account-কে
অন্য data reference করলে সেটি মুছে না; বাস্তব order, cart, review, message,
audit log বা অন্য সম্পর্কিত data যেন cascade-এ মুছে/বদলে না যায়, তাই এমন row ও
তার registry entry রেখে দেয়। Reset output-এ রেখে দেওয়া row জানানো হয়। Migration
table নিজে এবং আগে থেকে থাকা sample/real data মুছে ফেলা হয় না।

## SQL file পুনরায় তৈরি

Canonical demo dataset থেকে SQL file তৈরি করতে:

```bash
php seed/seed_demo.php --write-sql
```

এই export-এর জন্য database connection এবং migration `008` দরকার; SQL-এ বর্তমান
সক্রিয় category তালিকা ব্যবহার হয়।
