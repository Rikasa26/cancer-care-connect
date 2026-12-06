<?php
$pageTitle = 'Verify Patient';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['verifier']);

$stmt = $pdo->prepare('SELECT * FROM patient_profiles WHERE id = ?');
$stmt->execute([(int)($_GET['id'] ?? $_POST['id'] ?? 0)]);
$p = $stmt->fetch();
if (!$p) { http_response_code(404); die('Patient not found.'); }

$docsStmt = $pdo->prepare('SELECT * FROM patient_documents WHERE patient_id = ? ORDER BY uploaded_at');
$docsStmt->execute([$p['id']]);
$docs = $docsStmt->fetchAll();

// same NIC / clinic number used by another patient?  (fraud signal)
$sus = $pdo->prepare('SELECT patient_name, nic_number FROM patient_profiles WHERE id <> ? AND clinic_registration_number = ? AND primary_hospital = ?');
$sus->execute([$p['id'], $p['clinic_registration_number'], $p['primary_hospital']]);
$clash = $sus->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $new = $_POST['new_status'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    $hospital = trim($_POST['hospital_contacted'] ?? '');
    $flag = isset($_POST['flagged']) ? 1 : 0;

    if (!in_array($new, ['verified', 'needs_info', 'rejected'], true)) flash('danger', 'Choose a decision.');
    elseif ($notes === '') flash('danger', 'Clinical notes are required.');
    elseif ($new === 'verified' && (!$p['diagnosis'] || !$p['clinic_registration_number'])) flash('danger', 'Profile is incomplete; choose "Needs info".');
    else {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE patient_profiles SET verification_status=?, verified_at=?, verified_by_user_id=?, verification_notes=? WHERE id=?')
                ->execute([$new, $new === 'verified' ? date('Y-m-d H:i:s') : null, $_SESSION['user_id'], $notes, $p['id']]);
            $pdo->prepare('INSERT INTO patient_verifications (patient_id,verifier_user_id,previous_status,new_status,clinical_notes,hospital_contacted,flagged_suspicious) VALUES (?,?,?,?,?,?,?)')
                ->execute([$p['id'], $_SESSION['user_id'], $p['verification_status'], $new, $notes, $hospital ?: null, $flag]);

            // per-document decisions
            foreach ($docs as $d) {
                $ds = $_POST['doc_' . $d['id']] ?? '';
                if (in_array($ds, ['verified', 'rejected', 'pending'], true)) {
                    $pdo->prepare('UPDATE patient_documents SET verification_status=?, reviewer_notes=? WHERE id=?')
                        ->execute([$ds, $ds === 'rejected' ? ($notes) : null, $d['id']]);
                }
            }
            notify($pdo, (int)$p['user_id'], $new === 'verified' ? 'Medical verification approved' : 'Verification update: ' . label($new),
                $new === 'verified' ? 'Your medical details were verified by hospital social services. You can now request aid.' : "Hospital social worker notes: {$notes}", 'verification');
            logAudit($pdo, 'VERIFICATION', 'PATIENT_' . strtoupper($new), "Patient {$p['patient_name']} ({$p['nic_number']}) set to {$new}. Hospital: " . ($hospital ?: $p['primary_hospital']) . ". Notes: {$notes}" . ($flag ? ' [FLAGGED SUSPICIOUS]' : ''), $flag ? 'critical' : 'info');
            $pdo->commit();
            flash('success', 'Verification saved.');
            redirect('verifier/dashboard.php');
        } catch (Throwable $ex) { $pdo->rollBack(); error_log($ex->getMessage()); flash('danger', 'Could not save.'); }
    }
}
$hist = $pdo->prepare('SELECT v.*, u.name FROM patient_verifications v JOIN users u ON u.id = v.verifier_user_id WHERE v.patient_id = ? ORDER BY v.created_at DESC');
$hist->execute([$p['id']]);
$history = $hist->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<a href="<?= url('verifier/dashboard.php') ?>" class="small">&larr; Back to queue</a>
<h1 class="h3 my-3"><?= e($p['patient_name']) ?> <?= statusBadge($p['verification_status']) ?></h1>
<?php if ($clash): ?><div class="alert alert-danger"><strong>Possible duplicate identity:</strong> the same clinic number at this hospital is used by
  <?php foreach ($clash as $c): ?><?= e($c['patient_name']) ?> (<?= e($c['nic_number']) ?>) <?php endforeach; ?></div><?php endif; ?>
