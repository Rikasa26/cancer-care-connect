<?php
/**
 * Patient Dashboard Page
 * Primary management portal for registered patients to view their medical verification status, 
 * submit and track aid requests, manage documents/profile details, and review confirmed aid history.
 */

$pageTitle = 'Patient Dashboard';
// Include authentication check using relative path for subfolder structure
require_once __DIR__ . '/../includes/auth.php';
requireRole(['patient']);

// Fetch patient profile and ID associated with the logged-in user session
$profile = getPatientProfile($pdo, (int)$_SESSION['user_id']);
$pid = (int)$profile['id'];

// Fetch all financial aid requests submitted by this patient
$reqs = $pdo->prepare('SELECT r.*, c.organization_name, cat.name AS category_name
                       FROM aid_requests r JOIN charities c ON c.id = r.charity_id JOIN aid_categories cat ON cat.id = r.category_id
                      WHERE r.patient_id = ? ORDER BY r.created_at DESC, r.id DESC');
$reqs->execute([$pid]);
$requests = $reqs->fetchAll();

// Fetch confirmed aid disbursement history for this patient
$hist = $pdo->prepare('SELECT h.*, c.organization_name FROM aid_history h JOIN charities c ON c.id = h.charity_id WHERE h.patient_id = ? ORDER BY h.disbursed_date DESC');
$hist->execute([$pid]);
$history = $hist->fetchAll();

// Validate completeness of required profile fields
$complete = $profile['diagnosis'] && $profile['clinic_registration_number'] && $profile['primary_hospital'] && $profile['residential_address'];

// Count uploaded patient verification documents
$docCount = $pdo->prepare('SELECT COUNT(*) FROM patient_documents WHERE patient_id = ?');
$docCount->execute([$pid]);
$docs = (int)$docCount->fetchColumn();

// Handle request cancellation via POST request
if (($_SERVER['REQUEST_METHOD'] === 'POST') && isset($_POST['cancel_id'])) {
    verifyCsrf();
    $u = $pdo->prepare("UPDATE aid_requests SET status='cancelled' WHERE id = ? AND patient_id = ? AND status IN ('submitted','duplicate_flagged','needs_more_info','under_review')");
    $u->execute([(int)$_POST['cancel_id'], $pid]);
    if ($u->rowCount()) {
        logAudit($pdo, 'AID_REQUEST', 'CANCEL_REQUEST', 'Patient cancelled request #' . (int)$_POST['cancel_id']);
        flash('success', 'Request cancelled.');
    }
    redirect('patient/dashboard.php');
}

// Include shared layout header
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-4">Welcome, <?= e($profile['patient_name']) ?></h1>

<!-- Stat Cards Grid -->
<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="card p-3"><div class="text-muted small">Medical verification</div>
    <div class="fs-5"><?= statusBadge($profile['verification_status']) ?></div>
    <?php if ($profile['verification_notes']): ?><div class="small mt-2"><?= e($profile['verification_notes']) ?></div><?php endif; ?></div></div>
  <div class="col-md-4"><div class="card p-3"><div class="text-muted small">Profile</div>
    <div class="fs-5"><?= $complete ? '<span class="badge text-bg-success">Complete</span>' : '<span class="badge text-bg-warning">Incomplete</span>' ?></div>
    <a href="<?= url('patient/profile.php') ?>" class="small">Edit profile</a></div></div>
  <div class="col-md-4"><div class="card p-3"><div class="text-muted small">Documents uploaded</div><div class="stat"><?= $docs ?></div>
    <a href="<?= url('patient/upload.php') ?>" class="small">Manage documents</a></div></div>
</div>

<!-- Verification Status Alert / New Request Button -->
<?php if ($profile['verification_status'] !== 'verified'): ?>
  <div class="alert alert-warning"><strong>Next step:</strong> complete your profile and upload your biopsy report and hospital clinic book. A hospital social worker must verify you before you can request aid.</div>
<?php else: ?>
  <a href="<?= url('patient/request_aid.php') ?>" class="btn btn-primary mb-4"><i class="bi bi-plus-circle"></i> New aid request</a>
<?php endif; ?>

<!-- Aid Requests Table -->
<div class="card mb-4"><div class="card-header">My aid requests</div><div class="table-responsive">
<table class="table mb-0"><thead><tr><th>Request</th><th>Charity</th><th>Category</th><th>Amount</th><th>Status</th><th>Notes</th><th></th></tr></thead><tbody>
<?php foreach ($requests as $r): ?>
  <tr><td><?= e($r['request_number']) ?><div class="small text-muted"><?= e(substr($r['created_at'], 0, 10)) ?></div></td>
    <td><?= e($r['organization_name']) ?></td><td><?= e($r['category_name']) ?></td><td><?= lkr($r['requested_amount_lkr']) ?></td>
    <td><?= statusBadge($r['status']) ?></td><td class="small"><?= e($r['review_notes']) ?></td>
    <td>
      <div class="d-flex gap-1 align-items-center">
        <!-- Edit button enabled when charity requested more info -->
        <?php if ($r['status'] === 'needs_more_info'): ?>
          <a class="btn btn-sm btn-outline-primary" href="<?= url('patient/edit_request.php?id=' . (int)$r['id']) ?>">Edit</a>
        <?php endif; ?>
        
        <!-- Cancel button -->
        <?php if (in_array($r['status'], ['submitted','duplicate_flagged','needs_more_info','under_review'], true)): ?>
          <form method="post" class="m-0"><?= csrfField() ?><input type="hidden" name="cancel_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" data-confirm="Cancel this request?">Cancel</button></form>
        <?php endif; ?>
      </div>
    </td>
  </tr>
<?php endforeach; if (!$requests): ?><tr><td colspan="7" class="text-center text-muted py-4">No requests yet.</td></tr><?php endif; ?>
</tbody></table></div></div>

<!-- Confirmed Aid History Table -->
<div class="card"><div class="card-header">Aid I have received (confirmed deliveries)</div><div class="table-responsive">
<table class="table mb-0"><thead><tr><th>Date</th><th>Charity</th><th>Service</th><th>Value</th><th>Receipt</th></tr></thead><tbody>
<?php foreach ($history as $h): ?>
  <tr><td><?= e($h['disbursed_date']) ?></td><td><?= e($h['organization_name']) ?></td><td><?= e($h['service_title']) ?></td><td><?= lkr($h['value_lkr']) ?></td><td><?= e($h['receipt_number']) ?></td></tr>
<?php endforeach; if (!$history): ?><tr><td colspan="5" class="text-center text-muted py-4">No delivered aid yet.</td></tr><?php endif; ?>
</tbody></table></div></div>

<?php 
// Include shared layout footer
require __DIR__ . '/../includes/footer.php'; 
?>




