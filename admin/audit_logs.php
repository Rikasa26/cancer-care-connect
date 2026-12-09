<?php
/**
 * Audit Trail Management Page
 * Displays paginated system audit logs with filtering options for modules and severities.
 */
$pageTitle = 'Audit Logs';
// Include authentication and authorization checks using absolute path for flat structure
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

// Capture filter parameters and pagination variables from query string
$module = $_GET['module'] ?? '';
$severity = $_GET['severity'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 25;
$where = []; $params = [];

// Build dynamic WHERE clause based on filters
if ($module !== '') { $where[] = 'a.module = ?'; $params[] = $module; }
if (in_array($severity, ['info', 'warning', 'critical'], true)) { $where[] = 'a.severity = ?'; $params[] = $severity; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Calculate total matching audit log records for pagination
$cnt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a $w"); $cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / $per));
$page = min($page, $pages);
$offset = ($page - 1) * $per;

// Fetch paginated audit log entries joined with user account information
$stmt = $pdo->prepare("SELECT a.*, u.name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id $w ORDER BY a.id DESC LIMIT $per OFFSET $offset");
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Fetch distinct module names for filter dropdown population
$modules = $pdo->query('SELECT DISTINCT module FROM audit_logs ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);

// Helper function to build query string for pagination links
$qs = fn($p) => '?' . http_build_query(['module' => $module, 'severity' => $severity, 'page' => $p]);

// Include shared header template
require __DIR__ . '/../includes/header.php';

?>
<h1 class="h3 mb-3">Audit trail</h1>
<!-- Filter Form -->
<form class="row g-2 mb-3" method="get">
  <div class="col-md-3"><select name="module" class="form-select"><option value="">All modules</option><?php foreach ($modules as $m): ?><option <?= $module === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><select name="severity" class="form-select"><option value="">All severities</option><?php foreach (['info','warning','critical'] as $s): ?><option <?= $severity === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div>
</form>

<!-- Audit Logs Table -->
<div class="card"><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Time</th><th>User</th><th>Module</th><th>Action</th><th>Details</th><th>IP</th><th></th></tr></thead><tbody>
<?php foreach ($logs as $l): ?>
  <tr><td class="small text-nowrap"><?= e($l['timestamp']) ?></td><td class="small"><?= e($l['name'] ?? 'guest') ?><div class="text-muted"><?= e($l['user_role']) ?></div></td>
    <td class="small"><?= e($l['module']) ?></td><td class="small"><?= e($l['action']) ?></td><td class="small"><?= e($l['details']) ?></td><td class="small"><?= e($l['ip_address']) ?></td>
    <td><span class="badge text-bg-<?= ['info'=>'secondary','warning'=>'warning','critical'=>'danger'][$l['severity']] ?>"><?= e($l['severity']) ?></span></td></tr>
<?php endforeach; if (!$logs): ?><tr><td colspan="7" class="text-center text-muted py-4">No entries.</td></tr><?php endif; ?>
</tbody></table></div></div>

<!-- Pagination Controls -->
<nav class="mt-3 d-flex gap-2 align-items-center"><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-primary" href="<?= $qs($page - 1) ?>">&laquo; Newer</a><?php endif; ?>
  <span class="small">Page <?= $page ?> of <?= $pages ?> (<?= $total ?> entries)</span>
<?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-primary" href="<?= $qs($page + 1) ?>">Older &raquo;</a><?php endif; ?></nav>

  // Include shared footer template
  <?php require __DIR__ . '/../includes/footer.php'; ?>





