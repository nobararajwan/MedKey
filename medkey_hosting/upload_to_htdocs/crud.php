<?php
require 'db.php';
require 'auth.php';
require 'layout.php';
require 'match.php';
require_admin();

$t = $_GET['t'] ?? 'users';
if (!isset($TABLES[$t])) $t = 'users';
$T = $TABLES[$t]; $pk = $T['pk']; $cols = $T['cols'];
$noadd = !empty($T['noadd']);   // patients register themselves; doctors are added on the Add doctor page
// 'ro' columns are filled in by the system: listed, never typed. Organ requests are made on the Organ transplant page.
$inputs = array_filter($cols, fn($d) => $d[1] !== 'ro');
$editable = $t !== 'organ_requests' && count(array_diff(array_keys($inputs), $pk)) > 0;   // tables made only of key columns can't be edited
$err = ''; $form = null; $mode = null;

// CSV export
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=$t.csv");
    $out = fopen('php://output', 'w'); $first = true;
    foreach ($pdo->query("SELECT * FROM `$t`") as $r) { if ($first) { fputcsv($out, array_keys($r)); $first = false; } fputcsv($out, $r); }
    if ($first) fputcsv($out, array_keys($cols));
    log_action($pdo, 'export', $t); exit;
}

function pkWhere($pk) { return implode(' AND ', array_map(fn($c) => "`$c`=?", $pk)); }
function cell($d, $c, $r) {
    if ($d[1] === 'fk')   return $r[$c] === null ? '' : h($r[$c.'__l']) . ' <span class="id">#' . h($r[$c]) . '</span>';
    if ($d[1] === 'bool') return $r[$c] ? '<span class="pill yes">Yes</span>' : '<span class="pill no">No</span>';
    return nl2br(h($r[$c]));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    csrf_check();
    try {
        if ($act === 'delete') {
            if (!is_admin()) throw new RuntimeException('Only admins can delete records.');
            $vals = array_map(fn($c) => $_POST['pk'][$c] ?? '', $pk);
            $pdo->prepare("DELETE FROM `$t` WHERE " . pkWhere($pk))->execute($vals);
            if ($t === 'users' || $t === 'doctors') $pdo->prepare("DELETE FROM accounts WHERE login_id = ?")->execute([$vals[0]]);
            log_action($pdo, 'delete', $t, implode(',', $vals));
            match_queues($pdo);
            header("Location: crud.php?t=$t&msg=" . urlencode('Record deleted')); exit;
        }
        $data = [];
        foreach ($inputs as $c => $d) {
            $v = trim($_POST[$c] ?? '');
            if ($d[1] === 'bool') $v = isset($_POST[$c]) ? 1 : 0;
            elseif ($v === '') $v = null;
            $data[$c] = $v;
        }
        if ($act === 'insert') {
            if ($noadd) throw new RuntimeException('Records of this type cannot be added here.');
            $names = array_keys($data);
            $sql = "INSERT INTO `$t` (" . implode(',', array_map(fn($c) => "`$c`", $names)) . ") VALUES ("
                 . implode(',', array_fill(0, count($names), '?')) . ")";
            $pdo->prepare($sql)->execute(array_values($data));
            log_action($pdo, 'insert', $t, implode(' | ', array_values($data)));
            match_queues($pdo);
            header("Location: crud.php?t=$t&msg=" . urlencode('Record added')); exit;
        }
        if ($act === 'update' && $editable) {
            $set = array_values(array_filter(array_keys($data), fn($c) => !in_array($c, $pk)));
            $sql = "UPDATE `$t` SET " . implode(',', array_map(fn($c) => "`$c`=?", $set)) . " WHERE " . pkWhere($pk);
            $vals = array_map(fn($c) => $data[$c], $set);
            foreach ($pk as $c) $vals[] = $_POST['pk'][$c] ?? '';
            $pdo->prepare($sql)->execute($vals);
            log_action($pdo, 'update', $t, implode(' | ', array_values($data)));
            match_queues($pdo);
            header("Location: crud.php?t=$t&msg=" . urlencode('Record updated')); exit;
        }
    } catch (PDOException $e) {
        $code = $e->errorInfo[1] ?? 0;
        if ($code == 1062)      $err = 'That record already exists.';
        elseif ($code == 1451)  $err = 'This record is used by other tables. Remove those links first.';
        elseif ($code == 1048)  $err = 'Please fill in every required field.';
        elseif ($code == 1452)  $err = 'Pick a valid related record (user, doctor or hospital).';
        elseif ($code == 3819 || $code == 4025) $err = 'A value is out of range (for example, rating must be 1 to 5).';
        else                    $err = 'Database error: ' . $e->getMessage();
        $mode = $act === 'update' ? 'edit' : 'new';
        $form = $_POST; $form['__pk'] = $_POST['pk'] ?? [];
    } catch (RuntimeException $e) {
        $err = $e->getMessage();
    }
}

// Open the add/edit form
if (!$form && isset($_GET['new']) && !$noadd) { $mode = 'new'; $form = []; }
if (!$form && isset($_GET['edit']) && $editable) {
    $keys = (array)$_GET['edit'];
    $st = $pdo->prepare("SELECT * FROM `$t` WHERE " . pkWhere($pk));
    $st->execute(array_map(fn($c) => $keys[$c] ?? '', $pk));
    if ($row = $st->fetch()) { $mode = 'edit'; $form = $row; $form['__pk'] = array_intersect_key($row, array_flip($pk)); }
}

