<?php
require 'db.php'; require 'auth.php'; require 'layout.php';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_patient()) {
    csrf_check();
    try {
        $did = $_POST['did'] ?? ''; $rhid = (int)($_POST['hid'] ?? 0); $rating = (int)($_POST['rating'] ?? 0); $comment = trim($_POST['comment'] ?? '');
        $c = $pdo->prepare("SELECT COUNT(*) FROM employs WHERE did=? AND hid=?"); $c->execute([$did, $rhid]);
        if (!$c->fetchColumn())            throw new RuntimeException('Choose one of the hospitals where this doctor works.');
        if ($rating < 1 || $rating > 5)    throw new RuntimeException('Rating must be between 1 and 5.');
        if (mb_strlen($comment) > 500)     throw new RuntimeException('Comment is too long (500 characters max).');
        $pdo->prepare("INSERT INTO reviews (did, hid, user_id, rating, comment) VALUES (?,?,?,?,?)")->execute([$did, $rhid, my_id(), $rating, $comment ?: null]);
        log_action($pdo, 'review', 'reviews', my_id() . " -> $did");
        flash('Thank you, your review was added.');
        header('Location: doctors.php'); exit;
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}
$q = trim($_GET['q'] ?? ''); $spec = $_GET['spec'] ?? ''; $hid = (int)($_GET['hid'] ?? 0); $min = (float)($_GET['min'] ?? 0);
$where = []; $params = [];
if ($q !== '')    { $where[] = "d.name LIKE ?"; $params[] = "%$q%"; }
if ($spec !== '') { $where[] = "d.specialization = ?"; $params[] = $spec; }
if ($hid)         { $where[] = "EXISTS (SELECT 1 FROM employs e2 WHERE e2.did=d.did AND e2.hid=?)"; $params[] = $hid; }
$sql = "SELECT d.did, d.name, d.specialization,
          GROUP_CONCAT(DISTINCT h.name ORDER BY h.name SEPARATOR ', ') AS hospitals,
          (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.did=d.did) AS avg_rating,
          (SELECT COUNT(*) FROM reviews r WHERE r.did=d.did) AS review_count
        FROM doctors d LEFT JOIN employs e ON e.did=d.did LEFT JOIN hospitals h ON h.hid=e.hid "
     . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . " GROUP BY d.did "
     . ($min > 0 ? 'HAVING avg_rating >= ' . $min : '') . " ORDER BY avg_rating DESC, d.name";
$st = $pdo->prepare($sql); $st->execute($params); $docs = $st->fetchAll();
$specs = $pdo->query("SELECT DISTINCT specialization FROM doctors WHERE specialization IS NOT NULL ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$hosp  = $pdo->query("SELECT hid, name FROM hospitals ORDER BY name")->fetchAll();
$empl = [];
foreach ($pdo->query("SELECT e.did, h.hid, h.name FROM employs e JOIN hospitals h ON h.hid=e.hid ORDER BY h.name") as $r) $empl[$r['did']][] = $r;
$revs = [];
foreach ($pdo->query("SELECT r.did, r.rating, r.comment, u.name FROM reviews r JOIN users u ON u.user_id=r.user_id ORDER BY r.rid DESC") as $r) $revs[$r['did']][] = $r;
top('Find a doctor', 'finddoc');
?>
<div class="head"><h1>Find a doctor</h1></div>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>
<form method="get" class="card filters">
  <input type="search" name="q" placeholder="Doctor name" value="<?= h($q) ?>">
  <select name="spec"><option value="">Any specialization</option>
    <?php foreach ($specs as $s): ?><option <?= $spec === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?></select>
  <select name="hid"><option value="">Any hospital</option>
    <?php foreach ($hosp as $h): ?><option value="<?= h($h['hid']) ?>" <?= $hid == $h['hid'] ? 'selected' : '' ?>><?= h($h['name']) ?></option><?php endforeach; ?></select>
  <select name="min"><option value="0">Any rating</option>
    <?php foreach ([3, 4, 4.5] as $m): ?><option value="<?= $m ?>" <?= $min == $m ? 'selected' : '' ?>><?= $m ?>+ stars</option><?php endforeach; ?></select>
  <button class="btn" type="submit">Search</button><a class="btn ghost" href="doctors.php">Reset</a>
</form>
<?php foreach ($docs as $d): ?>
  <div class="card doc">
    <div class="head"><div><h2><?= h($d['name']) ?></h2><span class="id"><?= h($d['specialization']) ?> &middot; <?= h($d['hospitals'] ?: 'No hospital listed') ?></span></div>
      <div class="rate"><?= $d['avg_rating'] !== null ? '<b>' . h($d['avg_rating']) . '</b> / 5<br><span class="id">' . (int)$d['review_count'] . ' reviews</span>' : '<span class="id">No reviews yet</span>' ?></div></div>
    <?php if (!empty($revs[$d['did']])): ?><details><summary>Read reviews</summary>
      <?php foreach ($revs[$d['did']] as $r): ?><p><b><?= str_repeat('★', (int)$r['rating']) ?></b> <?= h($r['comment']) ?> <span class="id">by <?= is_patient() ? 'a patient' : h($r['name']) ?></span></p><?php endforeach; ?>
    </details><?php endif; ?>
    <?php if (is_patient() && !empty($empl[$d['did']])): ?><details><summary>Write a review</summary>
      <form method="post" class="filters"><?= csrf_field() ?><input type="hidden" name="did" value="<?= h($d['did']) ?>">
        <select name="hid"><?php foreach ($empl[$d['did']] as $e): ?><option value="<?= h($e['hid']) ?>"><?= h($e['name']) ?></option><?php endforeach; ?></select>
        <select name="rating"><?php foreach ([5, 4, 3, 2, 1] as $n): ?><option value="<?= $n ?>"><?= $n ?> star<?= $n > 1 ? 's' : '' ?></option><?php endforeach; ?></select>
        <input type="text" name="comment" maxlength="500" placeholder="Comment (optional)">
        <button class="btn" type="submit">Submit review</button></form>
    </details><?php endif; ?>
  </div>
<?php endforeach; ?>
<?php if (!$docs): ?><p class="empty">No doctors match these filters. Try clearing one.</p><?php endif; ?>
<?php bottom();
