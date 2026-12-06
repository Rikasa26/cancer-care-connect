<?php
/**
 * Charity Dashboard Page
 * Primary management portal for approved charity organizations to review patient aid requests, 
 * track monthly aid capacity utilization, and manage request workflows.
 */

$pageTitle = 'Charity Dashboard';
// Include authentication and charity guard checks using absolute paths for flat structure
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/charity_guard.php';

// Verify that the logged-in user is an approved charity organization
$charity = requireApprovedCharity($pdo);
$cid = (int)$charity['id'];

// Include shared header template
require __DIR__ . '/../includes/header.php';


// Restrict access and show warning banner if the charity is not yet approved
if ($charity['status'] !== 'approved'): ?>
  <div class="alert alert-warning"><h4 class="alert-heading"><?= e($charity['organization_name']) ?></h4>
    Status: <?= statusBadge($charity['status']) ?>. An administrator is reviewing your registration number
    (<strong><?= e($charity['registration_number']) ?></strong>). You will be notified once approved.</div>
<?php require __DIR__ . '/../includes/footer.php'; exit; endif;


// Determine active request filter from query parameters
$filter = $_GET['status'] ?? 'open';
$where = ['open' => "r.status IN ('submitted','under_review','duplicate_flagged','needs_more_info')", 'approved' => "r.status = 'approved'",
          'done' => "r.status IN ('disbursed','rejected','cancelled')", 'all' => '1=1'];
$cond = $where[$filter] ?? $where['open'];

// Fetch aid requests assigned to this charity matching the selected filter category
$stmt = $pdo->prepare("SELECT r.*, p.patient_name, p.district AS patient_district, cat.name AS category_name
                         FROM aid_requests r JOIN patient_profiles p ON p.id = r.patient_id JOIN aid_categories cat ON cat.id = r.category_id
                        WHERE r.charity_id = ? AND $cond
                        ORDER BY FIELD(r.urgency_level,'critical','high','standard'), r.created_at DESC");
$stmt->execute([$cid]);
$requests = $stmt->fetchAll();

// Calculate total disbursed funds for the current calendar month to track capacity
$m = $pdo->prepare("SELECT COALESCE(SUM(value_lkr),0) FROM aid_history WHERE charity_id = ? AND YEAR(disbursed_date)=YEAR(CURRENT_DATE) AND MONTH(disbursed_date)=MONTH(CURRENT_DATE)");
$m->execute([$cid]);
$used = (float)$m->fetchColumn();
$cap = (float)$charity['monthly_aid_capacity_lkr'];
$pct = $cap > 0 ? min(100, round($used / $cap * 100)) : 0;


?>
<h1 class="h3 mb-3"><?= e($charity['organization_name']) ?></h1>
<div class="card p-3 mb-4"><div class="d-flex justify-content-between"><span>Disbursed this month</span><strong><?= lkr($used) ?> / <?= lkr($cap) ?></strong></div>
  <div class="progress mt-2" style="height:10px"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div></div>

  <!-- Status Filter Tabs -->
<ul class="nav nav-pills mb-3">
<?php foreach (['open' => 'Needs action', 'approved' => 'Approved (to deliver)', 'done' => 'Closed', 'all' => 'All'] as $k => $t): ?>
  <li class="nav-item"><a class="nav-link <?= $filter === $k ? 'active' : '' ?>" href="?status=<?= $k ?>"><?= $t ?></a></li><?php endforeach; ?>
</ul>

<!-- Aid Requests Table -->
<div class="card"><div class="table-responsive"><table class="table mb-0">
<thead><tr><th>Request</th><th>Patient</th><th>Category</th><th>Amount</th><th>Urgency</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($requests as $r): ?>
  <tr class="<?= $r['duplicate_warning_triggered'] ? 'table-danger' : '' ?>">
    <td><?= e($r['request_number']) ?><div class="small text-muted"><?= e(substr($r['created_at'], 0, 10)) ?></div></td>
    <td><?= e($r['patient_name']) ?><div class="small text-muted"><?= e($r['patient_district']) ?></div></td>
    <td><?= e($r['category_name']) ?></td><td><?= lkr($r['requested_amount_lkr']) ?></td><td><?= statusBadge($r['urgency_level']) ?></td>
    <td><?= statusBadge($r['status']) ?><?= $r['duplicate_warning_triggered'] ? ' <i class="bi bi-exclamation-triangle-fill text-danger" title="Duplicate aid warning"></i>' : '' ?></td>
    <td><?php if ($r['status'] === 'approved'): ?><a class="btn btn-sm btn-success" href="<?= url('charity/disburse_aid.php?id=' . (int)$r['id']) ?>">Record delivery</a>
        <?php else: ?><a class="btn btn-sm btn-primary" href="<?= url('charity/review_request.php?id=' . (int)$r['id']) ?>">Open</a><?php endif; ?></td></tr>
<?php endforeach; if (!$requests): ?><tr><td colspan="7" class="text-center text-muted py-4">Nothing here.</td></tr><?php endif; ?>
</tbody></table></div></div>

<?php
// Include shared footer template
require __DIR__ . '/../includes/footer.php'; ?>
