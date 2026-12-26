<?php
// Sessions, login, roles (admin / doctor / patient), CSRF protection, activity log, ID generation.
// Included by every page after db.php.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS accounts (
        login_id VARCHAR(10) PRIMARY KEY, password_hash VARCHAR(255) NOT NULL,
        role ENUM('admin','doctor','patient') NOT NULL, must_change TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_log (
        id INT AUTO_INCREMENT PRIMARY KEY, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        username VARCHAR(30) NOT NULL, action VARCHAR(30) NOT NULL, table_name VARCHAR(50) NULL, details VARCHAR(255) NULL) ENGINE=InnoDB");
    // First run: default admin, plus accounts for any doctors already in the database
    if ((int)$pdo->query("SELECT COUNT(*) FROM accounts")->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO accounts (login_id, password_hash, role, must_change) VALUES ('admin', ?, 'admin', 0)")
            ->execute([password_hash(defined('INITIAL_ADMIN_PASSWORD') ? INITIAL_ADMIN_PASSWORD : 'admin123', PASSWORD_DEFAULT)]);
        $pdo->prepare("INSERT IGNORE INTO accounts (login_id, password_hash, role, must_change) SELECT did, ?, 'doctor', 1 FROM doctors")
            ->execute([password_hash(DEFAULT_DOCTOR_PASSWORD, PASSWORD_DEFAULT)]);
    }
} catch (PDOException $e) {
    die('Database tables are missing. Import schema.sql in phpMyAdmin first. (' . htmlspecialchars($e->getMessage()) . ')');
}

function is_logged_in() { return !empty($_SESSION['uid']); }
function my_role()      { return $_SESSION['role'] ?? ''; }
function my_id()        { return $_SESSION['uid'] ?? ''; }
function is_admin()     { return my_role() === 'admin'; }
function is_doctor()    { return my_role() === 'doctor'; }
function is_patient()   { return my_role() === 'patient'; }
function require_role(array $roles) {
    if (!in_array(my_role(), $roles, true)) {
        http_response_code(403);
        die('You do not have access to this page. <a href="index.php">Back to dashboard</a>');
    }
}
function require_admin() { require_role(['admin']); }

function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check() {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        die('Your session expired. Go back, refresh the page and try again.');
    }
}
function log_action($pdo, $action, $table = '', $details = '') {
    $pdo->prepare("INSERT INTO activity_log (username, action, table_name, details) VALUES (?,?,?,?)")
        ->execute([$_SESSION['username'] ?? 'unknown', $action, $table, mb_substr((string)$details, 0, 250)]);
}
function flash($msg = null) {            // set with flash('text'), read-and-clear with flash()
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); return $m;
}
// Random unused ID: prefix letter + 4 digits (e.g. M0427). The primary key still guarantees uniqueness.
function new_id($pdo, $prefix, $table, $col) {
    $st = $pdo->prepare("SELECT 1 FROM `$table` WHERE `$col` = ?");
    for ($i = 0; $i < 100; $i++) {
        $id = $prefix . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $st->execute([$id]);
        if (!$st->fetch()) return $id;
    }
    throw new RuntimeException('Could not generate a unique ID. Please try again.');
}
function valid_patient_id($id) { return (bool)preg_match('/^[MF][0-9]{4}$/', $id); }

if (!defined('PUBLIC_PAGE')) {
    if (!is_logged_in()) { header('Location: login.php'); exit; }
    $self = basename($_SERVER['SCRIPT_NAME']);
    if (!empty($_SESSION['must_change']) && !in_array($self, ['change_password.php', 'logout.php'], true)) {
        header('Location: change_password.php'); exit;     // doctors must pick a new password on first login
    }
}
