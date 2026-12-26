<?php
require 'db.php'; require 'auth.php'; require 'layout.php';
require_admin();
$rows = $pdo->query("SELECT * FROM activity_log ORDER BY id DESC LIMIT 200")->fetchAll();
top('Activity log', 'activity');
?>
<div class="head"><h1>Activity log</h1></div>
<p class="id">Latest 200 actions by all signed-in users.</p>
<div class="scroll"><table>
  <thead><tr><th>When</th><th>User</th><th>Action</th><th>Table</th><th>Details</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= h($r['created_at']) ?></td><td><?= h($r['username']) ?></td><td><?= h($r['action']) ?></td><td><?= h($r['table_name']) ?></td><td><?= h($r['details']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="empty">Nothing logged yet.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php bottom();
