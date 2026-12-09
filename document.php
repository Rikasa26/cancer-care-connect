<?php
/**
 * Secure file download for patient documents.
 * Files live in /uploads (blocked by .htaccess) and are only streamed here after an access check.
 * Allowed: the owning patient, any verifier, and a charity that has a request from that patient.
 */
require_once __DIR__ . '/includes/auth.php';
requireRole(['patient', 'charity', 'verifier']);

$stmt = $pdo->prepare('SELECT d.*, p.user_id AS owner_user_id, p.id AS pid FROM patient_documents d JOIN patient_profiles p ON p.id = d.patient_id WHERE d.id = ?');
$stmt->execute([(int)($_GET['id'] ?? 0)]);
$doc = $stmt->fetch();
if (!$doc) { http_response_code(404); die('Document not found.'); }

$allowed = false;
$role = $_SESSION['user_role'];
if ($role === 'verifier') {
    $allowed = true;
} elseif ($role === 'patient') {
    $allowed = (int)$doc['owner_user_id'] === (int)$_SESSION['user_id'];
} elseif ($role === 'charity') {
    $q = $pdo->prepare("SELECT 1 FROM aid_requests r JOIN charities c ON c.id = r.charity_id
                         WHERE r.patient_id = ? AND c.user_id = ? AND c.status = 'approved' LIMIT 1");
    $q->execute([$doc['pid'], $_SESSION['user_id']]);
    $allowed = (bool)$q->fetch();
}
if (!$allowed) { http_response_code(403); die('You are not allowed to view this document.'); }

$path = UPLOAD_DIR . '/' . basename($doc['stored_filename']);
if (!is_file($path)) { http_response_code(404); die('File is missing on the server.'); }

logAudit($pdo, 'PATIENT_PROFILE', 'VIEW_DOCUMENT', "Opened document #{$doc['id']} ({$doc['document_type']}) of patient #{$doc['pid']}.");
header('Content-Type: ' . $doc['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $doc['original_filename']) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
