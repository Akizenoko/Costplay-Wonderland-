<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();

$action = $_POST['action'] ?? '';
$order_id = (int)($_GET['order_id'] ?? $_POST['order_id'] ?? 0);
$support_id = (int)($_GET['support_id'] ?? $_POST['support_id'] ?? 0);
$support_requested = isset($_GET['support']) || $support_id > 0 || in_array($action, ['send_support_message', 'delete_support_chat'], true);
$suspended_id = (int)($_SESSION['suspended_account_id'] ?? 0);

if ($support_requested) {
    $suspended_support = !isset($_SESSION['user_id']) && $suspended_id > 0;
    if ($suspended_support) {
        $account_state = db_query_one($conn, "SELECT is_active FROM user_accounts WHERE user_id=?", 'i', [$suspended_id]);
        if (!$account_state || (int)$account_state['is_active']) {
            unset($_SESSION['suspended_account_id']);
            header('Location: ' . url('/login.php'));
            exit;
        }
        $user_id = $suspended_id;
        $role = 'customer';
    } else {
        requireLogin();
        $user_id = (int)$_SESSION['user_id'];
        $role = $_SESSION['role'] ?? 'customer';
    }

    $is_admin = in_array($role, ['admin', 'super_admin'], true);
    if (!$is_admin && !in_array($role, ['customer', 'seller'], true)) {
        http_response_code(403);
        exit('Customer support chat is only available to marketplace users and admins.');
    }

    $support_conversation = $is_admin
        ? ($support_id ? db_query_one($conn, "SELECT sc.*, u.username AS customer_name FROM support_conversations sc JOIN user_accounts u ON u.user_id=sc.customer_id WHERE sc.conversation_id=?", 'i', [$support_id]) : null)
        : db_query_one($conn, "SELECT sc.*, u.username AS customer_name FROM support_conversations sc JOIN user_accounts u ON u.user_id=sc.customer_id WHERE sc.customer_id=?", 'i', [$user_id]);

    if ($action === 'delete_support_chat') {
        if (!$support_conversation) {
            http_response_code(404);
            exit('Support conversation not found.');
        }
        $conversation_id = (int)$support_conversation['conversation_id'];
        $last_message = db_query_one($conn, "SELECT COALESCE(MAX(support_message_id),0) AS last_id FROM support_messages WHERE conversation_id=?", 'i', [$conversation_id]);
        db_execute($conn,
            "INSERT INTO hidden_support_chats (user_id,conversation_id,last_hidden_message_id) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE last_hidden_message_id=VALUES(last_hidden_message_id), hidden_at=CURRENT_TIMESTAMP",
            'iii', [$user_id, $conversation_id, (int)($last_message['last_id'] ?? 0)]
        );
        db_execute($conn, "UPDATE support_messages SET read_at=NOW() WHERE conversation_id=? AND sender_id<>? AND read_at IS NULL", 'ii', [$conversation_id, $user_id]);
        header('Location: ' . url('/chat.php'));
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'send_support_message') {
        requireCsrf();
        $message = trim($_POST['message'] ?? '');
        if ($message === '' || strlen($message) > 2000) {
            $error = 'Write a message up to 2,000 characters.';
        } else {
            if (!$support_conversation && !$is_admin) {
                db_execute($conn, "INSERT IGNORE INTO support_conversations (customer_id) VALUES (?)", 'i', [$user_id]);
                $support_conversation = db_query_one($conn, "SELECT sc.*, u.username AS customer_name FROM support_conversations sc JOIN user_accounts u ON u.user_id=sc.customer_id WHERE sc.customer_id=?", 'i', [$user_id]);
            }
            if (!$support_conversation) {
                http_response_code(404);
                exit('Support conversation not found.');
            }
            $conversation_id = (int)$support_conversation['conversation_id'];
            db_execute($conn, "INSERT INTO support_messages (conversation_id,sender_id,message) VALUES (?,?,?)", 'iis', [$conversation_id,$user_id,$message]);
            db_execute($conn, "UPDATE support_conversations SET updated_at=NOW() WHERE conversation_id=?", 'i', [$conversation_id]);

            if ($is_admin) {
                $recipient_ids = [(int)$support_conversation['customer_id']];
            } else {
                $admins = db_query($conn, "SELECT user_id FROM user_accounts WHERE role IN ('admin','super_admin') AND is_active=1");
                $recipient_ids = array_map(fn($admin) => (int)$admin['user_id'], $admins);
            }
            foreach ($recipient_ids as $recipient_id) {
                $link = $is_admin ? url('/chat.php?support=1') : url('/chat.php?support_id=' . $conversation_id);
                db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)",
                    'issss', [$recipient_id, 'Customer support message', 'A new customer support message is waiting.', 'support', $link]);
            }

            $destination = $is_admin ? '/chat.php?support_id=' . $conversation_id : '/chat.php?support=1';
            header('Location: ' . url($destination));
            exit;
        }
    }

    if (!$support_conversation && $is_admin) {
        http_response_code(404);
        exit('Support conversation not found.');
    }

    if ($support_conversation) {
        $conversation_id = (int)$support_conversation['conversation_id'];
        db_execute($conn, "UPDATE support_messages SET read_at=NOW() WHERE conversation_id=? AND sender_id<>? AND read_at IS NULL", 'ii', [$conversation_id, $user_id]);
        $support_messages = db_query($conn,
            "SELECT sm.*, u.username, u.role FROM support_messages sm JOIN user_accounts u ON u.user_id=sm.sender_id
             WHERE sm.conversation_id=? ORDER BY sm.created_at ASC, sm.support_message_id ASC",
            'i', [$conversation_id]
        );
    } else {
        $support_messages = [];
    }

    $page_title = 'Customer Support Chat';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="page-header">
      <div>
        <h1 class="page-title"><i class="fas fa-headset"></i> Customer support</h1>
        <p class="page-subtitle"><?= $is_admin ? 'Support conversation with ' . htmlspecialchars($support_conversation['customer_name']) : 'Message the admin support team' ?></p>
      </div>
      <a href="<?= url($suspended_support ? '/suspended.php' : '/chat.php') ?>" class="btn btn-outline"><i class="fas fa-arrow-left"></i> <?= $suspended_support ? 'Back to suspension notice' : 'Back to chats' ?></a>
    </div>
    <?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <section class="card order-chat">
      <div class="alert alert-info"><i class="fas fa-info-circle"></i> Share only information needed to resolve your support request. Never send passwords, payment credentials, PINs, or one-time codes.</div>
      <div class="order-chat-messages" aria-live="polite">
        <?php if (!$support_messages): ?><div class="empty-state"><span class="empty-icon"><i class="fas fa-comment-dots"></i></span><h3>How can we help?</h3><p>Send a message and an admin will reply here.</p></div><?php endif; ?>
        <?php foreach ($support_messages as $chat_message): $mine = (int)$chat_message['sender_id'] === $user_id; ?>
        <article class="chat-message<?= $mine ? ' mine' : '' ?>">
          <div class="chat-message-meta"><?= htmlspecialchars($chat_message['username']) ?><?= $chat_message['role'] === 'admin' || $chat_message['role'] === 'super_admin' ? ' · Support' : '' ?> · <?= date('M j, g:i A', strtotime($chat_message['created_at'])) ?></div>
          <p><?= nl2br(htmlspecialchars($chat_message['message'])) ?></p>
        </article>
        <?php endforeach; ?>
      </div>
      <form method="POST" action="<?= url($is_admin ? '/chat.php?support_id=' . (int)$support_conversation['conversation_id'] : '/chat.php?support=1') ?>" class="order-chat-compose">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="send_support_message">
        <?php if ($is_admin): ?><input type="hidden" name="support_id" value="<?= (int)$support_conversation['conversation_id'] ?>"><?php endif; ?>
        <label class="sr-only" for="support-message">Message support</label>
        <textarea id="support-message" name="message" class="form-control" rows="2" maxlength="2000" required placeholder="Write a message…"><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
        <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Send</button>
      </form>
    </section>
    <script>const supportMessages=document.querySelector('.order-chat-messages');if(supportMessages)supportMessages.scrollTop=supportMessages.scrollHeight;</script>
    <?php require_once __DIR__ . '/includes/footer.php'; exit;
}

