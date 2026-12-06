<?php
$pageTitle = 'Home';
require_once __DIR__ . '/includes/header.php';

$district = $_GET['district'] ?? '';
$category = $_GET['category'] ?? '';

$sql = "SELECT c.*, GROUP_CONCAT(DISTINCT s.category_id) AS cats
          FROM charities c LEFT JOIN charity_services s ON s.charity_id = c.id AND s.is_active = 1
         WHERE c.status = 'approved'";
$params = [];
if ($district !== '') { $sql .= ' AND JSON_CONTAINS(c.operating_districts_json, JSON_QUOTE(?))'; $params[] = $district; }
$sql .= ' GROUP BY c.id ORDER BY c.organization_name';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$charities = $stmt->fetchAll();
if ($category !== '') {
    $charities = array_filter($charities, fn($c) => in_array($category, explode(',', (string)$c['cats']), true));
}
$categories = getCategories($pdo);
?>
<section class="hero mb-5">
  <h1 class="display-5 fw-bold">Hope &bull; Support &bull; Together</h1>
  <p class="lead col-lg-8">CancerCare Connect links Sri Lankan cancer patients with <strong>verified</strong> charities for food, medicine,
    transport and shelter &mdash; and prevents the same help from being claimed twice, so more patients are reached.</p>
  <?php if (!isLoggedIn()): ?>
    <a href="<?= url('register.php') ?>" class="btn btn-light btn-lg me-2">Register</a>
    <a href="<?= url('login.php') ?>" class="btn btn-outline-light btn-lg">Login</a>
  <?php else: ?>
    <a href="<?= url(homeFor($_SESSION['user_role'])) ?>" class="btn btn-light btn-lg">Go to my dashboard</a>
  <?php endif; ?>
</section>

<div class="row g-4 mb-5 text-center">
  <div class="col-md-4"><div class="card h-100 p-4"><i class="bi bi-hospital fs-1 text-primary"></i><h5 class="mt-2">1. Verified by hospital</h5><p class="mb-0 text-muted">Hospital social workers confirm each patient's clinic registration and diagnosis.</p></div></div>
  <div class="col-md-4"><div class="card h-100 p-4"><i class="bi bi-shield-check fs-1 text-primary"></i><h5 class="mt-2">2. Approved charities only</h5><p class="mb-0 text-muted">Every NGO is checked by an administrator before seeing a single request.</p></div></div>
  <div class="col-md-4"><div class="card h-100 p-4"><i class="bi bi-files fs-1 text-primary"></i><h5 class="mt-2">3. No duplicate aid</h5><p class="mb-0 text-muted">Delivered aid is recorded network-wide; repeat claims inside the cooldown are flagged.</p></div></div>
</div>

<h2 id="charities" class="h4 mb-3">Verified charity directory</h2>
<form class="row g-2 mb-4" method="get">
  <div class="col-md-4"><select name="district" class="form-select"><option value="">All districts</option>
    <?php foreach (SL_DISTRICTS as $d): ?><option <?= $district === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><select name="category" class="form-select"><option value="">All aid types</option>
    <?php foreach ($categories as $c): ?><option value="<?= e($c['id']) ?>" <?= $category === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div>
</form>
<div class="row g-4">
<?php foreach ($charities as $c): ?>
  <div class="col-md-6">
    <div class="card h-100 shadow-sm">
      <div class="card-body d-flex flex-column">
        <div>
          <h5><?= e($c['organization_name']) ?> <span class="badge text-bg-success"></span></h5>
          <p class="text-muted small mb-2">Reg. <?= e($c['registration_number']) ?> &bull; Est. <?= (int)$c['established_year'] ?> &bull; <?= e($c['district']) ?></p>
          <p><?= e($c['description']) ?></p>
          <div>
            <?php foreach (array_filter(explode(',', (string)$c['cats'])) as $cat): ?>
              <span class="badge text-bg-light border me-1"><?= e(label($cat)) ?></span>
            <?php endforeach; ?>
          </div>
          <div class="small mt-2">Serves: <?= e(implode(', ', json_decode($c['operating_districts_json'], true) ?: [])) ?></div>
        </div>

        <!-- Request Aid Option / Button -->
        <div class="mt-auto pt-3">
          <?php if (isLoggedIn() && ($_SESSION['user_role'] ?? '') === 'patient'): ?>
            <a href="<?= url('request-aid.php?charity_id=' . (int)$c['id']) ?>" class="btn btn-primary btn-sm w-100">
              Request Aid
            </a>
          <?php elseif (!isLoggedIn()): ?>
            <a href="<?= url('login.php') ?>" class="btn btn-outline-primary btn-sm w-100">
              Login to Request Aid
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; if (!$charities): ?>
  <div class="col-12"><div class="alert alert-info">No approved charity matches this filter.</div></div>
<?php endif; ?>
</div>