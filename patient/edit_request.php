<?php
/**
 * Edit Aid Request Page
 * Allows patients to update and re-submit aid requests that require more information from the charity.
 */

$pageTitle = 'Edit Aid Request';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['patient']);

// Fetch patient profile and ID associated with the logged-in user session
$profile = getPatientProfile($pdo, (int)$_SESSION['user_id']);
$pid = (int)$profile['id'];
$reqId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

// Fetch request and ensure it belongs to this patient and is in 'needs_more_info' status
$stmt = $pdo->prepare("SELECT r.*, c.organization_name, c.user_id AS charity_user_id, cat.name AS category_name 
                       FROM aid_requests r 
                       JOIN charities c ON c.id = r.charity_id 
                       JOIN aid_categories cat ON cat.id = r.category_id 
                       WHERE r.id = ? AND r.patient_id = ? AND r.status = 'needs_more_info'");
$stmt->execute([$reqId, $pid]);
$req = $stmt->fetch();

if (!$req) {
    flash('warning', 'Request not found or not eligible for editing.');
    redirect('patient/dashboard.php');
}

$errors = [];

// Handle form submission for updating the request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $amount = (float)($_POST['requested_amount_lkr'] ?? 0);
    $appt = trim($_POST['hospital_appointment_date'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $prescription = trim($_POST['prescription_details'] ?? '');

    if ($amount <= 0) {
        $errors[] = 'Please enter a valid requested amount.';
    }
    if ($desc === '') {
        $errors[] = 'Reason/description is required.';
    }

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            // Update request details and reset status to 'submitted' for charity re-review
            $pdo->prepare("UPDATE aid_requests SET requested_amount_lkr = ?, hospital_appointment_date = ?, description = ?, prescription_details = ?, status = 'submitted' WHERE id = ?")
                ->execute([$amount, $appt ?: null, $desc, $prescription ?: null, $reqId]);

            // Notify charity user account about the updated request
            notify($pdo, (int)$req['charity_user_id'], 'Request updated by patient', "Patient updated request {$req['request_number']} with requested changes.", 'request_update', $reqId);
            logAudit($pdo, 'AID_REQUEST', 'EDIT_REQUEST', "Patient updated and re-submitted request {$req['request_number']}.");

            $pdo->commit();
            flash('success', 'Request updated and re-submitted for review.');
            redirect('patient/dashboard.php');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log($ex->getMessage());
            flash('danger', 'Could not update the request.');
        }
    }
}

// Include shared layout header
require __DIR__ . '/../includes/header.php';
?>
<a href="<?= url('patient/dashboard.php') ?>" class="small">&larr; Back to dashboard</a>
<h1 class="h3 my-3">Edit Aid Request &mdash; <?= e($req['request_number']) ?></h1>

<!-- Charity Feedback Banner -->
<div class="alert alert-info">
    <strong>Charity feedback:</strong> <?= e($req['review_notes'] ?? 'Please update the requested information.') ?>
</div>

<!-- Validation Error Messages -->
<?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<!-- Edit Aid Request Form -->
<form method="post" class="card card-body p-4"><?= csrfField() ?>
    <input type="hidden" name="id" value="<?= (int)$req['id'] ?>">
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label">Charity Organization</label>
            <input class="form-control" value="<?= e($req['organization_name']) ?>" disabled>
        </div>
        <div class="col-md-6">
            <label class="form-label">Aid Category</label>
            <input class="form-control" value="<?= e($req['category_name']) ?>" disabled>
        </div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label">Requested Amount (LKR)</label>
            <input type="number" step="0.01" name="requested_amount_lkr" class="form-control" value="<?= e($_POST['requested_amount_lkr'] ?? $req['requested_amount_lkr']) ?>" required>
        </div>
        <div class="col-md-6">
            <label class="form-label">Hospital Appointment Date (optional)</label>
            <input type="date" name="hospital_appointment_date" class="form-control" value="<?= e($_POST['hospital_appointment_date'] ?? $req['hospital_appointment_date']) ?>">
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label">Reason / Description</label>
        <textarea name="description" class="form-control" rows="3" required><?= e($_POST['description'] ?? $req['description']) ?></textarea>
    </div>
    <div class="mb-3">
        <label class="form-label">Prescription Details (optional)</label>
        <textarea name="prescription_details" class="form-control" rows="2"><?= e($_POST['prescription_details'] ?? $req['prescription_details']) ?></textarea>
    </div>
    <div>
        <button class="btn btn-primary">Save and Resubmit</button>
    </div>
</form>

<?php 
// Include shared layout footer
require __DIR__ . '/../includes/footer.php'; 
?>