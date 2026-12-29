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
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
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

    // CSRF

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($_SESSION['post_csrf'], $token)
    ) {
        http_response_code(403);
        exit('Nieprawidłowy token formularza.');
    }

    // Dane aktualności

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

    } elseif (!in_array($status, ['draft', 'published'], true)) {

        $error = 'Nieprawidłowy status aktualności.';

    } else {

        $db = null;
        $uploadedFiles = [];

        try {

            // Zdjęcia i filmy

            $images = isset($_FILES['images'])
                ? normalizeUploadedFiles($_FILES['images'])
                : [];

            $videos = isset($_FILES['videos'])
                ? normalizeUploadedFiles($_FILES['videos'])
                : [];

            if (count($images) > MAX_POST_IMAGES) {
                throw new MediaUploadException(
                    'Możesz dodać maksymalnie 10 zdjęć.'
                );
            }

            if (count($videos) > MAX_POST_VIDEOS) {
                throw new MediaUploadException(
                    'Możesz dodać maksymalnie 3 filmy.'
                );
            }

            // YouTube i kolejność multimediów

            $youtubeInput = $_POST['youtube_urls'] ?? '[]';
            $orderInput = $_POST['media_order'] ?? '[]';

            if (
                !is_string($youtubeInput)
                || !is_string($orderInput)
            ) {
                throw new MediaUploadException(
                    'Nieprawidłowe dane multimediów.'
                );
            }

            $youtubeUrls = json_decode($youtubeInput, true);
            $mediaOrder = json_decode($orderInput, true);

            if (
                !is_array($youtubeUrls)
                || !array_is_list($youtubeUrls)
                || !is_array($mediaOrder)
                || !array_is_list($mediaOrder)
            ) {
                throw new MediaUploadException(
                    'Nieprawidłowa lista multimediów.'
                );
            }

            if (count($youtubeUrls) > MAX_POST_YOUTUBE) {
                throw new MediaUploadException(
                    'Możesz dodać maksymalnie 3 filmy YouTube.'
                );
            }

            foreach ($youtubeUrls as $index => $url) {

                if (!is_string($url)) {
                    throw new MediaUploadException(
                        'Nieprawidłowy adres YouTube.'
                    );
                }

                $youtubeUrls[$index] = normalizeYouTubeUrl($url);
            }

            // Sprawdzenie kolejności

            $expectedKeys = [];

            foreach ($images as $index => $image) {
                $expectedKeys[] = 'image:' . $index;
            }

            foreach ($videos as $index => $video) {
                $expectedKeys[] = 'video:' . $index;
            }

            foreach ($youtubeUrls as $index => $url) {
                $expectedKeys[] = 'youtube:' . $index;
            }

            foreach ($mediaOrder as $key) {

                if (!is_string($key)) {
                    throw new MediaUploadException(
                        'Nieprawidłowa kolejność multimediów.'
                    );
                }
            }

            $receivedKeys = $mediaOrder;

            sort($expectedKeys, SORT_STRING);
            sort($receivedKeys, SORT_STRING);

            if ($expectedKeys !== $receivedKeys) {
                throw new MediaUploadException(
                    'Lista multimediów jest niekompletna. '
                    . 'Dodaj pliki ponownie.'
                );
            }

            // Połączenie z bazą danych

            $db = getDatabaseConnection();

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

            $postId = (int)$db->lastInsertId();

            // Zapytanie zapisujące multimedia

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
                        :media_type,
                        :file_path,
                        :external_url,
                        :alt_text,
                        :sort_order
                    )"
            );

            // Zapis zgodnie z kolejnością użytkownika

            foreach ($mediaOrder as $sortOrder => $key) {

                [$type, $index] = explode(':', $key, 2);

                $index = (int)$index;

                $filePath = null;
                $externalUrl = null;

                switch ($type) {

                    case 'image':

                        $filePath = uploadPostImage(
                            $images[$index]
                        );

                        break;

                    case 'video':

                        $filePath = uploadPostVideo(
                            $videos[$index]
                        );

                        break;

                    case 'youtube':

                        $externalUrl = $youtubeUrls[$index];

                        break;

                    default:

                        throw new MediaUploadException(
                            'Nieobsługiwany typ multimediów.'
                        );
                }

                if ($filePath !== null) {
                    $uploadedFiles[] = $filePath;
                }

                $mediaStmt->execute([
                    'post_id' => $postId,
                    'media_type' => $type,
                    'file_path' => $filePath,
                    'external_url' => $externalUrl,
                    'alt_text' => null,
                    'sort_order' => $sortOrder
                ]);
            }

            $db->commit();

            header('Location: /admin/posts.php', true, 303);
            exit;

        } catch (Throwable $e) {

            if ($db !== null && $db->inTransaction()) {
                $db->rollBack();
            }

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
        src="/admin/post-form.js"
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

    <noscript>
        <p class="form-error">
            Formularz wymaga włączonego JavaScript.
        </p>
    </noscript>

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

        <input
            type="hidden"
            name="media_order"
            id="media-order"
            value="[]"
        >

        <input
            type="hidden"
            name="youtube_urls"
            id="youtube-urls"
            value="[]"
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

        <!-- Edytor Quill -->

        <label id="content-label">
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
                Dodaj zdjęcia, filmy lub materiały YouTube.
                Możesz dowolnie zmieniać ich kolejność.
            </p>

            <!-- Zdjęcia -->

            <label for="images">
                Zdjęcia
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
                Formaty: JPG, PNG, WEBP.
            </small>

            <!-- Filmy -->

            <label for="videos">
                Filmy z dysku
            </label>

            <input
                type="file"
                id="videos"
                name="videos[]"
                accept="video/mp4,video/webm"
                multiple
            >

            <small>
                Maksymalnie 3 filmy po 50 MB.
                Formaty: MP4, WebM.
            </small>

            <!-- YouTube -->

            <label for="youtube-input">
                Film YouTube
            </label>

            <div class="youtube-input-group">

                <input
                    type="text"
                    id="youtube-input"
                    inputmode="url"
                    placeholder="Wklej adres filmu YouTube"
                >

                <button
                    type="button"
                    id="add-youtube"
                    class="media-secondary-button"
                >
                    Dodaj
                </button>

            </div>

            <small>
                Maksymalnie 3 filmy YouTube.
            </small>

            <p
                id="media-error"
                class="media-error"
                role="alert"
            ></p>

            <!-- Wspólna lista multimediów -->

            <div class="media-list-header">

                <h3>Dodane multimedia</h3>

                <span id="media-count">
                    0 / 16
                </span>

            </div>

            <p
                id="media-empty"
                class="media-description"
            >
                Nie dodano jeszcze multimediów.
            </p>

            <div
                id="media-preview"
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
            id="save-post"
            disabled
        >
            Zapisz aktualność
        </button>

    </form>

</main>

</body>
</html>
