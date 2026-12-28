<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/content.php';

requireAdmin();

startAdminSession();

if (empty($_SESSION['post_csrf'])) {
    $_SESSION['post_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$title = '';
$content = '';
$status = 'draft';

function escapeValue(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST)
        && empty($_FILES)
        && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
    ) {
        http_response_code(413);
        exit('Przekroczono dopuszczalny rozmiar formularza.');
    }

    // Weryfikacja tokena CSRF

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['post_csrf'], $token)
    ) {
        http_response_code(403);
        exit('Nieprawidłowy token formularza.');
    }

    // Pobranie danych formularza

    $titleInput = $_POST['title'] ?? '';
    $contentInput = $_POST['content'] ?? '';
    $statusInput = $_POST['status'] ?? 'draft';

    $title = is_string($titleInput)
        ? trim($titleInput)
        : '';

    $content = is_string($contentInput)
        ? sanitizePostContent(trim($contentInput))
        : '';

    $status = is_string($statusInput)
        ? $statusInput
        : '';

    // Walidacja

    if ($title === '' || isPostContentEmpty($content)) {

        $error = 'Tytuł i treść są wymagane.';

    } elseif (mb_strlen($title) > 200) {

        $error = 'Tytuł może mieć maksymalnie 200 znaków.';

    } elseif (!in_array(
        $status,
        ['draft', 'published'],
        true
    )) {

        $error = 'Nieprawidłowy status aktualności.';

    } else {

        $db = null;
        $uploadedFiles = [];

        try {

            // Pobranie przesłanych zdjęć

            $images = isset($_FILES['images'])
                ? normalizeUploadedFiles($_FILES['images'])
                : [];

            if (count($images) > MAX_POST_IMAGES) {
                throw new MediaUploadException(
                    'Możesz dodać maksymalnie 10 zdjęć.'
                );
            }

            // Połączenie z MySQL

            $db = getDatabaseConnection();

            // Rozpoczęcie transakcji

            $db->beginTransaction();

            // Zapis aktualności

            $stmt = $db->prepare(
                "INSERT INTO posts
                    (
                        admin_id,
                        title,
                        content,
                        status,
                        published_at
                    )
                 VALUES
                    (
                        :admin_id,
                        :title,
                        :content,
                        :status,
                        CASE
                            WHEN :publish_status = 'published'
                            THEN NOW()
                            ELSE NULL
                        END
                    )"
            );

            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'title' => $title,
                'content' => $content,
                'status' => $status,
                'publish_status' => $status
            ]);

            // Identyfikator nowej aktualności

            $postId = (int)$db->lastInsertId();

            // Przygotowanie zapytania dla multimediów

            $mediaStmt = $db->prepare(
                "INSERT INTO post_media
                    (
                        post_id,
                        media_type,
                        file_path,
                        external_url,
                        alt_text,
                        sort_order
                    )
                 VALUES
                    (
                        :post_id,
                        'image',
                        :file_path,
                        NULL,
                        :alt_text,
                        :sort_order
                    )"
            );

            // Zapis wszystkich zdjęć

            foreach ($images as $index => $image) {

                $imagePath = uploadPostImage($image);

                $uploadedFiles[] = $imagePath;

                $mediaStmt->execute([
                    'post_id' => $postId,
                    'file_path' => $imagePath,
                    'alt_text' => null,
                    'sort_order' => $index
                ]);
            }

            // Zatwierdzenie transakcji

            $db->commit();

            // Przekierowanie

            header('Location: /admin/posts.php', true, 303);
            exit;

        } catch (Throwable $e) {

            // Wycofanie zmian w bazie danych

            if ($db !== null && $db->inTransaction()) {
                $db->rollBack();
            }

            // Usunięcie przesłanych plików

            foreach ($uploadedFiles as $path) {
                deletePostMediaFile($path);
            }

            error_log($e->getMessage());

            $error = $e instanceof MediaUploadException
                ? $e->getMessage()
                : 'Nie udało się zapisać aktualności.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="pl">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Dodaj aktualność - TimSerwis</title>

    <link
        rel="stylesheet"
        href="/libs/quill/quill.snow.css"
    >

    <link
        rel="stylesheet"
        href="/admin/admin.css"
    >

    <script
        src="/libs/quill/quill.js"
        defer
    ></script>

    <script
        src="/admin/create-post.js"
        defer
    ></script>
</head>

<body>

<main class="admin-container">

    <header class="admin-header">

        <h1>Dodaj aktualność</h1>

        <a href="/admin/posts.php">
            Powrót do listy
        </a>

    </header>

    <?php if ($error !== ''): ?>

        <p class="form-error">
            <?= escapeValue($error) ?>
        </p>

    <?php endif; ?>

    <form
        method="POST"
        enctype="multipart/form-data"
        class="post-form"
        id="post-form"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeValue($_SESSION['post_csrf']) ?>"
        >

        <!-- Tytuł -->

        <label for="title">
            Tytuł aktualności
        </label>

        <input
            type="text"
            id="title"
            name="title"
            maxlength="200"
            value="<?= escapeValue($title) ?>"
            required
        >

        <!-- Treść -->

        <label id="content-label" for="content">
            Treść aktualności
        </label>

        <div id="editor-wrapper">

            <div
                id="editor"
                aria-labelledby="content-label"
            ></div>

        </div>

        <textarea
            id="content"
            name="content"
            hidden
        ><?= escapeValue($content) ?></textarea>

        <p
            id="content-error"
            class="media-error"
            role="alert"
        ></p>

        <!-- Multimedia -->

        <section class="media-section">

            <h2>Multimedia</h2>

            <p class="media-description">
                Dodaj zdjęcia do swojej aktualności.
            </p>

            <label for="images">
                Zdjęcia aktualności
            </label>

            <input
                type="file"
                id="images"
                name="images[]"
                accept="image/jpeg,image/png,image/webp"
                multiple
            >

            <small>
                Maksymalnie 10 zdjęć po 5 MB.
                Dozwolone formaty: JPG, PNG, WEBP.
            </small>

            <p
                id="image-error"
                class="media-error"
                role="alert"
            ></p>

            <div
                id="image-preview"
                class="media-preview-grid"
            ></div>

        </section>

        <!-- Status -->

        <label for="status">
            Status aktualności
        </label>

        <select id="status" name="status">

            <option
                value="draft"
                <?= $status === 'draft' ? 'selected' : '' ?>
            >
                Zapisz jako szkic
            </option>

            <option
                value="published"
                <?= $status === 'published' ? 'selected' : '' ?>
            >
                Opublikuj
            </option>

        </select>

        <button
            type="submit"
            class="admin-button"
        >
            Zapisz aktualność
        </button>

    </form>

</main>

</body>
</html>