<?php
require_once __DIR__ . '/config.php';
function top($title, $current = '') {
    global $TABLES;
    $on = fn($k) => $current === $k ? 'on' : '';
    $link = fn($href, $key, $label) => '<a href="' . $href . '" class="' . $on($key) . '">' . h($label) . '</a>';
    $forced = !empty($_SESSION['must_change']); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> | MedKey</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<aside class="side">
  <a class="brand" href="index.php">MedKey</a>
  <nav>
  <?php if (!$forced): ?>
    <?= $link('index.php', 'home', 'Dashboard') ?>
    <?php if (is_patient()): ?>
      <?= $link('profile.php?id=' . urlencode(my_id()), 'profile', 'My record') ?>
      <?= $link('family.php', 'family', 'Family') ?>
      <p class="grp">Services</p>
      <?= $link('doctors.php', 'finddoc', 'Find a doctor') ?>
      <?= $link('online.php', 'online', 'Online consultation') ?>
      <?= $link('dispatch.php', 'dispatch', 'Request ambulance') ?>
      <?= $link('blood_request.php', 'bloodreq', 'Request blood') ?>
      <?= $link('blood_donate.php', 'blooddon', 'Donate blood') ?>
      <?= $link('organ_donate.php', 'organdon', 'Donate organ') ?>
    <?php else: ?>
      <?= $link('patients.php', 'patients', 'Patients') ?>
      <?= $link('reports.php', 'reports', 'Reports') ?>
      <p class="grp">Services</p>
      <?= $link('doctors.php', 'finddoc', 'Find a doctor') ?>
      <?= $link('online.php', 'online', is_admin() ? 'Online consultations' : 'My online requests') ?>
      <?= $link('dispatch.php', 'dispatch', 'Dispatch ambulance') ?>
      <?= $link('blood.php', 'blood', 'Blood matching') ?>
      <?= $link('organs.php', 'organs', 'Organ transplant') ?>
    <?php endif; ?>
    <?php if (is_admin()): ?>
      <p class="grp">Admin</p>
      <?= $link('doctors_admin.php', 'adddoc', 'Add doctor') ?>
      <?= $link('accounts.php', 'accounts', 'Accounts') ?>
      <?= $link('activity.php', 'activity', 'Activity log') ?>
      <p class="grp">Tables</p>
      <?php foreach ($TABLES as $k => $t): ?><?= $link('crud.php?t=' . $k, $k, $t['label']) ?><?php endforeach; ?>
    <?php endif; ?>
  <?php endif; ?>
  </nav>
  <div class="me"><b><?= h($_SESSION['name'] ?? '') ?></b><br>
    <span class="id light"><?= h($_SESSION['username'] ?? '') ?></span> <span class="badge"><?= h(my_role()) ?></span>
    <?php if (!$forced): ?><a href="change_password.php">Change password</a><?php endif; ?>
    <a href="logout.php">Sign out</a></div>
</aside>
<main>
<?php $f = flash(); if ($f): ?><div class="note ok"><?= h($f) ?></div><?php endif; ?>
<?php }
function bottom() { ?>
</main>
<script src="app.js"></script>
</body>
</html>
<?php }
