<?php
// Patients donate 1 unit of blood. The donated group must match their own recorded blood group.
// Each donation is a new row in `donates`, so the stock of that group (Available units) goes up by one.
require 'db.php'; require 'auth.php'; require 'layout.php'; require 'match.php';
require_role(['patient']);
$me = my_id(); $err = '';
$st = $pdo->prepare("SELECT blood_group FROM users WHERE user_id=?"); $st->execute([$me]);
$blood = $st->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $hid   = (int)($_POST['hid'] ?? 0);
        $group = $_POST['blood'] ?? '';
        $h = $pdo->prepare("SELECT COUNT(*) FROM hospitals WHERE hid=?"); $h->execute([$hid]);
        if (!$blood)                          throw new RuntimeException('Your blood group is not recorded. Ask the admin to add it first.');
        if (!array_key_exists($group, BLOOD_COMPAT)) throw new RuntimeException('Choose a blood group.');
        if ($group !== $blood)                throw new RuntimeException("You can only donate your own blood group ($blood). $group does not match your record.");
        if (!$h->fetchColumn())               throw new RuntimeException('Choose a hospital.');

        $pdo->prepare("INSERT INTO donates (user_id, hid, origin, blood) VALUES (?,?,'Patient donation',?)")->execute([$me, $hid, $blood]);
        $new = $pdo->lastInsertId();
        log_action($pdo, 'blood donation', 'donates', "$me $blood");
        match_queues($pdo);                    // a waiting patient may receive this unit straight away
        $s = $pdo->prepare("SELECT status FROM donates WHERE id=?"); $s->execute([$new]);
        flash($s->fetchColumn() === 'Used'
            ? "Thank you! Your $blood unit was added and has already been given to a waiting patient."
            : "Thank you! Your $blood unit was added to the stock.");
        header('Location: blood_donate.php'); exit;
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
match_queues($pdo);
$stock = $pdo->query("SELECT blood, COUNT(*) FROM donates WHERE status='Available' GROUP BY blood")->fetchAll(PDO::FETCH_KEY_PAIR);
$hospitals = $pdo->query("SELECT hid, name FROM hospitals ORDER BY name")->fetchAll();
$st = $pdo->prepare("SELECT d.*, h.name AS hospital FROM donates d JOIN hospitals h ON h.hid=d.hid WHERE d.user_id=? ORDER BY d.donated_at DESC, d.id DESC");
$st->execute([$me]); $rows = $st->fetchAll();
top('Donate blood', 'blooddon');
?>
<div class="head"><h1>Donate blood</h1></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<?php if (!$blood): ?><div class="note bad">Your blood group is not recorded. Ask the admin to add it before donating.</div>
<?php else: ?>
<form method="post" class="card form">
  <?= csrf_field() ?>
  <p>Your blood group is <b><?= h($blood) ?></b>. You can donate 1 unit of your own group; it is added to that group's stock.</p>
  <label><span>Blood group to donate</span>
    <select name="blood" required>
      <?php foreach (BLOOD_COMPAT as $g => $_): ?><option value="<?= h($g) ?>" <?= $g === $blood ? 'selected' : '' ?>><?= h($g) ?></option><?php endforeach; ?>
    </select></label>
  <label><span>Hospital</span>
    <select name="hid" required><option value="">-- choose --</option>
      <?php foreach ($hospitals as $x): ?><option value="<?= h($x['hid']) ?>"><?= h($x['name']) ?></option><?php endforeach; ?>
    </select></label>
  <div class="row"><button class="btn" type="submit">Donate 1 unit</button></div>
</form>
<?php endif; ?>
<h2>Blood stock by group</h2>
<div class="scroll"><table>
  <thead><tr><th>Blood group</th><th>Available units</th></tr></thead>
  <tbody><?php foreach (BLOOD_COMPAT as $g => $_): ?>
    <tr><td><b><?= h($g) ?></b></td><td><?= (int)($stock[$g] ?? 0) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<h2>My donations</h2>
<div class="scroll"><table>
  <thead><tr><th>Donated</th><th>Blood</th><th>Hospital</th><th>Status</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= h($r['donated_at']) ?></td><td><b><?= h($r['blood']) ?></b></td><td><?= h($r['hospital']) ?></td>
      <td><span class="pill <?= $r['status'] === 'Used' ? 'yes' : 'no' ?>"><?= $r['status'] === 'Used' ? 'Given to a patient' : 'In stock' ?></span></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="4" class="empty">No donations yet.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php bottom();
