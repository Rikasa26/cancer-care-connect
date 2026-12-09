<?php
$pageTitle = 'Notifications';
require_once __DIR__ . '/includes/auth.php';
requireRole(['patient', 'charity', 'verifier', 'admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (isset($_POST['read_id'])) {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND recipient_user_id = ?')->execute([(int)$_POST['read_id'], $_SESSION['user_id']]);
    } else {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE recipient_user_id = ?')->execute([$_SESSION['user_id']]);
    }
    redirect('notifications.php');
}

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE recipient_user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100');
$stmt->execute([$_SESSION['user_id']]);
$items = $stmt->fetchAll();
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3"><h1 class="h3 mb-0">Notifications</h1>
  <form method="post"><?= csrfField() ?><button class="btn btn-sm btn-outline-primary">Mark all as read</button></form></div>
<div class="list-group">
<?php foreach ($items as $n): ?>
  <div class="list-group-item <?= $n['is_read'] ? '' : 'list-group-item-primary' ?> d-flex justify-content-between gap-3">
    <div><div class="fw-semibold"><?= e($n['title']) ?></div><div><?= e($n['message']) ?></div><div class="small text-muted"><?= e($n['created_at']) ?></div></div>
    <?php if (!$n['is_read']): ?><form method="post"><?= csrfField() ?><input type="hidden" name="read_id" value="<?= (int)$n['id'] ?>"><button class="btn btn-sm btn-light">Mark read</button></form><?php endif; ?>
  </div>
<?php endforeach; if (!$items): ?><div class="alert alert-info">No notifications yet.</div><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
