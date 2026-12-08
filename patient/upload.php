<?php
$pageTitle = 'My Documents';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['patient']);

$profile = getPatientProfile($pdo, (int)$_SESSION['user_id']);
$pid = (int)$profile['id'];
$types = ['biopsy_report' => 'Biopsy / histology report', 'hospital_clinic_book' => 'Hospital clinic book', 'oncologist_prescription' => 'Oncologist prescription',
          'grama_niladhari_certificate' => 'Grama Niladhari income certificate', 'id_copy' => 'NIC copy'];
$allowedMime = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (isset($_POST['delete_id'])) {
        $s = $pdo->prepare("SELECT * FROM patient_documents WHERE id = ? AND patient_id = ? AND verification_status <> 'verified'");
        $s->execute([(int)$_POST['delete_id'], $pid]);
        if ($d = $s->fetch()) {
            @unlink(UPLOAD_DIR . '/' . basename($d['stored_filename']));
            $pdo->prepare('DELETE FROM patient_documents WHERE id = ?')->execute([$d['id']]);
            logAudit($pdo, 'PATIENT_PROFILE', 'DELETE_DOCUMENT', "Deleted document #{$d['id']}.");
            flash('success', 'Document removed.');
        }
        redirect('patient/upload.php');
    }

    $type = $_POST['document_type'] ?? '';
    $title = trim($_POST['title'] ?? '');
    $file = $_FILES['document'] ?? null;
    $err = null;

    if (!isset($types[$type])) $err = 'Choose a document type.';
    elseif ($title === '') $err = 'Give the document a short title.';
    elseif (!$file || $file['error'] !== UPLOAD_ERR_OK) $err = 'Upload failed or no file chosen (max 5 MB).';
    elseif ($file['size'] > MAX_UPLOAD_BYTES) $err = 'File is larger than 5 MB.';
    else {
        // Trust the real file content, not the name or browser-supplied type
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset($allowedMime[$mime])) $err = 'Only PDF, JPG and PNG files are accepted.';
    }

    if ($err) {
        flash('danger', $err);
    } else {
        $stored = bin2hex(random_bytes(16)) . '.' . $allowedMime[$mime];
        if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $stored)) {
            flash('danger', 'Could not save the file. Check that the uploads folder is writable.');
        } else {
            $pdo->prepare('INSERT INTO patient_documents (patient_id,document_type,title,stored_filename,original_filename,file_size_bytes,mime_type) VALUES (?,?,?,?,?,?,?)')
                ->execute([$pid, $type, $title, $stored, mb_substr(basename($file['name']), 0, 200), $file['size'], $mime]);
            logAudit($pdo, 'PATIENT_PROFILE', 'UPLOAD_DOCUMENT', "Uploaded {$type}: {$title}");
            flash('success', 'Document uploaded. It will be reviewed by a hospital social worker.');
        }
    }
    redirect('patient/upload.php');
}

$stmt = $pdo->prepare('SELECT * FROM patient_documents WHERE patient_id = ? ORDER BY uploaded_at DESC');
$stmt->execute([$pid]);
$docs = $stmt->fetchAll();
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">My medical documents</h1>
<div class="row g-4">
  <div class="col-lg-5"><div class="card"><div class="card-header">Upload a document</div><div class="card-body">
    <form method="post" enctype="multipart/form-data"><?= csrfField() ?>
      <div class="mb-3"><label class="form-label">Type</label><select name="document_type" class="form-select" required><option value="">Choose...</option>
        <?php foreach ($types as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3"><label class="form-label">Title</label><input name="title" class="form-control" placeholder="e.g. Apeksha biopsy report Jan 2026" required></div>
      <div class="mb-3"><label class="form-label">File (PDF, JPG or PNG, max 5 MB)</label><input type="file" name="document" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required></div>
      <button class="btn btn-primary">Upload</button>
    </form>
    <p class="small text-muted mt-3 mb-0"><i class="bi bi-lock"></i> Files are stored privately. Only you, hospital verifiers and charities you apply to can open them.</p>
  </div></div></div>
  <div class="col-lg-7"><div class="card"><div class="card-header">Uploaded documents</div><div class="table-responsive">
    <table class="table mb-0"><thead><tr><th>Document</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($docs as $d): ?>
      <tr><td><a href="<?= url('document.php?id=' . (int)$d['id']) ?>" target="_blank"><?= e($d['title']) ?></a>
          <div class="small text-muted"><?= e($types[$d['document_type']] ?? $d['document_type']) ?> &bull; <?= round($d['file_size_bytes'] / 1024) ?> KB &bull; <?= e(substr($d['uploaded_at'], 0, 10)) ?></div>
          <?php if ($d['reviewer_notes']): ?><div class="small text-danger"><?= e($d['reviewer_notes']) ?></div><?php endif; ?></td>
        <td><?= statusBadge($d['verification_status']) ?></td>
        <td><?php if ($d['verification_status'] !== 'verified'): ?><form method="post"><?= csrfField() ?><input type="hidden" name="delete_id" value="<?= (int)$d['id'] ?>"><button class="btn btn-sm btn-outline-danger" data-confirm="Delete this document?"><i class="bi bi-trash"></i></button></form><?php endif; ?></td></tr>
    <?php endforeach; if (!$docs): ?><tr><td colspan="3" class="text-center text-muted py-4">Nothing uploaded yet.</td></tr><?php endif; ?>
    </tbody></table></div></div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>





