<?php
require_once __DIR__ . '/communication_helpers.php';
require_login();
$user = current_user();
$errors = [];
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $productValue = $_POST['product_id'] ?? '';
    $orderValue = $_POST['order_id'] ?? '';
    $productId = is_string($productValue) && $productValue !== '' ? filter_var($productValue, FILTER_VALIDATE_INT) : false;
    $orderId = is_string($orderValue) && $orderValue !== '' ? filter_var($orderValue, FILTER_VALIDATE_INT) : false;
    if (($productId && $productId > 0) === ($orderId && $orderId > 0)) {
        $errors[] = 'পণ্য অথবা অর্ডার—একটি কথোপকথনের প্রসঙ্গ নির্বাচন করুন।';
    } else {
        try {
            $threadId = mp_create_conversation((int) $user['id'], $productId ? 'product' : 'order', (int) ($productId ?: $orderId));
            redirect('messages.php?thread_id=' . $threadId);
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
}

$conversationCountStmt = db()->prepare('SELECT COUNT(*) FROM mp_conversation_threads WHERE buyer_id=? OR seller_id=?');
$conversationCountStmt->execute([(int) $user['id'], (int) $user['id']]);
$conversationPagination = mp_page_state((int) $conversationCountStmt->fetchColumn(), 20, 'conversation_page');
$conversations = mp_user_conversations((int) $user['id'], $conversationPagination['per_page'], $conversationPagination['offset']);
$threadId = filter_input(INPUT_GET, 'thread_id', FILTER_VALIDATE_INT);
$thread = $threadId ? mp_user_thread((int) $threadId, (int) $user['id']) : null;
if ($threadId && !$thread) {
    app_abort(404, 'কথোপকথনটি পাওয়া যায়নি।');
}
$csrf = mp_csrf();
$pageTitle = 'ক্রেতা-বিক্রেতার বার্তা';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><span class="mp-kicker">নিরাপদ যোগাযোগ</span><h1 class="mp-heading mb-0">বার্তা</h1></div></div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <div class="row g-4">
  <aside class="col-lg-4">
   <section class="wholesale-panel">
    <h2 class="h5">কথোপকথন</h2>
    <?php if (!$conversations): ?><p class="text-muted mb-0">এখনো কোনো বার্তা নেই। পণ্য বা অর্ডার থেকে বিক্রেতার সঙ্গে যোগাযোগ শুরু করুন।</p><?php endif; ?>
    <?php foreach ($conversations as $conversation): ?>
     <?php $contextLabel = $conversation['context_type'] === 'order' ? 'অর্ডার ' . $conversation['order_number'] : ($conversation['product_title'] ?: 'পণ্য'); ?>
     <a class="d-block text-decoration-none border rounded p-3 mb-2 <?= (int) $threadId === (int) $conversation['id'] ? 'border-success' : '' ?>" href="messages.php?thread_id=<?= (int) $conversation['id'] ?>">
      <div class="d-flex justify-content-between gap-2"><strong><?= e($conversation['other_name']) ?></strong><?php if ((int) $conversation['unread_count'] > 0): ?><span class="badge text-bg-success"><?= (int) $conversation['unread_count'] ?></span><?php endif; ?></div>
      <div class="small text-muted"><?= e($contextLabel) ?></div>
      <?php if ($conversation['last_message'] !== null): ?><div class="small text-body mt-1"><?= e(mb_substr($conversation['last_message'], 0, 80)) ?></div><?php endif; ?>
     </a>
    <?php endforeach; ?>
    <?= mp_pagination_markup($conversationPagination['page'], $conversationPagination['page_count'], 'conversation_page') ?>
   </section>
  </aside>
  <section class="col-lg-8">
   <?php if (!$thread): ?>
    <div class="wholesale-panel wholesale-empty"><span>💬</span><p>বার্তা দেখতে বাম পাশ থেকে একটি কথোপকথন নির্বাচন করুন।</p></div>
   <?php else: ?>
    <?php
    $otherName = (int) $user['id'] === (int) $thread['buyer_id'] ? $thread['seller_name'] : $thread['buyer_name'];
    $contextLabel = $thread['context_type'] === 'order' ? 'অর্ডার ' . $thread['order_number'] : ($thread['product_title'] ?: 'পণ্য');
    ?>
    <section class="wholesale-panel">
     <h2 class="h5"><?= e($otherName) ?> <small class="text-muted">· <?= e($contextLabel) ?></small></h2>
     <div id="messageList" class="border rounded p-3 mb-3" style="height: 380px; overflow-y: auto" aria-live="polite"></div>
     <form id="messageForm" class="d-flex gap-2">
      <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="thread_id" value="<?= (int) $thread['id'] ?>">
      <label class="visually-hidden" for="messageInput">আপনার বার্তা</label>
      <textarea class="form-control" id="messageInput" name="message" rows="2" maxlength="2000" required placeholder="বার্তা লিখুন"></textarea>
      <button class="btn btn-success align-self-end" type="submit">পাঠান</button>
     </form>
     <div id="messageError" class="small text-danger mt-2" role="alert"></div>
    </section>
   <?php endif; ?>
  </section>
 </div>
</div>
<?php if ($thread): ?>
<script nonce="<?= e(CSP_NONCE) ?>">
const messageList = document.getElementById('messageList');
const messageForm = document.getElementById('messageForm');
const messageError = document.getElementById('messageError');
const currentUserId = <?= (int) $user['id'] ?>;
const threadId = <?= (int) $thread['id'] ?>;
const csrfToken = <?= json_encode($csrf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
let lastMessageId = 0;
const pollMessages = async () => {
    try {
        const response = await fetch('messages-api.php?thread_id=' + threadId + '&after_id=' + lastMessageId, {headers: {'Accept': 'application/json'}});
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'বার্তা আনা যায়নি।');
        for (const message of result.messages) {
            const row = document.createElement('div');
            row.className = 'mb-3 ' + (Number(message.sender_id) === currentUserId ? 'text-end' : '');
            const content = document.createElement('div');
            content.className = 'd-inline-block border rounded px-3 py-2 text-start';
            const sender = document.createElement('strong');
            sender.className = 'd-block small';
            sender.textContent = Number(message.sender_id) === currentUserId ? 'আপনি' : message.sender_name;
            const body = document.createElement('div');
            body.style.whiteSpace = 'pre-wrap';
            body.textContent = message.message_text;
            const date = document.createElement('small');
            date.className = 'text-muted';
            date.textContent = message.created_at;
            content.append(sender, body, date);
            row.append(content);
            messageList.append(row);
            lastMessageId = Number(message.id);
        }
        if (result.messages.length) messageList.scrollTop = messageList.scrollHeight;
        messageError.textContent = '';
    } catch (error) {
        messageError.textContent = error.message;
    }
};
messageForm.addEventListener('submit', async event => {
    event.preventDefault();
    const data = new FormData(messageForm);
    data.set('_csrf', csrfToken);
    try {
        const response = await fetch('messages-api.php', {method: 'POST', body: data, headers: {'Accept': 'application/json'}});
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'বার্তা পাঠানো যায়নি।');
        messageForm.reset();
        messageForm.querySelector('[name="_csrf"]').value = csrfToken;
        messageForm.querySelector('[name="thread_id"]').value = threadId;
        await pollMessages();
    } catch (error) {
        messageError.textContent = error.message;
    }
});
pollMessages();
window.setInterval(pollMessages, 5000);
</script>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
