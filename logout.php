<?php
// logout.php
require_once __DIR__ . '/includes/auth.php';
startSession();
$_SESSION = [];
session_destroy();
header('Location: ' . url('/index.php'));
exit;
