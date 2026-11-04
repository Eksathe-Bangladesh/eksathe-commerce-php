<form method="post" class="row g-2">
 <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
 <input type="hidden" name="action" value="save">
 <input type="hidden" name="coupon_id" value="<?= !empty($coupon['id']) ? (int) $coupon['id'] : '' ?>">
 <div class="col-md-3"><label class="form-label">কুপন কোড</label><input class="form-control text-uppercase" name="code" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9_-]{2,39}" value="<?= e($coupon['code']) ?>" required></div>
 <div class="col-md-2"><label class="form-label">ছাড়ের ধরন</label><select class="form-select" name="discount_type"><option value="percentage" <?= $coupon['discount_type'] === 'percentage' ? 'selected' : '' ?>>শতাংশ</option><option value="fixed" <?= $coupon['discount_type'] === 'fixed' ? 'selected' : '' ?>>স্থির টাকা</option></select></div>
 <div class="col-md-2"><label class="form-label">ছাড়</label><input class="form-control" type="number" min="0.01" step="0.01" name="discount_value" value="<?= e((string) $coupon['discount_value']) ?>" required></div>
 <div class="col-md-2"><label class="form-label">ন্যূনতম subtotal</label><input class="form-control" type="number" min="0" step="0.01" name="minimum_subtotal" value="<?= e((string) $coupon['minimum_subtotal']) ?>"></div>
 <div class="col-md-3"><label class="form-label">সর্বোচ্চ ছাড় (ঐচ্ছিক)</label><input class="form-control" type="number" min="0.01" step="0.01" name="max_discount" value="<?= e((string) ($coupon['max_discount'] ?? '')) ?>"></div>
 <div class="col-md-3"><label class="form-label">সর্বোচ্চ ব্যবহার (ঐচ্ছিক)</label><input class="form-control" type="number" min="1" name="usage_limit" value="<?= e((string) ($coupon['usage_limit'] ?? '')) ?>"></div>
 <div class="col-md-3"><label class="form-label">শুরু (ঐচ্ছিক)</label><input class="form-control" type="datetime-local" name="starts_at" value="<?= e(!empty($coupon['starts_at']) ? date('Y-m-d\TH:i', strtotime($coupon['starts_at'])) : '') ?>"></div>
 <div class="col-md-3"><label class="form-label">শেষ (ঐচ্ছিক)</label><input class="form-control" type="datetime-local" name="expires_at" value="<?= e(!empty($coupon['expires_at']) ? date('Y-m-d\TH:i', strtotime($coupon['expires_at'])) : '') ?>"></div>
 <div class="col-md-3 d-flex align-items-end"><button class="btn btn-outline-success" type="submit"><?= !empty($coupon['id']) ? 'কুপন হালনাগাদ' : 'কুপন তৈরি' ?></button></div>
</form>
