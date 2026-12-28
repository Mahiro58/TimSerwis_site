<?php

require_once __DIR__ . '/auth.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    header('Allow: POST');

    exit('Niedozwolona metoda.');
}

// Sprawdzenie tokena CSRF

$token = $_POST['csrf_token'] ?? '';

if (
    !isset($_SESSION['logout_csrf'])
    || !is_string($token)
    || !hash_equals($_SESSION['logout_csrf'], $token)
) {

    http_response_code(403);

    exit('Nieprawidłowy token CSRF.');
}

// Unieważnienie sesji

clearAdminSession();

// Przekierowanie

header(
    'Location: /admin/login.php',
    true,
    303
);

exit;