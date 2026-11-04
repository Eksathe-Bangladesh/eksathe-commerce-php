# কেনাবেচা ও পাইকারি মডিউল — দ্রুত নির্দেশিকা

## ব্যবহারকারী
- মার্কেটপ্লেস: `marketplace/index.php`
- পণ্য বিক্রি: `marketplace/create.php`
- পণ্যের বিস্তারিত/আগ্রহ: `marketplace/product.php?id=...`
- কার্ট: `marketplace/cart.php`
- পছন্দের তালিকা: `marketplace/wishlist.php`
- চেকআউট: `marketplace/checkout.php`
- আমার অর্ডার: `marketplace/my-orders.php`
- বিক্রেতার অর্ডার: `marketplace/seller-orders.php`
- অ্যাডমিন অর্ডার ও পেমেন্ট: `marketplace/admin-orders.php`
- প্রিন্টযোগ্য ইনভয়েস: `marketplace/invoice.php?id=...`
- আমার বিজ্ঞাপন: `marketplace/my-listings.php`
- পাইকারি ক্রয়/সরবরাহ: `marketplace/wholesale.php`
- MOQ ও ৫০+/২০০+/৫০০+ মূল্য: `marketplace/wholesale-pricing.php`
- RFQ প্রকাশ ও quotation তুলনা: `marketplace/wholesale-rfqs.php`
- RFQ দেখা/দরপত্র জমা/গ্রহণ: `marketplace/wholesale-rfq.php?id=...`
- বার্তা: `marketplace/messages.php`
- নোটিশ: `marketplace/notifications.php`
- বিক্রেতার review উত্তর: `marketplace/seller-reviews.php`
- অ্যাডমিন ড্যাশবোর্ড: `marketplace/admin-dashboard.php`
- ব্যবহারকারী পরিচালনা: `marketplace/admin-users.php`
- ক্যাটাগরি CRUD: `marketplace/admin-categories.php`
- কুপন CRUD: `marketplace/admin-coupons.php`
- অর্ডার CSV: `marketplace/admin-orders-export.php`

## অর্ডার ও পেমেন্ট
- এক checkout-এ একাধিক বিক্রেতার পণ্য থাকলে প্রতিটি বিক্রেতার জন্য আলাদা অর্ডার হবে; একই checkout reference দিয়ে সেগুলো একসঙ্গে চেনা যায়।
- ক্যাশ অন ডেলিভারি অথবা কনফিগার করা বিকাশ/নগদ নম্বরে ম্যানুয়াল পেমেন্ট ব্যবহার করা যায়। মোবাইল পেমেন্টে এক checkout-এর মোট টাকা পাঠিয়ে TrxID দিন; অ্যাডমিন যাচাইয়ের পর অর্ডার নিশ্চিত করেন।
- বিক্রেতা নিশ্চিত → প্যাকেট → পাঠানো → পৌঁছেছে ধাপগুলো এগিয়ে নিতে পারেন। অ্যাডমিন বৈধ status transition-গুলো পরিচালনা করেন; ক্রেতা অপেক্ষমাণ checkout সম্পূর্ণ বাতিল করলে checkout-এর অপেক্ষমাণ seller orders-গুলোও বাতিল হয়ে stock ফিরিয়ে যায়।
- config.php-তে `MP_BKASH_NUMBER` এবং `MP_NAGAD_NUMBER` সেট না করা পর্যন্ত সংশ্লিষ্ট মোবাইল পেমেন্ট পদ্ধতি চালু থাকে না।
- যাচাইকৃত প্রিপেইড অর্ডারের refund স্বয়ংক্রিয় নয়; অ্যাডমিনকে আলাদাভাবে অর্থ ফেরত সমন্বয় করতে হবে।

## পাইকারি RFQ ও quotation
- পুরোনো request flow অক্ষত আছে: `marketplace/wholesale.php`; নতুন RFQ/quotation flow আলাদা migration ও page ব্যবহার করে।
- বিক্রেতা নিজের product-এর MOQ এবং ৫০+/২০০+/৫০০+ একক মূল্য নির্ধারণ করেন। ফাঁকা tier আগের কার্যকর মূল্য নেয়; পরের tier আগের দামের বেশি হতে পারে না।
- ক্রেতা free-text পণ্য/পরিমাণ/specification দিয়ে RFQ প্রকাশ করেন। matching unit, MOQ ও stock পূরণ করা supplier listing থেকেই quotation দেওয়া যায়; পরিমাণ অনুযায়ী tier price server-এ গণনা হয়।
- ক্রেতা quotation তুলনা করে একটি গ্রহণ করলে transaction-এ stock কমিয়ে product/price snapshot, wholesale order ও status history তৈরি হয়; অন্য quotation বন্ধ হয়। অর্ডারটি buyer/seller order page ও invoice-এ পাওয়া যায়।
- Migration ক্রম: `migrations/001_cart_wishlist.sql`, `migrations/002_orders_checkout.sql`, তারপর `migrations/003_wholesale_rfq_pricing.sql`।

