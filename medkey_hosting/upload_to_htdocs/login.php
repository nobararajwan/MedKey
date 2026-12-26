<?php
define('PUBLIC_PAGE', true);
require 'db.php';
require 'auth.php';
if (is_logged_in()) { header('Location: index.php'); exit; }
$err = ''; $info = flash();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = trim($_POST['login_id'] ?? '');
    $id = strtolower($id) === 'admin' ? 'admin' : strtoupper($id);
    $st = $pdo->prepare("SELECT * FROM accounts WHERE login_id = ?");
    $st->execute([$id]);
    $a = $st->fetch();
    if ($a && password_verify($_POST['password'] ?? '', $a['password_hash'])) {
        if ($a['role'] === 'patient')     { $n = $pdo->prepare("SELECT name FROM users WHERE user_id = ?"); }
        elseif ($a['role'] === 'doctor')  { $n = $pdo->prepare("SELECT name FROM doctors WHERE did = ?"); }
        $name = 'Administrator';
        if (isset($n)) { $n->execute([$id]); $name = $n->fetchColumn() ?: $id; }
        session_regenerate_id(true);
        $_SESSION['uid'] = $a['login_id']; $_SESSION['username'] = $a['login_id'];
        $_SESSION['role'] = $a['role'];    $_SESSION['name'] = $name;
        $_SESSION['must_change'] = (int)$a['must_change'];
        log_action($pdo, 'login');
        header('Location: index.php'); exit;
    }
    usleep(400000);
    $err = 'Wrong ID or password.';
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in | MedKey</title><link rel="stylesheet" href="style.css"></head>
<body class="authpage">
<form method="post" class="card auth">
  <h1>MedKey</h1>
  <p class="sub">Sign in with your ID (for example M1234, F1234 or D1234)</p>
  <?php if ($info): ?><div class="note ok"><?= h($info) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <label>ID<input type="text" name="login_id" required autofocus autocomplete="username"></label>
  <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn" type="submit">Sign in</button>
  <p class="sub">New patient? <a href="register.php">Create an account</a></p>
</form>
</body></html>