requireLogin();
$user_id = (int)$_SESSION['user_id'];
$order_id = (int)($_GET['order_id'] ?? $_POST['order_id'] ?? 0);

if ($order_id <= 0) {
    $role = $_SESSION['role'] ?? 'customer';
    $is_seller_account = $role === 'seller';
    $is_admin_account = in_array($role, ['admin','super_admin'], true);
    if ($is_seller_account) {
        $conversations = db_query($conn,
            "SELECT o.order_id, o.order_status, o.created_at, u.username AS other_name,
                    (SELECT om.message FROM order_messages om WHERE om.order_id=o.order_id ORDER BY om.message_id DESC LIMIT 1) AS last_message,
                    (SELECT om.created_at FROM order_messages om WHERE om.order_id=o.order_id ORDER BY om.message_id DESC LIMIT 1) AS last_message_at
             FROM orders o JOIN user_accounts u ON u.user_id=o.user_id
             WHERE o.store_id=?
               AND NOT EXISTS (SELECT 1 FROM hidden_order_chats h WHERE h.order_id=o.order_id AND h.user_id=?
                 AND NOT EXISTS (SELECT 1 FROM order_messages inc WHERE inc.order_id=o.order_id AND inc.sender_id<>? AND inc.message_id>h.last_hidden_message_id))
             ORDER BY COALESCE(last_message_at, o.created_at) DESC",
            'iii', [(int)($_SESSION['store_id'] ?? 0), $user_id, $user_id]
        );
    } elseif (!$is_admin_account) {
        $conversations = db_query($conn,
            "SELECT o.order_id, o.order_status, o.created_at, s.store_name AS other_name,
                    (SELECT om.message FROM order_messages om WHERE om.order_id=o.order_id ORDER BY om.message_id DESC LIMIT 1) AS last_message,
                    (SELECT om.created_at FROM order_messages om WHERE om.order_id=o.order_id ORDER BY om.message_id DESC LIMIT 1) AS last_message_at
             FROM orders o JOIN stores s ON s.store_id=o.store_id
             WHERE o.user_id=?
               AND NOT EXISTS (SELECT 1 FROM hidden_order_chats h WHERE h.order_id=o.order_id AND h.user_id=?
                 AND NOT EXISTS (SELECT 1 FROM order_messages inc WHERE inc.order_id=o.order_id AND inc.sender_id<>? AND inc.message_id>h.last_hidden_message_id))
             ORDER BY COALESCE(last_message_at, o.created_at) DESC",
            'iii', [$user_id, $user_id, $user_id]
        );
    } else {
        $conversations = [];
    }

    if ($is_admin_account) {
        $support_threads = db_query($conn,
            "SELECT sc.conversation_id, sc.created_at,
                    u.username AS other_name,
                    (SELECT sm.message FROM support_messages sm WHERE sm.conversation_id=sc.conversation_id ORDER BY sm.support_message_id DESC LIMIT 1) AS last_message,
                    (SELECT sm.created_at FROM support_messages sm WHERE sm.conversation_id=sc.conversation_id ORDER BY sm.support_message_id DESC LIMIT 1) AS last_message_at
             FROM support_conversations sc JOIN user_accounts u ON u.user_id=sc.customer_id
             WHERE NOT EXISTS (SELECT 1 FROM hidden_support_chats h WHERE h.conversation_id=sc.conversation_id AND h.user_id=?
                 AND NOT EXISTS (SELECT 1 FROM support_messages inc WHERE inc.conversation_id=sc.conversation_id AND inc.sender_id<>? AND inc.support_message_id>h.last_hidden_message_id))
             ORDER BY COALESCE(last_message_at,sc.created_at) DESC",
            'ii', [$user_id,$user_id]
        );
        $customer_support_thread = null;
    } else {
        $customer_support_thread = db_query_one($conn,
            "SELECT sc.conversation_id, sc.created_at,
                    (SELECT sm.message FROM support_messages sm WHERE sm.conversation_id=sc.conversation_id ORDER BY sm.support_message_id DESC LIMIT 1) AS last_message,
                    (SELECT sm.created_at FROM support_messages sm WHERE sm.conversation_id=sc.conversation_id ORDER BY sm.support_message_id DESC LIMIT 1) AS last_message_at
             FROM support_conversations sc
             WHERE sc.customer_id=?
               AND NOT EXISTS (SELECT 1 FROM hidden_support_chats h WHERE h.conversation_id=sc.conversation_id AND h.user_id=?
                 AND NOT EXISTS (SELECT 1 FROM support_messages inc WHERE inc.conversation_id=sc.conversation_id AND inc.sender_id<>? AND inc.support_message_id>h.last_hidden_message_id))
             LIMIT 1",
            'iii', [$user_id,$user_id,$user_id]
        );
        $support_threads = [];
    }

    $page_title = 'Chats';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="page-header">
      <div><h1 class="page-title"><i class="fas fa-comments"></i> Chats</h1><p class="page-subtitle">Order conversations and customer support</p></div>
    </div>
    <?php if (!$is_admin_account): ?>
    <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:1rem;">
      <h2 class="section-title" style="margin:0;font-size:1.05rem;">Customer support</h2>
      <?php if (!$customer_support_thread): ?><a class="btn btn-primary btn-sm" href="<?= url('/chat.php?support=1') ?>"><i class="fas fa-headset"></i> Contact support</a><?php endif; ?>
    </div>
    <?php if ($customer_support_thread): ?>
    <div class="chat-inbox" style="margin-bottom:1.5rem;">
      <div class="card chat-inbox-item">
        <a href="<?= url('/chat.php?support=1') ?>" class="chat-inbox-link">
          <span class="chat-inbox-icon"><i class="fas fa-headset"></i></span>
          <span class="chat-inbox-copy"><strong>Admin support</strong><span>Support conversation</span><small><?= htmlspecialchars($customer_support_thread['last_message'] ?? 'Start a conversation with an admin') ?></small></span>
          <span class="chat-inbox-date"><?= !empty($customer_support_thread['last_message_at']) ? date('M j', strtotime($customer_support_thread['last_message_at'])) : date('M j', strtotime($customer_support_thread['created_at'])) ?></span>
        </a>
        <button class="btn btn-outline btn-sm js-hide-chat" type="button" data-chat-type="support" data-chat-id="0" title="Delete chat"><i class="fas fa-trash"></i></button>
      </div>
    </div>
    <?php endif; ?>
    <?php elseif ($is_admin_account): ?>
    <h2 class="section-title" style="font-size:1.05rem;">Customer support inbox</h2>
    <?php if (!$support_threads): ?><div class="empty-state card"><span class="empty-icon"><i class="fas fa-headset"></i></span><h3>No support chats yet</h3><p>Customer messages will appear here.</p></div><?php else: ?>
    <div class="chat-inbox" style="margin-bottom:1.5rem;">
      <?php foreach ($support_threads as $thread): ?>
      <div class="card chat-inbox-item">
        <a href="<?= url('/chat.php?support_id=' . (int)$thread['conversation_id']) ?>" class="chat-inbox-link">
          <span class="chat-inbox-icon"><i class="fas fa-headset"></i></span>
          <span class="chat-inbox-copy"><strong><?= htmlspecialchars($thread['other_name']) ?></strong><span>Customer support</span><small><?= htmlspecialchars($thread['last_message'] ?? 'New support conversation') ?></small></span>
          <span class="chat-inbox-date"><?= !empty($thread['last_message_at']) ? date('M j', strtotime($thread['last_message_at'])) : date('M j', strtotime($thread['created_at'])) ?></span>
        </a>
        <button class="btn btn-outline btn-sm js-hide-chat" type="button" data-chat-type="support" data-chat-id="<?= (int)$thread['conversation_id'] ?>" title="Delete chat"><i class="fas fa-trash"></i></button>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <h2 class="section-title" style="font-size:1.05rem;"><?= $is_admin_account ? 'Order chats' : 'Order conversations' ?></h2>
    <?php if (!$conversations): ?>
      <div class="empty-state card"><span class="empty-icon"><i class="fas fa-comment-slash"></i></span><h3>No order chats</h3><p>Chats appear here when you place an order or a customer orders from your store.</p></div>
    <?php else: ?>
      <div class="chat-inbox">
      <?php foreach ($conversations as $conversation): ?>
        <div class="card chat-inbox-item">
          <a href="<?= url('/chat.php?order_id=' . (int)$conversation['order_id']) ?>" class="chat-inbox-link">
            <span class="chat-inbox-icon"><i class="fas fa-comments"></i></span>
            <span class="chat-inbox-copy"><strong><?= htmlspecialchars($conversation['other_name']) ?></strong><span>Order #<?= (int)$conversation['order_id'] ?> · <?= htmlspecialchars(ucfirst($conversation['order_status'])) ?></span><small><?= $conversation['last_message'] ? htmlspecialchars($conversation['last_message']) : 'Start a conversation about this order' ?></small></span>
            <span class="chat-inbox-date"><?= $conversation['last_message_at'] ? date('M j', strtotime($conversation['last_message_at'])) : date('M j', strtotime($conversation['created_at'])) ?></span>
          </a>
          <button class="btn btn-outline btn-sm js-hide-chat" type="button" data-chat-type="order" data-chat-id="<?= (int)$conversation['order_id'] ?>" title="Delete chat"><i class="fas fa-trash"></i></button>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="modal-overlay" id="delete-chat-modal" role="dialog" aria-modal="true" aria-labelledby="delete-chat-title">
      <section class="modal" style="max-width:480px;">
        <header class="modal-header">
          <h2 class="modal-title" id="delete-chat-title"><i class="fas fa-trash"></i> Delete this chat?</h2>
          <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('delete-chat-modal')"><i class="fas fa-times"></i></button>
        </header>
        <form method="POST" action="<?= url('/chat.php') ?>">
          <?= csrfField() ?>
          <div class="modal-body">
            <input type="hidden" name="action" id="delete-chat-action" value="">
            <input type="hidden" name="order_id" id="delete-chat-order-id" value="">
            <input type="hidden" name="support_id" id="delete-chat-support-id" value="">
            <p>This hides the conversation from your chat list. It will appear again when the other participant sends a new message.</p>
          </div>
          <footer class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('delete-chat-modal')">Keep chat</button>
            <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> Delete chat</button>
          </footer>
        </form>
      </section>
    </div>
    <script>
    document.querySelectorAll('.js-hide-chat').forEach(button => button.addEventListener('click', () => {
      const supportChat = button.dataset.chatType === 'support';
      document.getElementById('delete-chat-action').value = supportChat ? 'delete_support_chat' : 'delete_order_chat';
      document.getElementById('delete-chat-order-id').value = supportChat ? '' : button.dataset.chatId;
      document.getElementById('delete-chat-support-id').value = supportChat ? button.dataset.chatId : '';
      openModal('delete-chat-modal');
    }));
    </script>
    <?php require_once __DIR__ . '/includes/footer.php'; exit;
}

