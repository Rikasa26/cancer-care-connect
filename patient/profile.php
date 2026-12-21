<?php
$pageTitle = 'My Profile';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['patient']);

$userId = (int)$_SESSION['user_id'];
$profile = getPatientProfile($pdo, $userId);
if (!is_array($profile)) {
    $profile = [];
}

$errors = [];

$isValidDate = static function (string $value): bool {
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    return $dt !== false && $dt->format('Y-m-d') === $value && $value <= date('Y-m-d');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $f = static fn(string $k): string => trim((string)($_POST[$k] ?? ''));

    $dob = $f('date_of_birth');
    $diagDate = $f('diagnosed_date');
    $guardianNic = strtoupper($f('guardian_nic'));

    if ($f('patient_name') === '') $errors[] = 'Patient name is required.';
    if (!in_array($f('gender'), ['male', 'female', 'other'], true)) $errors[] = 'Select gender.';
    if ($dob === '' || !$isValidDate($dob)) $errors[] = 'Enter a valid date of birth.';
    if ($diagDate === '' || !$isValidDate($diagDate)) $errors[] = 'Enter a valid diagnosis date.';
    if ($f('residential_address') === '') $errors[] = 'Residential address is required.';
    if (!in_array($f('district'), SL_DISTRICTS, true)) $errors[] = 'Choose your district.';

    foreach ([
        'primary_hospital' => 'Hospital',
        'clinic_registration_number' => 'Clinic registration number',
        'diagnosis' => 'Diagnosis',
        'cancer_stage' => 'Cancer stage',
        'consultant_oncologist' => 'Consultant oncologist',
    ] as $k => $n) {
        if ($f($k) === '') $errors[] = "$n is required.";
    }

    if ($guardianNic !== '' && !validNic($guardianNic)) {
        $errors[] = 'Guardian NIC is not valid.';
    }

    if (empty($profile['id'])) {
        $errors[] = 'Patient profile record was not found. Please contact support or re-register.';
    }

    if (!$errors) {
        $currentStatus = $profile['verification_status'] ?? 'pending';
        $newStatus = in_array($currentStatus, ['needs_info', 'rejected'], true) ? 'pending' : $currentStatus;

        try {
            $stmt = $pdo->prepare(
                'UPDATE patient_profiles SET
                    patient_name = ?,
                    date_of_birth = ?,
                    gender = ?,
                    guardian_name = ?,
                    guardian_nic = ?,
                    guardian_relationship = ?,
                    contact_number = ?,
                    emergency_number = ?,
                    residential_address = ?,
                    district = ?,
                    grama_niladhari_division = ?,
                    primary_hospital = ?,
                    clinic_registration_number = ?,
                    diagnosis = ?,
                    cancer_stage = ?,
                    diagnosed_date = ?,
                    consultant_oncologist = ?,
                    verification_status = ?
                 WHERE id = ? AND user_id = ?'
            );

            $stmt->execute([
                $f('patient_name'),
                $dob,
                $f('gender'),
                $f('guardian_name') ?: null,
                $guardianNic !== '' ? $guardianNic : null,
                $f('guardian_relationship') ?: null,
                $f('contact_number'),
                $f('emergency_number') ?: null,
                $f('residential_address'),
                $f('district'),
                $f('grama_niladhari_division') ?: null,
                $f('primary_hospital'),
                $f('clinic_registration_number'),
                $f('diagnosis'),
                $f('cancer_stage'),
                $diagDate,
                $f('consultant_oncologist'),
                $newStatus,
                (int)$profile['id'],
                $userId,
            ]);

            logAudit($pdo, 'PATIENT_PROFILE', 'UPDATE_PROFILE', 'Patient updated clinical profile.', 'info', $userId, 'patient');

            if ($newStatus === 'pending' && $currentStatus !== 'pending') {
                $verifiers = $pdo->query("SELECT id FROM users WHERE role='verifier' AND status='active'")->fetchAll();
                foreach ($verifiers as $v) {
                    notify($pdo, (int)$v['id'], 'Patient re-submitted for verification', $f('patient_name') . ' updated their profile.', 'verification');
                }
            }

            flash('success', 'Profile saved.');
            redirect('patient/profile.php');
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            $errors[] = 'Could not save profile: ' . $ex->getMessage();
        }
    }

    $profile = array_merge($profile, $_POST);
}

