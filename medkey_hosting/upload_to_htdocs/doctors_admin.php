<?php
// Admin creates doctor profiles. The system generates the doctor ID (D + 4 digits) and sets the default password.
require 'db.php'; require 'auth.php'; require 'layout.php';
require_admin();
$err = ''; $created = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim(preg_replace('/\s+/', ' ', $_POST['full_name'] ?? ''));
    $spec = trim($_POST['specialization'] ?? ''); $hid = (int)($_POST['hid'] ?? 0);
    if (!preg_match("/^[\p{L} .'\-]{2,100}$/u", $name)) $err = 'Enter the doctor\'s full name.';
    elseif (mb_strlen($spec) > 100)                       $err = 'Specialization is too long.';
    else {
        $hash = password_hash(DEFAULT_DOCTOR_PASSWORD, PASSWORD_DEFAULT);
        for ($try = 0; $try < 5; $try++) {
            $id = new_id($pdo, 'D', 'doctors', 'did');
            try {
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO doctors (did, name, specialization) VALUES (?,?,?)")->execute([$id, $name, $spec ?: null]);
                $pdo->prepare("INSERT INTO accounts (login_id, password_hash, role, must_change) VALUES (?,?,'doctor',1)")->execute([$id, $hash]);
                if ($hid) $pdo->prepare("INSERT INTO employs (hid, did) VALUES (?,?)")->execute([$hid, $id]);
                $pdo->commit();
                log_action($pdo, 'add doctor', 'doctors', "$id $name");
                $created = ['id' => $id, 'name' => $name];
                break;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if (($e->errorInfo[1] ?? 0) != 1062) { $err = 'Database error: ' . $e->getMessage(); break; }
            }
        }
        if (!$created && !$err) $err = 'Could not create the doctor. Please try again.';
    }
}
$hosp = $pdo->query("SELECT hid, name FROM hospitals ORDER BY name")->fetchAll();
top('Add doctor', 'adddoc');
?>
<div class="head"><h1>Add doctor</h1></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<?php if ($created): ?>
<div class="note ok"><b><?= h($created['name']) ?></b> was added.<br>
  Doctor ID: <b class="big"><?= h($created['id']) ?></b> &nbsp; Temporary password: <b class="big"><?= h(DEFAULT_DOCTOR_PASSWORD) ?></b><br>
  The doctor must choose a new password the first time they sign in.</div>
<?php endif; ?>
<form method="post" class="card form">
  <?= csrf_field() ?>
  <label><span>Full name</span><input type="text" name="full_name" required maxlength="100" placeholder="Dr. ..."></label>
  <label><span>Specialization</span><input type="text" name="specialization" maxlength="100"></label>
  <label><span>Hospital</span><select name="hid"><option value="0">-- none yet --</option>
    <?php foreach ($hosp as $h): ?><option value="<?= h($h['hid']) ?>"><?= h($h['name']) ?></option><?php endforeach; ?></select></label>
  <div class="row"><button class="btn" type="submit">Create doctor</button></div>
</form>
<?php bottom();