<div class="row g-4">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Claimed details &mdash; check against hospital records</div><div class="card-body"><dl class="row mb-0">
    <dt class="col-5">NIC</dt><dd class="col-7"><?= e($p['nic_number']) ?></dd>
    <dt class="col-5">Date of birth</dt><dd class="col-7"><?= e($p['date_of_birth'] ?: '-') ?></dd>
    <dt class="col-5">Hospital</dt><dd class="col-7"><?= e($p['primary_hospital'] ?: '-') ?></dd>
    <dt class="col-5">Clinic reg. no.</dt><dd class="col-7"><strong><?= e($p['clinic_registration_number'] ?: '-') ?></strong></dd>
    <dt class="col-5">Diagnosis</dt><dd class="col-7"><?= e($p['diagnosis'] ?: '-') ?> (<?= e($p['cancer_stage'] ?: '-') ?>)</dd>
    <dt class="col-5">Diagnosed on</dt><dd class="col-7"><?= e($p['diagnosed_date'] ?: '-') ?></dd>
    <dt class="col-5">Oncologist</dt><dd class="col-7"><?= e($p['consultant_oncologist'] ?: '-') ?></dd>
    <dt class="col-5">Address</dt><dd class="col-7"><?= e($p['residential_address'] ?: '-') ?>, <?= e($p['district']) ?></dd>
    <dt class="col-5">Guardian</dt><dd class="col-7"><?= e($p['guardian_name'] ?: '-') ?> (<?= e($p['guardian_relationship'] ?: '-') ?>)</dd>
  </dl></div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Decision history</div><ul class="list-group list-group-flush">
    <?php foreach ($history as $h): ?><li class="list-group-item small"><?= e($h['created_at']) ?> &mdash; <?= e($h['name']) ?>: <?= e(label($h['previous_status'])) ?> &rarr; <strong><?= e(label($h['new_status'])) ?></strong>
      <?= $h['flagged_suspicious'] ? '<span class="badge text-bg-danger">flagged</span>' : '' ?><br><?= e($h['clinical_notes']) ?></li><?php endforeach; ?>
    <?php if (!$history): ?><li class="list-group-item text-muted small">No decisions yet.</li><?php endif; ?></ul></div></div>
</div>

<form method="post" class="card mt-4"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
  <div class="card-header">Documents and decision</div><div class="card-body">
  <?php foreach ($docs as $d): ?>
    <div class="row g-2 align-items-center mb-2"><div class="col-md-7"><i class="bi bi-file-earmark-medical"></i>
        <a target="_blank" href="<?= url('document.php?id=' . (int)$d['id']) ?>"><?= e($d['title']) ?></a> <span class="small text-muted">(<?= e(label($d['document_type'])) ?>)</span></div>
      <div class="col-md-5"><select class="form-select form-select-sm" name="doc_<?= (int)$d['id'] ?>"><?php foreach (['pending','verified','rejected'] as $s): ?><option value="<?= $s ?>" <?= $d['verification_status'] === $s ? 'selected' : '' ?>><?= label($s) ?></option><?php endforeach; ?></select></div></div>
  <?php endforeach; if (!$docs): ?><div class="alert alert-warning">The patient has not uploaded any documents.</div><?php endif; ?>
  <hr>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label">Hospital / clinic contacted</label><input name="hospital_contacted" class="form-control" value="<?= e($p['primary_hospital']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Decision</label><select name="new_status" class="form-select" required><option value="">Choose...</option>
      <option value="verified">Verified &mdash; details match hospital records</option><option value="needs_info">Needs more information</option><option value="rejected">Rejected</option></select></div>
    <div class="col-12"><label class="form-label">Clinical notes (shown to the patient)</label><textarea name="notes" class="form-control" rows="3" required></textarea></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="flagged" id="flagged"><label class="form-check-label" for="flagged">Flag as suspicious (recorded as a critical audit event)</label></div></div>
  </div>
  <button class="btn btn-primary mt-3">Save decision</button>
</div></form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