$order = db_query_one($conn,
    "SELECT o.order_id, o.user_id, o.store_id, o.order_status, o.created_at, s.user_id AS store_user_id,
            s.store_name, u.username AS customer_name, su.username AS seller_name
     FROM orders o JOIN stores s ON s.store_id=o.store_id
     JOIN user_accounts u ON u.user_id=o.user_id JOIN user_accounts su ON su.user_id=s.user_id
     WHERE o.order_id=?",
    'i', [$order_id]
);
if (!$order) { http_response_code(404); exit('Order not found.'); }
$is_customer = (int)$order['user_id'] === $user_id;
$is_seller = ($_SESSION['role'] ?? '') === 'seller' && (int)($_SESSION['store_id'] ?? 0) === (int)$order['store_id'];
$report_account_id = $is_customer ? (int)$order['store_user_id'] : (int)$order['user_id'];
if (!$is_customer && !$is_seller) { http_response_code(403); exit('You are not allowed to view this conversation.'); }

if ($action === 'delete_order_chat') {
    $last_message = db_query_one($conn, "SELECT COALESCE(MAX(message_id),0) AS last_id FROM order_messages WHERE order_id=?", 'i', [$order_id]);
    db_execute($conn,
        "INSERT INTO hidden_order_chats (user_id,order_id,last_hidden_message_id) VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE last_hidden_message_id=VALUES(last_hidden_message_id), hidden_at=CURRENT_TIMESTAMP",
        'iii', [$user_id,$order_id,(int)($last_message['last_id'] ?? 0)]
    );
    db_execute($conn, "UPDATE order_messages SET read_at=NOW() WHERE order_id=? AND sender_id<>? AND read_at IS NULL", 'ii', [$order_id,$user_id]);
    header('Location: ' . url('/chat.php'));
    exit;
}

