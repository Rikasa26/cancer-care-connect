<?php
/**
 * Charity Approval Management Page
 * Allows administrators to review, approve, reject, or suspend registered charity organizations.
 */

$pageTitle = 'Charity Approval';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

// Handle status updates (approve, reject, or suspend) via POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $id = (int)($_POST['charity_id'] ?? 0);
    $new = $_POST['status'] ?? '';
    
    // Validate requested status change
    if (in_array($new, ['approved', 'rejected', 'suspended'], true)) {
        $s = $pdo->prepare('SELECT * FROM charities WHERE id = ?'); 
        $s->execute([$id]);
        
        if ($c = $s->fetch()) {
            // Update charity status and administration metadata
            $pdo->prepare('UPDATE charities SET status=?, approved_at=IF(?="approved", NOW(), approved_at), approved_by_admin_id=? WHERE id=?')
                ->execute([$new, $new, $_SESSION['user_id'], $id]);
            
            // Sync user account login status (suspended charities cannot log in)
            $pdo->prepare('UPDATE users SET status=? WHERE id=?')->execute([$new === 'suspended' ? 'suspended' : 'active', $c['user_id']]);
            
            // Notify user and log audit trail event
            notify($pdo, (int)$c['user_id'], 'Organisation status: ' . label($new), "Your organisation {$c['organization_name']} is now {$new}.", 'system');
            logAudit($pdo, 'CHARITY', 'CHARITY_' . strtoupper($new), "Admin set {$c['organization_name']} ({$c['registration_number']}) to {$new}.", $new === 'approved' ? 'info' : 'warning');
            
            flash('success', "{$c['organization_name']} is now " . label($new) . '.');
        }
    }
    redirect('admin/charity_approval.php');
}

// Fetch all charity organizations ordered by status priority and creation date
$charities = $pdo->query("SELECT * FROM charities ORDER BY FIELD(status,'pending_approval','approved','suspended','rejected'), created_at DESC")->fetchAll();

// Include shared layout header
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">Charity registrations</h1>
<div class="row g-3">
<?php foreach ($charities as $c): ?>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="d-flex justify-content-between"><h5><?= e($c['organization_name']) ?></h5><?= statusBadge($c['status']) ?></div>
    <p class="small text-muted mb-2">NGO reg. <strong><?= e($c['registration_number']) ?></strong> &bull; Est. <?= (int)$c['established_year'] ?> &bull; <?= e($c['district']) ?></p>
    <p class="mb-2"><?= e($c['description']) ?></p>
    <p class="small mb-1">Contact: <?= e($c['contact_person']) ?>, <?= e($c['official_email']) ?>, <?= e($c['phone']) ?></p>
    <p class="small mb-3">Capacity: <?= lkr($c['monthly_aid_capacity_lkr']) ?>/month &bull; Districts: <?= e(implode(', ', json_decode($c['operating_districts_json'], true) ?: [])) ?></p>
    
    <!-- Status Action Form -->
    <form method="post" class="d-flex gap-2"><?= csrfField() ?><input type="hidden" name="charity_id" value="<?= (int)$c['id'] ?>">
      <?php if ($c['status'] !== 'approved'): ?><button name="status" value="approved" class="btn btn-sm btn-success">Approve</button><?php endif; ?>
      <?php if ($c['status'] === 'pending_approval'): ?><button name="status" value="rejected" class="btn btn-sm btn-danger" data-confirm="Reject this organisation?">Reject</button><?php endif; ?>
      <?php if ($c['status'] === 'approved'): ?><button name="status" value="suspended" class="btn btn-sm btn-outline-danger" data-confirm="Suspend this organisation and its login?">Suspend</button><?php endif; ?>
    </form>
  </div></div></div>
<?php endforeach; ?>
</div>
<?php 
// Include shared layout footer
require __DIR__ . '/../includes/footer.php'; 
?>