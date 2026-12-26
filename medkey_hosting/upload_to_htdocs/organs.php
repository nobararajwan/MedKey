<?php
// Organ transplant queue. Doctors request an organ for a patient. Patients pledge organs (organ_donate.php); a doctor approves
// each pledge here before it becomes Available. Admin-recorded donations (Tables > Organ donations) are available at once.
require 'db.php'; require 'auth.php'; require 'layout.php'; require 'match.php';
require_role(['admin', 'doctor']);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $act = $_POST['action'] ?? '';
        if ($act === 'request' && is_doctor()) {
            $uid = $_POST['user_id'] ?? ''; $organ = $_POST['organ'] ?? ''; $hid = (int)($_POST['hid'] ?? 0);
            $u = $pdo->prepare("SELECT blood_group FROM users WHERE user_id=?"); $u->execute([$uid]); $p = $u->fetch();
            $h = $pdo->prepare("SELECT COUNT(*) FROM hospitals WHERE hid=?"); $h->execute([$hid]);
            $w = $pdo->prepare("SELECT COUNT(*) FROM organ_requests WHERE user_id=? AND organ=? AND status='Waiting'"); $w->execute([$uid, $organ]);
            if (!$p)                              throw new RuntimeException('Choose a patient.');
            if (!in_array($organ, $ORGANS, true)) throw new RuntimeException('Choose an organ.');
            if (!$h->fetchColumn())               throw new RuntimeException('Choose a hospital.');
            if (!$p['blood_group'])               throw new RuntimeException('This patient has no blood group recorded. Ask the admin to add it first.');
            if ($w->fetchColumn())                throw new RuntimeException('This patient is already in the queue for that organ.');
            $pdo->prepare("INSERT INTO organ_requests (user_id, hid, did, organ, blood) VALUES (?,?,?,?,?)")->execute([$uid, $hid, my_id(), $organ, $p['blood_group']]);
            $new = $pdo->lastInsertId();
            log_action($pdo, 'organ request', 'organ_requests', "$organ for $uid");
            match_queues($pdo);
            $s = $pdo->prepare("SELECT status FROM organ_requests WHERE id=?"); $s->execute([$new]);
            flash($s->fetchColumn() === 'Fulfilled' ? "A compatible $organ was available and has been assigned." : "No compatible $organ yet. The patient is in the queue.");
        } elseif (in_array($act, ['approve', 'reject'], true)) {
            // doctors (and admin) decide on pending patient pledges
            $new = $act === 'approve' ? 'Available' : 'Rejected';
            $by  = is_doctor() ? my_id() : null;
            $up = $pdo->prepare("UPDATE organ_donations SET status=?, approved_by=? WHERE id=? AND status='Pending'");
            $up->execute([$new, $by, (int)($_POST['id'] ?? 0)]);
            if ($up->rowCount()) {
                log_action($pdo, "organ donation $act", 'organ_donations', 'donation ' . (int)($_POST['id'] ?? 0));
                if ($act === 'approve') match_queues($pdo);
                flash($act === 'approve' ? 'Donation approved. It is now available for matching.' : 'Donation rejected.');
            } else flash('That donation was already decided.');
        } elseif ($act === 'cancel') {
            // a doctor can cancel only their own requests
            $sql = "UPDATE organ_requests SET status='Cancelled' WHERE id=? AND status='Waiting'" . (is_doctor() ? " AND did=?" : "");
            $pdo->prepare($sql)->execute(is_doctor() ? [(int)($_POST['id'] ?? 0), my_id()] : [(int)($_POST['id'] ?? 0)]);
            flash('Request cancelled.');
        }
        header('Location: organs.php'); exit;
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
match_queues($pdo);
$patients  = $pdo->query("SELECT user_id, name, blood_group FROM users ORDER BY name")->fetchAll();
$hospitals = $pdo->query("SELECT hid, name FROM hospitals ORDER BY name")->fetchAll();
$pending = $pdo->query("SELECT d.*, u.name AS donor, h.name AS hospital FROM organ_donations d
        JOIN users u ON u.user_id=d.user_id JOIN hospitals h ON h.hid=d.hid WHERE d.status='Pending' ORDER BY d.donated_at, d.id")->fetchAll();
$stock = $pdo->query("SELECT organ, blood, COUNT(*) AS n FROM organ_donations WHERE status='Available' GROUP BY organ, blood ORDER BY organ, blood")->fetchAll();
$rows = $pdo->query("SELECT r.*, u.name AS patient, h.name AS hospital, dr.name AS doctor, du.name AS donor
        FROM organ_requests r JOIN users u ON u.user_id=r.user_id JOIN hospitals h ON h.hid=r.hid
        LEFT JOIN doctors dr ON dr.did=r.did
        LEFT JOIN organ_donations d ON d.id=r.donation_id LEFT JOIN users du ON du.user_id=d.user_id
        ORDER BY FIELD(r.status,'Waiting','Fulfilled','Cancelled'), r.organ, r.requested_at, r.id")->fetchAll();
$pos = [];   // every organ has its own queue
top('Organ transplant', 'organs');
?>
<div class="head"><h1>Organ transplant</h1></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<?php if (is_doctor()): ?>
<form method="post" class="card form">
  <h2>Request an organ for a patient</h2>
  <?= csrf_field() ?><input type="hidden" name="action" value="request">
  <label><span>Patient</span>
    <select name="user_id" required><option value="">-- choose --</option>
      <?php foreach ($patients as $x): ?><option value="<?= h($x['user_id']) ?>"><?= h($x['name']) ?> (<?= h($x['user_id']) ?>, <?= h($x['blood_group'] ?: 'no blood group') ?>)</option><?php endforeach; ?>
    </select></label>
  <label><span>Organ</span>
    <select name="organ" required><option value="">-- choose --</option>
      <?php foreach ($ORGANS as $o): ?><option><?= h($o) ?></option><?php endforeach; ?>
    </select></label>
  <label><span>Hospital</span>
    <select name="hid" required><option value="">-- choose --</option>
      <?php foreach ($hospitals as $x): ?><option value="<?= h($x['hid']) ?>"><?= h($x['name']) ?></option><?php endforeach; ?>
    </select></label>
  <div class="row"><button class="btn" type="submit">Request organ</button></div>
</form>
<?php endif; ?>
<h2>Pending donations from patients (need approval)</h2>
<div class="scroll"><table>
  <thead><tr><th>Donor</th><th>Organ</th><th>Blood group</th><th>Hospital</th><th>Offered</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($pending as $d): ?>
    <tr><td><?= h($d['donor']) ?> <span class="id"><?= h($d['user_id']) ?></span></td><td><?= h($d['organ']) ?></td><td><b><?= h($d['blood']) ?></b></td><td><?= h($d['hospital']) ?></td><td><?= h($d['donated_at']) ?></td>
      <td class="acts">
        <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= h($d['id']) ?>"><button class="link" type="submit">Approve</button></form>
        <form method="post" style="display:inline" data-confirm="Reject this donation?"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= h($d['id']) ?>"><button class="link danger" type="submit">Reject</button></form>
      </td></tr>
  <?php endforeach; ?>
  <?php if (!$pending): ?><tr><td colspan="6" class="empty">No donations waiting for approval.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<h2>Available organs</h2>
<div class="scroll"><table>
  <thead><tr><th>Organ</th><th>Donor blood group</th><th>Available</th></tr></thead>
  <tbody>
  <?php foreach ($stock as $s): ?><tr><td><?= h($s['organ']) ?></td><td><?= h($s['blood']) ?></td><td><?= h($s['n']) ?></td></tr><?php endforeach; ?>
  <?php if (!$stock): ?><tr><td colspan="3" class="empty">No organs available.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<h2>Requests</h2>
<div class="scroll"><table>
  <thead><tr><th>Organ</th><th>Queue</th><th>Patient</th><th>Blood</th><th>Hospital</th><th>Doctor</th><th>Requested</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $wait = $r['status'] === 'Waiting'; if ($wait) $pos[$r['organ']] = ($pos[$r['organ']] ?? 0) + 1; ?>
    <tr><td><?= h($r['organ']) ?></td><td><?= $wait ? $pos[$r['organ']] : '-' ?></td><td><?= h($r['patient']) ?></td><td><b><?= h($r['blood']) ?></b></td>
      <td><?= h($r['hospital']) ?></td><td><?= h($r['doctor']) ?></td><td><?= h($r['requested_at']) ?></td>
      <td><span class="pill <?= $r['status'] === 'Fulfilled' ? 'yes' : 'no' ?>"><?= h($r['status']) ?></span><?= $r['donor'] ? ' <span class="id">donor: ' . h($r['donor']) . '</span>' : '' ?></td>
      <td class="acts"><?php if ($wait && (is_admin() || $r['did'] === my_id())): ?><form method="post" data-confirm="Cancel this request?">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= h($r['id']) ?>"><button class="link danger" type="submit">Cancel</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="9" class="empty">No organ requests yet.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php bottom();
