<?php
// Blood stock and the FIFO waiting list. Matching itself is in match.php.
require 'db.php'; require 'auth.php'; require 'layout.php'; require 'match.php';
require_role(['admin', 'doctor']);
match_queues($pdo);
$count = fn($sql) => $pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
$don = $count("SELECT blood, COUNT(*) FROM donates WHERE status='Available' GROUP BY blood");
$req = $count("SELECT blood, COUNT(*) FROM receives WHERE status='Waiting' GROUP BY blood");
$sql = "SELECT r.*, u.name AS patient, h.name AS hospital, du.name AS donor, d.blood AS donor_blood
        FROM receives r JOIN users u ON u.user_id=r.user_id JOIN hospitals h ON h.hid=r.hid
        LEFT JOIN donates d ON d.id=r.donation_id LEFT JOIN users du ON du.user_id=d.user_id";
$waiting = $pdo->query("$sql WHERE r.status='Waiting' ORDER BY r.requested_at, r.id")->fetchAll();
$done    = $pdo->query("$sql WHERE r.status='Fulfilled' ORDER BY r.fulfilled_at DESC, r.id DESC LIMIT 50")->fetchAll();
top('Blood matching', 'blood');
?>
<div class="head"><h1>Blood matching</h1></div>
<h2>Stock and demand by blood group</h2>
<div class="scroll"><table>
  <thead><tr><th>Blood group</th><th>Available units</th><th>Waiting requests</th></tr></thead>
  <tbody><?php foreach (BLOOD_COMPAT as $g => $_): ?>
    <tr><td><b><?= h($g) ?></b></td><td><?= (int)($don[$g] ?? 0) ?></td><td><?= (int)($req[$g] ?? 0) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<h2>Waiting queue</h2>
<div class="scroll"><table>
  <thead><tr><th>Queue</th><th>Patient</th><th>Needs</th><th>Hospital</th><th>Requested</th></tr></thead>
  <tbody>
  <?php foreach ($waiting as $i => $r): ?>
    <tr><td><?= $i + 1 ?></td><td><?= h($r['patient']) ?></td><td><b><?= h($r['blood']) ?></b></td><td><?= h($r['hospital']) ?></td><td><?= h($r['requested_at']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$waiting): ?><tr><td colspan="5" class="empty">Nobody is waiting.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<h2>Fulfilled requests</h2>
<div class="scroll"><table>
  <thead><tr><th>Patient</th><th>Needed</th><th>Donor</th><th>Hospital</th><th>Fulfilled</th></tr></thead>
  <tbody>
  <?php foreach ($done as $r): ?>
    <tr><td><?= h($r['patient']) ?></td><td><b><?= h($r['blood']) ?></b></td><td><?= h($r['donor'] ? "{$r['donor']} ({$r['donor_blood']})" : '-') ?></td><td><?= h($r['hospital']) ?></td><td><?= h($r['fulfilled_at']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$done): ?><tr><td colspan="5" class="empty">None yet.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php bottom();
