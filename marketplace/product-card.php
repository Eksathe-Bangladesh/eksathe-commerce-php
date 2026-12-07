<?php $image = mp_product_image($productCard); ?>
<article class="mp-product-card h-100">
 <div class="mp-product-image-wrap">
  <img src="../<?= e($image['path']) ?>" alt="<?= e($productCard['title']) ?>" class="mp-product-img" loading="lazy">
  <?php if ($image['is_sample']): ?><span class="mp-image-sample-label"><?= e($image['label']) ?></span><?php endif; ?>
 </div>
 <div class="p-3">
  <span class="mp-tag"><?= e($productCard['category']) ?></span>
  <h3 class="h5 mt-2 mb-1"><?= e($productCard['title']) ?></h3>
  <div class="mp-price">৳<?= number_format((float) $productCard['price'], 2) ?> <small>/ <?= e($productCard['unit']) ?></small></div>
  <?php if ($productCard['minimum_order_quantity'] !== null && ((int) $productCard['minimum_order_quantity'] > 1 || $productCard['price_50'] !== null || $productCard['price_200'] !== null || $productCard['price_500'] !== null)): ?>
   <p class="small text-success mb-2">পাইকারি MOQ: <?= (int) $productCard['minimum_order_quantity'] ?> <?= e($productCard['unit']) ?> · <a href="product.php?id=<?= (int) $productCard['id'] ?>">দাম দেখুন</a></p>
  <?php endif; ?>
  <p class="text-muted small mb-1">📍 <?= e($productCard['location']) ?></p>
  <p class="text-muted small mb-2">বিক্রেতা: <?= e($productCard['seller_name']) ?></p>
  <p class="text-muted small mp-clamp"><?= e($productCard['description']) ?></p>
  <div class="d-grid gap-2">
   <a class="btn btn-outline-success" href="product.php?id=<?= (int) $productCard['id'] ?>">বিস্তারিত দেখুন</a>
   <form method="post" action="cart.php"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?= (int) $productCard['id'] ?>"><input type="hidden" name="quantity" value="1"><button class="btn btn-success w-100" type="submit">কার্টে যোগ করুন</button></form>
   <form method="post" action="wishlist.php"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?= (int) $productCard['id'] ?>"><button class="btn btn-outline-secondary w-100" type="submit">পছন্দের তালিকায় রাখুন</button></form>
  </div>
 </div>
</article>