db_execute($conn, "UPDATE order_messages SET read_at=NOW() WHERE order_id=? AND sender_id<>? AND read_at IS NULL", 'ii', [$order_id, $user_id]);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $message = trim($_POST['message'] ?? '');
    if ($message === '' || strlen($message) > 2000) {
        $error = 'Write a message up to 2,000 characters.';
    } else {
        db_execute($conn, "INSERT INTO order_messages (order_id,sender_id,message) VALUES (?,?,?)", 'iis', [$order_id,$user_id,$message]);
        $recipient = $is_customer
            ? db_query_one($conn, "SELECT user_id FROM stores WHERE store_id=?", 'i', [(int)$order['store_id']])
            : ['user_id' => (int)$order['user_id']];
        db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?, ?, ?, 'order', ?)",
            'isss', [(int)$recipient['user_id'],'New order message','A new message was sent about order #' . $order_id,url('/chat.php?order_id=' . $order_id)]);
        header('Location: ' . url('/chat.php?order_id=' . $order_id));
        exit;
    }
}

$messages = db_query($conn,
    "SELECT om.*, ua.username, ua.role FROM order_messages om JOIN user_accounts ua ON ua.user_id=om.sender_id
     WHERE om.order_id=? ORDER BY om.created_at ASC, om.message_id ASC",
    'i', [$order_id]
);
$page_title = 'Order Chat #' . $order_id;
require_once __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title"><i class="fas fa-comments"></i> Order #<?= $order_id ?></h1><p class="page-subtitle">Chat with <?= htmlspecialchars($is_customer ? $order['seller_name'] : $order['customer_name']) ?> · <?= htmlspecialchars($order['store_name']) ?></p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
    <a href="<?= url('/report.php?type=account&id=' . $report_account_id) ?>" class="btn btn-outline"><i class="fas fa-flag"></i> Report account</a>
    <a href="<?= url($is_customer ? '/orders.php' : '/seller/orders.php') ?>" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Back to orders</a>
  </div>
