<?php
$pageTitle = 'Request Aid';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/duplicate_detector.php';
requireRole(['patient']);

$profile = getPatientProfile($pdo, (int)$_SESSION['user_id']);
$pid = (int)$profile['id'];

if ($profile['verification_status'] !== 'verified') {
    flash('warning', 'You can request aid only after a hospital social worker has verified your medical details.');
    redirect('patient/dashboard.php');
}

// services of APPROVED charities only
$services = $pdo->query("SELECT s.*, c.organization_name, c.operating_districts_json
                           FROM charity_services s JOIN charities c ON c.id = s.charity_id
                          WHERE s.is_active = 1 AND c.status = 'approved' ORDER BY s.category_id, c.organization_name")->fetchAll();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $svc = null;
    foreach ($services as $s) { if ((int)$s['id'] === (int)($_POST['service_id'] ?? 0)) $svc = $s; }
    $urgency = $_POST['urgency_level'] ?? 'standard';
    $amount = (float)($_POST['requested_amount'] ?? 0);
    $desc = trim($_POST['description'] ?? '');
    $appt = trim($_POST['hospital_appointment_date'] ?? '');

    if (!$svc) $errors[] = 'Choose an aid service.';
    if (!in_array($urgency, ['standard', 'high', 'critical'], true)) $errors[] = 'Invalid urgency.';
    if ($amount <= 0 || $amount > 1000000) $errors[] = 'Enter a valid amount.';
    if ($desc === '') $errors[] = 'Explain why you need this aid.';
    if ($appt !== '' && strtotime($appt) === false) $errors[] = 'Invalid appointment date.';

    if (!$errors) {
        $dup = checkDuplicateAid($pdo, $pid, $svc['category_id']);
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO aid_requests (request_number,patient_id,charity_id,category_id,service_id,urgency_level,requested_amount_lkr,description,hospital_appointment_date,prescription_details,status,duplicate_check_run,duplicate_warning_triggered,duplicate_warning_details,review_notes)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?,?,?)')
                ->execute([uniqid('TMP'), $pid, $svc['charity_id'], $svc['category_id'], $svc['id'], $urgency, $amount, $desc, $appt ?: null,
                           trim($_POST['prescription_details'] ?? '') ?: null, $dup['duplicate'] ? 'duplicate_flagged' : 'submitted',
                           (int)$dup['duplicate'], $dup['message'],
                           $dup['duplicate'] ? 'Flagged with a duplicate-aid warning. The charity must give an override reason to approve.' : 'Submitted and queued for charity review.']);
            $rid = (int)$pdo->lastInsertId();
            $number = sprintf('CCC-REQ-%s-%05d', date('Y'), $rid);
            $pdo->prepare('UPDATE aid_requests SET request_number = ? WHERE id = ?')->execute([$number, $rid]);

            $cu = $pdo->prepare('SELECT user_id FROM charities WHERE id = ?'); $cu->execute([$svc['charity_id']]);
            notify($pdo, (int)$cu->fetchColumn(),
                $dup['duplicate'] ? 'Duplicate Aid Alert: new request' : 'New aid request received',
                "{$profile['patient_name']} ({$profile['district']}) applied for {$svc['title']}." . ($dup['duplicate'] ? ' Duplicate warning active.' : ''),
                $dup['duplicate'] ? 'duplicate_warning' : 'request_update', $rid);

            logAudit($pdo, $dup['duplicate'] ? 'DUPLICATE_CHECK' : 'AID_REQUEST', $dup['duplicate'] ? 'DUPLICATE_AID_DETECTED' : 'SUBMIT_AID_REQUEST',
                "{$number} to {$svc['organization_name']} for {$svc['title']} (" . lkr($amount) . ').' . ($dup['duplicate'] ? ' ' . $dup['message'] : ''),
                $dup['duplicate'] ? 'warning' : 'info');
            $pdo->commit();
            flash($dup['duplicate'] ? 'warning' : 'success',
                $dup['duplicate'] ? "Request {$number} submitted, but a duplicate-aid warning was recorded and the charity will review it carefully." : "Request {$number} submitted successfully.");
            redirect('patient/dashboard.php');
        } catch (Throwable $ex) {
            $pdo->rollBack(); error_log($ex->getMessage());
            $errors[] = 'Could not submit the request. Please try again.';
        }
    }
}
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">Request aid</h1>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="alert alert-info"><i class="bi bi-info-circle"></i> The system checks the national aid history. If you already received the same type of aid recently, your request is still sent but marked with a warning.</div>
<form method="post" class="card card-body p-4"><?= csrfField() ?>
  <div class="row g-3">
    <div class="col-12"><label class="form-label">Aid service</label>
      <select name="service_id" id="service_id" class="form-select" required><option value="">Choose a service...</option>
        <?php foreach ($services as $s): ?>
          <option value="<?= (int)$s['id'] ?>" data-value="<?= e($s['estimated_value_lkr']) ?>" <?= (int)($_POST['service_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
            [<?= e(label($s['category_id'])) ?>] <?= e($s['title']) ?> &mdash; <?= e($s['organization_name']) ?> (<?= lkr($s['estimated_value_lkr']) ?>)</option>
        <?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label">Amount requested (LKR)</label><input type="number" step="0.01" min="1" name="requested_amount" id="requested_amount" class="form-control" value="<?= e($_POST['requested_amount'] ?? '') ?>" required></div>
    <div class="col-md-4"><label class="form-label">Urgency</label><select name="urgency_level" class="form-select">
      <?php foreach (['standard','high','critical'] as $u): ?><option value="<?= $u ?>" <?= ($_POST['urgency_level'] ?? '') === $u ? 'selected' : '' ?>><?= label($u) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label">Next hospital appointment</label><input type="date" name="hospital_appointment_date" class="form-control" value="<?= e($_POST['hospital_appointment_date'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label">Why do you need this aid?</label><textarea name="description" class="form-control" rows="3" required><?= e($_POST['description'] ?? '') ?></textarea></div>
    <div class="col-12"><label class="form-label">Prescription details (for medicine requests)</label><textarea name="prescription_details" class="form-control" rows="2"><?= e($_POST['prescription_details'] ?? '') ?></textarea></div>
  </div>
  <div><button class="btn btn-primary mt-4">Submit request</button></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
