<?php
require_once __DIR__ . '/helpers.php';
require_admin();

$fromValue = $_GET['from'] ?? '';
$toValue = $_GET['to'] ?? '';
$statusValue = $_GET['status'] ?? '';
$from = is_string($fromValue) ? trim($fromValue) : '';
$to = is_string($toValue) ? trim($toValue) : '';
$status = is_string($statusValue) ? $statusValue : '';
$validDate = static function (string $date): bool {
    if ($date === '') return true;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return false;
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
};
$allowedStatuses = ['pending','confirmed','packed','shipped','delivered','completed','cancelled','returned'];
if (!$validDate($from) || !$validDate($to) || $status !== '' && !in_array($status, $allowedStatuses, true)) {
    app_abort(400, 'রপ্তানির filter সঠিক নয়।');
}
if ($from !== '' && $to !== '' && $from > $to) {
    app_abort(400, 'শুরুর তারিখ শেষের তারিখের পরে হতে পারবে না।');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $from = is_string($_POST['from'] ?? null) ? trim($_POST['from']) : '';
    $to = is_string($_POST['to'] ?? null) ? trim($_POST['to']) : '';
    $status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
    if (!$validDate($from) || !$validDate($to) || $status !== '' && !in_array($status, $allowedStatuses, true)) {
        app_abort(400, 'রপ্তানির filter সঠিক নয়।');
    }
    if ($from !== '' && $to !== '' && $from > $to) {
        app_abort(400, 'শুরুর তারিখ শেষের তারিখের পরে হতে পারবে না।');
    }
}

$fromBound = $from !== '' ? $from . ' 00:00:00' : null;
$toBound = $to !== '' ? date('Y-m-d 00:00:00', strtotime($to . ' +1 day')) : null;
$statusBound = $status !== '' ? $status : null;
$stmt = db()->prepare("SELECT o.order_number,o.created_at,o.status,o.payment_method,o.payment_status,o.subtotal,COALESCE(ocd.discount_amount,0) AS coupon_discount,o.transaction_id,b.full_name AS buyer_name,b.email AS buyer_email,s.full_name AS seller_name,o.recipient_name,o.recipient_phone,o.shipping_district,o.shipping_address,oi.product_title,oi.unit,oi.quantity,oi.unit_price FROM orders o LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id JOIN users b ON b.id=o.user_id JOIN users s ON s.id=o.seller_id LEFT JOIN order_items oi ON oi.order_id=o.id WHERE (? IS NULL OR o.created_at>=?) AND (? IS NULL OR o.created_at<?) AND (? IS NULL OR o.status=?) ORDER BY o.created_at DESC,o.id,oi.id");
$params = [$fromBound, $fromBound, $toBound, $toBound, $statusBound, $statusBound];
$stmt->execute($params);

$safeCell = static function ($value): string {
    $text = (string) ($value ?? '');
    if (preg_match('/^[\s]*[=+\-@]/u', $text)) {
        return "'" . $text;
    }
    return $text;
};
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
header('X-Content-Type-Options: nosniff');
echo "\xEF\xBB\xBF";
$output = fopen('php://output', 'wb');
fputcsv($output, ['অর্ডার নম্বর','তারিখ','অবস্থা','পেমেন্ট পদ্ধতি','পেমেন্ট অবস্থা','মূল্য','কুপন ছাড়','পরিশোধযোগ্য','লেনদেন আইডি','ক্রেতা','ক্রেতার ইমেইল','বিক্রেতা','প্রাপক','ফোন','জেলা','ঠিকানা','পণ্য','একক','পরিমাণ','একক মূল্য'], ',', '"', '');
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($output, [
        $safeCell($row['order_number']),
        $safeCell($row['created_at']),
        $safeCell($row['status']),
        $safeCell($row['payment_method']),
        $safeCell($row['payment_status']),
        number_format((float) $row['subtotal'], 2, '.', ''),
        number_format((float) $row['coupon_discount'], 2, '.', ''),
        number_format(max(0, (float) $row['subtotal'] - (float) $row['coupon_discount']), 2, '.', ''),
        $safeCell($row['transaction_id']),
        $safeCell($row['buyer_name']),
        $safeCell($row['buyer_email']),
        $safeCell($row['seller_name']),
        $safeCell($row['recipient_name']),
        $safeCell($row['recipient_phone']),
        $safeCell($row['shipping_district']),
        $safeCell($row['shipping_address']),
        $safeCell($row['product_title']),
        $safeCell($row['unit']),
        (int) $row['quantity'],
        $row['unit_price'] === null ? '' : number_format((float) $row['unit_price'], 2, '.', ''),
    ], ',', '"', '');
}
fclose($output);
