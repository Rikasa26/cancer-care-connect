<?php
$pageTitle = 'Verification Queue';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['verifier']);

$status = $_GET['status'] ?? 'pending';
if (!in_array($status, ['pending', 'needs_info', 'verified', 'rejected'], true)) $status = 'pending';
$stmt = $pdo->prepare('SELECT p.*, (SELECT COUNT(*) FROM patient_documents d WHERE d.patient_id = p.id) AS doc_count
                         FROM patient_profiles p WHERE p.verification_status = ? ORDER BY p.updated_at DESC');
$stmt->execute([$status]);
$patients = $stmt->fetchAll();
$counts = $pdo->query('SELECT verification_status, COUNT(*) c FROM patient_profiles GROUP BY verification_status')->fetchAll(PDO::FETCH_KEY_PAIR);
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">Patient verification queue</h1>
<ul class="nav nav-pills mb-3">
<?php foreach (['pending' => 'Pending', 'needs_info' => 'Needs info', 'verified' => 'Verified', 'rejected' => 'Rejected'] as $k => $t): ?>
  <li class="nav-item"><a class="nav-link <?= $status === $k ? 'active' : '' ?>" href="?status=<?= $k ?>"><?= $t ?> <span class="badge text-bg-light"><?= (int)($counts[$k] ?? 0) ?></span></a></li><?php endforeach; ?>
</ul>
<div class="card"><div class="table-responsive"><table class="table mb-0">
<thead><tr><th>Patient</th><th>NIC</th><th>Hospital / Clinic no.</th><th>Diagnosis</th><th>Docs</th><th></th></tr></thead><tbody>
<?php foreach ($patients as $p): ?>
  <tr><td><?= e($p['patient_name']) ?><div class="small text-muted"><?= e($p['district']) ?></div></td><td><?= e($p['nic_number']) ?></td>
    <td><?= e($p['primary_hospital'] ?: '-') ?><div class="small text-muted"><?= e($p['clinic_registration_number'] ?: '-') ?></div></td>
    <td><?= e($p['diagnosis'] ?: 'Profile incomplete') ?></td><td><?= (int)$p['doc_count'] ?></td>
    <td><a class="btn btn-sm btn-primary" href="<?= url('verifier/verify.php?id=' . (int)$p['id']) ?>">Review</a></td></tr>
<?php endforeach; if (!$patients): ?><tr><td colspan="6" class="text-center text-muted py-4">Queue is empty.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
