<?php
// Automatic first-in-first-out matching for blood and organs.
// Waiting requests are served oldest first. A request with no compatible donation stays in the queue
// and does not block the people behind it who need something else.

// Donor blood groups each recipient can safely receive (red cells)
const BLOOD_COMPAT = [
    'O-'  => ['O-'],
    'O+'  => ['O-','O+'],
    'A-'  => ['O-','A-'],
    'A+'  => ['O-','O+','A-','A+'],
    'B-'  => ['O-','B-'],
    'B+'  => ['O-','O+','B-','B+'],
    'AB-' => ['O-','A-','B-','AB-'],
    'AB+' => ['O-','O+','A-','A+','B-','B+','AB-','AB+'],
];

// Organs need ABO compatibility only (the + / - does not matter)
function organ_compat($blood) {
    $abo = ['O' => ['O'], 'A' => ['O','A'], 'B' => ['O','B'], 'AB' => ['O','A','B','AB']];
    $out = [];
    foreach ($abo[rtrim($blood, '+-')] as $g) array_push($out, "$g+", "$g-");
    return $out;
}

function serve_queue($pdo, $requests, $donations, $isOrgan) {
    $waiting = $pdo->query("SELECT * FROM `$requests` WHERE status='Waiting' ORDER BY requested_at, id FOR UPDATE")->fetchAll();
    foreach ($waiting as $r) {
        $groups = $isOrgan ? organ_compat($r['blood']) : BLOOD_COMPAT[$r['blood']];
        $sql = "SELECT id FROM `$donations` WHERE status='Available' AND user_id<>?
                AND blood IN (" . implode(',', array_fill(0, count($groups), '?')) . ")";
        $p = array_merge([$r['user_id']], $groups);
        if ($isOrgan) { $sql .= " AND organ=?"; $p[] = $r['organ']; }
        // prefer the exact blood group, then the same hospital, then the oldest donation
        $sql .= " ORDER BY blood=? DESC, hid=? DESC, donated_at, id LIMIT 1 FOR UPDATE";
        array_push($p, $r['blood'], $r['hid']);
        $st = $pdo->prepare($sql); $st->execute($p);
        $donation = $st->fetchColumn();
        if (!$donation) continue;
        $pdo->prepare("UPDATE `$donations` SET status='Used' WHERE id=?")->execute([$donation]);
        $pdo->prepare("UPDATE `$requests` SET status='Fulfilled', donation_id=?, fulfilled_at=NOW() WHERE id=?")->execute([$donation, $r['id']]);
        log_action($pdo, 'auto match', $requests, "request {$r['id']} ({$r['user_id']}) got donation $donation");
    }
}

function match_queues($pdo) {
    // the named lock stops two page loads from handing out the same donation
    if (!$pdo->query("SELECT GET_LOCK('medkey_match', 5)")->fetchColumn()) return;
    try {
        $pdo->beginTransaction();
        serve_queue($pdo, 'receives', 'donates', false);
        serve_queue($pdo, 'organ_requests', 'organ_donations', true);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('medkey_match')");
    }
}
