<?php
// Database connection for InfinityFree.
// Copy these four values from: Client Area -> your account -> Control Panel -> MySQL Databases.
$DB_HOST = 'sqlXXX.infinityfree.com';   // "MySQL Hostname" (NOT localhost)
$DB_NAME = 'if0_XXXXXXXX_medkey';       // full database name including the if0_ prefix
$DB_USER = 'if0_XXXXXXXX';              // "MySQL Username"
$DB_PASS = 'YOUR_DB_PASSWORD';          // MySQL password

// IMPORTANT: the admin account is created the FIRST time any page opens, using this password.
// Choose a strong one BEFORE uploading. (Locally it was admin123, which must not be used on a public site.)
const INITIAL_ADMIN_PASSWORD = 'CHANGE_ME_before_upload';

try {
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('Could not connect to the database. Check the details in db.php and that you imported schema_hosting.sql. ('
        . htmlspecialchars($e->getMessage()) . ')');
}

// Starting password for the 3 sample doctors (they must change it at first login). Change it BEFORE the first page load.
const DEFAULT_DOCTOR_PASSWORD = 'CHANGE_ME_doctor_start';

// Fallbacks in case the PHP mbstring extension is switched off
if (!function_exists('mb_substr')) { function mb_substr($s, $a, $l = null) { return substr($s, $a, $l); } }
if (!function_exists('mb_strlen')) { function mb_strlen($s) { return strlen($s); } }

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
