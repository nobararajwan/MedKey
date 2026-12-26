<?php
require 'db.php';
require 'auth.php';
require 'layout.php';
function one($pdo, $sql, $p = []) { $s = $pdo->prepare($sql); $s->execute($p); return (int)$s->fetchColumn(); }
top('Dashboard', 'home');
?>
<?php if (is_patient()):
    $me = my_id();
    $fam  = one($pdo, "SELECT COUNT(*) FROM family_of WHERE user1_id=? OR user2_id=?", [$me, $me]);
    $inc  = one($pdo, "SELECT COUNT(*) FROM family_requests WHERE target_id=? AND status='pending'", [$me]);
    $reqs = one($pdo, "SELECT COUNT(*) FROM online_consultancy WHERE user_id=?", [$me]);
    $note = one($pdo, "SELECT COUNT(*) FROM consults WHERE user_id=?", [$me]); ?>
<div class="head"><h1>Welcome, <?= h($_SESSION['name']) ?></h1></div>
<p class="id">Your patient ID: <b><?= h($me) ?></b></p>
<div class="alerts">
  <a class="alert" href="family.php"><b><?= $inc ?></b> family request<?= $inc === 1 ? '' : 's' ?> waiting for you</a>
  <a class="alert" href="family.php"><b><?= $fam ?></b> family member<?= $fam === 1 ? '' : 's' ?></a>
  <a class="alert" href="online.php"><b><?= $reqs ?></b> online consultation request<?= $reqs === 1 ? '' : 's' ?></a>
  <a class="alert" href="profile.php?id=<?= urlencode($me) ?>"><b><?= $note ?></b> doctor note<?= $note === 1 ? '' : 's' ?> in your record</a>
</div>
<?php elseif (is_doctor()):
    $me = my_id();
    $pat  = one($pdo, "SELECT COUNT(*) FROM users");
    $mine = one($pdo, "SELECT COUNT(*) FROM online_consultancy WHERE did=?", [$me]);
    $hi   = one($pdo, "SELECT COUNT(*) FROM online_consultancy WHERE did=? AND urgency IN ('High','Critical')", [$me]);
    $amb  = one($pdo, "SELECT COUNT(*) FROM ambulances WHERE availability=1"); ?>
<div class="head"><h1>Welcome, <?= h($_SESSION['name']) ?></h1></div>
<p class="id">Your doctor ID: <b><?= h($me) ?></b></p>
<div class="alerts">
  <a class="alert" href="online.php"><b><?= $mine ?></b> online request<?= $mine === 1 ? '' : 's' ?> for you</a>
  <a class="alert" href="online.php"><b><?= $hi ?></b> high-urgency request<?= $hi === 1 ? '' : 's' ?></a>
  <a class="alert" href="patients.php"><b><?= $pat ?></b> registered patients</a>
  <a class="alert" href="dispatch.php"><b><?= $amb ?></b> ambulances available</a>
</div>
<?php else:
    $counts = [];
    foreach ($TABLES as $k => $T) $counts[$k] = (int)$pdo->query("SELECT COUNT(*) FROM `$k`")->fetchColumn();
    $avail = one($pdo, "SELECT COUNT(*) FROM ambulances WHERE availability=1");
    $crit  = one($pdo, "SELECT COUNT(*) FROM online_consultancy WHERE urgency IN ('High','Critical')");
    $down  = one($pdo, "SELECT COUNT(*) FROM equipment WHERE status <> 'Working' OR lost_service = 1"); ?>
<div class="head"><h1>Dashboard</h1></div>
<div class="alerts">
  <div class="alert"><b><?= $avail ?></b> ambulances available now</div>
  <div class="alert"><b><?= $crit ?></b> high-urgency online consultations</div>
  <div class="alert"><b><?= $down ?></b> equipment items need attention</div>
</div>
<h2>Records by table</h2>
<div class="tiles">
  <?php foreach ($TABLES as $k => $T): ?>
    <a class="tile" href="crud.php?t=<?= $k ?>"><span><?= h($T['label']) ?></span><b><?= $counts[$k] ?></b></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php bottom();
