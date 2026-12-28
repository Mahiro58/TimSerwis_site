<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/media.php';

requireAdmin();

// Usuwanie wyłącznie metodą POST

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    header('Allow: POST');

    exit('Niedozwolona metoda.');
}

// Sprawdzenie tokena CSRF

$token = $_POST['csrf_token'] ?? '';

if (
    !isset($_SESSION['post_csrf'])
    || !is_string($token)
    || !hash_equals($_SESSION['post_csrf'], $token)
) {

    http_response_code(403);

    exit('Nieprawidłowy token CSRF.');
}

// Sprawdzenie identyfikatora

$id = filter_input(
    INPUT_POST,
    'id',
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {

    http_response_code(400);

    exit('Nieprawidłowe ID aktualności.');
}

$db = null;
$filesToDelete = [];

try {

    $db = getDatabaseConnection();

    $db->beginTransaction();

    // Blokada aktualności podczas usuwania

    $stmt = $db->prepare(
        'SELECT id
         FROM posts
         WHERE id = :id
         FOR UPDATE'
    );

    $stmt->execute([
        'id' => $id
    ]);

    $post = $stmt->fetch();

    if (!$post) {

        $db->rollBack();

        http_response_code(404);

        exit('Nie znaleziono aktualności.');
    }

    // Pobranie wszystkich plików przypisanych do posta

    $stmt = $db->prepare(
        'SELECT file_path
         FROM post_media
         WHERE post_id = :id
         AND file_path IS NOT NULL
         FOR UPDATE'
    );

    $stmt->execute([
        'id' => $id
    ]);

    $filesToDelete = $stmt->fetchAll(
        PDO::FETCH_COLUMN
    );

    // Usunięcie aktualności

    $stmt = $db->prepare(
        'DELETE FROM posts
         WHERE id = :id'
    );

    $stmt->execute([
        'id' => $id
    ]);

    // Powiązane rekordy post_media zostaną
    // usunięte przez ON DELETE CASCADE

    $db->commit();

} catch (Throwable $e) {

    if ($db !== null && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);

    exit('Nie udało się usunąć aktualności.');
}

// Usuwanie fizycznych plików dopiero
// po zatwierdzeniu transakcji

foreach ($filesToDelete as $path) {

    if (is_string($path)) {
        deletePostMediaFile($path);
    }

}

header(
    'Location: /admin/posts.php?deleted=1',
    true,
    303
);

exit;