## যাচাইকৃত মতামত, বার্তা ও নোটিশ
- শুধু নিজের `completed` অর্ডারে কেনা পণ্যের ক্রেতা একবার ১–৫ তারকার মতামত দিতে পারেন; product detail-এ যাচাইকৃত মতামত দেখা যায়।
- বিক্রেতা `marketplace/seller-reviews.php` থেকে নিজের পণ্যের মতামতের উত্তর দিতে পারেন। নতুন review বা উত্তরের জন্য নোটিশ তৈরি হয়।
- পণ্যের পাতা থেকে product-ভিত্তিক এবং ক্রেতা/বিক্রেতার order page থেকে order-ভিত্তিক কথোপকথন শুরু করুন। বার্তার পাতা প্রতি ৫ সেকেন্ডে নতুন বার্তা poll করে; শুধু সংশ্লিষ্ট buyer/seller thread দেখতে ও লিখতে পারেন।
- Header-এর 🔔 নোটিশে unread count দেখা যায়। নোটিশ খুললে সেটি পড়া হিসেবে চিহ্নিত হয়; কথোপকথন খুললেও সেই thread-এর message notification পড়া হয়।
- Migration ক্রমের শেষ ধাপ: `migrations/004_reviews_messaging_notifications.sql`।

## অ্যাডমিন প্রতিবেদন ও বিক্রয়-সুবিধা
- Chart.js ড্যাশবোর্ডে দৈনিক সম্পন্ন বিক্রয়, অর্ডারের অবস্থা, নতুন ব্যবহারকারী এবং শীর্ষ ক্যাটাগরি দেখা যায়। ব্যবসার কমিশন হার নির্ধারিত নয় বলে commission estimate দেখানো হয় না।
- User management-এ সাধারণ অ্যাকাউন্ট সক্রিয়/অপেক্ষমাণ/স্থগিত করা যায়; admin role পরিবর্তন করা যায় না। Category-কে বন্ধ করলে পুরোনো পণ্যের category data মুছে যায় না; rename করলে বিদ্যমান পণ্যের category-ও হালনাগাদ হয়।
- Admin percentage বা fixed-amount coupon তৈরি/সম্পাদনা/বন্ধ করতে পারেন; minimum checkout subtotal, optional maximum discount, start/end time ও usage limit সমর্থিত। Coupon পুরো checkout-এ প্রয়োগ হয়, এবং multiple seller orders-এ ছাড় অনুপাতে ভাগ হয়।
- CSV রপ্তানিতে তারিখ ও order status filter আছে; প্রতি order-item-এর জন্য একটি row আসে। ব্যবহারকারী-প্রদত্ত spreadsheet formula-সদৃশ মান export-এ neutralize করা হয়।
- Migration ক্রমের শেষ ধাপ: `migrations/005_admin_coupons_categories.sql`।
- Admin audit log পুরোনো schema-তেও চালু করতে `migrations/006_audit_log_compat.sql`, এবং inquiry rate-limit query দ্রুত করতে `migrations/007_inquiry_rate_limit_index.sql` চালান।
## অ্যাডমিন
- বিজ্ঞাপন যাচাই: `marketplace/admin.php`
- অর্ডার, অবস্থা ও ম্যানুয়াল পেমেন্ট যাচাই: `marketplace/admin-orders.php`
- নতুন বিজ্ঞাপন প্রথমে `pending` (যাচাইাধীন) থাকে; অনুমোদন দিলে `approved` (প্রকাশিত) হয়, বাতিল করলে `rejected` (বাতিল) হয়।
- পাইকারি অনুরোধ একই অ্যাডমিন পেজে দেখা যায়।

## ক্যাটাগরি
ইলেকট্রনিক্স, মোবাইল ও কম্পিউটার, ফ্যাশন ও পোশাক, ঘর ও আসবাবপত্র, স্বাস্থ্য ও সৌন্দর্য, শিল্প ও নির্মাণ সামগ্রী, অফিস ও স্টেশনারি, খাদ্য ও পানীয়, বই ও মিডিয়া, যানবাহন ও যন্ত্রাংশ, অন্যান্য।

## নিরাপত্তা ও যাচাই
PDO prepared statement, CSRF token, server-side validation, password/session handling মূল প্রজেক্টের সঙ্গে শেয়ার করা হয়েছে। ছবি MIME type যাচাই করে random filename-এ রাখা হয়। উৎপাদন পরিবেশে rate limit, malware scanning, stricter content moderation, HTTPS এবং access-control audit যোগ করুন।

## পাইকারি অনুরোধের প্রকাশনা
- সারাংশের বোতামে চাপ দিলে প্রকাশিত চলমান অনুরোধের তালিকা দেখা যায়।
- অনুরোধ জমা দেওয়ার সময় প্রকাশনার সম্মতি না দিলে সেটি ব্যক্তিগত থাকে।
- প্রকাশিত তালিকায় ধরন, পণ্য, পরিমাণ, সম্ভাব্য মূল্য, এলাকা, অবস্থা ও তারিখ দেখানো হয়। ফোন নম্বর, প্রতিষ্ঠানের নাম এবং বিস্তারিত শর্ত গোপন থাকে।
- নিজের অনুরোধ থেকে প্রকাশনা চালু বা বন্ধ করা যায়। পুরোনো ডেটাবেসে একবার `marketplace/upgrade-wholesale-visibility.sql` আমদানি করুন।
