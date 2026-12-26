<?php
// Online consultations. Patients send requests; doctors see the ones addressed to them; admin sees all.
require 'db.php'; require 'auth.php'; require 'layout.php';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    try {
        if ($act === 'request' && is_patient()) {
            $did = $_POST['did'] ?? ''; $urg = $_POST['urgency'] ?? ''; $issue = trim($_POST['issue'] ?? '');
            $c = $pdo->prepare("SELECT COUNT(*) FROM doctors WHERE did=?"); $c->execute([$did]);
            if (!$c->fetchColumn())                                        throw new RuntimeException('Choose a doctor.');
            if (!in_array($urg, ['Low', 'Medium', 'High', 'Critical'], true)) throw new RuntimeException('Choose an urgency level.');
            if ($issue === '' || mb_strlen($issue) > 1000)                 throw new RuntimeException('Describe your issue (up to 1000 characters).');
            $pdo->prepare("INSERT INTO online_consultancy (user_id, did, urgency, issue) VALUES (?,?,?,?)")->execute([my_id(), $did, $urg, $issue]);
            log_action($pdo, 'consult request', 'online_consultancy', my_id() . " -> $did");
            flash('Your request was sent to the doctor.');
        } elseif ($act === 'resolve' && (is_doctor() || is_admin())) {
            $sql = "DELETE FROM online_consultancy WHERE oid=?" . (is_doctor() ? " AND did=?" : "");
            $pdo->prepare($sql)->execute(is_doctor() ? [(int)$_POST['oid'], my_id()] : [(int)$_POST['oid']]);
            log_action($pdo, 'resolve request', 'online_consultancy', 'oid ' . (int)$_POST['oid']);
            flash('Request marked as resolved.');
        }
        header('Location: online.php'); exit;
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
$sql = "SELECT o.oid, o.urgency, o.issue, o.created_at, o.user_id, u.name AS patient, o.did, d.name AS doctor
        FROM online_consultancy o JOIN users u ON u.user_id=o.user_id JOIN doctors d ON d.did=o.did";
$p = [];
if (is_patient())     { $sql .= " WHERE o.user_id=?"; $p[] = my_id(); }
elseif (is_doctor())  { $sql .= " WHERE o.did=?";     $p[] = my_id(); }
$sql .= " ORDER BY FIELD(o.urgency,'Critical','High','Medium','Low'), o.created_at DESC";
$st = $pdo->prepare($sql); $st->execute($p); $rows = $st->fetchAll();
$docs = is_patient() ? $pdo->query("SELECT did, name, specialization FROM doctors ORDER BY name")->fetchAll() : [];
top('Online consultation', 'online');
?>
<div class="head"><h1><?= is_patient() ? 'Online consultation' : 'Online consultation requests' ?></h1></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<?php if (is_patient()): ?>
<form method="post" class="card form">
  <h2>Ask a doctor</h2>
  <?= csrf_field() ?><input type="hidden" name="action" value="request">
  <label><span>Doctor</span><select name="did" required><option value="">-- choose --</option>
    <?php foreach ($docs as $d): ?><option value="<?= h($d['did']) ?>"><?= h($d['name']) ?> (<?= h($d['specialization']) ?>)</option><?php endforeach; ?></select></label>
  <label><span>Urgency</span><select name="urgency"><?php foreach (['Low', 'Medium', 'High', 'Critical'] as $u): ?><option><?= $u ?></option><?php endforeach; ?></select></label>
  <label><span>What is the issue?</span><textarea name="issue" rows="4" maxlength="1000" required></textarea></label>
  <p class="id">For a life-threatening emergency, use Request ambulance instead.</p>
  <div class="row"><button class="btn" type="submit">Send request</button></div>
</form>
<h2>My requests</h2>
<?php endif; ?>
<div class="scroll"><table>
  <thead><tr><?php if (!is_patient()): ?><th>Patient</th><?php endif; ?><?php if (!is_doctor()): ?><th>Doctor</th><?php endif; ?><th>Urgency</th><th>Issue</th><th>Sent</th><?php if (!is_patient()): ?><th></th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <?php if (!is_patient()): ?><td><a href="profile.php?id=<?= urlencode($r['user_id']) ?>"><?= h($r['patient']) ?></a> <span class="id"><?= h($r['user_id']) ?></span></td><?php endif; ?>
      <?php if (!is_doctor()): ?><td><?= h($r['doctor']) ?></td><?php endif; ?>
      <td><span class="pill <?= in_array($r['urgency'], ['High', 'Critical']) ? 'no' : 'yes' ?>"><?= h($r['urgency']) ?></span></td>
      <td><?= nl2br(h($r['issue'])) ?></td><td><?= h($r['created_at']) ?></td>
      <?php if (!is_patient()): ?><td class="acts"><form method="post" data-confirm="Mark this request as resolved? It will be removed from the list.">
        <?= csrf_field() ?><input type="hidden" name="action" value="resolve"><input type="hidden" name="oid" value="<?= h($r['oid']) ?>">
        <button class="link" type="submit">Mark resolved</button></form></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="empty">No requests yet.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php bottom();
