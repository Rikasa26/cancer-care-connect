<?php
/**
 * Loads the logged-in charity and blocks the page unless the charity is APPROVED by an admin.
 * Usage:  $charity = requireApprovedCharity($pdo);
 */
function requireApprovedCharity(PDO $pdo): array {
    requireRole(['charity']);
    $charity = getCharityProfile($pdo, (int)$_SESSION['user_id']);
    if (!$charity) { http_response_code(404); die('Charity profile not found.'); }
    if ($charity['status'] !== 'approved') {
        if (basename($_SERVER['SCRIPT_NAME']) !== 'dashboard.php') {
            flash('warning', 'Your organisation must be approved by an administrator first.');
            redirect('charity/dashboard.php');
        }
    }
    return $charity;
}
