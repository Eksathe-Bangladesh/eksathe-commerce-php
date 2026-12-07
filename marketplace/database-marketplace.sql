SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mp_products (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 seller_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(180) NOT NULL,
 description TEXT NOT NULL,
 category VARCHAR(100) NOT NULL,
 price DECIMAL(12,2) NOT NULL,
 unit VARCHAR(40) NOT NULL,
 stock INT UNSIGNED NOT NULL DEFAULT 0,
 location VARCHAR(120) NOT NULL,
 contact_phone VARCHAR(30) NOT NULL,
 image_path VARCHAR(255) NULL,
 status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 reviewed_by BIGINT UNSIGNED NULL,
 reviewed_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_mp_status_category(status,category),
 INDEX idx_mp_seller(seller_id),
 CONSTRAINT fk_mp_seller FOREIGN KEY(seller_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_mp_reviewer FOREIGN KEY(reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mp_inquiries (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 buyer_user_id BIGINT UNSIGNED NULL,
 buyer_name VARCHAR(150) NOT NULL,
 buyer_phone VARCHAR(30) NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 message TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_mp_inquiry_product(product_id),
 CONSTRAINT fk_mp_inquiry_product FOREIGN KEY(product_id) REFERENCES mp_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_mp_inquiry_buyer FOREIGN KEY(buyer_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS mp_wholesale_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 request_type ENUM('buy','supply') NOT NULL,
 product_name VARCHAR(180) NOT NULL,
 quantity VARCHAR(100) NOT NULL,
 unit VARCHAR(40) NOT NULL,
 target_price DECIMAL(12,2) NULL,
 location VARCHAR(120) NOT NULL,
 delivery_location VARCHAR(120) NOT NULL,
 phone VARCHAR(30) NOT NULL,
 details TEXT NOT NULL,
 status ENUM('new','reviewing','matched','completed','cancelled') NOT NULL DEFAULT 'new',
 is_public TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_mp_wholesale_status(status),
 INDEX idx_mp_wholesale_public(is_public,status,request_type),
 CONSTRAINT fk_mp_wholesale_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO users (full_name,email,phone,password_hash,role,status)
VALUES ('নমুনা বিক্রেতা','marketplace-sample@demo.invalid','00000000000','!','guest','suspended');

SET @sample_seller_id = (SELECT id FROM users WHERE email='marketplace-sample@demo.invalid' LIMIT 1);

INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status)
SELECT @sample_seller_id,'ওয়্যারলেস হেডফোন','পরিষ্কার শব্দ, আরামদায়ক কুশন এবং দীর্ঘ ব্যাটারি ব্যাকআপসহ দৈনন্দিন ব্যবহারের হেডফোন।','ইলেকট্রনিক্স',1850,'টি',18,'ঢাকা','00000000000','marketplace/assets/product-images/listings/demo-product-p050.jpg','approved'
WHERE @sample_seller_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM mp_products WHERE seller_id=@sample_seller_id AND title='ওয়্যারলেস হেডফোন');

INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status)
SELECT @sample_seller_id,'ক্যানভাস কাঁধের ব্যাগ','টেকসই কাপড়ের তৈরি হালকা ব্যাগ। বই, ল্যাপটপ ও দৈনন্দিন জিনিস বহনে উপযোগী।','ফ্যাশন ও পোশাক',1450,'টি',12,'চট্টগ্রাম','00000000000','marketplace/assets/product-images/listings/demo-product-p017.jpg','approved'
WHERE @sample_seller_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM mp_products WHERE seller_id=@sample_seller_id AND title='ক্যানভাস কাঁধের ব্যাগ');

INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status)
SELECT @sample_seller_id,'কাঠের পড়ার টেবিল','মজবুত কাঠের তৈরি কমপ্যাক্ট পড়ার টেবিল। বাসা ও ছোট অফিসে সহজে ব্যবহার করা যায়।','ঘর ও আসবাবপত্র',6800,'টি',4,'রাজশাহী','00000000000','marketplace/assets/product-images/listings/sample-wooden-reading-table.jpg','approved'
WHERE @sample_seller_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM mp_products WHERE seller_id=@sample_seller_id AND title='কাঠের পড়ার টেবিল');

INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status)
SELECT @sample_seller_id,'অফিস নোটবুকের সেট','পরিকল্পনা, হিসাব ও নোট নেওয়ার জন্য মানসম্মত কাগজের নোটবুকের ব্যবহারিক সেট।','অফিস ও স্টেশনারি',350,'সেট',40,'ঢাকা','00000000000','marketplace/assets/product-images/listings/demo-product-p036.jpg','approved'
WHERE @sample_seller_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM mp_products WHERE seller_id=@sample_seller_id AND title='অফিস নোটবুকের সেট');

INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status)
SELECT @sample_seller_id,'বাংলা গল্পের বইয়ের সংকলন','পাঠাভ্যাস ও উপহার দেওয়ার জন্য নির্বাচিত বাংলা গল্পের বইয়ের আকর্ষণীয় সংকলন।','বই ও মিডিয়া',900,'সেট',15,'খুলনা','00000000000','marketplace/assets/product-images/listings/demo-product-p046.jpg','approved'
WHERE @sample_seller_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM mp_products WHERE seller_id=@sample_seller_id AND title='বাংলা গল্পের বইয়ের সংকলন');

INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status)
SELECT @sample_seller_id,'স্টিলের পানির বোতল','পুনর্ব্যবহারযোগ্য স্টিলের বোতল। অফিস, ভ্রমণ ও দৈনন্দিন ব্যবহারের জন্য উপযোগী।','ঘর ও আসবাবপত্র',450,'টি',25,'সিলেট','00000000000','marketplace/assets/product-images/listings/demo-product-p022.jpg','approved'
WHERE @sample_seller_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM mp_products WHERE seller_id=@sample_seller_id AND title='স্টিলের পানির বোতল');

INSERT INTO mp_wholesale_requests (user_id,request_type,product_name,quantity,unit,target_price,location,delivery_location,phone,details,status,is_public)
SELECT @sample_seller_id,'buy','অফিস নোটবুক','২০০','টি',120,'ঢাকা','গাজীপুর','00000000000','একটি প্রতিষ্ঠানের জন্য নিয়মিত সরবরাহসহ ২০০টি নোটবুক প্রয়োজন।','new',1
WHERE @sample_seller_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM mp_wholesale_requests WHERE user_id=@sample_seller_id AND product_name='অফিস নোটবুক' AND request_type='buy');

INSERT INTO mp_wholesale_requests (user_id,request_type,product_name,quantity,unit,target_price,location,delivery_location,phone,details,status,is_public)
SELECT @sample_seller_id,'supply','ক্যানভাস ব্যাগ','৫০০','টি',850,'চট্টগ্রাম','ঢাকা','00000000000','দোকানের জন্য মানসম্মত ক্যানভাস ব্যাগের নিয়মিত সরবরাহ প্রস্তাব।','new',1
WHERE @sample_seller_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM mp_wholesale_requests WHERE user_id=@sample_seller_id AND product_name='ক্যানভাস ব্যাগ' AND request_type='supply');

UPDATE mp_wholesale_requests SET is_public=1
WHERE user_id=@sample_seller_id AND product_name IN ('অফিস নোটবুক','ক্যানভাস ব্যাগ');