$p = static fn(string $k): string => e((string)($profile[$k] ?? ''));
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">My medical profile</h1>
<?php if ($errors): ?>
  <div class="alert alert-danger">
    <ul class="mb-0">
      <?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" class="card card-body p-4">
  <?= csrfField() ?>
  <h2 class="h5">Patient details</h2>
  <div class="row g-3 mb-4">
    <div class="col-md-6"><label class="form-label">Patient name</label><input name="patient_name" class="form-control" value="<?= $p('patient_name') ?>" required></div>
    <div class="col-md-3"><label class="form-label">NIC (cannot be changed)</label><input class="form-control" value="<?= $p('nic_number') ?>" disabled></div>
    <div class="col-md-3"><label class="form-label">Date of birth</label><input type="date" name="date_of_birth" class="form-control" value="<?= $p('date_of_birth') ?>" required></div>
    <div class="col-md-3">
      <label class="form-label">Gender</label>
      <select name="gender" class="form-select" required>
        <option value="">Choose</option>
        <?php foreach (['male', 'female', 'other'] as $g): ?>
          <option value="<?= $g ?>" <?= ($profile['gender'] ?? '') === $g ? 'selected' : '' ?>><?= e(label($g)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3"><label class="form-label">Contact number</label><input name="contact_number" class="form-control" value="<?= $p('contact_number') ?>" required></div>
    <div class="col-md-3"><label class="form-label">Emergency number</label><input name="emergency_number" class="form-control" value="<?= $p('emergency_number') ?>"></div>
    <div class="col-md-3">
      <label class="form-label">District</label>
      <select name="district" class="form-select" required>
        <option value="">Choose...</option>
        <?php foreach (SL_DISTRICTS as $d): ?>
          <option value="<?= e($d) ?>" <?= ($profile['district'] ?? '') === $d ? 'selected' : '' ?>><?= e($d) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-8"><label class="form-label">Residential address</label><input name="residential_address" class="form-control" value="<?= $p('residential_address') ?>" required></div>
    <div class="col-md-4"><label class="form-label">Grama Niladhari division</label><input name="grama_niladhari_division" class="form-control" value="<?= $p('grama_niladhari_division') ?>"></div>
  </div>

  <h2 class="h5">Guardian / caregiver</h2>
  <div class="row g-3 mb-4">
    <div class="col-md-4"><label class="form-label">Name</label><input name="guardian_name" class="form-control" value="<?= $p('guardian_name') ?>"></div>
    <div class="col-md-4"><label class="form-label">NIC</label><input name="guardian_nic" class="form-control" value="<?= $p('guardian_nic') ?>"></div>
    <div class="col-md-4"><label class="form-label">Relationship</label><input name="guardian_relationship" class="form-control" value="<?= $p('guardian_relationship') ?>"></div>
  </div>

  <h2 class="h5">Clinical details (checked by the hospital social worker)</h2>
  <div class="row g-3">
    <div class="col-md-8">
      <label class="form-label">Treating hospital</label>
      <select name="primary_hospital" class="form-select" required>
        <option value="">Choose...</option>
        <?php foreach (SL_HOSPITALS as $h): ?>
          <option value="<?= e($h) ?>" <?= ($profile['primary_hospital'] ?? '') === $h ? 'selected' : '' ?>><?= e($h) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4"><label class="form-label">Clinic registration number</label><input name="clinic_registration_number" class="form-control" value="<?= $p('clinic_registration_number') ?>" required></div>
    <div class="col-md-6"><label class="form-label">Diagnosis</label><input name="diagnosis" class="form-control" value="<?= $p('diagnosis') ?>" placeholder="e.g. Invasive Ductal Carcinoma" required></div>
    <div class="col-md-3"><label class="form-label">Stage</label><input name="cancer_stage" class="form-control" value="<?= $p('cancer_stage') ?>" placeholder="Stage II" required></div>
    <div class="col-md-3"><label class="form-label">Diagnosed on</label><input type="date" name="diagnosed_date" class="form-control" value="<?= $p('diagnosed_date') ?>" required></div>
    <div class="col-md-6"><label class="form-label">Consultant oncologist</label><input name="consultant_oncologist" class="form-control" value="<?= $p('consultant_oncologist') ?>" required></div>
  </div>
  <div><button class="btn btn-primary mt-4">Save profile</button></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>