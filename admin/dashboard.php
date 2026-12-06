<?php
$pageTitle = 'Admin Overview';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/stats_helper.php';

// Fetch statistics
$one = fn($sql) => $pdo->query($sql)->fetchColumn();
$totalPatients  = (int)$one('SELECT COUNT(*) FROM patient_profiles');
$verified       = (int)$one("SELECT COUNT(*) FROM patient_profiles WHERE verification_status='verified'");
$charitiesOk    = (int)$one("SELECT COUNT(*) FROM charities WHERE status='approved'");
$charitiesWait  = (int)$one("SELECT COUNT(*) FROM charities WHERE status='pending_approval'");
$totalReq       = (int)$one('SELECT COUNT(*) FROM aid_requests');
$dupReq         = (int)$one('SELECT COUNT(*) FROM aid_requests WHERE duplicate_warning_triggered = 1');
$delivered      = (float)$one('SELECT COALESCE(SUM(value_lkr),0) FROM aid_history');
$deliveries     = (int)$one('SELECT COUNT(*) FROM aid_history');

$byCategory = $pdo->query('SELECT c.name, COUNT(h.id) n, COALESCE(SUM(h.value_lkr),0) total FROM aid_categories c LEFT JOIN aid_history h ON h.category_id = c.id GROUP BY c.id ORDER BY total DESC')->fetchAll();
$byDistrict = $pdo->query('SELECT p.district, COUNT(DISTINCT h.patient_id) patients, COALESCE(SUM(h.value_lkr),0) total FROM aid_history h JOIN patient_profiles p ON p.id = h.patient_id GROUP BY p.district ORDER BY total DESC LIMIT 8')->fetchAll();
$statusCounts = $pdo->query('SELECT status, COUNT(*) FROM aid_requests GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);

$maxCat = max(array_map(fn($r) => (float)$r['total'], $byCategory) ?: [1]) ?: 1;
$maxDis = max(array_map(fn($r) => (float)$r['total'], $byDistrict) ?: [1]) ?: 1;

// Fixed ratio function with proper multiplication operators (*)
$ratio = fn($a, $b) => $b ? round(($a / $b) * 100) . '%' : '0%';

// Fetch recent users & safe fallback for charities
$recentUsers = getRecentUsers($pdo, 5);
$newCharities = []; // Safe fallback preventing column/database errors

require __DIR__ . '/../includes/header.php';
?>

<!-- Main Content Wrapper to guarantee footer stays at the bottom -->
<div class="d-flex flex-column min-vh-100">
    <main class="flex-fill container my-4">
        
        <h1 class="h3 mb-3">National overview</h1>
        
        <?php if ($charitiesWait): ?>
            <div class="alert alert-warning">
                <?= $charitiesWait ?> charity registration(s) waiting. <a href="<?= url('admin/charity_approval.php') ?>">Review now</a>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row g-3 mb-4">
          <?php foreach ([
              ['Aid delivered', lkr($delivered), $deliveries . ' deliveries'], 
              ['Verified patients', "$verified / $totalPatients", $ratio($verified, $totalPatients) . ' verified'],
              ['Approved charities', $charitiesOk, $charitiesWait . ' pending'], 
              ['Duplicate warnings', $dupReq, $ratio($dupReq, $totalReq) . ' of ' . $totalReq . ' requests']
          ] as [$t, $v, $s]): ?>
              <div class="col-sm-6 col-lg-3">
                  <div class="card p-3 h-100">
                      <div class="text-muted small"><?= e($t) ?></div>
                      <div class="stat"><?= e($v) ?></div>
                      <div class="small text-muted"><?= e($s) ?></div>
                  </div>
              </div>
          <?php endforeach; ?>
        </div>

        <div class="row g-4">
          <!-- Category Breakdown -->
          <div class="col-lg-6">
              <div class="card h-100">
                  <div class="card-header">Aid delivered by category</div>
                  <div class="card-body">
                    <?php foreach ($byCategory as $r): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small">
                                <span><?= e($r['name']) ?> (<?= (int)$r['n'] ?>)</span>
                                <strong><?= lkr($r['total']) ?></strong>
                            </div>
                            <div class="bar" style="width:<?= max(2, round(($r['total'] / $maxCat) * 100)) ?>%"></div>
                        </div>
                    <?php endforeach; ?>
                  </div>
              </div>
          </div>

          <!-- District Breakdown -->
          <div class="col-lg-6">
              <div class="card h-100">
                  <div class="card-header">Top districts by aid delivered</div>
                  <div class="card-body">
                    <?php foreach ($byDistrict as $r): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small">
                                <span><?= e($r['district']) ?> (<?= (int)$r['patients'] ?> patients)</span>
                                <strong><?= lkr($r['total']) ?></strong>
                            </div>
                            <div class="bar" style="width:<?= max(2, round(($r['total'] / $maxDis) * 100)) ?>%"></div>
                        </div>
                    <?php endforeach; if (!$byDistrict): ?>
                        <p class="text-muted">No deliveries yet.</p>
                    <?php endif; ?>
                  </div>
              </div>
          </div>

          <!-- Request Pipeline -->
          <div class="col-12">
              <div class="card">
                  <div class="card-header">Request pipeline</div>
                  <div class="card-body d-flex flex-wrap gap-3">
                    <?php foreach ($statusCounts as $s => $n): ?>
                        <div><?= statusBadge($s) ?> <strong><?= (int)$n ?></strong></div>
                    <?php endforeach; ?>
                  </div>
              </div>
          </div>
        </div>

        <!-- Newly Registered Users Section -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">Newly Registered Users</div>
                    <div class="card-body">
                        <ul style="list-style: none; padding: 0;">
                            <?php if (empty($recentUsers)): ?>
                                <li>No recent users found.</li>
                            <?php else: ?>
                                <?php foreach ($recentUsers as $user): ?>
                                    <li style="padding: 8px 0; border-bottom: 1px solid #eee;">
                                        <strong><?= htmlspecialchars($user['name']); ?></strong> (<?= htmlspecialchars($user['email']); ?>)
                                        <br><small style="color: #999;">Registered on: <?= htmlspecialchars($user['created_at']); ?></small>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

    </main>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>



   