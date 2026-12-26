<?php
require 'db.php';
require 'auth.php';
require 'layout.php';
$forced = !empty($_SESSION['must_change']);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cur = $_POST['current'] ?? ''; $p1 = $_POST['password'] ?? ''; $p2 = $_POST['confirm'] ?? '';
    $st = $pdo->prepare("SELECT password_hash FROM accounts WHERE login_id = ?"); $st->execute([my_id()]);
    $hash = $st->fetchColumn();
    if (!$forced && !password_verify($cur, $hash))  $err = 'Your current password is not correct.';
    elseif (strlen($p1) < 8)                         $err = 'New password must be at least 8 characters.';
    elseif ($p1 === DEFAULT_DOCTOR_PASSWORD)         $err = 'Choose a password different from the default one.';
    elseif ($p1 !== $p2)                             $err = 'The two new passwords do not match.';
    else {
        $pdo->prepare("UPDATE accounts SET password_hash = ?, must_change = 0 WHERE login_id = ?")
            ->execute([password_hash($p1, PASSWORD_DEFAULT), my_id()]);
        $_SESSION['must_change'] = 0;
        log_action($pdo, 'password change');
        flash('Your password has been updated.');
        header('Location: index.php'); exit;
    }
}
top('Change password', 'password');
?>
<div class="head"><h1><?= $forced ? 'Set your new password' : 'Change password' ?></h1></div>
<?php if ($forced): ?><div class="note ok">Welcome! For security, choose your own password before you continue.</div><?php endif; ?>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<form method="post" class="card form">
  <?= csrf_field() ?>
  <?php if (!$forced): ?><label><span>Current password</span><input type="password" name="current" required autocomplete="current-password"></label><?php endif; ?>
  <label><span>New password</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
  <label><span>Confirm new password</span><input type="password" name="confirm" required minlength="8" autocomplete="new-password"></label>
  <div class="row"><button class="btn" type="submit">Save password</button></div>
</form>
<?php bottom();
