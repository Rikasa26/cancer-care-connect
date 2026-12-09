<?php
/**
 * Duplicate Rules Management Page
 * Allows administrators to configure look-back windows and active states for duplicate aid prevention rules.
 */

$pageTitle = 'Duplicate Rules';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['admin']);

// Handle form submission to update duplicate aid cooldown rules
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $days = (int)($_POST['lookback_days'] ?? 0);
    $active = isset($_POST['is_active']) ? 1 : 0;
    
    // Validate look-back period boundaries (1 to 730 days)
    if ($days < 1 || $days > 730) {
        flash('danger', 'Look-back must be between 1 and 730 days.');
    } else {
        // Update rule configuration in database
        $u = $pdo->prepare('UPDATE duplicate_aid_rules SET lookback_days=?, is_active=? WHERE id=?');
        $u->execute([$days, $active, (int)$_POST['rule_id']]);
        
        // Log configuration change for audit security tracking
        logAudit($pdo, 'SYSTEM_CONFIG', 'UPDATE_DUPLICATE_RULE', "Rule #" . (int)$_POST['rule_id'] . ": look-back {$days} days, active=" . $active, 'warning');
        flash('success', 'Rule updated. It applies to every new request immediately.');
    }
    redirect('admin/duplicate_rules.php');
}

// Fetch all duplicate aid rules joined with their respective categories
$rules = $pdo->query('SELECT r.*, c.name FROM duplicate_aid_rules r JOIN aid_categories c ON c.id = r.category_id ORDER BY c.name')->fetchAll();

// Include shared layout header
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">Duplicate-aid cooldown rules</h1>
<p class="text-muted">A patient who received aid in a category from <em>any</em> charity within the look-back window triggers a warning on new requests.</p>

<!-- Duplicate Rules Table -->
<div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Category</th><th>Policy</th><th style="width:140px">Look-back (days)</th><th>Active</th><th></th></tr></thead><tbody>
<?php foreach ($rules as $r): ?>
  <form method="post"><?= csrfField() ?><input type="hidden" name="rule_id" value="<?= (int)$r['id'] ?>">
  <tr><td><strong><?= e($r['name']) ?></strong></td><td class="small"><?= e($r['description']) ?></td>
    <td><input type="number" name="lookback_days" min="1" max="730" class="form-control form-control-sm" value="<?= (int)$r['lookback_days'] ?>"></td>
    <td><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" <?= $r['is_active'] ? 'checked' : '' ?>></div></td>
    <td><button class="btn btn-sm btn-primary">Save</button></td></tr></form>
<?php endforeach; ?>
</tbody></table></div></div>

<?php 
// Include shared layout footer
require __DIR__ . '/../includes/footer.php'; 
?>
