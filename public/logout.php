<?php

require __DIR__ . '/../config/session.php';

$_SESSION = [];
session_destroy();
setcookie(session_name(), '', time() - 3600, '/');

header('Location: /login.php');
exit;
