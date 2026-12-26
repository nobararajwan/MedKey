<?php
require 'db.php';
require 'auth.php';
if (is_logged_in()) log_action($pdo, 'logout');
$_SESSION = [];
session_destroy();
session_start();
flash('You have been signed out.');
header('Location: login.php');
