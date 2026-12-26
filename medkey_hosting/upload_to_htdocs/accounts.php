<?php
require 'db.php'; require 'auth.php'; require 'layout.php';
require_admin();
$msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = $_POST['login_id'] ?? '';
    $st = $pdo->prepare("SELECT role FROM accounts WHERE login_id=?"); $st->execute([$id]);
    $role = $st->fetchColumn();
    if (!$role || $role === 'admin') $err = 'You cannot reset that account here.';
    else {
        $pdo->prepare("UPDATE accounts SET password_hash=?, must_change=1 WHERE login_id=?")
            ->execute([password_hash(DEFAULT_DOCTOR_PASSWORD, PASSWORD_DEFAULT), $id]);
        log_action($pdo, 'password reset', 'accounts', $id);
        $msg = "$id now has the temporary password " . DEFAULT_DOCTOR_PASSWORD . ". They must choose a new one at next sign in.";
    }
}
$rows = $pdo->query("SELECT a.login_id, a.role, a.must_change, a.created_at, COALESCE(u.name, d.name, 'Administrator') AS name
                     FROM accounts a LEFT JOIN users u ON u.user_id=a.login_id LEFT JOIN doctors d ON d.did=a.login_id
                     ORDER BY FIELD(a.role,'admin','doctor','patient'), a.login_id")->fetchAll();
top('Accounts', 'accounts');
?>
<div class="head"><h1>Accounts</h1></div>
<p class="id">Patients register themselves and doctors are added on the Add doctor page. Use Reset password if someone is locked out.</p>
<?php if ($msg): ?><div class="note ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<input class="search" type="search" placeholder="Filter accounts..." data-filter="tbl">
<div class="scroll"><table id="tbl">
  <thead><tr><th>ID</th><th>Name</th><th>Role</th><th>Status</th><th>Created</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><b><?= h($r['login_id']) ?></b></td><td><?= h($r['name']) ?></td><td><?= h($r['role']) ?></td>
      <td><?= $r['must_change'] ? '<span class="pill no">Must set new password</span>' : '<span class="pill yes">Active</span>' ?></td>
      <td><?= h($r['created_at']) ?></td>
      <td class="acts"><?php if ($r['role'] !== 'admin'): ?><form method="post" data-confirm="Reset this password to the default?">
        <?= csrf_field() ?><input type="hidden" name="login_id" value="<?= h($r['login_id']) ?>"><button class="link" type="submit">Reset password</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php bottom();
