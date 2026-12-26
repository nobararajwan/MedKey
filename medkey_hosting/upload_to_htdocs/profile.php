<?php
require 'db.php'; require 'auth.php'; require 'layout.php';
$id = $_GET['id'] ?? '';
// A patient can only ever open their own record. Doctors and admins can open any record.
if (is_patient() && $id !== my_id()) { http_response_code(403); die('You can only view your own record. <a href="index.php">Back</a>'); }
$st = $pdo->prepare("SELECT * FROM users WHERE user_id=?"); $st->execute([$id]);
$u = $st->fetch();
if (!$u) { top('Not found'); echo '<div class="note bad">That patient does not exist.</div>'; bottom(); exit; }

$canNote = is_doctor();                                  // doctors write consultation notes
$canList = is_admin() || is_doctor() || $id === my_id(); // allergies / vaccines can be added by the patient, doctors and admin
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    try {
        if (in_array($act, ['add_allergy', 'del_allergy', 'add_vaccine', 'del_vaccine'], true) && $canList) {
            [$verb, $kind] = explode('_', $act); $col = $kind; $tbl = $kind === 'allergy' ? 'allergies' : 'vaccines';
            $val = trim($_POST['value'] ?? '');
            if ($val === '' || mb_strlen($val) > 100) throw new RuntimeException('Enter a value up to 100 characters.');
            if ($verb === 'add') $pdo->prepare("INSERT IGNORE INTO `$tbl` (user_id, `$col`) VALUES (?,?)")->execute([$id, $val]);
            else                 $pdo->prepare("DELETE FROM `$tbl` WHERE user_id=? AND `$col`=?")->execute([$id, $val]);
            log_action($pdo, $act, $tbl, "$id: $val");
        } elseif ($act === 'note' && $canNote) {
            $pdo->prepare("INSERT INTO consults (user_id, did, diagnosis, recommendation) VALUES (?,?,?,?)
                           ON DUPLICATE KEY UPDATE diagnosis=VALUES(diagnosis), recommendation=VALUES(recommendation)")
                ->execute([$id, my_id(), trim($_POST['diagnosis'] ?? '') ?: null, trim($_POST['recommendation'] ?? '') ?: null]);
            log_action($pdo, 'consult note', 'consults', "patient $id");
        }
        flash('Saved.');
        header('Location: profile.php?id=' . urlencode($id)); exit;
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}

function q($pdo, $sql, $id, $n = 1) { $s = $pdo->prepare($sql); $s->execute(array_fill(0, $n, $id)); return $s->fetchAll(); }
$allergies = q($pdo, "SELECT allergy FROM allergies WHERE user_id=? ORDER BY allergy", $id);
$vaccines  = q($pdo, "SELECT vaccine FROM vaccines WHERE user_id=? ORDER BY vaccine", $id);
$family    = q($pdo, "SELECT u.user_id, u.name FROM family_of f JOIN users u ON u.user_id=f.user2_id WHERE f.user1_id=?
                      UNION SELECT u.user_id, u.name FROM family_of f JOIN users u ON u.user_id=f.user1_id WHERE f.user2_id=?", $id, 2);
$consults  = q($pdo, "SELECT c.did, d.name, d.specialization, c.diagnosis, c.recommendation FROM consults c JOIN doctors d ON d.did=c.did WHERE c.user_id=?", $id);
$online    = q($pdo, "SELECT d.name, o.urgency, o.issue FROM online_consultancy o JOIN doctors d ON d.did=o.did WHERE o.user_id=?", $id);
$blood     = q($pdo, "SELECT CONCAT('Donated ', d.blood, ' blood') AS item, h.name AS hospital, d.status FROM donates d JOIN hospitals h ON h.hid=d.hid WHERE d.user_id=?
                      UNION ALL SELECT CONCAT('Requested ', r.blood, ' blood'), h.name, r.status FROM receives r JOIN hospitals h ON h.hid=r.hid WHERE r.user_id=?
                      UNION ALL SELECT CONCAT('Donated ', d.organ), h.name, d.status FROM organ_donations d JOIN hospitals h ON h.hid=d.hid WHERE d.user_id=?
                      UNION ALL SELECT CONCAT('Requested ', r.organ), h.name, r.status FROM organ_requests r JOIN hospitals h ON h.hid=r.hid WHERE r.user_id=?", $id, 4);
$myNote = null; foreach ($consults as $c) if ($c['did'] === my_id()) $myNote = $c;
$age = $u['dob'] ? (new DateTime($u['dob']))->diff(new DateTime())->y : null;

function chips($rows, $key, $action, $can) {
    if (!$rows) return '<p class="id">None recorded</p>';
    $o = '<ul class="chips">';
    foreach ($rows as $r) {
        $o .= '<li>' . h($r[$key]);
        if ($can) $o .= ' <form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="del_' . $action . '"><input type="hidden" name="value" value="' . h($r[$key]) . '"><button class="link danger" title="Remove">&times;</button></form>';
        $o .= '</li>';
    }
    return $o . '</ul>';
}
function addForm($action, $label, $can) {
    if (!$can) return '';
    return '<form method="post" class="row noprint">' . csrf_field() . '<input type="hidden" name="action" value="add_' . $action . '"><input class="mini" type="text" name="value" maxlength="100" placeholder="' . h($label) . '" required><button class="btn ghost" type="submit">Add</button></form>';
}
top($u['name'], 'profile');
?>
<div class="head"><h1><?= h($u['name']) ?> <span class="id"><?= h($u['user_id']) ?></span></h1>
  <div class="row noprint"><button class="btn ghost" onclick="window.print()">Print</button>
  <?php if (!is_patient()): ?><a class="btn ghost" href="patients.php">Back to patients</a><?php endif; ?></div></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<div class="card">
  <p><b>Gender:</b> <?= h($u['gender']) ?> &nbsp; <b>Blood group:</b> <?= h($u['blood_group'] ?: 'Not recorded') ?>
     &nbsp; <b>Date of birth:</b> <?= h($u['dob'] ?: 'Not recorded') ?><?= $age !== null ? " ($age years)" : '' ?></p>
  <?php if ($u['risk_warning']): ?><div class="note bad"><b>Risk warning:</b> <?= h($u['risk_warning']) ?></div><?php endif; ?>
  <p><b>Medical history:</b> <?= nl2br(h($u['med_history'] ?: 'None recorded')) ?></p>
</div>
<div class="grid2">
  <div class="card"><h2>Allergies</h2><?= chips($allergies, 'allergy', 'allergy', $canList) ?><?= addForm('allergy', 'Add allergy', $canList) ?></div>
  <div class="card"><h2>Vaccines</h2><?= chips($vaccines, 'vaccine', 'vaccine', $canList) ?><?= addForm('vaccine', 'Add vaccine', $canList) ?></div>
  <div class="card"><h2>Family</h2>
    <?php if ($family): ?><ul><?php foreach ($family as $f): ?><li><?= is_patient() ? h($f['name']) : '<a href="profile.php?id=' . h($f['user_id']) . '">' . h($f['name']) . '</a>' ?> <span class="id"><?= h($f['user_id']) ?></span></li><?php endforeach; ?></ul>
    <?php else: ?><p class="id">No family linked</p><?php endif; ?></div>
  <div class="card"><h2>Blood and organs</h2>
    <?php if ($blood): ?><ul><?php foreach ($blood as $r): ?><li><?= h($r['item']) ?> at <?= h($r['hospital']) ?> <span class="id">(<?= h($r['status']) ?>)</span></li><?php endforeach; ?></ul>
    <?php else: ?><p class="id">No activity</p><?php endif; ?></div>
</div>
<h2>Doctor notes</h2>
<div class="scroll"><table><thead><tr><th>Doctor</th><th>Diagnosis</th><th>Recommendation</th></tr></thead><tbody>
  <?php foreach ($consults as $c): ?><tr><td><?= h($c['name']) ?> <span class="id"><?= h($c['specialization']) ?></span></td><td><?= nl2br(h($c['diagnosis'])) ?></td><td><?= nl2br(h($c['recommendation'])) ?></td></tr><?php endforeach; ?>
  <?php foreach ($online as $c): ?><tr><td><?= h($c['name']) ?> <span class="pill no">Online request, <?= h($c['urgency']) ?></span></td><td colspan="2"><?= nl2br(h($c['issue'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$consults && !$online): ?><tr><td colspan="3" class="empty">No notes yet.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canNote): ?>
<form method="post" class="card form noprint">
  <h2><?= $myNote ? 'Update my note' : 'Add my note' ?></h2>
  <?= csrf_field() ?><input type="hidden" name="action" value="note">
  <label><span>Diagnosis</span><textarea name="diagnosis" rows="3"><?= h($myNote['diagnosis'] ?? '') ?></textarea></label>
  <label><span>Recommendation</span><textarea name="recommendation" rows="3"><?= h($myNote['recommendation'] ?? '') ?></textarea></label>
  <div class="row"><button class="btn" type="submit">Save note</button></div>
</form>
<?php endif; ?>
<?php bottom();
