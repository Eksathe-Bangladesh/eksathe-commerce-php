<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$mode = $argv[1] ?? '';
if (!in_array($mode, ['', '--reset', '--export-sql', '--write-sql'], true) || count($argv) > 2) {
    fwrite(STDERR, "ব্যবহার: php seed/seed_demo.php [--reset|--export-sql|--write-sql]\n");
    exit(2);
}

if ($mode === '' && !extension_loaded('gd') && function_exists('passthru')) {
    $gdExtension = rtrim((string) ini_get('extension_dir'), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php_gd.dll' : 'gd.so');
    if (is_file($gdExtension)) {
        $command = implode(' ', array_map('escapeshellarg', [
            PHP_BINARY,
            '-d',
            'extension=' . $gdExtension,
            __FILE__,
        ]));
        passthru($command, $exitCode);
        exit($exitCode);
    }
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/marketplace/helpers.php';

const DEMO_PASSWORD = 'Demo@12345678';

$users = [
    'admin' => ['full_name' => 'তানভীর আহমেদ', 'email' => 'admin@eksathe.test', 'phone' => '01710000001', 'role' => 'super_admin', 'status' => 'active'],
    'seller:01' => ['full_name' => 'মো. আরিফুল ইসলাম', 'email' => 'seller.dhaka@eksathe.test', 'phone' => '01711000001', 'role' => 'guest', 'status' => 'active', 'district' => 'ঢাকা'],
    'seller:02' => ['full_name' => 'নুসরাত জাহান', 'email' => 'seller.chattogram@eksathe.test', 'phone' => '01811000002', 'role' => 'guest', 'status' => 'active', 'district' => 'চট্টগ্রাম'],
    'seller:03' => ['full_name' => 'মো. সাইফুল ইসলাম', 'email' => 'seller.rajshahi@eksathe.test', 'phone' => '01911000003', 'role' => 'guest', 'status' => 'active', 'district' => 'রাজশাহী'],
    'seller:04' => ['full_name' => 'ফারজানা আক্তার', 'email' => 'seller.khulna@eksathe.test', 'phone' => '01611000004', 'role' => 'guest', 'status' => 'active', 'district' => 'খুলনা'],
    'seller:05' => ['full_name' => 'মো. ইমরান হোসেন', 'email' => 'seller.sylhet@eksathe.test', 'phone' => '01311000005', 'role' => 'guest', 'status' => 'active', 'district' => 'সিলেট'],
    'seller:06' => ['full_name' => 'সাদিয়া সুলতানা', 'email' => 'seller.barishal@eksathe.test', 'phone' => '01411000006', 'role' => 'guest', 'status' => 'active', 'district' => 'বরিশাল'],
    'seller:07' => ['full_name' => 'মো. রাকিবুল হাসান', 'email' => 'seller.rangpur@eksathe.test', 'phone' => '01511000007', 'role' => 'guest', 'status' => 'active', 'district' => 'রংপুর'],
    'seller:08' => ['full_name' => 'মাহমুদা খাতুন', 'email' => 'seller.cumilla@eksathe.test', 'phone' => '01711000008', 'role' => 'guest', 'status' => 'active', 'district' => 'কুমিল্লা'],
    'buyer:01' => ['full_name' => 'আব্দুল্লাহ আল মামুন', 'email' => 'buyer01@eksathe.test', 'phone' => '01812000001', 'role' => 'guest', 'status' => 'active'],
    'buyer:02' => ['full_name' => 'তাসনিম নাওয়ার', 'email' => 'buyer02@eksathe.test', 'phone' => '01912000002', 'role' => 'guest', 'status' => 'active'],
    'buyer:03' => ['full_name' => 'মো. নাঈম উদ্দিন', 'email' => 'buyer03@eksathe.test', 'phone' => '01612000003', 'role' => 'guest', 'status' => 'active'],
    'buyer:04' => ['full_name' => 'রোকসানা পারভীন', 'email' => 'buyer04@eksathe.test', 'phone' => '01312000004', 'role' => 'guest', 'status' => 'active'],
    'buyer:05' => ['full_name' => 'মো. ফাহিম রেজা', 'email' => 'buyer05@eksathe.test', 'phone' => '01412000005', 'role' => 'guest', 'status' => 'active'],
    'buyer:06' => ['full_name' => 'সুমাইয়া রহমান', 'email' => 'buyer06@eksathe.test', 'phone' => '01512000006', 'role' => 'guest', 'status' => 'active'],
    'buyer:07' => ['full_name' => 'মো. শাকিল আহমেদ', 'email' => 'buyer07@eksathe.test', 'phone' => '01712000007', 'role' => 'guest', 'status' => 'active'],
    'buyer:08' => ['full_name' => 'আফসানা মিম', 'email' => 'buyer08@eksathe.test', 'phone' => '01812000008', 'role' => 'guest', 'status' => 'active'],
    'buyer:09' => ['full_name' => 'মো. তৌহিদুল ইসলাম', 'email' => 'buyer09@eksathe.test', 'phone' => '01912000009', 'role' => 'guest', 'status' => 'active'],
    'buyer:10' => ['full_name' => 'ইশরাত জাহান', 'email' => 'buyer10@eksathe.test', 'phone' => '01612000010', 'role' => 'guest', 'status' => 'active'],
];

$productGroups = [
    'ইলেকট্রনিক্স' => [
        ['এলইডি বাল্ব', 'কম বিদ্যুৎ খরচে উজ্জ্বল আলো দেয়', 'বাসা, দোকান ও ছোট অফিসের ঘর আলোকিত রাখতে ব্যবহার করা যায়', 250, 'টি', 60],
        ['রিচার্জেবল টেবিল ফ্যান', 'দীর্ঘস্থায়ী ব্যাটারি ও কয়েক ধাপের বাতাসের গতি রয়েছে', 'লোডশেডিংয়ের সময় পড়ার টেবিল ও কাউন্টারে কাজে লাগে', 1850, 'টি', 18],
        ['সার্জ প্রটেকশন মাল্টিপ্লাগ', 'একাধিক সকেট ও আলাদা পাওয়ার সুইচসহ তৈরি', 'কম্পিউটার ও ঘরের যন্ত্র নিরাপদে সংযোগ দিতে সুবিধাজনক', 650, 'টি', 34],
        ['ডিজিটাল রাইস কুকার', 'সমানভাবে ভাত রান্না ও গরম রাখার সুবিধা আছে', 'পরিবার এবং ছোট খাবারের দোকানে নিয়মিত ব্যবহারের উপযোগী', 2450, 'টি', 12],
        ['সৌর চার্জের জরুরি বাতি', 'দিনের আলোতে চার্জ হয় এবং বহন করা সহজ', 'গ্রামাঞ্চল, দোকান ও বিদ্যুৎবিহীন জায়গায় আলো দিতে পারে', 1250, 'টি', 25],
        ['ব্লুটুথ স্পিকার', 'পরিষ্কার শব্দ ও সহজে বহনযোগ্য কমপ্যাক্ট নকশা', 'ঘরোয়া অনুষ্ঠান, ক্লাস ও দৈনন্দিন গান শোনার জন্য মানানসই', 1450, 'টি', 21],
    ],
    'মোবাইল ও কম্পিউটার' => [
        ['ইউএসবি-সি দ্রুত চার্জার', 'নিরাপদ চার্জিং সার্কিট ও মজবুত কেবল রয়েছে', 'সামঞ্জস্যপূর্ণ স্মার্টফোন ও ট্যাবলেটের দৈনন্দিন চার্জে কাজে লাগে', 550, 'টি', 42],
        ['বিশ হাজার এমএএইচ পাওয়ার ব্যাংক', 'দুইটি আউটপুট ও চার্জের মাত্রা দেখার নির্দেশক আছে', 'ভ্রমণ ও বাইরে দীর্ঘ সময় কাজের সময় ফোন সচল রাখে', 1850, 'টি', 16],
        ['ওয়্যারলেস অফিস কিবোর্ড', 'নীরব কী ও আরামদায়ক টাইপিং বিন্যাসে তৈরি', 'বাসা ও অফিসের ডেস্কে কম তারে কম্পিউটার ব্যবহার করা যায়', 950, 'টি', 24],
        ['ডুয়াল ব্যান্ড ওয়াই-ফাই রাউটার', 'দুই ব্যান্ডে স্থিতিশীল সংযোগ ও সহজ সেটআপ সুবিধা', 'ছোট বাসা, দোকান ও অফিসে একাধিক ডিভাইস চালাতে উপযোগী', 1950, 'টি', 14],
        ['তারবিহীন ইয়ারবাড', 'চার্জিং কেসসহ হালকা ও দৈনন্দিন ব্যবহারের নকশা', 'যাতায়াত, অনলাইন ক্লাস ও ফোনে কথা বলার জন্য ব্যবহারযোগ্য', 1150, 'জোড়া', 27],
        ['ভাঁজ করা ফোন স্ট্যান্ড', 'মজবুত ধাতব কাঠামো ও কোণ বদলানোর ব্যবস্থা আছে', 'ভিডিও দেখা ও অনলাইন মিটিংয়ে ফোন স্থির রাখতে সাহায্য করে', 320, 'টি', 55],
    ],
    'ফ্যাশন ও পোশাক' => [
        ['সুতির পাঞ্জাবি', 'আরামদায়ক সুতির কাপড় ও পরিপাটি সেলাইয়ে তৈরি', 'ঈদ, অনুষ্ঠান ও দৈনন্দিন পরার জন্য কয়েকটি মাপ পাওয়া যায়', 1450, 'টি', 18],
        ['নকশি সুতির কুর্তি', 'হালকা কাপড় ও হাতে করা নকশার ছোঁয়া রয়েছে', 'কাজ, বাইরে যাওয়া ও দৈনন্দিন ব্যবহারে আরামদায়ক', 1150, 'টি', 21],
        ['জামদানি নকশার শাড়ি', 'রঙিন বুনন ও যত্নে করা নকশা দিয়ে সাজানো', 'উৎসব ও পারিবারিক অনুষ্ঠানে পরার জন্য প্যাকেটজাত করা হয়', 2850, 'টি', 9],
        ['শিশুদের পোশাক সেট', 'নরম কাপড় ও আরামদায়ক সেলাই দিয়ে তৈরি', 'শিশুর দৈনন্দিন পরার জন্য বিভিন্ন বয়সের মাপ রয়েছে', 750, 'সেট', 26],
        ['ক্যানভাস কাঁধের ব্যাগ', 'মোটা ক্যানভাস কাপড় ও শক্ত সেলাই ব্যবহার করা হয়েছে', 'বই, বাজার ও দৈনন্দিন প্রয়োজনীয় জিনিস বহনে সুবিধাজনক', 520, 'টি', 33],
        ['চামড়ার স্যান্ডেল', 'নরম সোল ও টেকসই ফিতায় তৈরি', 'দীর্ঘ সময় হাঁটা ও নিয়মিত ব্যবহারে আরাম দেয়', 890, 'জোড়া', 19],
    ],
    'ঘর ও আসবাবপত্র' => [
        ['কাঠের ডাইনিং চেয়ার', 'মজবুত কাঠ ও মসৃণ ফিনিশে হাতে তৈরি', 'বাসা, রেস্তোরাঁ ও ছোট খাবারের দোকানে ব্যবহার করা যায়', 2450, 'টি', 11],
        ['চার তাকের বইয়ের র‍্যাক', 'কম জায়গায় বই ও প্রয়োজনীয় জিনিস গুছিয়ে রাখে', 'বাসা, পাঠাগার ও অফিসের জন্য সহজে সংযোজনযোগ্য', 3800, 'টি', 7],
        ['সুতির বিছানার চাদর', 'রঙ না ওঠা কাপড় ও মিলিয়ে বালিশের কভার আছে', 'একক ও ডাবল বিছানার মাপে ঘরের নিয়মিত ব্যবহারে উপযোগী', 1350, 'সেট', 20],
        ['স্টেইনলেস স্টিল পানির বোতল', 'পুনর্ব্যবহারযোগ্য স্টিল ও লিকপ্রুফ ঢাকনা রয়েছে', 'অফিস, স্কুল ও ভ্রমণে পানি বহন করা যায়', 580, 'টি', 45],
        ['রান্নাঘরের স্টিল র‍্যাক', 'মরিচা প্রতিরোধী ধাতু ও একাধিক তাক রয়েছে', 'রান্নাঘরে মসলা, বাসন ও শুকনো খাবার গুছিয়ে রাখে', 1650, 'টি', 13],
        ['মেলামাইন ডিনার সেট', 'সহজে পরিষ্কার করা যায় এবং দৈনন্দিন ব্যবহারে টেকসই', 'পরিবার ও ছোট ক্যাটারিং ব্যবসার জন্য পূর্ণ সেট', 2200, 'সেট', 15],
    ],
    'স্বাস্থ্য ও সৌন্দর্য' => [
        ['ভেষজ চুলের তেল', 'পরিচিত ভেষজ উপাদানে প্রস্তুত ও সিল করা বোতলে সরবরাহ', 'নিয়মিত চুলের যত্নে ব্যবহারের জন্য ছোট ও বড় বোতল আছে', 380, 'বোতল', 38],
        ['মৃদু ফেসওয়াশ', 'দৈনন্দিন ত্বক পরিষ্কারের জন্য কোমল ফর্মুলায় তৈরি', 'ব্যক্তিগত ব্যবহার ও বিউটি পার্লারের খুচরা বিক্রিতে মানানসই', 320, 'টি', 30],
        ['এসপিএফ সানস্ক্রিন', 'হালকা টেক্সচার ও সহজে বহনযোগ্য টিউবে প্যাক করা', 'বাইরে কাজ ও যাতায়াতের সময় ত্বকের যত্নে ব্যবহারযোগ্য', 690, 'টি', 22],
        ['অ্যালোভেরা হ্যান্ডওয়াশ', 'রিফিল করা যায় এমন বোতলে পরিচ্ছন্নতার তরল', 'বাসা, ক্লিনিক ও অফিসের হাত ধোয়ার স্থানে রাখা যায়', 240, 'বোতল', 41],
        ['প্রাথমিক চিকিৎসা বাক্স', 'প্রাথমিক পরিচর্যার প্রয়োজনীয় সরঞ্জাম গুছিয়ে রাখা আছে', 'দোকান, স্কুল ও কর্মস্থলে জরুরি ব্যবহারের জন্য উপযোগী', 950, 'বাক্স', 17],
    ],
    'শিল্প ও নির্মাণ সামগ্রী' => [
        ['পোর্টল্যান্ড সিমেন্ট', 'নির্মাণকাজের প্রচলিত মান অনুযায়ী বস্তাবন্দি', 'বাড়ি ও ছোট প্রকল্পের কাজে সরবরাহ করা হয়', 560, 'বস্তা', 90],
        ['এমএস রড', 'নির্মাণে ব্যবহারের জন্য মাপ অনুযায়ী কাটা ও বাঁধাই করা', 'বাড়ি, দোকান ও ঠিকাদারি প্রকল্পে বাল্ক সরবরাহ পাওয়া যায়', 82000, 'টন', 12],
        ['পিভিসি পানির পাইপ', 'চাপ সহনশীল পাইপে সমান দেয়াল ও মসৃণ মুখ আছে', 'বাড়ির পানি ও সেচ লাইনে বিভিন্ন দৈর্ঘ্যে ব্যবহারযোগ্য', 280, 'টি', 75],
        ['নিরাপত্তা কাজের গ্লাভস', 'মজবুত কাপড় ও হাতের তালুতে গ্রিপের আবরণ রয়েছে', 'কারখানা, গুদাম ও নির্মাণস্থলে শ্রমিকদের সুরক্ষায় কাজে লাগে', 135, 'জোড়া', 120],
        ['বৈদ্যুতিক কপার তারের কয়েল', 'পরিষ্কার কপার কন্ডাক্টর ও শক্ত ইনসুলেশন ব্যবহার করা হয়েছে', 'বাড়ি ও দোকানের ওয়্যারিংয়ের কাজে বিভিন্ন মাপ পাওয়া যায়', 3150, 'কয়েল', 22],
    ],
    'অফিস ও স্টেশনারি' => [
        ['এ৪ কাগজের রিম', 'মসৃণ সাদা কাগজে প্রিন্ট ও ফটোকপি পরিষ্কার হয়', 'স্কুল, অফিস ও প্রিন্টিং দোকানে নিয়মিত সরবরাহ করা যায়', 480, 'রিম', 80],
        ['হার্ডকভার নোটবুক', 'টেকসই মলাট ও পরিষ্কার লাইনের পাতা রয়েছে', 'শিক্ষার্থী, হিসাবরক্ষক ও অফিসের নোট নেওয়ার কাজে উপযোগী', 145, 'টি', 95],
        ['বলপেনের বাক্স', 'স্বচ্ছ কালি ও আরামদায়ক গ্রিপসহ কলম', 'স্কুল ও স্টেশনারি দোকানে খুচরা বিক্রি বা বাল্কে দেওয়া হয়', 180, 'বাক্স', 65],
        ['রঙিন ডকুমেন্ট ফোল্ডার', 'কাগজ ও নথি আলাদা করে রাখার জন্য মজবুত ফোল্ডার', 'অফিস, স্কুল ও প্রশিক্ষণ প্রতিষ্ঠানে ব্যবহার করা যায়', 55, 'টি', 110],
        ['লেজার প্রিন্টার টোনার', 'সামঞ্জস্যপূর্ণ মডেলে স্পষ্ট কালো প্রিন্ট দেয়', 'অফিস ও প্রিন্টিং সেবার নিয়মিত ব্যবহারে উপযোগী', 3650, 'টি', 8],
    ],
    'খাদ্য ও পানীয়' => [
        ['নাজিরশাইল চাল', 'বাছাই করা সরু দানার চাল পরিষ্কার করে প্যাক করা', 'বাসা, হোটেল ও খাবারের দোকানে রান্নার জন্য সরবরাহ করা হয়', 82, 'কেজি', 240],
        ['মসুর ডাল', 'পরিষ্কার ও বাছাই করা ডাল সিল করা বস্তায় পাওয়া যায়', 'পরিবার ও হোটেলের দৈনন্দিন রান্নায় ব্যবহার করা যায়', 155, 'কেজি', 160],
        ['ঘানি ভাঙা সরিষার তেল', 'সরিষার স্বাদ ও ঘ্রাণ অক্ষুণ্ণ রেখে বোতলজাত করা', 'রান্না ও ভর্তায় ব্যবহারের জন্য বিভিন্ন পরিমাণে পাওয়া যায়', 295, 'লিটার', 54],
        ['দেশি চা পাতা', 'বাছাই করা চা পাতা থেকে গাঢ় রং ও পরিচিত ঘ্রাণ পাওয়া যায়', 'চায়ের দোকান, অফিস ও বাসার নিয়মিত পরিবেশনে উপযোগী', 560, 'কেজি', 48],
        ['খাঁটি ফুলের মধু', 'পরিষ্কার কাচের জারে সিল করে সংরক্ষণ করা', 'নাশতা, পানীয় ও উপহার দেওয়ার জন্য ছোট জারে সরবরাহ করা হয়', 720, 'জার', 29],
        ['রান্নার মসলা মিশ্রণ', 'বাছাই করা শুকনো মসলার পরিমিত মিশ্রণ', 'ঘরোয়া রান্না ও ছোট খাবারের দোকানে সময় বাঁচাতে সহায়ক', 210, 'প্যাকেট', 70],
    ],
    'বই ও মিডিয়া' => [
        ['শিশুতোষ গল্পের বই সেট', 'রঙিন ছবি ও সহজ ভাষায় সাজানো গল্পের সংকলন', 'শিশুদের পড়ার অভ্যাস ও উপহার দেওয়ার জন্য উপযোগী', 750, 'সেট', 25],
        ['বাংলা উপন্যাস সংকলন', 'জনপ্রিয় লেখকদের নির্বাচিত উপন্যাস একত্রে বাঁধাই করা', 'পাঠক, বইয়ের দোকান ও পাঠাগারের সংগ্রহে রাখা যায়', 520, 'সেট', 14],
        ['ইংরেজি ব্যাকরণ সহায়িকা', 'উদাহরণসহ নিয়ম ও অনুশীলনী সহজভাবে সাজানো', 'স্কুল, কলেজ ও চাকরিপ্রার্থীদের প্রস্তুতিতে কাজে লাগে', 460, 'টি', 31],
        ['প্রাথমিক শিক্ষক নিয়োগ প্রস্তুতি', 'বিষয়ভিত্তিক প্রশ্ন ও ব্যাখ্যাসহ অনুশীলন রয়েছে', 'পরীক্ষার্থীদের বাড়িতে ও কোচিংয়ে প্রস্তুতির জন্য সহায়ক', 620, 'টি', 20],
        ['বাংলা কবিতার অডিও সংকলন', 'নির্বাচিত কবিতার আবৃত্তি ডিজিটাল মাধ্যমে সাজানো', 'শ্রবণ, পড়াশোনা ও উপহার দেওয়ার জন্য ব্যবহারযোগ্য', 350, 'সেট', 18],
    ],
    'যানবাহন ও যন্ত্রাংশ' => [
        ['মোটরসাইকেল সেফটি হেলমেট', 'শক্ত খোলস ও আরামদায়ক ভিতরের প্যাডিং রয়েছে', 'দৈনন্দিন যাতায়াতের জন্য বিভিন্ন মাপ ও রঙে পাওয়া যায়', 1750, 'টি', 23],
        ['মোটরসাইকেল টিউবলেস টায়ার', 'রাস্তার গ্রিপ ও স্থায়িত্বের কথা মাথায় রেখে তৈরি', 'জনপ্রিয় কয়েকটি মোটরসাইকেল মডেলের মাপ পাওয়া যায়', 3250, 'টি', 12],
        ['চার-স্ট্রোক ইঞ্জিন অয়েল', 'ইঞ্জিনের নিয়মিত রক্ষণাবেক্ষণের জন্য সিল করা বোতল', 'মোটরসাইকেল সার্ভিস সেন্টার ও চালকদের জন্য সরবরাহযোগ্য', 720, 'লিটার', 36],
        ['মোটরসাইকেল ব্রেক প্যাড', 'ঘর্ষণ সহনশীল উপাদানে তৈরি এবং জোড়ায় প্যাক করা', 'মেরামতের দোকান ও নিয়মিত সার্ভিসিংয়ে ব্যবহার করা যায়', 560, 'জোড়া', 28],
        ['১২ ভোল্ট মোটরসাইকেল ব্যাটারি', 'দীর্ঘস্থায়ী চার্জ ও নির্ভরযোগ্য স্টার্টের জন্য তৈরি', 'জনপ্রিয় বাইকের মডেল অনুযায়ী সংযোগ ও মাপ মিলিয়ে নিতে হবে', 6100, 'টি', 9],
    ],
    'অন্যান্য' => [
        ['পাটের বাজারের ঝুড়ি', 'স্থানীয় পাট দিয়ে হাতে বোনা ও পুনর্ব্যবহারযোগ্য', 'বাজার, উপহার ও ঘরের জিনিস গুছিয়ে রাখতে ব্যবহার করা যায়', 380, 'টি', 47],
        ['প্লাস্টিক পানির ড্রাম', 'মজবুত ঢাকনা ও সহজে বহনের হাতল রয়েছে', 'বাসা, দোকান ও ছোট প্রতিষ্ঠানে পানি সংরক্ষণে উপযোগী', 980, 'টি', 19],
        ['মাটির ফুলের টব', 'স্থানীয় মাটিতে তৈরি ও গাছের শিকড়ে বাতাস চলাচলে সহায়ক', 'বারান্দা, ছাদবাগান ও নার্সারিতে বিভিন্ন মাপে ব্যবহার করা যায়', 220, 'টি', 65],
        ['বিড়ালের শুকনো খাবার', 'পুষ্টির ভারসাম্য রেখে সিল করা প্যাকেটে সরবরাহ', 'পোষা প্রাণীর নিয়মিত খাবারের জন্য ছোট ও বড় প্যাক পাওয়া যায়', 520, 'প্যাকেট', 32],
        ['বাঁশের মাদুর', 'পরিষ্কার বাঁশে হাতে বোনা ও সহজে গুটিয়ে রাখা যায়', 'ঘর, বারান্দা ও পিকনিকে বসার কাজে ব্যবহারযোগ্য', 450, 'টি', 28],
    ],
];

$reviewProducts = [
    ['অন্যান্য', 'হাতে তৈরি বাঁশের ঝুড়ি', 'স্থানীয় বাঁশে হাতে তৈরি এবং হালকা ও টেকসই', 'বাজার করা ও ঘরের জিনিস গুছিয়ে রাখতে উপযোগী', 420, 'টি', 16, 'pending'],
    ['ইলেকট্রনিক্স', 'স্মার্ট এলইডি নাইট লাইট', 'কম বিদ্যুৎ খরচে নরম আলো দেয়', 'শিশুদের ঘর ও করিডরে রাতের আলো হিসেবে ব্যবহার করা যায়', 390, 'টি', 20, 'pending'],
    ['খাদ্য ও পানীয়', 'খেজুরের গুড়', 'মৌসুমি খেজুরের রস থেকে প্রস্তুত ও প্যাক করা', 'পিঠা, পায়েস ও শীতের খাবারে ব্যবহারযোগ্য', 480, 'কেজি', 34, 'pending'],
    ['মোবাইল ও কম্পিউটার', 'ইউএসবি ডেস্ক মাইক্রোফোন', 'অনলাইন কথোপকথনে পরিষ্কার শব্দ ধারণ করে', 'অনলাইন ক্লাস, সভা ও কনটেন্ট রেকর্ডিংয়ে ব্যবহার করা যায়', 1350, 'টি', 12, 'rejected'],
    ['ফ্যাশন ও পোশাক', 'হাতে আঁকা সুতির শার্ট', 'রঙিন কাপড়ে হাতে আঁকা নকশা আছে', 'দৈনন্দিন ও উৎসবের পোশাকে ব্যবহারযোগ্য', 1250, 'টি', 15, 'rejected'],
];

$inquiryMessages = [
    'পণ্যটি কি আজকের মধ্যে ঢাকায় পাঠানো সম্ভব? ডেলিভারি খরচ জানালে অর্ডার নিশ্চিত করব।',
    'আমাদের দোকানের জন্য ২০টি লাগবে। একসঙ্গে নিলে কোনো ছাড় আছে কি?',
    'ছবির রংটি বাস্তবে একই থাকবে তো? প্যাকেটের মাপটাও জানাবেন।',
    'চট্টগ্রামে কুরিয়ারে পাঠালে পৌঁছাতে কত দিন লাগবে?',
    'পণ্যটি নতুন এবং ওয়ারেন্টিসহ কি না জানালে উপকার হয়।',
    'দুইটি নিলে মোট দাম ও সরবরাহের সময় জানাবেন।',
    'রাজশাহীতে সরাসরি সংগ্রহের সুযোগ আছে কি?',
    'আমাদের প্রতিষ্ঠানের জন্য নিয়মিত সরবরাহ করতে পারবেন?',
    'প্যাকেটের ভেতরে কী কী থাকবে তা একটু বিস্তারিত বলবেন।',
    'খুলনায় পাঠানোর ব্যবস্থা থাকলে একটি নমুনা নিতে চাই।',
    'পাইকারি পরিমাণে ৫০টি নিলে প্রতি পিসের দাম কত হবে?',
    'পণ্যটি ব্যবহারের নিয়ম ও সংরক্ষণের সময়সীমা জানাবেন।',
    'সিলেটে কুরিয়ার চার্জসহ মোট কত পড়বে?',
    'এই মডেলটি কি এখন মজুতে আছে? দ্রুত জানালে অর্ডার দেব।',
    'দোকানে বিক্রির জন্য কয়েকটি রঙ ও মাপ একসঙ্গে নেওয়া যাবে?',
    'বরিশালে পাঠানোর আগে প্যাকেটের ছবি দিতে পারবেন কি?',
    'আমাদের স্কুলের জন্য ৩০টি দরকার। বিল দেওয়ার ব্যবস্থা আছে?',
    'একটি পণ্য আগে দেখে নিয়ে তারপর বড় অর্ডার করতে চাই।',
    'পণ্যের উপাদান এবং যত্ন নেওয়ার নির্দেশনা জানাবেন।',
    'রংপুরে সরবরাহের সম্ভাব্য তারিখ ও খরচ জানাবেন।',
    'কুমিল্লায় দোকান থেকে সংগ্রহ করা যাবে, নাকি কুরিয়ার করতে হবে?',
    'একাধিক কার্টন নিলে প্যাকেজিং কীভাবে করবেন?',
    'পণ্যটি কি উপহার দেওয়ার মতো প্যাকেটে পাওয়া যাবে?',
    'মজুতের পরিমাণ এবং পরের চালান আসার সময় জানালে সুবিধা হয়।',
    'বিকাশে পেমেন্ট করলে অর্ডার নিশ্চিত করার নিয়মটি জানাবেন।',
];

$companyNames = [
    'আল-আমিন ট্রেডার্স', 'নতুন বাজার স্টোর', 'মেঘনা এন্টারপ্রাইজ', 'প্রগতি ডিস্ট্রিবিউশন',
    'বন্ধন ভ্যারাইটি শপ', 'সোনার বাংলা সাপ্লাই', 'নিরাপদ বিল্ডার্স', 'নগর স্টেশনারি',
    'সবুজ কৃষি ভাণ্ডার', 'রহমান মোটর পার্টস', 'নূর ফার্নিচার হাউস', 'আস্থা কনজিউমারস',
    'জননী গার্মেন্টস', 'পূর্বালী ইলেকট্রনিক্স', 'আলোর পাঠাগার', 'দেশি খাবার কর্নার',
    'শাপলা হোম ডেকর', 'ইউনাইটেড অফিস সাপ্লাই', 'তরঙ্গ ফ্যাশন', 'সেবা মেডিকেল স্টোর',
    'চৌধুরী এগ্রো', 'সিটি হার্ডওয়্যার', 'বিসমিল্লাহ হোলসেল', 'মা-বাবা এন্টারপ্রাইজ',
    'প্রিয়জন বুক কর্নার', 'মোটর কেয়ার বিডি', 'উত্তরা ট্রেড লিংক', 'রূপসী ক্রাফট',
    'তাজা বাজার', 'গ্রামীণ সরবরাহ',
];

$requestProducts = [
    ['প্যাকেটজাত চাল', '৫০০', 'কেজি', 76, 'ঢাকা', 'গাজীপুর'],
    ['মসুর ডাল', '৩০০', 'কেজি', 142, 'চট্টগ্রাম', 'কুমিল্লা'],
    ['সুতির পাঞ্জাবি', '৮০', 'টি', 1100, 'রাজশাহী', 'ঢাকা'],
    ['এ৪ কাগজ', '১২০', 'রিম', 430, 'খুলনা', 'যশোর'],
    ['এলইডি বাল্ব', '২০০', 'টি', 210, 'সিলেট', 'মৌলভীবাজার'],
    ['পিভিসি পানির পাইপ', '১৫০', 'টি', 245, 'বরিশাল', 'পটুয়াখালী'],
    ['বিছানার চাদর', '৬০', 'সেট', 1080, 'রংপুর', 'দিনাজপুর'],
    ['মোটরসাইকেল ইঞ্জিন অয়েল', '১০০', 'লিটার', 640, 'কুমিল্লা', 'চট্টগ্রাম'],
    ['সরিষার তেল', '৮০', 'লিটার', 270, 'ঢাকা', 'নারায়ণগঞ্জ'],
    ['শিশুদের গল্পের বই', '১২০', 'সেট', 620, 'চট্টগ্রাম', 'ফেনী'],
    ['স্টিলের পানির বোতল', '১০০', 'টি', 490, 'রাজশাহী', 'নাটোর'],
    ['ক্যানভাস ব্যাগ', '১৫০', 'টি', 430, 'খুলনা', 'সাতক্ষীরা'],
    ['নিরাপত্তা গ্লাভস', '২০০', 'জোড়া', 110, 'সিলেট', 'হবিগঞ্জ'],
    ['দেশি চা পাতা', '৮০', 'কেজি', 510, 'বরিশাল', 'ঝালকাঠি'],
    ['মেলামাইন ডিনার সেট', '৫০', 'সেট', 1820, 'রংপুর', 'কুড়িগ্রাম'],
    ['নোটবুক', '৩০০', 'টি', 115, 'কুমিল্লা', 'ঢাকা'],
    ['পাওয়ার ব্যাংক', '৪০', 'টি', 1550, 'ঢাকা', 'চট্টগ্রাম'],
    ['মাটির ফুলের টব', '২০০', 'টি', 170, 'চট্টগ্রাম', 'কক্সবাজার'],
    ['খাঁটি ফুলের মধু', '৬০', 'জার', 640, 'রাজশাহী', 'বগুড়া'],
    ['মোটরসাইকেল হেলমেট', '৪০', 'টি', 1500, 'খুলনা', 'ঢাকা'],
    ['কাঠের চেয়ার', '৩০', 'টি', 2100, 'সিলেট', 'ঢাকা'],
    ['ভেষজ চুলের তেল', '১০০', 'বোতল', 330, 'বরিশাল', 'ভোলা'],
    ['কপার তারের কয়েল', '২৫', 'কয়েল', 2900, 'রংপুর', 'ঢাকা'],
    ['শিশুদের পোশাক', '৭০', 'সেট', 620, 'কুমিল্লা', 'নোয়াখালী'],
    ['রিচার্জেবল বাতি', '৬০', 'টি', 1080, 'ঢাকা', 'ময়মনসিংহ'],
    ['বিড়ালের শুকনো খাবার', '৮০', 'প্যাকেট', 460, 'চট্টগ্রাম', 'কুমিল্লা'],
    ['মসলা মিশ্রণ', '২০০', 'প্যাকেট', 175, 'রাজশাহী', 'ঢাকা'],
    ['বইয়ের র‍্যাক', '১৫', 'টি', 3350, 'খুলনা', 'বরিশাল'],
    ['বাঁশের মাদুর', '১০০', 'টি', 360, 'সিলেট', 'ঢাকা'],
    ['ডিজিটাল রাইস কুকার', '২৫', 'টি', 2200, 'বরিশাল', 'পটুয়াখালী'],
];

$requestDetails = [
    'দোকানের নিয়মিত বিক্রির জন্য মানসম্মত পণ্য প্রয়োজন। সরবরাহের সময় ও পরিবহন খরচ quotation-এ উল্লেখ করবেন।',
    'প্রতিষ্ঠানের মাসিক চাহিদা মেটাতে নির্ভরযোগ্য সরবরাহকারী খুঁজছি। নমুনা এবং প্যাকেজিংয়ের তথ্যসহ দর জানাবেন।',
    'এই মৌসুমে একবারে বড় পরিমাণ নেওয়ার পরিকল্পনা আছে। পণ্যের মান ও পরিশোধের শর্ত আগে নিশ্চিত করতে চাই।',
    'আমাদের শাখাগুলোতে নিয়মিত সরবরাহ দিতে হবে। প্রথম চালানের সম্ভাব্য তারিখ quotation-এ লিখুন।',
    'পাইকারি বাজারে পুনর্বিক্রয়ের জন্য পণ্য সংগ্রহ করছি। পরিমাণ অনুযায়ী মূল্য ও ডেলিভারি ব্যবস্থা জানাবেন।',
];

$productRows = [];
foreach ($productGroups as $category => $items) {
    foreach ($items as $item) {
        $productRows[] = [
            'category' => $category,
            'title' => $item[0],
            'feature' => $item[1],
            'use' => $item[2],
            'price' => $item[3],
            'unit' => $item[4],
            'stock' => $item[5],
            'status' => 'approved',
        ];
    }
}
foreach ($reviewProducts as $item) {
    $productRows[] = [
        'category' => $item[0],
        'title' => $item[1],
        'feature' => $item[2],
        'use' => $item[3],
        'price' => $item[4],
        'unit' => $item[5],
        'stock' => $item[6],
        'status' => $item[7],
    ];
}

function seed_description(array $product, int $index): string {
    $closings = [
        'অর্ডারের আগে মাপ, মজুত এবং সরবরাহের সময় বিক্রেতার সঙ্গে মিলিয়ে নিন।',
        'দোকান ও প্রতিষ্ঠানের জন্য একাধিক পরিমাণে নিতে চাইলে আগে মজুত নিশ্চিত করুন।',
        'প্যাকেটের পরিমাণ ও ডেলিভারি খরচ জানতে বিক্রেতার সঙ্গে যোগাযোগ করতে পারেন।',
        'নিয়মিত সরবরাহের প্রয়োজন হলে অর্ডারের সময়সূচি আগেই আলোচনা করে নিন।',
        'পাইকারি পরিমাণে নেওয়ার আগে নমুনা, পরিবহন ও সরবরাহের সময় যাচাই করুন।',
    ];
    return 'পণ্যটি ' . $product['feature'] . '। ' . $product['use'] . '। ' . $closings[$index % count($closings)];
}

function seed_sql_string(string $value): string {
    return "'" . str_replace(["\\", "'"], ["\\\\", "''"], $value) . "'";
}

function seed_sql_value(mixed $value): string {
    if ($value === null) return 'NULL';
    if (is_int($value) || is_float($value)) return (string) $value;
    return seed_sql_string((string) $value);
}

function seed_sql_statement(string $sql): void {
    echo $sql, ";\n";
}

function seed_assign_categories(array $products, array $categories): array {
    if (!$categories) throw new RuntimeException('mp_categories()-এ কোনো সক্রিয় ক্যাটাগরি নেই।');
    if (count($categories) > 60) throw new RuntimeException('৬০টি অনুমোদিত পণ্যে সক্রিয় সব ক্যাটাগরি কভার করা সম্ভব নয়।');

    $approved = array_slice($products, 0, 60);
    $review = array_slice($products, 60);
    $counts = array_fill_keys($categories, 0);
    foreach ($approved as &$product) {
        if (!in_array($product['category'], $categories, true)) {
            $leastUsed = array_keys($counts, min($counts), true);
            $product['category'] = $leastUsed[0];
        }
        $counts[$product['category']]++;
    }
    unset($product);

    foreach ($categories as $category) {
        if ($counts[$category] > 0) continue;
        arsort($counts);
        $sourceCategory = array_key_first(array_filter($counts, static fn(int $count): bool => $count > 1));
        if ($sourceCategory === null) throw new RuntimeException('সব ক্যাটাগরি কভার করার মতো পণ্য নেই।');
        foreach ($approved as &$product) {
            if ($product['category'] === $sourceCategory) {
                $product['category'] = $category;
                $counts[$sourceCategory]--;
                $counts[$category]++;
                break;
            }
        }
        unset($product);
    }

    foreach ($review as &$product) {
        if (!in_array($product['category'], $categories, true)) {
            $leastUsed = array_keys($counts, min($counts), true);
            $product['category'] = $leastUsed[0];
        }
        $counts[$product['category']]++;
    }
    unset($product);
    return array_merge($approved, $review);
}

function seed_build_sql(array $users, array $products, array $requestProducts, array $inquiryMessages, array $companyNames, array $requestDetails): void {
    $passwordHash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);
    echo "-- Generated by php seed/seed_demo.php --export-sql. Images are generated by the PHP seeder.\n";
    echo "USE eksathe_bangladesh;\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n";
    foreach ($users as $key => $user) {
        $values = implode(',', array_map('seed_sql_value', [$user['full_name'], $user['email'], $user['phone'], $passwordHash, $user['role'], $user['status']]));
        seed_sql_statement("INSERT INTO users (full_name,email,phone,password_hash,role,status) SELECT {$values} WHERE NOT EXISTS (SELECT 1 FROM users WHERE email=" . seed_sql_value($user['email']) . ')');
        echo "SET @demo_new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), 0);\n";
        seed_sql_statement('INSERT IGNORE INTO seed_demo_records (seed_key,entity_type,entity_id) SELECT ' . seed_sql_value('user:' . $key) . ",'user',@demo_new_id WHERE @demo_new_id > 0");
    }

    $sellerKeys = array_values(array_filter(array_keys($users), static fn(string $key): bool => str_starts_with($key, 'seller:')));
    $approvedKeys = [];
    foreach ($products as $index => $product) {
        $number = $index + 1;
        $key = sprintf('p%03d', $number);
        $seedKey = 'product:' . $key;
        $sellerKey = $sellerKeys[$index % count($sellerKeys)];
        $sellerId = "(SELECT entity_id FROM seed_demo_records WHERE seed_key=" . seed_sql_value('user:' . $sellerKey) . " AND entity_type='user')";
        $adminId = "(SELECT entity_id FROM seed_demo_records WHERE seed_key='user:admin' AND entity_type='user')";
        $days = ($index * 37) % 60;
        $createdAt = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        $description = seed_description($product, $index);
        $reviewedBy = $product['status'] === 'pending' ? 'NULL' : $adminId;
        $sql = 'INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status,reviewed_by,reviewed_at,created_at) '
            . 'SELECT ' . $sellerId . ',' . implode(',', array_map('seed_sql_value', [$product['title'], $description, $product['category'], $product['price'], $product['unit'], $product['stock']]))
            . ',' . seed_sql_value($users[$sellerKey]['district']) . ','
            . '(SELECT phone FROM users WHERE id=' . $sellerId . '),NULL,' . seed_sql_value($product['status']) . ',' . $reviewedBy . ','
            . ($product['status'] === 'pending' ? 'NULL' : $createdAt) . ',' . $createdAt
            . ' WHERE ' . $sellerId . ' IS NOT NULL AND ' . $adminId . ' IS NOT NULL'
            . ' AND NOT EXISTS (SELECT 1 FROM seed_demo_records WHERE seed_key=' . seed_sql_value($seedKey) . ')'
            . ' AND NOT EXISTS (SELECT 1 FROM mp_products WHERE seller_id=' . $sellerId . ' AND title=' . seed_sql_value($product['title']) . ')';
        seed_sql_statement($sql);
        echo "SET @demo_new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), 0);\n";
        seed_sql_statement('INSERT IGNORE INTO seed_demo_records (seed_key,entity_type,entity_id) SELECT ' . seed_sql_value($seedKey) . ",'product',@demo_new_id WHERE @demo_new_id > 0");
        if ($product['status'] === 'approved') $approvedKeys[] = $key;
    }

    foreach ($inquiryMessages as $index => $message) {
        $number = $index + 1;
        $productKey = 'product:' . $approvedKeys[$index % count($approvedKeys)];
        $buyerKey = 'user:buyer:' . sprintf('%02d', ($index % 10) + 1);
        $productId = '(SELECT entity_id FROM seed_demo_records WHERE seed_key=' . seed_sql_value($productKey) . " AND entity_type='product')";
        $buyerId = '(SELECT entity_id FROM seed_demo_records WHERE seed_key=' . seed_sql_value($buyerKey) . " AND entity_type='user')";
        $days = ($index * 7) % 60;
        $createdAt = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        $sql = 'INSERT INTO mp_inquiries (product_id,buyer_user_id,buyer_name,buyer_phone,quantity,message,created_at) '
            . 'SELECT ' . $productId . ',' . $buyerId . ',' . seed_sql_value($users['buyer:' . sprintf('%02d', ($index % 10) + 1)]['full_name'])
            . ',' . seed_sql_value($users['buyer:' . sprintf('%02d', ($index % 10) + 1)]['phone']) . ',' . (1 + ($index % 3)) . ',' . seed_sql_value($message) . ',' . $createdAt
            . ' WHERE ' . $productId . ' IS NOT NULL AND ' . $buyerId . ' IS NOT NULL'
            . ' AND NOT EXISTS (SELECT 1 FROM seed_demo_records WHERE seed_key=' . seed_sql_value('inquiry:' . sprintf('%02d', $number)) . ')'
            . ' AND NOT EXISTS (SELECT 1 FROM mp_inquiries WHERE product_id=' . $productId . ' AND buyer_user_id=' . $buyerId . ' AND message=' . seed_sql_value($message) . ')';
        seed_sql_statement($sql);
        echo "SET @demo_new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), 0);\n";
        seed_sql_statement('INSERT IGNORE INTO seed_demo_records (seed_key,entity_type,entity_id) SELECT ' . seed_sql_value('inquiry:' . sprintf('%02d', $number)) . ",'inquiry',@demo_new_id WHERE @demo_new_id > 0");
    }

    $statusValues = ['new', 'reviewing', 'matched', 'completed', 'cancelled'];
    foreach ($requestProducts as $index => $request) {
        $number = $index + 1;
        $status = $statusValues[$index % count($statusValues)];
        $requestType = $index % 2 === 0 ? 'buy' : 'supply';
        $userKey = $requestType === 'buy' ? 'buyer:' . sprintf('%02d', ($index % 10) + 1) : $sellerKeys[$index % count($sellerKeys)];
        $userId = '(SELECT entity_id FROM seed_demo_records WHERE seed_key=' . seed_sql_value('user:' . $userKey) . " AND entity_type='user')";
        $company = $companyNames[$index];
        $details = $requestDetails[$index % count($requestDetails)] . ' প্রতিষ্ঠান: ' . $company . '।';
        $days = ($index * 11) % 60;
        $createdAt = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        $sql = 'INSERT INTO mp_wholesale_requests (user_id,request_type,product_name,quantity,unit,target_price,location,delivery_location,phone,details,status,is_public,created_at) '
            . 'SELECT ' . $userId . ',' . seed_sql_value($requestType) . ',' . seed_sql_value($request[0]) . ',' . seed_sql_value($request[1]) . ','
            . seed_sql_value($request[2]) . ',' . seed_sql_value($request[3]) . ',' . seed_sql_value($request[4]) . ',' . seed_sql_value($request[5]) . ','
            . '(SELECT phone FROM users WHERE id=' . $userId . '),' . seed_sql_value($details) . ',' . seed_sql_value($status) . ',' . ($index % 5 === 0 ? '0' : '1') . ',' . $createdAt
            . ' WHERE ' . $userId . ' IS NOT NULL AND NOT EXISTS (SELECT 1 FROM seed_demo_records WHERE seed_key=' . seed_sql_value('wholesale:' . sprintf('%02d', $number)) . ')'
            . ' AND NOT EXISTS (SELECT 1 FROM mp_wholesale_requests WHERE user_id=' . $userId . ' AND request_type=' . seed_sql_value($requestType) . ' AND product_name=' . seed_sql_value($request[0]) . ' AND details=' . seed_sql_value($details) . ')';
        seed_sql_statement($sql);
        echo "SET @demo_new_id = IF(ROW_COUNT() = 1, LAST_INSERT_ID(), 0);\n";
        seed_sql_statement('INSERT IGNORE INTO seed_demo_records (seed_key,entity_type,entity_id) SELECT ' . seed_sql_value('wholesale:' . sprintf('%02d', $number)) . ",'wholesale_request',@demo_new_id WHERE @demo_new_id > 0");
    }

    echo "COMMIT;\n";
    echo "SELECT entity_type, COUNT(*) AS demo_rows FROM seed_demo_records GROUP BY entity_type ORDER BY entity_type;\n";
}

function seed_assert_tracking_table(PDO $pdo): void {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $stmt->execute(['seed_demo_records']);
    if ((int) $stmt->fetchColumn() !== 1) {
        throw new RuntimeException('প্রথমে migrations/008_demo_seed_tracking.sql চালান।');
    }
}

function seed_record_id(PDO $pdo, string $key, string $type): ?int {
    $stmt = $pdo->prepare('SELECT entity_id FROM seed_demo_records WHERE seed_key=? AND entity_type=?');
    $stmt->execute([$key, $type]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

function seed_mark(PDO $pdo, string $key, string $type, int $id): void {
    $stmt = $pdo->prepare('INSERT INTO seed_demo_records (seed_key,entity_type,entity_id) VALUES (?,?,?)');
    $stmt->execute([$key, $type, $id]);
}

function seed_user(PDO $pdo, string $key, array $user, string $passwordHash): array {
    $seedKey = 'user:' . $key;
    $id = seed_record_id($pdo, $seedKey, 'user');
    if ($id !== null) {
        $stmt = $pdo->prepare('SELECT id,email FROM users WHERE id=?');
        $stmt->execute([$id]);
        $existing = $stmt->fetch();
        if (!$existing || $existing['email'] !== $user['email']) {
            throw new RuntimeException('Demo user registry-তে অসামঞ্জস্য পাওয়া গেছে: ' . $user['email']);
        }
        return ['id' => $id, 'inserted' => false];
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email=?');
    $stmt->execute([$user['email']]);
    if ($stmt->fetchColumn() !== false) {
        throw new RuntimeException('এই demo ইমেইলটি অন্য অ্যাকাউন্টে ব্যবহৃত: ' . $user['email'] . '. নিরাপত্তার জন্য সেটি পরিবর্তন করা হয়নি।');
    }

    $stmt = $pdo->prepare('INSERT INTO users (full_name,email,phone,password_hash,role,status) VALUES (?,?,?,?,?,?)');
    $stmt->execute([$user['full_name'], $user['email'], $user['phone'], $passwordHash, $user['role'], $user['status']]);
    $id = (int) $pdo->lastInsertId();
    seed_mark($pdo, $seedKey, 'user', $id);
    return ['id' => $id, 'inserted' => true];
}

function seed_product(PDO $pdo, string $key, array $product, int $sellerId, int $adminId, string $imagePath, string $createdAt, string $description): array {
    $seedKey = 'product:' . $key;
    $id = seed_record_id($pdo, $seedKey, 'product');
    if ($id !== null) {
        $stmt = $pdo->prepare('SELECT id FROM mp_products WHERE id=?');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() === false) {
            $stmt = $pdo->prepare('DELETE FROM seed_demo_records WHERE seed_key=?');
            $stmt->execute([$seedKey]);
            $id = null;
        }
    }

    $reviewedBy = $product['status'] === 'pending' ? null : $adminId;
    $reviewedAt = $product['status'] === 'pending' ? null : $createdAt;
    if ($id === null) {
        $stmt = $pdo->prepare('SELECT id FROM mp_products WHERE seller_id=? AND title=? LIMIT 1');
        $stmt->execute([$sellerId, $product['title']]);
        if ($stmt->fetchColumn() !== false) {
            throw new RuntimeException('একই demo বিক্রেতার অধীনে পণ্যের নাম আগে থেকেই আছে: ' . $product['title']);
        }
        $stmt = $pdo->prepare('INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status,reviewed_by,reviewed_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$sellerId, $product['title'], $description, $product['category'], $product['price'], $product['unit'], $product['stock'], $product['location'], $product['contact_phone'], $imagePath, $product['status'], $reviewedBy, $reviewedAt, $createdAt]);
        $id = (int) $pdo->lastInsertId();
        seed_mark($pdo, $seedKey, 'product', $id);
        return ['id' => $id, 'inserted' => true];
    }

    $stmt = $pdo->prepare('UPDATE mp_products SET seller_id=?,title=?,description=?,category=?,price=?,unit=?,stock=?,location=?,contact_phone=?,image_path=?,status=?,reviewed_by=?,reviewed_at=? WHERE id=?');
    $stmt->execute([$sellerId, $product['title'], $description, $product['category'], $product['price'], $product['unit'], $product['stock'], $product['location'], $product['contact_phone'], $imagePath, $product['status'], $reviewedBy, $reviewedAt, $id]);
    return ['id' => $id, 'inserted' => false];
}

function seed_insert_inquiry(PDO $pdo, string $key, array $buyer, int $buyerId, int $productId, int $quantity, string $message, string $createdAt): bool {
    $seedKey = 'inquiry:' . $key;
    $id = seed_record_id($pdo, $seedKey, 'inquiry');
    if ($id !== null) {
        $stmt = $pdo->prepare('SELECT id FROM mp_inquiries WHERE id=?');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() !== false) return false;
        $stmt = $pdo->prepare('DELETE FROM seed_demo_records WHERE seed_key=?');
        $stmt->execute([$seedKey]);
    }
    $stmt = $pdo->prepare('SELECT id FROM mp_inquiries WHERE product_id=? AND buyer_user_id=? AND message=? LIMIT 1');
    $stmt->execute([$productId, $buyerId, $message]);
    if ($stmt->fetchColumn() !== false) {
        throw new RuntimeException('Demo inquiry-এর মতো একটি অচিহ্নিত inquiry আছে; সেটি পরিবর্তন করা হয়নি।');
    }
    $stmt = $pdo->prepare('INSERT INTO mp_inquiries (product_id,buyer_user_id,buyer_name,buyer_phone,quantity,message,created_at) VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([$productId, $buyerId, $buyer['full_name'], $buyer['phone'], $quantity, $message, $createdAt]);
    seed_mark($pdo, $seedKey, 'inquiry', (int) $pdo->lastInsertId());
    return true;
}

function seed_insert_request(PDO $pdo, string $key, int $userId, string $requestType, array $request, string $details, string $status, int $isPublic, string $phone, string $createdAt): bool {
    $seedKey = 'wholesale:' . $key;
    $id = seed_record_id($pdo, $seedKey, 'wholesale_request');
    if ($id !== null) {
        $stmt = $pdo->prepare('SELECT id FROM mp_wholesale_requests WHERE id=?');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() !== false) return false;
        $stmt = $pdo->prepare('DELETE FROM seed_demo_records WHERE seed_key=?');
        $stmt->execute([$seedKey]);
    }
    $stmt = $pdo->prepare('SELECT id FROM mp_wholesale_requests WHERE user_id=? AND request_type=? AND product_name=? AND details=? LIMIT 1');
    $stmt->execute([$userId, $requestType, $request[0], $details]);
    if ($stmt->fetchColumn() !== false) {
        throw new RuntimeException('Demo wholesale request-এর মতো একটি অচিহ্নিত অনুরোধ আছে; সেটি পরিবর্তন করা হয়নি।');
    }
    $stmt = $pdo->prepare('INSERT INTO mp_wholesale_requests (user_id,request_type,product_name,quantity,unit,target_price,location,delivery_location,phone,details,status,is_public,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$userId, $requestType, $request[0], $request[1], $request[2], $request[3], $request[4], $request[5], $phone, $details, $status, $isPublic, $createdAt]);
    seed_mark($pdo, $seedKey, 'wholesale_request', (int) $pdo->lastInsertId());
    return true;
}

function seed_image(array $product, string $path, array &$createdFiles, array $categoryColors): void {
    if (is_file($path)) return;
    if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        throw new RuntimeException('পণ্যের JPG তৈরির জন্য PHP GD extension চালু করুন (php.ini-তে extension=gd)।');
    }
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('uploads/marketplace ফোল্ডার তৈরি করা যায়নি।');
    }

    $image = imagecreatetruecolor(800, 600);
    if (!$image) throw new RuntimeException('পণ্যের ছবি তৈরির জন্য GD canvas তৈরি করা যায়নি।');
    $base = $categoryColors[$product['category']] ?? '#26734d';
    $hex = ltrim($base, '#');
    $red = hexdec(substr($hex, 0, 2));
    $green = hexdec(substr($hex, 2, 2));
    $blue = hexdec(substr($hex, 4, 2));
    for ($y = 0; $y < 600; $y++) {
        $ratio = $y / 599;
        $color = imagecolorallocate($image, (int) ($red + (245 - $red) * $ratio), (int) ($green + (248 - $green) * $ratio), (int) ($blue + (241 - $blue) * $ratio));
        imageline($image, 0, $y, 799, $y, $color);
    }

    $font = __DIR__ . '/fonts/NotoSansBengali-Regular.ttf';
    if (is_file($font) && function_exists('imagettftext')) {
        $white = imagecolorallocate($image, 255, 255, 255);
        $dark = imagecolorallocate($image, 21, 54, 37);
        $accent = imagecolorallocate($image, 255, 255, 255);
        imagefilledellipse($image, 400, 245, 250, 250, $accent);
        $initial = mb_substr($product['title'], 0, 1, 'UTF-8');
        $bounds = imagettfbbox(150, 0, $font, $initial);
        if ($bounds === false) {
            imagedestroy($image);
            throw new RuntimeException('Bundled Noto Sans Bengali TTF দিয়ে পণ্যের initial আঁকা যায়নি।');
        }
        $textWidth = $bounds[2] - $bounds[0];
        $textHeight = $bounds[1] - $bounds[7];
        if (imagettftext($image, 150, 0, (int) (400 - $textWidth / 2), (int) (245 + $textHeight / 2), $dark, $font, $initial) === false
            || imagettftext($image, 28, 0, 70, 500, $white, $font, 'একসাথে বাংলাদেশ · ' . $product['category']) === false) {
            imagedestroy($image);
            throw new RuntimeException('Bundled Noto Sans Bengali TTF দিয়ে ছবির লেখা আঁকা যায়নি।');
        }
    }

    if (!imagejpeg($image, $path, 88)) {
        imagedestroy($image);
        throw new RuntimeException('পণ্যের JPG সংরক্ষণ করা যায়নি: ' . basename($path));
    }
    imagedestroy($image);
    $createdFiles[] = $path;
}

function seed_created_at(int $days): string {
    return (new DateTimeImmutable('now'))->modify('-' . $days . ' days')->format('Y-m-d H:i:s');
}

function seed_fk_references(PDO $pdo, string $table, int $id): array {
    $stmt = $pdo->prepare('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?');
    $stmt->execute([$table]);
    $references = [];
    foreach ($stmt->fetchAll() as $reference) {
        $childTable = (string) $reference['TABLE_NAME'];
        $childColumn = (string) $reference['COLUMN_NAME'];
        if (!preg_match('/^[A-Za-z0-9_]+$/', $childTable . $childColumn)) {
            throw new RuntimeException('ডাটাবেসে অপ্রত্যাশিত foreign-key নাম পাওয়া গেছে।');
        }
        $count = $pdo->prepare("SELECT COUNT(*) FROM `{$childTable}` WHERE `{$childColumn}`=?");
        $count->execute([$id]);
        if ((int) $count->fetchColumn() > 0) $references[] = $childTable . '.' . $childColumn;
    }
    return $references;
}

function seed_reset(PDO $pdo): void {
    seed_assert_tracking_table($pdo);
    $pdo->beginTransaction();
    $deleted = ['inquiry' => 0, 'wholesale_request' => 0, 'product' => 0, 'user' => 0];
    $retained = [];
    $deletedImages = [];
    try {
        foreach ([
            'inquiry' => ['table' => 'mp_inquiries', 'prefix' => 'inquiry:'],
            'wholesale_request' => ['table' => 'mp_wholesale_requests', 'prefix' => 'wholesale:'],
        ] as $type => $mapping) {
            $stmt = $pdo->prepare('SELECT seed_key,entity_id FROM seed_demo_records WHERE entity_type=? ORDER BY seed_key');
            $stmt->execute([$type]);
            foreach ($stmt->fetchAll() as $record) {
                $delete = $pdo->prepare('DELETE FROM `' . $mapping['table'] . '` WHERE id=?');
                $delete->execute([(int) $record['entity_id']]);
                if ($delete->rowCount() > 0) $deleted[$type]++;
                $stmt = $pdo->prepare('DELETE FROM seed_demo_records WHERE seed_key=?');
                $stmt->execute([$record['seed_key']]);
            }
        }

        $stmt = $pdo->prepare('SELECT seed_key,entity_id FROM seed_demo_records WHERE entity_type=? ORDER BY seed_key');
        $stmt->execute(['product']);
        foreach ($stmt->fetchAll() as $record) {
            $id = (int) $record['entity_id'];
            $references = seed_fk_references($pdo, 'mp_products', $id);
            if ($references) {
                $retained[] = 'product#' . $id . ' (' . implode(', ', $references) . ')';
                continue;
            }
            $find = $pdo->prepare('SELECT image_path FROM mp_products WHERE id=?');
            $find->execute([$id]);
            $imagePath = $find->fetchColumn();
            $delete = $pdo->prepare('DELETE FROM mp_products WHERE id=?');
            $delete->execute([$id]);
            if ($delete->rowCount() > 0) {
                $deleted['product']++;
                if (is_string($imagePath) && preg_match('~^uploads/marketplace/demo-product-[a-z0-9-]+\\.jpg$~', $imagePath)) {
                    $deletedImages[] = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath);
                }
                $stmt = $pdo->prepare('DELETE FROM seed_demo_records WHERE seed_key=?');
                $stmt->execute([$record['seed_key']]);
            } else {
                $stmt = $pdo->prepare('DELETE FROM seed_demo_records WHERE seed_key=?');
                $stmt->execute([$record['seed_key']]);
            }
        }

        $stmt = $pdo->prepare('SELECT seed_key,entity_id FROM seed_demo_records WHERE entity_type=? ORDER BY seed_key');
        $stmt->execute(['user']);
        foreach ($stmt->fetchAll() as $record) {
            $id = (int) $record['entity_id'];
            $references = seed_fk_references($pdo, 'users', $id);
            if ($references) {
                $retained[] = 'user#' . $id . ' (' . implode(', ', $references) . ')';
                continue;
            }
            $delete = $pdo->prepare('DELETE FROM users WHERE id=?');
            $delete->execute([$id]);
            if ($delete->rowCount() > 0) $deleted['user']++;
            $stmt = $pdo->prepare('DELETE FROM seed_demo_records WHERE seed_key=?');
            $stmt->execute([$record['seed_key']]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }

    foreach (array_unique($deletedImages) as $image) {
        $root = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'marketplace');
        $realFile = realpath($image);
        if ($root && $realFile && str_starts_with($realFile, $root . DIRECTORY_SEPARATOR) && is_file($realFile) && !unlink($realFile)) {
            throw new RuntimeException('Demo image মুছতে ব্যর্থ: ' . basename($realFile));
        }
    }

    echo 'Demo reset সম্পন্ন। মুছে ফেলা rows: '
        . 'users=' . $deleted['user'] . ', products=' . $deleted['product']
        . ', inquiries=' . $deleted['inquiry'] . ', wholesale_requests=' . $deleted['wholesale_request'] . PHP_EOL;
    if ($retained) {
        echo "বাস্তব/অচিহ্নিত সম্পর্কিত ডেটা রক্ষার জন্য কিছু demo row রাখা হয়েছে:\n";
        foreach ($retained as $record) echo ' - ' . $record . PHP_EOL;
    }
}

function seed_run(PDO $pdo, array $users, array $productRows, array $inquiryMessages, array $requestProducts, array $companyNames, array $requestDetails): void {
    seed_assert_tracking_table($pdo);
    if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        throw new RuntimeException('পণ্যের JPG তৈরির জন্য PHP GD extension চালু করুন (php.ini-তে extension=gd)।');
    }

    $productRows = seed_assign_categories($productRows, mp_categories());

    $pdo->beginTransaction();
    $newFiles = [];
    $inserted = ['user' => 0, 'product' => 0, 'inquiry' => 0, 'wholesale_request' => 0];
    try {
        $userIds = [];
        $passwordHash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);
        foreach ($users as $key => $user) {
            $result = seed_user($pdo, $key, $user, $passwordHash);
            $userIds[$key] = $result['id'];
            if ($result['inserted']) $inserted['user']++;
        }
        $adminId = $userIds['admin'];
        $sellerKeys = array_values(array_filter(array_keys($users), static fn(string $key): bool => str_starts_with($key, 'seller:')));
        $productIds = [];
        $categoryColors = [
            'ইলেকট্রনিক্স' => '#2472a4',
            'মোবাইল ও কম্পিউটার' => '#4956a8',
            'ফ্যাশন ও পোশাক' => '#a74776',
            'ঘর ও আসবাবপত্র' => '#9a6b32',
            'স্বাস্থ্য ও সৌন্দর্য' => '#478a61',
            'শিল্প ও নির্মাণ সামগ্রী' => '#77703f',
            'অফিস ও স্টেশনারি' => '#417da0',
            'খাদ্য ও পানীয়' => '#bf7b28',
            'বই ও মিডিয়া' => '#7654a2',
            'যানবাহন ও যন্ত্রাংশ' => '#5d6670',
            'অন্যান্য' => '#26734d',
        ];
        foreach ($productRows as $index => $product) {
            $number = $index + 1;
            $key = sprintf('p%03d', $number);
            $sellerKey = $sellerKeys[$index % count($sellerKeys)];
            $seller = $users[$sellerKey];
            $imageRelative = 'uploads/marketplace/demo-product-' . $key . '.jpg';
            $imagePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imageRelative);
            $trackedId = seed_record_id($pdo, 'product:' . $key, 'product');
            if (is_file($imagePath) && $trackedId === null) {
                throw new RuntimeException('একটি অচিহ্নিত ফাইল demo image path-এ আছে: ' . basename($imagePath));
            }
            $description = seed_description($product, $index);
            $productWithContact = $product + ['location' => $seller['district'], 'contact_phone' => $seller['phone']];
            seed_image($productWithContact, $imagePath, $newFiles, $categoryColors);
            $createdAt = seed_created_at(($index * 37) % 60);
            $result = seed_product($pdo, $key, $productWithContact, $userIds[$sellerKey], $adminId, $imageRelative, $createdAt, $description);
            $productIds[$key] = $result['id'];
            if ($result['inserted']) $inserted['product']++;
        }

        $approvedKeys = array_slice(array_keys($productIds), 0, 60);
        foreach ($inquiryMessages as $index => $message) {
            $buyerKey = 'buyer:' . sprintf('%02d', ($index % 10) + 1);
            $productKey = $approvedKeys[$index];
            $createdAt = seed_created_at(($index * 7) % 60);
            if (seed_insert_inquiry($pdo, sprintf('%02d', $index + 1), $users[$buyerKey], $userIds[$buyerKey], $productIds[$productKey], 1 + ($index % 3), $message, $createdAt)) {
                $inserted['inquiry']++;
            }
        }

        $statusValues = ['new', 'reviewing', 'matched', 'completed', 'cancelled'];
        foreach ($requestProducts as $index => $request) {
            $number = $index + 1;
            $requestType = $index % 2 === 0 ? 'buy' : 'supply';
            $userKey = $requestType === 'buy' ? 'buyer:' . sprintf('%02d', ($index % 10) + 1) : $sellerKeys[$index % count($sellerKeys)];
            $company = $companyNames[$index];
            $details = $requestDetails[$index % count($requestDetails)] . ' প্রতিষ্ঠান: ' . $company . '।';
            $isPublic = $index % 5 === 0 ? 0 : 1;
            if (seed_insert_request($pdo, sprintf('%02d', $number), $userIds[$userKey], $requestType, $request, $details, $statusValues[$index % count($statusValues)], $isPublic, $users[$userKey]['phone'], seed_created_at(($index * 11) % 60))) {
                $inserted['wholesale_request']++;
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($newFiles as $file) {
            if (is_file($file) && !unlink($file)) {
                error_log('Unable to remove rolled-back demo image: ' . $file);
            }
        }
        throw $exception;
    }

    $counts = [];
    $stmt = $pdo->prepare('SELECT entity_type,COUNT(*) AS total FROM seed_demo_records GROUP BY entity_type');
    $stmt->execute();
    foreach ($stmt->fetchAll() as $row) $counts[$row['entity_type']] = (int) $row['total'];
    $imageCount = 0;
    foreach (array_keys($productIds) as $key) {
        if (is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'marketplace' . DIRECTORY_SEPARATOR . 'demo-product-' . $key . '.jpg')) $imageCount++;
    }
    echo 'Demo seed সম্পন্ন। নতুন row: users=' . $inserted['user']
        . ', products=' . $inserted['product']
        . ', inquiries=' . $inserted['inquiry']
        . ', wholesale_requests=' . $inserted['wholesale_request'] . PHP_EOL;
    echo 'মোট চিহ্নিত row: users=' . ($counts['user'] ?? 0)
        . ', products=' . ($counts['product'] ?? 0)
        . ', inquiries=' . ($counts['inquiry'] ?? 0)
        . ', wholesale_requests=' . ($counts['wholesale_request'] ?? 0)
        . '; JPG images=' . $imageCount . PHP_EOL;
}

if ($mode === '--export-sql' || $mode === '--write-sql') {
    ob_start();
    seed_build_sql($users, seed_assign_categories($productRows, mp_categories()), $requestProducts, $inquiryMessages, $companyNames, $requestDetails);
    $sql = ob_get_clean();
    if ($mode === '--write-sql') {
        if (file_put_contents(__DIR__ . '/seed_demo.sql', $sql, LOCK_EX) === false) {
            fwrite(STDERR, "seed/seed_demo.sql লেখা যায়নি।\n");
            exit(1);
        }
        echo "seed/seed_demo.sql তৈরি হয়েছে।\n";
    } else {
        echo $sql;
    }
    exit(0);
}

try {
    $pdo = db();
    if ($mode === '--reset') {
        seed_reset($pdo);
    } else {
        seed_run($pdo, $users, $productRows, $inquiryMessages, $requestProducts, $companyNames, $requestDetails);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Demo seed ব্যর্থ: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
