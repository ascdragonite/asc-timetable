<?php

require_once __DIR__ . '/database.php';

session_start([
    'cookie_lifetime' => 0,
    'cookie_httponly' => true,
    'cookie_secure'   => false,   // remove if not using HTTPS locally
    'cookie_samesite' => 'Strict',
    'use_strict_mode' => true,
]);
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        $redirect = urlencode($_SERVER['REQUEST_URI']);
        header("Location: /login.php?redirect=$redirect");
        exit;
    }
}

function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }
    $stmt = db()->prepare("SELECT user_id, username FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function currentRole(): ?string
{
    return $_SESSION['role'] ?? null;
}

function requireRole(string|array $roles): void
{
    requireLogin(); // must be logged in first

    $allowed = is_array($roles) ? $roles : [$roles];

    if (!in_array(currentRole(), $allowed, true)) {
        http_response_code(403);
        include '403.php'; // or just die/redirect
        exit;
    }
}
