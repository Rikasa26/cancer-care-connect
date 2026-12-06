<?php
/**
 * Record Aid Delivery Page
 * Allows approved charity organizations to record and verify the physical/financial disbursement of aid for approved requests, 
 * updating request statuses, adding immutable historical records, and notifying patients.
 */

$pageTitle = 'Record Delivery';
// Include authentication and charity guard verification using absolute paths for flat structure
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/charity_guard.php';
$charity = requireApprovedCharity($pdo);

// Fetch and validate the aid request to ensure it belongs to this charity and is in an approved status
$stmt = $pdo->prepare("SELECT r.*, p.patient_name, p.user_id AS patient_user_id, cat.name AS category_name, s.title AS service_title
                       FROM aid_requests r JOIN patient_profiles p ON p.id = r.patient_id JOIN aid_categories cat ON cat.id = r.category_id
                       LEFT JOIN charity_services s ON s.id = r.service_id
                      WHERE r.id = ? AND r.charity_id = ? AND r.status = 'approved'");
$stmt->execute([(int)($_GET['id'] ?? $_POST['id'] ?? 0), $charity['id']]);
$req = $stmt->fetch();

// Redirect with warning if request is not found or not eligible for delivery recording
if (!$req) { 
    flash('warning', 'Only approved requests of your charity can be marked as delivered.'); 
    redirect('charity/dashboard.php'); 
}

// Handle form submission for recording aid disbursement
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $receipt = trim($_POST['receipt_number'] ?? '');
    $amount = (float)($_POST['amount'] ?? 0);
    $date = $_POST['disbursed_date'] ?? date('Y-m-d');
    $notes = trim($_POST['notes'] ?? '');

    // Validate delivery inputs
    if ($receipt === '') {
        flash('danger', 'The official receipt number is required.');
    } elseif ($amount <= 0) {
        flash('danger', 'Enter the actual amount delivered.');
    } elseif (strtotime($date) === false || $date > date('Y-m-d')) {
        flash('danger', 'Delivery date cannot be in the future.');
    } else {
        $pdo->beginTransaction();
        try {
            // Re-check status inside transaction lock to prevent race conditions or duplicate history entries from double-clicks
            $lock = $pdo->prepare("SELECT status FROM aid_requests WHERE id = ? FOR UPDATE");
            $lock->execute([$req['id']]);
            if ($lock->fetchColumn() !== 'approved') throw new RuntimeException('Already processed.');

            // Update request status to 'disbursed'
            $pdo->prepare("UPDATE aid_requests SET status='disbursed' WHERE id = ?")->execute([$req['id']]);
            
            // Insert immutable record into national aid history log
            $pdo->prepare('INSERT INTO aid_history (patient_id,charity_id,request_id,category_id,service_title,value_lkr,disbursed_date,receipt_number,notes,disbursed_by_user_id) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$req['patient_id'], $charity['id'], $req['id'], $req['category_id'], $req['service_title'] ?? $req['category_name'], $amount, $date, $receipt, $notes ?: null, $_SESSION['user_id']]);
            
            // Notify patient and log security audit event
            notify($pdo, (int)$req['patient_user_id'], 'Assistance delivered', "Your assistance for {$req['request_number']} was confirmed (receipt {$receipt}).", 'disbursement', (int)$req['id']);
            logAudit($pdo, 'DISBURSEMENT', 'CONFIRM_AID_DISBURSED', "{$req['request_number']} delivered: " . lkr($amount) . ", receipt {$receipt}. Added to aid history.");
            
            $pdo->commit();
            flash('success', 'Delivery recorded and added to the national aid history.');
            redirect('charity/dashboard.php');
        } catch (Throwable $ex) { 
            $pdo->rollBack(); 
            error_log($ex->getMessage()); 
            flash('danger', 'Could not record the delivery.'); 
            redirect('charity/dashboard.php'); 
        }
    }
}

// Include shared header template
require __DIR__ . '/includes/header.php';
?>
<a href="<?= url('charity/dashboard.php') ?>" class="small">&larr; Back</a>
<h1 class="h3 my-3">Record delivery &mdash; <?= e($req['request_number']) ?></h1>
<div class="alert alert-info">Only confirm after the patient has <strong>actually received</strong> the aid. This entry feeds the duplicate-aid check used by every charity.</div>

<!-- Delivery Confirmation Form -->
<form method="post" class="card card-body p-4"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$req['id'] ?>">
  <p><strong><?= e($req['patient_name']) ?></strong> &mdash; <?= e($req['service_title'] ?? $req['category_name']) ?> (requested <?= lkr($req['requested_amount_lkr']) ?>)</p>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label">Official receipt number</label><input name="receipt_number" class="form-control" required></div>
    <div class="col-md-4"><label class="form-label">Actual amount (LKR)</label><input type="number" step="0.01" name="amount" class="form-control" value="<?= e($req['requested_amount_lkr']) ?>" required></div>
    <div class="col-md-4"><label class="form-label">Delivery date</label><input type="date" name="disbursed_date" max="<?= date('Y-m-d') ?>" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
    <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
  </div>
  <div><button class="btn btn-success mt-4">Confirm delivered</button></div>
</form>

<?php 
// Include shared footer template
require __DIR__ . '/includes/footer.php'; 
?>
