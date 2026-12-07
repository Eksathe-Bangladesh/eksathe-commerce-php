# ডেমো মার্কেটপ্লেস ডেটা

## প্রয়োজন

- `schema.sql`, `marketplace/database-marketplace.sql`, wholesale upgrade এবং
  `migrations/001`–`011` ক্রমানুসারে চালানো থাকতে হবে।
- PHP CLI-তে `pdo_mysql` এবং `mbstring` extension থাকতে হবে।
- নতুন user-upload-এর জন্য `uploads/marketplace/`-এ PHP-এর লেখার অনুমতি দিন।
  Apache ব্যবহার করলে `uploads/.htaccess`-ও কার্যকর রাখুন।

## ডেমো ডেটা তৈরি

প্রকল্পের root folder থেকে চালান:

```bash
C:\xampp\php\php.exe seed\seed_demo.php --seed
```

স্ক্রিপ্টটি প্রস্তুতকারকের registry দিয়ে শুধু নিজস্ব demo rows চেনে। বারবার চালালে
duplicate user, product, inquiry বা wholesale request তৈরি হয় না। নতুন করে তৈরি
পণ্যগুলোর তারিখ গত ৬০ দিনের মধ্যে ছড়ানো থাকে। পণ্যের ছবির একমাত্র উৎস
`marketplace/assets/product-images/listings/`; PHP seed কোনো নকল upload image
তৈরি করে না। স্ক্রিপ্ট শেষে নতুন এবং মোট চিহ্নিত row-এর সংখ্যা দেখায়।

আগে SQL seed প্রয়োগ করতে চাইলে:

```bash
C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -u root eksathe_bangladesh -e "source seed/seed_demo.sql"
```

প্রথমে `migrations/008_demo_seed_tracking.sql` চালানো আবশ্যক। SQL file-টিও
idempotent এবং utf8mb4-safe। Import script-এ demo SQL seed চালাতে
`.\import.ps1 -IncludeDemoSeed` ব্যবহার করুন। Demo data production server-এ
আমদানি করবেন না।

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
