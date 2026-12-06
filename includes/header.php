<?php
/**
 * Global Header Template
 * Handles shared HTML document headers, role-based navigation bar rendering, 
 * notification badge counters, and flash message alert banners.
 */
require_once __DIR__ . '/auth.php';
$pageTitle = $pageTitle ?? APP_NAME;
$role = $_SESSION['user_role'] ?? null;

// Define role-based navigation menus
$nav = [
    'patient'  => ['dashboard.php' => 'Dashboard', 'profile.php' => 'My Profile', 'upload.php' => 'Documents', 'request_aid.php' => 'Request Aid'],
    'charity'  => ['dashboard.php' => 'Request Queue', 'services.php' => 'My Services'],
    'verifier' => ['dashboard.php' => 'Verification Queue'],
    'admin'    => ['dashboard.php' => 'Overview', 'charity_approval.php' => 'Charities', 'duplicate_rules.php' => 'Duplicate Rules', 'audit_logs.php' => 'Audit Logs'],
];
$here = basename($_SERVER['SCRIPT_NAME']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= url('assets/css/style.css') ?>" rel="stylesheet">
</head>
<body>
<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark ccc-nav">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2" href="<?= url($role ? homeFor($role) : 'index.php') ?>">
      <img src="<?= url('assets/images/mylogo.png.png') ?>" width="45" height="32" alt="">
      <span><?= e(APP_NAME) ?></span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <?php if ($role): foreach ($nav[$role] as $file => $text): ?>
          <li class="nav-item"><a class="nav-link <?= $here === $file ? 'active' : '' ?>" href="<?= url($role . '/' . $file) ?>"><?= e($text) ?></a></li>
        <?php endforeach; else: ?>
          <li class="nav-item"><a class="nav-link" href="<?= url('index.php') ?>">Home</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= url('index.php#charities') ?>">Charities</a></li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav align-items-lg-center gap-lg-2">
        <?php if ($role): $unread = unreadCount($pdo); ?>
          <li class="nav-item">
            <a class="nav-link position-relative" href="<?= url('notifications.php') ?>" title="Notifications">
              <i class="bi bi-bell-fill"></i>
              <?php if ($unread): ?><span class="badge rounded-pill bg-danger position-absolute top-0 start-100 translate-middle"><?= $unread ?></span><?php endif; ?>
            </a>
          </li>
          <li class="nav-item text-white-50 small"><?= e($_SESSION['user_name']) ?> <span class="badge bg-light text-dark"><?= e(label($role)) ?></span></li>
          <li class="nav-item"><a class="btn btn-sm btn-outline-light" href="<?= url('logout.php') ?>">Logout</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="btn btn-sm btn-outline-light" href="<?= url('login.php') ?>">Login</a></li>
          <li class="nav-item"><a class="btn btn-sm btn-light" href="<?= url('register.php') ?>">Register</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<!-- Main Container & Flash Messages -->
<main class="container py-4">
<?php foreach (takeFlashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
    <?= e($f['message']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endforeach; ?>
