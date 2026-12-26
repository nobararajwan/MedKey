<?php
require 'db.php'; require 'auth.php'; require 'layout.php';
require_role(['admin', 'doctor']);
$q = trim($_GET['q'] ?? '');
$st = $pdo->prepare("SELECT user_id, name, gender, blood_group, dob, TIMESTAMPDIFF(YEAR, dob, CURDATE()) AS age FROM users
                     WHERE (? = '' OR name LIKE ? OR user_id LIKE ?) ORDER BY name LIMIT 300");
$st->execute([$q, "%$q%", "%$q%"]);
$rows = $st->fetchAll();
top('Patients', 'patients');
?>
<div class="head"><h1>Patients</h1></div>
<form method="get" class="card filters">
  <input type="search" name="q" placeholder="Search by name or ID" value="<?= h($q) ?>">
  <button class="btn" type="submit">Search</button><a class="btn ghost" href="patients.php">Reset</a>
</form>
<div class="scroll"><table>
  <thead><tr><th>ID</th><th>Name</th><th>Gender</th><th>Age</th><th>Blood group</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><b><?= h($r['user_id']) ?></b></td><td><?= h($r['name']) ?></td><td><?= h($r['gender']) ?></td>
      <td><?= h($r['age']) ?></td><td><?= h($r['blood_group']) ?></td>
      <td class="acts"><a href="profile.php?id=<?= urlencode($r['user_id']) ?>">Open record</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="empty">No patients found.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php bottom();
