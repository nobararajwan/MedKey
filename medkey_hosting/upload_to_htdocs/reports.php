<?php
require 'db.php';
require 'auth.php';
require 'layout.php';
require_role(['admin', 'doctor']);

$reports = [
 'Hospitals and their doctors' =>
   "SELECT h.name AS Hospital, d.name AS Doctor, d.specialization AS Specialization
    FROM employs e JOIN hospitals h ON h.hid=e.hid JOIN doctors d ON d.did=e.did
    ORDER BY h.name, d.name",
 'Average rating per doctor' =>
   "SELECT d.name AS Doctor, d.specialization AS Specialization, COUNT(r.rid) AS Reviews, ROUND(AVG(r.rating),2) AS Average_rating
    FROM doctors d LEFT JOIN reviews r ON r.did=d.did GROUP BY d.did ORDER BY Average_rating DESC",
 'Hospital overview' =>
   "SELECT h.name AS Hospital,
      (SELECT COUNT(*) FROM employs e WHERE e.hid=h.hid)     AS Doctors,
      (SELECT COUNT(*) FROM equipment q WHERE q.hid=h.hid)   AS Equipment,
      (SELECT COUNT(*) FROM pharmacies p WHERE p.hid=h.hid)  AS Pharmacies
    FROM hospitals h ORDER BY h.name",
 'Patient health profile' =>
   "SELECT u.name AS Patient, u.blood_group AS Blood_group, u.dob AS Date_of_birth,
      (SELECT GROUP_CONCAT(a.allergy SEPARATOR ', ') FROM allergies a WHERE a.user_id=u.user_id) AS Allergies,
      (SELECT GROUP_CONCAT(v.vaccine SEPARATOR ', ') FROM vaccines v  WHERE v.user_id=u.user_id) AS Vaccines
    FROM users u ORDER BY u.name",
 'Blood stock vs waiting requests' =>
   "SELECT b.blood AS Blood_group, COALESCE(d.n,0) AS Available_units, COALESCE(r.n,0) AS Waiting_requests
    FROM (SELECT blood FROM donates UNION SELECT blood FROM receives) b
    LEFT JOIN (SELECT blood, COUNT(*) n FROM donates  WHERE status='Available' GROUP BY blood) d ON d.blood=b.blood
    LEFT JOIN (SELECT blood, COUNT(*) n FROM receives WHERE status='Waiting'   GROUP BY blood) r ON r.blood=b.blood
    ORDER BY b.blood",
 'Available ambulances' =>
   "SELECT aid AS Ambulance, location AS Location, emergency_type AS Emergency_type FROM ambulances WHERE availability=1",
 'Online consultations by urgency' =>
   "SELECT o.oid AS Id, u.name AS Patient, d.name AS Doctor, o.urgency AS Urgency, o.issue AS Issue
    FROM online_consultancy o JOIN users u ON u.user_id=o.user_id JOIN doctors d ON d.did=o.did
    ORDER BY FIELD(o.urgency,'Critical','High','Medium','Low')",
 'Family connections' =>
   "SELECT u1.name AS Person, u2.name AS Family_member
    FROM family_of f JOIN users u1 ON u1.user_id=f.user1_id JOIN users u2 ON u2.user_id=f.user2_id",
 'Equipment needing attention' =>
   "SELECT q.name AS Equipment, h.name AS Hospital, q.status AS Status, IF(q.lost_service,'Yes','No') AS Lost_service
    FROM equipment q LEFT JOIN hospitals h ON h.hid=q.hid WHERE q.status <> 'Working' OR q.lost_service=1",
];

top('Reports', 'reports');
?>
<div class="head"><h1>Reports</h1></div>
<?php foreach ($reports as $title => $sql):
    try { $rows = $pdo->query($sql)->fetchAll(); $e = ''; } catch (PDOException $ex) { $rows = []; $e = $ex->getMessage(); } ?>
  <section class="report">
    <h2><?= h($title) ?></h2>
    <?php if ($e): ?><div class="note bad"><?= h($e) ?></div>
    <?php elseif (!$rows): ?><p class="empty">Nothing to show yet.</p>
    <?php else: ?>
      <div class="scroll"><table>
        <thead><tr><?php foreach (array_keys($rows[0]) as $c): ?><th><?= h(str_replace('_', ' ', $c)) ?></th><?php endforeach; ?></tr></thead>
        <tbody><?php foreach ($rows as $r): ?><tr><?php foreach ($r as $v): ?><td><?= h($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
<?php bottom();
