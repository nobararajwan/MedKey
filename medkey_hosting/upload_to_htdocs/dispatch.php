<?php
// Ambulances. Patients request one for themselves; doctors and admin dispatch for any patient and manage the fleet.
require 'db.php'; require 'auth.php'; require 'layout.php';
$msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $act = $_POST['action'] ?? '';
        if ($act === 'dispatch') {
            $uid  = is_patient() ? my_id() : strtoupper(trim($_POST['user_id'] ?? ''));
            $loc  = trim($_POST['location'] ?? ''); $type = trim($_POST['emergency_type'] ?? '');
            if (!valid_patient_id($uid) || $loc === '') throw new RuntimeException('Choose a patient and enter a pickup location.');
            $pdo->beginTransaction();
            $c = $pdo->prepare("SELECT COUNT(*) FROM users WHERE user_id=?"); $c->execute([$uid]);
            if (!$c->fetchColumn()) { $pdo->rollBack(); throw new RuntimeException('Patient not found.'); }
            $aid = $pdo->query("SELECT aid FROM ambulances WHERE availability=1 ORDER BY aid LIMIT 1 FOR UPDATE")->fetchColumn();
            if (!$aid) { $pdo->rollBack(); throw new RuntimeException('No ambulance is available right now. Please call the emergency number.'); }
            $pdo->prepare("UPDATE ambulances SET availability=0, user_id=?, location=?, emergency_type=? WHERE aid=?")->execute([$uid, $loc, $type, $aid]);
            $pdo->commit();
            log_action($pdo, 'dispatch', 'ambulances', "ambulance $aid to $uid at $loc");
            $msg = "Ambulance #$aid is on its way to $loc.";
        } elseif ($act === 'release' && !is_patient()) {
            $aid = (int)($_POST['aid'] ?? 0);
            $pdo->prepare("UPDATE ambulances SET availability=1, user_id=NULL WHERE aid=?")->execute([$aid]);
            log_action($pdo, 'release', 'ambulances', "ambulance $aid");
            $msg = "Ambulance #$aid is available again.";
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = 'Database error: ' . $e->getMessage();
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
$free = (int)$pdo->query("SELECT COUNT(*) FROM ambulances WHERE availability=1")->fetchColumn();
$users = is_patient() ? [] : $pdo->query("SELECT user_id, name FROM users ORDER BY name")->fetchAll();
$amb = [];
if (!is_patient()) $amb = $pdo->query("SELECT a.*, u.name AS patient FROM ambulances a LEFT JOIN users u ON u.user_id=a.user_id ORDER BY a.availability DESC, a.aid")->fetchAll();
else { $s = $pdo->prepare("SELECT aid, location, emergency_type FROM ambulances WHERE user_id=? AND availability=0"); $s->execute([my_id()]); $mine = $s->fetchAll(); }
top('Ambulance', 'dispatch');
?>
<div class="head"><h1><?= is_patient() ? 'Request an ambulance' : 'Dispatch ambulance' ?></h1></div>
<?php if ($msg): ?><div class="note ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<form method="post" class="card form">
  <h2>Emergency <span class="id"><?= $free ?> ambulance<?= $free === 1 ? '' : 's' ?> available</span></h2>
  <?= csrf_field() ?><input type="hidden" name="action" value="dispatch">
  <?php if (!is_patient()): ?>
  <label><span>Patient</span>
    <select name="user_id" required><option value="">-- choose --</option>
      <?php foreach ($users as $u): ?><option value="<?= h($u['user_id']) ?>"><?= h($u['name']) ?> (<?= h($u['user_id']) ?>)</option><?php endforeach; ?>
    </select></label>
  <?php endif; ?>
  <label><span>Pickup location</span><input type="text" name="location" required maxlength="150"></label>
  <label><span>Emergency type</span>
    <select name="emergency_type"><?php foreach (['Cardiac', 'Accident', 'Breathing', 'Burn', 'Pregnancy', 'General'] as $e): ?><option><?= $e ?></option><?php endforeach; ?></select></label>
  <div class="row"><button class="btn" type="submit" <?= $free ? '' : 'disabled' ?>><?= is_patient() ? 'Request ambulance' : 'Dispatch first available' ?></button></div>
</form>
<?php if (is_patient()): ?>
  <?php foreach ($mine as $m): ?><div class="note ok">Ambulance #<?= h($m['aid']) ?> is assigned to you, heading to <?= h($m['location']) ?> (<?= h($m['emergency_type']) ?>).</div><?php endforeach; ?>
<?php else: ?>
<h2>Fleet status</h2>
<div class="scroll"><table>
  <thead><tr><th>Ambulance</th><th>Status</th><th>Location</th><th>Emergency</th><th>Patient</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($amb as $a): ?>
    <tr><td>#<?= h($a['aid']) ?></td>
      <td><?= $a['availability'] ? '<span class="pill yes">Available</span>' : '<span class="pill no">On a call</span>' ?></td>
      <td><?= h($a['location']) ?></td><td><?= h($a['emergency_type']) ?></td>
      <td><?= h($a['patient']) ?> <span class="id"><?= h($a['user_id']) ?></span></td>
      <td class="acts"><?php if (!$a['availability']): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="release"><input type="hidden" name="aid" value="<?= h($a['aid']) ?>">
        <button class="link" type="submit">Mark available</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$amb): ?><tr><td colspan="6" class="empty">No ambulances yet. Admin can add some under Tables, then Ambulances.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php bottom();
