<?php
// Patients request one unit of their own blood group. It is given automatically when a compatible unit is available.
require 'db.php'; require 'auth.php'; require 'layout.php'; require 'match.php';
require_role(['patient']);
$me = my_id(); $err = '';
$st = $pdo->prepare("SELECT blood_group FROM users WHERE user_id=?"); $st->execute([$me]);
$blood = $st->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $act = $_POST['action'] ?? '';
        if ($act === 'request') {
            $hid = (int)($_POST['hid'] ?? 0);
            $h = $pdo->prepare("SELECT COUNT(*) FROM hospitals WHERE hid=?"); $h->execute([$hid]);
            $w = $pdo->prepare("SELECT COUNT(*) FROM receives WHERE user_id=? AND status='Waiting'"); $w->execute([$me]);
            if (!$blood)             throw new RuntimeException('Your blood group is not recorded. Ask the admin to add it first.');
            if (!$h->fetchColumn())  throw new RuntimeException('Choose a hospital.');
            if ($w->fetchColumn())   throw new RuntimeException('You already have a request in the queue.');
            $pdo->prepare("INSERT INTO receives (user_id, hid, origin, blood) VALUES (?,?,'Patient request',?)")->execute([$me, $hid, $blood]);
            $new = $pdo->lastInsertId();
            log_action($pdo, 'blood request', 'receives', "$me $blood");
            match_queues($pdo);
            $s = $pdo->prepare("SELECT status FROM receives WHERE id=?"); $s->execute([$new]);
            flash($s->fetchColumn() === 'Fulfilled' ? 'Blood was available and has been assigned to you.' : 'No compatible blood yet. You are in the queue.');
        } elseif ($act === 'cancel') {
            $pdo->prepare("UPDATE receives SET status='Cancelled' WHERE id=? AND user_id=? AND status='Waiting'")->execute([(int)($_POST['id'] ?? 0), $me]);
            flash('Request cancelled.');
        }
        header('Location: blood_request.php'); exit;
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
match_queues($pdo);
$hospitals = $pdo->query("SELECT hid, name FROM hospitals ORDER BY name")->fetchAll();
$st = $pdo->prepare("SELECT r.*, h.name AS hospital, dh.name AS unit_from,
        (SELECT COUNT(*) FROM receives q WHERE q.status='Waiting'
           AND (q.requested_at < r.requested_at OR (q.requested_at = r.requested_at AND q.id <= r.id))) AS pos
      FROM receives r JOIN hospitals h ON h.hid=r.hid
      LEFT JOIN donates d ON d.id=r.donation_id LEFT JOIN hospitals dh ON dh.hid=d.hid
      WHERE r.user_id=? ORDER BY r.requested_at DESC, r.id DESC");
$st->execute([$me]); $rows = $st->fetchAll();
top('Request blood', 'bloodreq');
?>
<div class="head"><h1>Request blood</h1></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<?php if (!$blood): ?><div class="note bad">Your blood group is not recorded. Ask the admin to add it before requesting blood.</div>
<?php else: ?>
<form method="post" class="card form">
  <?= csrf_field() ?><input type="hidden" name="action" value="request">
  <p>You are requesting <b>1 unit</b> for blood group <b><?= h($blood) ?></b>.</p>
  <label><span>Hospital</span>
    <select name="hid" required><option value="">-- choose --</option>
      <?php foreach ($hospitals as $x): ?><option value="<?= h($x['hid']) ?>"><?= h($x['name']) ?></option><?php endforeach; ?>
    </select></label>
  <div class="row"><button class="btn" type="submit">Request blood</button></div>
</form>
<?php endif; ?>
<h2>My requests</h2>
<div class="scroll"><table>
  <thead><tr><th>Requested</th><th>Blood</th><th>Hospital</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= h($r['requested_at']) ?></td><td><b><?= h($r['blood']) ?></b></td><td><?= h($r['hospital']) ?></td>
      <td><?php if ($r['status'] === 'Waiting'): ?><span class="pill no">Waiting, queue position <?= h($r['pos']) ?></span>
        <?php elseif ($r['status'] === 'Fulfilled'): ?><span class="pill yes">Fulfilled</span> <?= $r['unit_from'] ? '<span class="id">unit from ' . h($r['unit_from']) . '</span>' : '' ?>
        <?php else: ?><span class="pill no">Cancelled</span><?php endif; ?></td>
      <td class="acts"><?php if ($r['status'] === 'Waiting'): ?><form method="post" data-confirm="Cancel this request?">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= h($r['id']) ?>"><button class="link danger" type="submit">Cancel</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="empty">No requests yet.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php bottom();
