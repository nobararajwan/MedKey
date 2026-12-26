<?php
// Patients pledge one of their organs. The pledge starts as Pending; a doctor approves it on the Organ transplant page,
// and only then is it Available for matching. The donated blood group is always the patient's own.
require 'db.php'; require 'auth.php'; require 'layout.php'; require 'match.php';
require_role(['patient']);
$me = my_id(); $err = '';
$st = $pdo->prepare("SELECT blood_group FROM users WHERE user_id=?"); $st->execute([$me]);
$blood = $st->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $act = $_POST['action'] ?? '';
        if ($act === 'donate') {
            $organ = $_POST['organ'] ?? ''; $hid = (int)($_POST['hid'] ?? 0);
            $h = $pdo->prepare("SELECT COUNT(*) FROM hospitals WHERE hid=?"); $h->execute([$hid]);
            $d = $pdo->prepare("SELECT COUNT(*) FROM organ_donations WHERE user_id=? AND organ=? AND status IN ('Pending','Available')"); $d->execute([$me, $organ]);
            if (!$blood)                          throw new RuntimeException('Your blood group is not recorded. Ask the admin to add it first.');
            if (!in_array($organ, $ORGANS, true)) throw new RuntimeException('Choose an organ.');
            if (!$h->fetchColumn())               throw new RuntimeException('Choose a hospital.');
            if ($d->fetchColumn())                throw new RuntimeException("You already have a $organ donation waiting for approval or available.");
            $pdo->prepare("INSERT INTO organ_donations (user_id, hid, organ, blood, status) VALUES (?,?,?,?, 'Pending')")->execute([$me, $hid, $organ, $blood]);
            log_action($pdo, 'organ donation offered', 'organ_donations', "$me $organ $blood");
            flash("Thank you! Your $organ donation is waiting for a doctor's approval.");
        } elseif ($act === 'withdraw') {
            $pdo->prepare("DELETE FROM organ_donations WHERE id=? AND user_id=? AND status='Pending'")->execute([(int)($_POST['id'] ?? 0), $me]);
            flash('Donation withdrawn.');
        }
        header('Location: organ_donate.php'); exit;
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
$hospitals = $pdo->query("SELECT hid, name FROM hospitals ORDER BY name")->fetchAll();
$st = $pdo->prepare("SELECT d.*, h.name AS hospital FROM organ_donations d JOIN hospitals h ON h.hid=d.hid WHERE d.user_id=? ORDER BY d.donated_at DESC, d.id DESC");
$st->execute([$me]); $rows = $st->fetchAll();
$label = ['Pending' => 'Waiting for doctor approval', 'Available' => 'Approved, available', 'Used' => 'Given to a patient', 'Rejected' => 'Rejected'];
top('Donate organ', 'organdon');
?>
<div class="head"><h1>Donate organ</h1></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<?php if (!$blood): ?><div class="note bad">Your blood group is not recorded. Ask the admin to add it before donating.</div>
<?php else: ?>
<form method="post" class="card form">
  <?= csrf_field() ?><input type="hidden" name="action" value="donate">
  <p>Your blood group is <b><?= h($blood) ?></b>. A doctor must approve your donation before it can be given to a patient.</p>
  <label><span>Organ</span>
    <select name="organ" required><option value="">-- choose --</option>
      <?php foreach ($ORGANS as $o): ?><option><?= h($o) ?></option><?php endforeach; ?>
    </select></label>
  <label><span>Hospital</span>
    <select name="hid" required><option value="">-- choose --</option>
      <?php foreach ($hospitals as $x): ?><option value="<?= h($x['hid']) ?>"><?= h($x['name']) ?></option><?php endforeach; ?>
    </select></label>
  <div class="row"><button class="btn" type="submit">Offer organ</button></div>
</form>
<?php endif; ?>
<h2>My organ donations</h2>
<div class="scroll"><table>
  <thead><tr><th>Offered</th><th>Organ</th><th>Blood</th><th>Hospital</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= h($r['donated_at']) ?></td><td><?= h($r['organ']) ?></td><td><b><?= h($r['blood']) ?></b></td><td><?= h($r['hospital']) ?></td>
      <td><span class="pill <?= in_array($r['status'], ['Available', 'Used'], true) ? 'yes' : 'no' ?>"><?= h($label[$r['status']] ?? $r['status']) ?></span></td>
      <td class="acts"><?php if ($r['status'] === 'Pending'): ?><form method="post" data-confirm="Withdraw this donation?">
        <?= csrf_field() ?><input type="hidden" name="action" value="withdraw"><input type="hidden" name="id" value="<?= h($r['id']) ?>"><button class="link danger" type="submit">Withdraw</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="empty">No organ donations yet.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php bottom();
