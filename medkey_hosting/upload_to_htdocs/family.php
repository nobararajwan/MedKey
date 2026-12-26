<?php
// Patients link to each other as family: one sends a request by patient ID, the other must accept.
require 'db.php'; require 'auth.php'; require 'layout.php';
require_role(['patient']);
$me = my_id(); $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? ''; $other = strtoupper(trim($_POST['other'] ?? ''));
    try {
        if ($act === 'send') {
            if (!valid_patient_id($other))  throw new RuntimeException('Enter a valid patient ID, for example M1234 or F1234.');
            if ($other === $me)             throw new RuntimeException('You cannot add yourself.');
            $c = $pdo->prepare("SELECT COUNT(*) FROM users WHERE user_id=?"); $c->execute([$other]);
            if (!$c->fetchColumn())         throw new RuntimeException('No patient found with that ID.');
            $c = $pdo->prepare("SELECT COUNT(*) FROM family_of WHERE (user1_id=? AND user2_id=?) OR (user1_id=? AND user2_id=?)");
            $c->execute([$me, $other, $other, $me]);
            if ($c->fetchColumn())          throw new RuntimeException('You are already family.');
            $c = $pdo->prepare("SELECT COUNT(*) FROM family_requests WHERE requester_id=? AND target_id=? AND status='pending'");
            $c->execute([$other, $me]);
            if ($c->fetchColumn())          throw new RuntimeException("$other already sent you a request. Accept it below.");
            $pdo->prepare("INSERT INTO family_requests (requester_id, target_id, status) VALUES (?,?,'pending')
                           ON DUPLICATE KEY UPDATE status='pending', created_at=CURRENT_TIMESTAMP")->execute([$me, $other]);
            log_action($pdo, 'family request', 'family_requests', "$me -> $other");
            flash("Request sent to $other. They need to accept it.");
        } elseif ($act === 'accept' || $act === 'decline') {
            $pdo->beginTransaction();
            $s = $pdo->prepare("SELECT status FROM family_requests WHERE requester_id=? AND target_id=? FOR UPDATE");
            $s->execute([$other, $me]);
            if ($s->fetchColumn() !== 'pending') { $pdo->rollBack(); throw new RuntimeException('That request is no longer pending.'); }
            if ($act === 'accept') $pdo->prepare("INSERT IGNORE INTO family_of (user1_id, user2_id) VALUES (?,?)")->execute([$other, $me]);
            $pdo->prepare("UPDATE family_requests SET status=? WHERE requester_id=? AND target_id=?")
                ->execute([$act === 'accept' ? 'accepted' : 'declined', $other, $me]);
            $pdo->commit();
            log_action($pdo, "family $act", 'family_requests', "$other -> $me");
            flash($act === 'accept' ? "$other is now in your family." : 'Request declined.');
        } elseif ($act === 'remove') {
            $pdo->prepare("DELETE FROM family_of WHERE (user1_id=? AND user2_id=?) OR (user1_id=? AND user2_id=?)")->execute([$me, $other, $other, $me]);
            $pdo->prepare("DELETE FROM family_requests WHERE (requester_id=? AND target_id=?) OR (requester_id=? AND target_id=?)")->execute([$me, $other, $other, $me]);
            log_action($pdo, 'family remove', 'family_of', "$me / $other");
            flash('Family member removed.');
        }
        header('Location: family.php'); exit;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = 'Database error: ' . $e->getMessage();
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
$incoming = $pdo->prepare("SELECT r.requester_id, u.name, r.created_at FROM family_requests r JOIN users u ON u.user_id=r.requester_id
                           WHERE r.target_id=? AND r.status='pending' ORDER BY r.created_at DESC");
$incoming->execute([$me]); $incoming = $incoming->fetchAll();
$sent = $pdo->prepare("SELECT target_id, status, created_at FROM family_requests WHERE requester_id=? AND status<>'accepted' ORDER BY created_at DESC");
$sent->execute([$me]); $sent = $sent->fetchAll();
$fam = $pdo->prepare("SELECT u.user_id, u.name FROM family_of f JOIN users u ON u.user_id=f.user2_id WHERE f.user1_id=?
                      UNION SELECT u.user_id, u.name FROM family_of f JOIN users u ON u.user_id=f.user1_id WHERE f.user2_id=? ORDER BY name");
$fam->execute([$me, $me]); $fam = $fam->fetchAll();
function mini_form($action, $other, $label, $cls = 'link', $confirm = '') {
    return '<form method="post" class="inline"' . ($confirm ? ' data-confirm="' . h($confirm) . '"' : '') . '>' . csrf_field()
         . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="other" value="' . h($other) . '">'
         . '<button class="' . $cls . '" type="submit">' . h($label) . '</button></form>';
}
top('Family', 'family');
?>
<div class="head"><h1>Family</h1></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<p class="id">Family members only see each other's name and ID here. Medical records stay private.</p>
<form method="post" class="card filters">
  <?= csrf_field() ?><input type="hidden" name="action" value="send">
  <input type="text" name="other" placeholder="Patient ID, e.g. F1234" pattern="[MFmf][0-9]{4}" maxlength="5" required>
  <button class="btn" type="submit">Send family request</button>
</form>
<?php if ($incoming): ?>
<h2>Requests for you</h2>
<div class="scroll"><table><thead><tr><th>From</th><th>ID</th><th>Sent</th><th></th></tr></thead><tbody>
<?php foreach ($incoming as $r): ?>
  <tr><td><?= h($r['name']) ?></td><td><?= h($r['requester_id']) ?></td><td><?= h($r['created_at']) ?></td>
    <td class="acts"><?= mini_form('accept', $r['requester_id'], 'Accept') ?><?= mini_form('decline', $r['requester_id'], 'Decline', 'link danger') ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<h2>My family</h2>
<div class="scroll"><table><thead><tr><th>Name</th><th>ID</th><th></th></tr></thead><tbody>
<?php foreach ($fam as $f): ?>
  <tr><td><?= h($f['name']) ?></td><td><?= h($f['user_id']) ?></td>
    <td class="acts"><?= mini_form('remove', $f['user_id'], 'Remove', 'link danger', 'Remove this family member?') ?></td></tr>
<?php endforeach; ?>
<?php if (!$fam): ?><tr><td colspan="3" class="empty">No family members yet. Send a request using their patient ID.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($sent): ?>
<h2>Requests I sent</h2>
<div class="scroll"><table><thead><tr><th>To</th><th>Status</th><th>Sent</th></tr></thead><tbody>
<?php foreach ($sent as $r): ?>
  <tr><td><?= h($r['target_id']) ?></td><td><span class="pill <?= $r['status'] === 'pending' ? 'yes' : 'no' ?>"><?= h(ucfirst($r['status'])) ?></span></td><td><?= h($r['created_at']) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php bottom();