</div>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<section class="card order-chat">
  <div class="order-chat-messages" aria-live="polite">
    <?php if (!$messages): ?><div class="empty-state"><span class="empty-icon"><i class="fas fa-comment-dots"></i></span><h3>Start the conversation</h3><p>Keep order questions and updates here.</p></div><?php endif; ?>
    <?php foreach ($messages as $chat_message): $mine = (int)$chat_message['sender_id'] === $user_id; ?>
    <article class="chat-message<?= $mine ? ' mine' : '' ?>"><div class="chat-message-meta"><?= htmlspecialchars($chat_message['username']) ?> · <?= date('M j, g:i A', strtotime($chat_message['created_at'])) ?></div><p><?= nl2br(htmlspecialchars($chat_message['message'])) ?></p></article>
    <?php endforeach; ?>
  </div>
  <form method="POST" action="<?= url('/chat.php?order_id=' . $order_id) ?>" class="order-chat-compose">
    <?= csrfField() ?>
    <input type="hidden" name="order_id" value="<?= $order_id ?>">
    <label class="sr-only" for="chat-message">Message</label>
    <textarea id="chat-message" name="message" class="form-control" rows="2" maxlength="2000" required placeholder="Write a message about this order…"><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Send</button>
  </form>
</section>
<script>const chatMessages=document.querySelector('.order-chat-messages');if(chatMessages)chatMessages.scrollTop=chatMessages.scrollHeight;</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
