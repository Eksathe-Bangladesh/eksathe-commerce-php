<?php
require_once __DIR__ . '/wholesale_helpers.php';
$user = current_user();
$rfqId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$stmt = db()->prepare('SELECT r.*,u.full_name AS buyer_name FROM mp_wholesale_rfqs r JOIN users u ON u.id=r.buyer_id WHERE r.id=?');
$stmt->execute([$rfqId]);
$rfq = $stmt->fetch();
if (!$rfq) {
    app_abort(404, 'RFQ-টি পাওয়া যায়নি।');
}
$isBuyer = $user && (int) $rfq['buyer_id'] === (int) $user['id'];
if ($rfq['status'] !== 'open' && !$isBuyer) {
    app_abort(404, 'RFQ-টি পাওয়া যায়নি।');
}

$errors = [];
$success = flash('success');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_require_seller();
    mp_verify();
    $action = $_POST['action'] ?? '';
    if ($action === 'quote') {
        $productIdValue = $_POST['product_id'] ?? '';
        $productId = is_string($productIdValue) ? filter_var($productIdValue, FILTER_VALIDATE_INT) : false;
        if (!$productId || $productId < 1) {
            $errors[] = 'নিজের প্রকাশিত পণ্য নির্বাচন করুন।';
        } else {
            try {
                mp_submit_wholesale_quote((int) $rfq['id'], (int) $user['id'], (int) $productId);
                flash('success', 'আপনার quotation RFQ-তে জমা হয়েছে।');
                redirect('wholesale-rfq.php?id=' . (int) $rfq['id']);
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    } elseif ($action === 'accept' && $isBuyer) {
        $quoteIdValue = $_POST['quote_id'] ?? '';
        $quoteId = is_string($quoteIdValue) ? filter_var($quoteIdValue, FILTER_VALIDATE_INT) : false;
        if (!$quoteId || $quoteId < 1) {
            $errors[] = 'Quotation নির্বাচন করুন।';
        } else {
            try {
                $orderNumber = mp_accept_wholesale_quote((int) $rfq['id'], (int) $quoteId, (int) $user['id']);
                flash('success', 'Quotation গ্রহণ করে পাইকারি অর্ডার তৈরি হয়েছে: ' . $orderNumber);
                redirect('my-orders.php');
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    } else {
        $errors[] = 'এই কাজের অনুমতি আপনার নেই।';
    }
}

$quotes = [];
if ($isBuyer) {
    $stmt = db()->prepare('SELECT q.*,u.full_name AS seller_name FROM mp_wholesale_quotes q JOIN users u ON u.id=q.seller_id WHERE q.rfq_id=? ORDER BY q.total_price,q.created_at');
    $stmt->execute([$rfq['id']]);
    $quotes = $stmt->fetchAll();
}

$sellerProducts = [];
$sellerQuote = null;
if ($user && !$isBuyer && ($user['status'] ?? '') === 'active' && $rfq['status'] === 'open') {
    $stmt = db()->prepare("SELECT p.id,p.title,p.unit,p.price,p.stock,COALESCE(w.minimum_order_quantity,1) AS minimum_order_quantity,w.price_50,w.price_200,w.price_500 FROM mp_products p LEFT JOIN mp_product_wholesale_pricing w ON w.product_id=p.id WHERE p.seller_id=? AND p.status='approved' AND p.unit=? ORDER BY p.title");
    $stmt->execute([$user['id'], $rfq['unit']]);
    $sellerProducts = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT id,product_id,status FROM mp_wholesale_quotes WHERE rfq_id=? AND seller_id=?');
    $stmt->execute([$rfq['id'], $user['id']]);
    $sellerQuote = $stmt->fetch() ?: null;
}

$pageTitle = 'RFQ — ' . $rfq['product_name'];
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><span class="mp-kicker">পাইকারি দরপত্র</span><h1 class="mp-heading mb-0"><?= e($rfq['product_name']) ?></h1></div><a class="btn btn-outline-success" href="wholesale-rfqs.php">সব RFQ</a></div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <div class="row g-4">
  <section class="<?= $isBuyer ? 'col-12' : 'col-lg-7' ?>">
   <article class="wholesale-panel">
    <div class="d-flex flex-wrap justify-content-between gap-3"><div><h2 class="h5">ক্রেতার RFQ</h2><p class="mb-1">পরিমাণ: <strong><?= (int) $rfq['quantity'] ?> <?= e($rfq['unit']) ?></strong></p><p class="mb-1">ডেলিভারি এলাকা: <?= e($rfq['delivery_district']) ?></p><?php if ($rfq['target_unit_price'] !== null): ?><p>লক্ষ্য একক মূল্য: ৳<?= number_format((float) $rfq['target_unit_price'], 2) ?></p><?php endif; ?></div><span class="badge <?= $rfq['status'] === 'open' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e(['open' => 'দরপত্র চলছে', 'accepted' => 'Quotation গৃহীত', 'cancelled' => 'বন্ধ'][$rfq['status']] ?? $rfq['status']) ?></span></div>
    <h3 class="h6 mt-3">পণ্যের specification/শর্ত</h3><p><?= nl2br(e($rfq['details'])) ?></p><p class="small text-muted mb-0">ক্রেতা: <?= e($rfq['buyer_name']) ?> · <?= e(date('d/m/Y', strtotime($rfq['created_at']))) ?></p>
   </article>
  </section>

  <?php if ($isBuyer): ?>
   <section class="col-12">
    <div class="wholesale-panel">
     <h2 class="h4">Quotation তুলনা</h2>
     <?php if (!$quotes): ?><div class="wholesale-empty"><span>💬</span><p>এখনো কোনো quotation আসেনি।</p></div><?php else: ?>
      <div class="table-responsive"><table class="table align-middle"><thead><tr><th>সরবরাহকারী</th><th>পণ্য</th><th>একক মূল্য</th><th>পরিমাণ</th><th>সর্বমোট</th><th>অবস্থা</th><th></th></tr></thead><tbody>
       <?php foreach ($quotes as $quote): ?>
        <tr><td><?= e($quote['seller_name']) ?></td><td><?= e($quote['product_title']) ?></td><td>৳<?= number_format((float) $quote['unit_price'], 2) ?>/<?= e($quote['unit']) ?></td><td><?= (int) $quote['quantity'] ?> <?= e($quote['unit']) ?></td><td class="fw-bold">৳<?= number_format((float) $quote['total_price'], 2) ?></td><td><?= e(['pending' => 'অপেক্ষমাণ', 'accepted' => 'গৃহীত', 'rejected' => 'অন্য quotation গৃহীত', 'withdrawn' => 'প্রত্যাহার'][$quote['status']] ?? $quote['status']) ?></td><td>
         <?php if ($rfq['status'] === 'open' && $quote['status'] === 'pending'): ?>
          <form method="post"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="accept"><input type="hidden" name="quote_id" value="<?= (int) $quote['id'] ?>"><button class="btn btn-sm btn-success" type="submit">গ্রহণ করে অর্ডার করুন</button></form>
         <?php elseif ($quote['status'] === 'accepted' && $quote['order_id']): ?>
          <a class="btn btn-sm btn-outline-success" href="invoice.php?id=<?= (int) $quote['order_id'] ?>">ইনভয়েস</a>
         <?php endif; ?>
        </td></tr>
       <?php endforeach; ?>
      </tbody></table></div>
     <?php endif; ?>
     <?php if ($rfq['status'] === 'accepted' && $rfq['order_id']): ?><a class="btn btn-success" href="my-orders.php">পাইকারি অর্ডার দেখুন</a><?php endif; ?>
    </div>
   </section>
  <?php elseif ($user && ($user['status'] ?? '') === 'active' && $rfq['status'] === 'open'): ?>
   <aside class="col-lg-5">
    <div class="wholesale-panel">
     <h2 class="h4"><?= $sellerQuote ? 'আপনার quotation' : 'Quotation দিন' ?></h2>
     <?php if (!$sellerProducts): ?><p class="text-muted">এই RFQ-এর একক ও পরিমাণের সঙ্গে মেলে এমন আপনার কোনো প্রকাশিত পণ্য নেই।</p><?php else: ?>
      <form method="post">
       <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="quote">
       <label class="form-label" for="quoteProduct">আপনার matching পণ্য</label>
       <select class="form-select" id="quoteProduct" name="product_id" required>
        <option value="">পণ্য নির্বাচন করুন</option>
        <?php foreach ($sellerProducts as $product): ?>
         <?php
         $eligible = (int) $product['stock'] >= (int) $rfq['quantity'] && (int) $product['minimum_order_quantity'] <= (int) $rfq['quantity'];
         $selected = $sellerQuote && (int) $sellerQuote['product_id'] === (int) $product['id'];
         ?>
         <option value="<?= (int) $product['id'] ?>" data-base="<?= e((string) $product['price']) ?>" data-moq="<?= (int) $product['minimum_order_quantity'] ?>" data-stock="<?= (int) $product['stock'] ?>" data-price-50="<?= e((string) ($product['price_50'] ?? '')) ?>" data-price-200="<?= e((string) ($product['price_200'] ?? '')) ?>" data-price-500="<?= e((string) ($product['price_500'] ?? '')) ?>" <?= $selected ? 'selected' : '' ?> <?= !$eligible ? 'disabled' : '' ?>><?= e($product['title']) ?> — MOQ <?= (int) $product['minimum_order_quantity'] ?>, মজুত <?= (int) $product['stock'] ?><?= $selected ? ' (বর্তমান quotation)' : '' ?></option>
        <?php endforeach; ?>
       </select>
       <p class="small text-muted mt-2">একক মূল্য quantity অনুযায়ী আপনার পণ্যের ৫০+/২০০+/৫০০+ tier থেকে স্বয়ংক্রিয়ভাবে নির্ধারিত হবে।</p>
       <div class="border rounded p-3 mb-3"><div>প্রস্তাবিত একক মূল্য: <strong id="quoteUnitPrice">—</strong></div><div>Quotation মোট: <strong id="quoteTotal">—</strong></div></div>
       <button class="btn btn-success" type="submit"><?= $sellerQuote ? 'Quotation হালনাগাদ করুন' : 'Quotation জমা দিন' ?></button>
      </form>
     <?php endif; ?>
    </div>
   </aside>
  <?php elseif (!$user): ?>
   <aside class="col-lg-5"><div class="wholesale-panel"><p>Quotation দিতে বা তুলনা করতে লগইন করুন।</p><a class="btn btn-success" href="../login.php">লগইন</a></div></aside>
  <?php endif; ?>
 </div>
</div>
<?php if ($sellerProducts && $user && !$isBuyer): ?>
<script nonce="<?= e(CSP_NONCE) ?>">
const quoteProduct = document.getElementById('quoteProduct');
const quoteQuantity = <?= (int) $rfq['quantity'] ?>;
const quoteUnitPrice = document.getElementById('quoteUnitPrice');
const quoteTotal = document.getElementById('quoteTotal');
const updateQuoteTotal = () => {
    const option = quoteProduct.selectedOptions[0];
    if (!option || !option.value) {
        quoteUnitPrice.textContent = '—';
        quoteTotal.textContent = '—';
        return;
    }
    const prices = [500, 200, 50];
    let price = Number(option.dataset.base);
    for (const threshold of prices) {
        const tier = option.dataset['price' + threshold];
        if (quoteQuantity >= threshold && tier) {
            price = Number(tier);
            break;
        }
    }
    quoteUnitPrice.textContent = '৳' + price.toFixed(2);
    quoteTotal.textContent = '৳' + (price * quoteQuantity).toFixed(2);
};
quoteProduct.addEventListener('change', updateQuoteTotal);
updateQuoteTotal();
</script>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