// List query with readable labels for foreign keys
$sel = ['t.*']; $join = '';
foreach ($cols as $c => $d) if ($d[1] === 'fk') {
    $fpk = $TABLES[$d[2]]['pk'][0];
    $join .= " LEFT JOIN `{$d[2]}` j_$c ON j_$c.`$fpk` = t.`$c`";
    $sel[] = "j_$c.`{$d[3]}` AS `{$c}__l`";
}
$order = implode(',', array_map(fn($c) => "t.`$c`", $pk));
$rows = $pdo->query("SELECT " . implode(',', $sel) . " FROM `$t` t $join ORDER BY $order LIMIT 500")->fetchAll();
$showCols = array_merge(array_diff($pk, array_keys($cols)), array_keys($cols));

top($T['label'], $t);
?>
<div class="head">
  <h1><?= h($T['label']) ?></h1>
  <div class="row"><a class="btn ghost" href="crud.php?t=<?= $t ?>&export=1">Export CSV</a>
  <?php if (!$noadd): ?><a class="btn" href="crud.php?t=<?= $t ?>&new=1">Add record</a><?php endif; ?></div>
</div>
<?php if (!empty($_GET['msg'])): ?><div class="note ok"><?= h($_GET['msg']) ?></div><?php endif; ?>
<?php if ($err): ?><div class="note bad"><?= h($err) ?></div><?php endif; ?>

<?php if ($mode): $isEdit = $mode === 'edit'; ?>
<form method="post" class="card form">
  <?= csrf_field() ?>
  <h2><?= $isEdit ? 'Edit record' : 'New record' ?></h2>
  <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'insert' ?>">
  <?php foreach ($inputs as $c => $d):
        $lock = $isEdit && in_array($c, $pk);
        $val  = $form[$c] ?? ($d[1] === 'bool' ? 1 : ''); ?>
    <label>
      <span><?= h($d[0]) ?></span>
      <?php if ($d[1] === 'fk'):
            $opts = $pdo->query("SELECT `" . $TABLES[$d[2]]['pk'][0] . "` id, `{$d[3]}` lbl FROM `{$d[2]}` ORDER BY lbl")->fetchAll(); ?>
        <select name="<?= $c ?>" <?= $lock ? 'disabled' : '' ?>>
          <option value="">-- none --</option>
          <?php foreach ($opts as $o): ?>
            <option value="<?= h($o['id']) ?>" <?= (string)$val === (string)$o['id'] ? 'selected' : '' ?>><?= h($o['lbl']) ?> (#<?= h($o['id']) ?>)</option>
          <?php endforeach; ?>
        </select>
      <?php elseif ($d[1] === 'enum'): ?>
        <select name="<?= $c ?>"><option value="">-- none --</option>
          <?php foreach ($d[2] as $o): ?><option <?= $val === $o ? 'selected' : '' ?>><?= h($o) ?></option><?php endforeach; ?>
        </select>
      <?php elseif ($d[1] === 'textarea'): ?>
        <textarea name="<?= $c ?>" rows="3"><?= h($val) ?></textarea>
      <?php elseif ($d[1] === 'bool'): ?>
        <input type="checkbox" name="<?= $c ?>" value="1" <?= $val ? 'checked' : '' ?>>
      <?php elseif ($d[1] === 'number'): ?>
        <input type="number" name="<?= $c ?>" value="<?= h($val) ?>">
      <?php elseif ($d[1] === 'date'): ?>
        <input type="date" name="<?= $c ?>" value="<?= h($val) ?>">
      <?php else: ?>
        <input type="text" name="<?= $c ?>" value="<?= h($val) ?>" <?= $lock ? 'readonly' : '' ?>>
      <?php endif; ?>
    </label>
  <?php endforeach; ?>
  <?php if ($isEdit) foreach ($pk as $c): ?>
    <input type="hidden" name="pk[<?= $c ?>]" value="<?= h($form['__pk'][$c] ?? '') ?>">
  <?php endforeach; ?>
  <div class="row">
    <button class="btn" type="submit"><?= $isEdit ? 'Save changes' : 'Add record' ?></button>
    <a class="btn ghost" href="crud.php?t=<?= $t ?>">Cancel</a>
  </div>
</form>
<?php endif; ?>

<input class="search" type="search" placeholder="Filter <?= h(strtolower($T['label'])) ?>..." data-filter="tbl">
<div class="scroll">
<table id="tbl">
  <thead><tr>
    <?php foreach ($showCols as $c): ?><th><?= h($cols[$c][0] ?? strtoupper($c)) ?></th><?php endforeach; ?>
    <th></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <?php foreach ($showCols as $c): ?><td><?= isset($cols[$c]) ? cell($cols[$c], $c, $r) : '<span class="id">#' . h($r[$c]) . '</span>' ?></td><?php endforeach; ?>
      <td class="acts">
        <?php if ($t === 'users'): ?><a href="profile.php?id=<?= h($r['user_id']) ?>">Profile</a><?php endif; ?>
        <?php if ($editable): ?>
          <a href="crud.php?t=<?= $t ?>&<?= http_build_query(['edit' => array_intersect_key($r, array_flip($pk))]) ?>">Edit</a>
        <?php endif; ?>
        <?php if (is_admin()): ?>
        <form method="post" data-confirm="Delete this record?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <?php foreach ($pk as $c): ?><input type="hidden" name="pk[<?= $c ?>]" value="<?= h($r[$c]) ?>"><?php endforeach; ?>
          <button class="link danger" type="submit">Delete</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="<?= count($showCols) + 1 ?>" class="empty">No records yet.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php bottom();
