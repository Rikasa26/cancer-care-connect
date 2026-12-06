<?php
/**
 * Review Request Page
 * Allows approved charity organizations to thoroughly review patient medical dossiers, evaluate duplicate-aid warnings, 
 * and render decisions (Approve, Reject, Request More Info, or Mark Under Review) with required audit trail logging.
 */

$pageTitle = 'Review Request';
// Include authentication, charity guard, and duplicate detector checks using relative paths for subfolder structure
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/charity_guard.php';
require_once __DIR__ . '/../includes/duplicate_detector.php';
$charity = requireApprovedCharity($pdo);

// IDOR protection: ensure the requested aid request exists and strictly belongs to this charity
$stmt = $pdo->prepare('SELECT r.*, cat.name AS category_name, s.title AS service_title FROM aid_requests r
                       JOIN aid_categories cat ON cat.id = r.category_id LEFT JOIN charity_services s ON s.id = r.service_id
                      WHERE r.id = ? AND r.charity_id = ?');
$stmt->execute([(int)($_GET['id'] ?? $_POST['id'] ?? 0), $charity['id']]);
$req = $stmt->fetch();
if (!$req) { http_response_code(404); die('Request not found.'); }

// Fetch the patient profile associated with this request
$pstmt = $pdo->prepare('SELECT * FROM patient_profiles WHERE id = ?');
$pstmt->execute([$req['patient_id']]);
$patient = $pstmt->fetch();

// Perform a fresh duplicate scan at decision time (in case aid was disbursed by another charity since submission)
$dup = checkDuplicateAid($pdo, (int)$req['patient_id'], $req['category_id'], (int)$req['id']);
$closed = in_array($req['status'], ['approved', 'disbursed', 'rejected', 'cancelled'], true);

// Handle decision submission via POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$closed) {
    verifyCsrf();
    $decision = $_POST['decision'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    $override = trim($_POST['override_reason'] ?? '');
    $map = ['approve' => 'approved', 'reject' => 'rejected', 'more_info' => 'needs_more_info', 'review' => 'under_review'];

    // Validate decision input and rule compliance
    if (!isset($map[$decision])) {
        flash('danger', 'Choose a decision.');
    } elseif ($decision !== 'review' && $notes === '') {
        flash('danger', 'Write a note for the patient explaining your decision.');
    } elseif ($decision === 'approve' && $patient['verification_status'] !== 'verified') {
        flash('danger', 'This patient is no longer verified; the request cannot be approved.');
    } elseif ($decision === 'approve' && ($dup['duplicate'] || $req['duplicate_warning_triggered']) && strlen($override) < 15) {
        flash('danger', 'Duplicate-aid warning is active. Enter an override reason (at least 15 characters) to approve.');
    } else {
        $new = $map[$decision];
        $usesOverride = $decision === 'approve' && ($dup['duplicate'] || $req['duplicate_warning_triggered']);
        $pdo->beginTransaction();
        try {
            // Update request status, review notes, decision metadata, and duplicate override details
            $pdo->prepare('UPDATE aid_requests SET status=?, review_notes=?, decision_date=NOW(), decided_by_user_id=?, duplicate_override_reason=?, duplicate_overridden_by=?, duplicate_warning_details=? WHERE id=?')
                ->execute([$new, $notes ?: $req['review_notes'], $_SESSION['user_id'], $usesOverride ? $override : $req['duplicate_override_reason'],
                           $usesOverride ? $_SESSION['user_id'] : $req['duplicate_overridden_by'], $dup['message'], $req['id']]);
            
            // Send notification to patient if decision is finalized (not just under review)
            if ($decision !== 'review') {
                $pu = $pdo->prepare('SELECT user_id FROM patient_profiles WHERE id = ?'); 
                $pu->execute([$req['patient_id']]);
                notify($pdo, (int)$pu->fetchColumn(), 'Aid request ' . label($new), "Your request {$req['request_number']} was updated by {$charity['organization_name']}. Notes: {$notes}", 'request_update', (int)$req['id']);
            }
            
            // Log security audit trail event
            logAudit($pdo, 'AID_REQUEST', strtoupper($new) . '_REQUEST',
                "{$req['request_number']} set to {$new} by {$charity['organization_name']}." . ($usesOverride ? " DUPLICATE OVERRIDE: {$override}" : ''),
                $usesOverride ? 'warning' : 'info');
            
            $pdo->commit();
            flash('success', 'Request updated: ' . label($new) . '.');
            redirect('charity/dashboard.php');
        } catch (Throwable $ex) { 
            $pdo->rollBack(); 
            error_log($ex->getMessage()); 
            flash('danger', 'Could not save the decision.'); 
        }
    }
    redirect('charity/review_request.php?id=' . (int)$req['id']);
}

// Fetch patient uploaded verification and medical documents
$docs = $pdo->prepare('SELECT * FROM patient_documents WHERE patient_id = ? ORDER BY uploaded_at DESC');
$docs->execute([$req['patient_id']]);
$documents = $docs->fetchAll();

// Log audit trail event for viewing patient confidential dossier
logAudit($pdo, 'AID_REQUEST', 'VIEW_PATIENT_DOSSIER', "Charity {$charity['organization_name']} opened {$req['request_number']} dossier.");

// Include shared layout header
require __DIR__ . '/../includes/header.php';
?>
<a href="<?= url('charity/dashboard.php') ?>" class="small">&larr; Back to queue</a>
<h1 class="h3 my-3"><?= e($req['request_number']) ?> <?= statusBadge($req['status']) ?></h1>

<!-- Duplicate Aid Warning Banner / Success Box -->
<?php if ($dup['duplicate']): ?>
  <div class="card duplicate-banner mb-4"><div class="card-body">
    <h5 class="text-danger"><i class="bi bi-exclamation-triangle-fill"></i> Duplicate aid warning</h5>
    <p class="mb-2"><?= e($dup['message']) ?></p>
    <ul class="mb-0 small"><?php foreach ($dup['prior'] as $h): ?>
      <li><?= e($h['disbursed_date']) ?> &mdash; <?= e($h['organization_name']) ?>: <?= e($h['service_title']) ?> (<?= lkr($h['value_lkr']) ?>, receipt <?= e($h['receipt_number']) ?>)</li><?php endforeach; ?></ul>
  </div></div>
<?php else: ?>
  <div class="alert alert-success"><i class="bi bi-check-circle"></i> <?= e($dup['message']) ?></div>
<?php endif; ?>

<?php if ($dup['open_requests']): ?>
  <div class="alert alert-warning small"><strong>Note:</strong> this patient has other open requests in the same category:
  <?php foreach ($dup['open_requests'] as $o): ?><?= e($o['request_number']) ?> (<?= e($o['organization_name']) ?>, <?= e(label($o['status'])) ?>) <?php endforeach; ?></div>
<?php endif; ?>

<!-- Request Details & Patient Dossier Grid -->
<div class="row g-4">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Request</div><div class="card-body">
    <dl class="row mb-0">
      <dt class="col-5">Service</dt><dd class="col-7"><?= e($req['service_title'] ?? $req['category_name']) ?></dd>
      <dt class="col-5">Amount</dt><dd class="col-7"><?= lkr($req['requested_amount_lkr']) ?></dd>
      <dt class="col-5">Urgency</dt><dd class="col-7"><?= statusBadge($req['urgency_level']) ?></dd>
      <dt class="col-5">Appointment</dt><dd class="col-7"><?= e($req['hospital_appointment_date'] ?: '-') ?></dd>
      <dt class="col-5">Reason</dt><dd class="col-7"><?= nl2br(e($req['description'])) ?></dd>
      <dt class="col-5">Prescription</dt><dd class="col-7"><?= nl2br(e($req['prescription_details'] ?: '-')) ?></dd>
      <?php if ($req['duplicate_override_reason']): ?><dt class="col-5">Override reason</dt><dd class="col-7"><?= e($req['duplicate_override_reason']) ?></dd><?php endif; ?>
    </dl></div></div></div>
    
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Patient medical dossier <?= statusBadge($patient['verification_status']) ?></div><div class="card-body">
    <dl class="row mb-3">
      <dt class="col-5">Name / NIC</dt><dd class="col-7"><?= e($patient['patient_name']) ?> / <?= e($patient['nic_number']) ?></dd>
      <dt class="col-5">Diagnosis</dt><dd class="col-7"><?= e($patient['diagnosis']) ?> (<?= e($patient['cancer_stage']) ?>)</dd>
      <dt class="col-5">Hospital</dt><dd class="col-7"><?= e($patient['primary_hospital']) ?></dd>
      <dt class="col-5">Clinic reg. no.</dt><dd class="col-7"><?= e($patient['clinic_registration_number']) ?></dd>
      <dt class="col-5">Oncologist</dt><dd class="col-7"><?= e($patient['consultant_oncologist']) ?></dd>
      <dt class="col-5">District</dt><dd class="col-7"><?= e($patient['district']) ?></dd>
      <dt class="col-5">Contact</dt><dd class="col-7"><?= e($patient['contact_number']) ?></dd>
    </dl>
    <?php foreach ($documents as $d): ?>
      <div class="small"><i class="bi bi-file-earmark-medical"></i> <a target="_blank" href="<?= url('document.php?id=' . (int)$d['id']) ?>"><?= e($d['title']) ?></a> <?= statusBadge($d['verification_status']) ?></div>
    <?php endforeach; ?>
  </div></div></div>
</div>

<!-- Decision Action Form -->
<?php if (!$closed): ?>
<div class="card mt-4"><div class="card-header">Your decision</div><div class="card-body">
  <form method="post"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$req['id'] ?>">
    <div class="mb-3"><label class="form-label">Note to the patient</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
    <?php if ($dup['duplicate'] || $req['duplicate_warning_triggered']): ?>
      <div class="mb-3"><label class="form-label text-danger">Duplicate override reason (required only to approve)</label>
        <textarea name="override_reason" class="form-control" rows="2" placeholder="e.g. Oncologist increased chemotherapy frequency; second hamper clinically justified."></textarea></div>
    <?php endif; ?>
    <button name="decision" value="approve" class="btn btn-success">Approve</button>
    <button name="decision" value="more_info" class="btn btn-warning">Need more info</button>
    <button name="decision" value="reject" class="btn btn-danger" data-confirm="Reject this request?">Reject</button>
    <?php if ($req['status'] === 'submitted'): ?><button name="decision" value="review" class="btn btn-outline-secondary">Mark under review</button><?php endif; ?>
  </form></div></div>
<?php elseif ($req['review_notes']): ?>
  <div class="alert alert-secondary mt-4"><strong>Decision notes:</strong> <?= e($req['review_notes']) ?></div>
<?php endif; ?>

<?php 
// Include shared layout footer
require __DIR__ . '/../includes/footer.php'; 
?>