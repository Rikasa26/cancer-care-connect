<?php
/**
 * Charity Services Management Page
 * Allows approved charity organizations to publish, manage, view, and toggle active/paused states for their specific aid services.
 */

$pageTitle = 'My Services';

// Include authentication and charity guard checks using absolute paths for flat structure
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/charity_guard.php';
$charity = requireApprovedCharity($pdo);
$cid = (int)$charity['id'];

// Fetch available aid categories
$cats = getCategories($pdo);
$catIds = array_column($cats, 'id');

// Handle form submissions (service creation or active status toggling)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    // Handle service active/pause status toggle
    if (isset($_POST['toggle_id'])) {
        $pdo->prepare('UPDATE charity_services SET is_active = 1 - is_active WHERE id = ? AND charity_id = ?')->execute([(int)$_POST['toggle_id'], $cid]);
        redirect('charity/services.php');
    }

    // Capture new service inputs
    $title = trim($_POST['title'] ?? ''); $desc = trim($_POST['description'] ?? ''); $elig = trim($_POST['eligibility'] ?? '');
    $value = (float)($_POST['value'] ?? 0); $freq = $_POST['frequency'] ?? '';

     // Validate service inputs against allowed parameters
    if (!in_array($_POST['category'] ?? '', $catIds, true) || $title === '' || $desc === '' || $elig === '' || $value <= 0 || !in_array($freq, ['one_time', 'monthly', 'per_hospital_visit'], true)) {
        flash('danger', 'Please complete every field correctly.');
    } else {
      // Insert new service into database and log security audit event
        $pdo->prepare('INSERT INTO charity_services (charity_id,category_id,title,description,eligibility_criteria,estimated_value_lkr,frequency) VALUES (?,?,?,?,?,?,?)')
            ->execute([$cid, $_POST['category'], $title, $desc, $elig, $value, $freq]);
        logAudit($pdo, 'CHARITY', 'ADD_AID_SERVICE', "Added service: {$title} (" . lkr($value) . ')');
        flash('success', 'Service published.');
    }
    redirect('charity/services.php');
}

// Fetch all services offered by this charity ordered by active status and creation date

$stmt = $pdo->prepare('SELECT s.*, c.name AS category_name FROM charity_services s JOIN aid_categories c ON c.id = s.category_id WHERE s.charity_id = ? ORDER BY s.is_active DESC, s.created_at DESC');
$stmt->execute([$cid]);
$services = $stmt->fetchAll();

// Include shared layout header
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">Aid services we offer</h1>
<div class="row g-4">

  <!-- Add Service Form Column -->
  <div class="col-lg-5"><div class="card"><div class="card-header">Add a service</div><div class="card-body">
    <form method="post"><?= csrfField() ?>
      <div class="mb-2"><label class="form-label">Category</label><select name="category" class="form-select" required>
        <?php foreach ($cats as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-2"><label class="form-label">Title</label><input name="title" class="form-control" required></div>
      <div class="mb-2"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2" required></textarea></div>
      <div class="mb-2"><label class="form-label">Eligibility</label><textarea name="eligibility" class="form-control" rows="2" required></textarea></div>
      <div class="row g-2 mb-3"><div class="col"><label class="form-label">Value (LKR)</label><input type="number" step="0.01" name="value" class="form-control" required></div>
        <div class="col"><label class="form-label">Frequency</label><select name="frequency" class="form-select"><?php foreach (['one_time','monthly','per_hospital_visit'] as $f): ?><option value="<?= $f ?>"><?= label($f) ?></option><?php endforeach; ?></select></div></div>
      <button class="btn btn-primary">Publish</button>
    </form></div></div></div>

      <!-- Published Services List Column -->
  <div class="col-lg-7"><div class="card"><div class="card-header">Published services</div><div class="list-group list-group-flush">
    <?php foreach ($services as $s): ?>
      <div class="list-group-item d-flex justify-content-between gap-3 <?= $s['is_active'] ? '' : 'text-muted' ?>">
        <div><strong><?= e($s['title']) ?></strong> <span class="badge text-bg-light border"><?= e($s['category_name']) ?></span><br>
          <span class="small"><?= e($s['description']) ?> &bull; <?= lkr($s['estimated_value_lkr']) ?> &bull; <?= e(label($s['frequency'])) ?></span></div>
        <form method="post"><?= csrfField() ?><input type="hidden" name="toggle_id" value="<?= (int)$s['id'] ?>">
          <button class="btn btn-sm <?= $s['is_active'] ? 'btn-outline-secondary' : 'btn-outline-success' ?>"><?= $s['is_active'] ? 'Pause' : 'Activate' ?></button></form></div>
    <?php endforeach; if (!$services): ?><div class="list-group-item text-muted text-center py-4">No services yet.</div><?php endif; ?>
  </div></div></div>
</div>
<?php
// Include shared footer template
 require __DIR__ . '/../includes/footer.php'; ?>
