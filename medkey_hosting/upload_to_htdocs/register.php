<?php
// Patient self-registration. Everyone who registers here is a patient.
define('PUBLIC_PAGE', true);
require 'db.php';
require 'auth.php';
require 'config.php';   // $BG = list of blood groups
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim(preg_replace('/\s+/', ' ', $_POST['full_name'] ?? ''));
    $gender = $_POST['gender'] ?? ''; $dob = $_POST['dob'] ?? '';
    $blood = $_POST['blood_group'] ?? '';
    $p1 = $_POST['password'] ?? ''; $p2 = $_POST['confirm'] ?? '';
    $d = DateTime::createFromFormat('Y-m-d', $dob);
    if (!preg_match("/^[\p{L} .'\-]{2,100}$/u", $name))      $err = 'Enter your full name (letters, spaces, dots, hyphens or apostrophes).';
    elseif (!in_array($gender, ['Male', 'Female'], true))     $err = 'Please select your gender.';
    elseif ($blood !== '' && !in_array($blood, $BG, true))    $err = 'Please select a valid blood group.';
    elseif (!$d || $d->format('Y-m-d') !== $dob || $d > new DateTime('today') || (int)$d->format('Y') < 1900)
                                                              $err = 'Enter a valid date of birth.';
    elseif (strlen($p1) < 8)                                  $err = 'Password must be at least 8 characters.';
    elseif ($p1 !== $p2)                                      $err = 'The two passwords do not match.';
    else {
        $hash = password_hash($p1, PASSWORD_DEFAULT);
        for ($try = 0; $try < 5; $try++) {
            $id = new_id($pdo, $gender === 'Male' ? 'M' : 'F', 'users', 'user_id');
            try {
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO users (user_id, name, gender, blood_group, dob) VALUES (?,?,?,?,?)")->execute([$id, $name, $gender, $blood ?: null, $dob]);
                $pdo->prepare("INSERT INTO accounts (login_id, password_hash, role, must_change) VALUES (?,?,'patient',0)")->execute([$id, $hash]);
                $pdo->commit();
                flash("Account created. Your patient ID is $id. Write it down, you need it to sign in.");
                header('Location: login.php'); exit;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if (($e->errorInfo[1] ?? 0) != 1062) { $err = 'Database error: ' . $e->getMessage(); break; }   // 1062 = duplicate ID, try another
            }
        }
        if (!$err) $err = 'Could not create your account. Please try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create account | MedKey</title><link rel="stylesheet" href="style.css"></head>
<body class="authpage">
<form method="post" class="card auth">
  <h1>Patient registration</h1>
  <p class="sub">You will get a personal ID after registering. Doctors are added by the admin.</p>
  <?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <label>Full name<input type="text" name="full_name" required maxlength="100" value="<?= h($_POST['full_name'] ?? '') ?>"></label>
  <label>Gender
    <select name="gender" required>
      <option value="">-- choose --</option>
      <?php foreach (['Male', 'Female'] as $g): ?><option <?= ($_POST['gender'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
    </select></label>
  <label>Blood group
    <select name="blood_group">
      <option value="">Not sure</option>
      <?php foreach ($BG as $b): ?><option <?= ($_POST['blood_group'] ?? '') === $b ? 'selected' : '' ?>><?= $b ?></option><?php endforeach; ?>
    </select></label>
  <label>Date of birth<input type="date" name="dob" required max="<?= date('Y-m-d') ?>" value="<?= h($_POST['dob'] ?? '') ?>"></label>
  <label>Password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
  <label>Confirm password<input type="password" name="confirm" required minlength="8" autocomplete="new-password"></label>
  <button class="btn" type="submit">Create account</button>
  <p class="sub">Already registered? <a href="login.php">Sign in</a></p>
</form>
</body></html>
