<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/content.php';

requireAdmin();

if (empty($_SESSION['post_csrf'])) {
    $_SESSION['post_csrf'] = bin2hex(random_bytes(32));
}

function escapeValue(?string $value): string
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Pobranie aktualności oraz przypisanych multimediów
function loadPost(PDO $db, int $id, bool $lock = false): ?array
{
    $stmt = $db->prepare(
        'SELECT * FROM posts WHERE id = ?'
        . ($lock ? ' FOR UPDATE' : '')
    );

    $stmt->execute([$id]);

    $post = $stmt->fetch();

    if (!$post) {
        return null;
    }

    $stmt = $db->prepare(
        'SELECT id, media_type, file_path, external_url,
                alt_text, sort_order
         FROM post_media
         WHERE post_id = ?
         ORDER BY sort_order ASC, id ASC'
         . ($lock ? ' FOR UPDATE' : '')
    );

    $stmt->execute([$id]);

    return [
        'post' => $post,
        'media' => $stmt->fetchAll()
    ];
}

// Zabezpieczenie przed nadpisaniem zmian z innej karty
function postRevision(array $state): string
{
    return hash('sha256', serialize($state));
}

// Sprawdzenie identyfikatora aktualności
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Nieprawidłowe ID aktualności.');
}

$db = getDatabaseConnection();

$state = loadPost($db, $id);

if ($state === null) {
    http_response_code(404);
    exit('Nie znaleziono aktualności.');
}

$post = $state['post'];
$existingMedia = $state['media'];
$revision = postRevision($state);

$error = '';

$title = $post['title'];
$content = sanitizePostContent($post['content']);
$status = $post['status'];

// Obsługa zapisywania zmian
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
        exit('Nieprawidłowy token CSRF.');
    }

    // Dane formularza
    $titleInput = $_POST['title'] ?? '';
    $contentInput = $_POST['content'] ?? '';
    $statusInput = $_POST['status'] ?? '';
    $submittedRevision = $_POST['revision'] ?? '';

    $title = is_string($titleInput)
        ? trim($titleInput)
        : '';

    $content = is_string($contentInput)
        ? sanitizePostContent(trim($contentInput))
        : '';

    $status = is_string($statusInput)
        ? $statusInput
        : '';

    // Walidacja treści
    if ($title === '' || isPostContentEmpty($content)) {

        $error = 'Tytuł i treść są wymagane.';

    } elseif (mb_strlen($title, 'UTF-8') > 200) {

        $error = 'Tytuł może mieć maksymalnie 200 znaków.';

    } elseif (!in_array($status, ['draft', 'published'], true)) {

        $error = 'Nieprawidłowy status aktualności.';

    } else {

        $uploadedFiles = [];
        $filesToDelete = [];
        $saved = false;

        try {

            // Nowe zdjęcia
            $images = isset($_FILES['images'])
                ? normalizeUploadedFiles($_FILES['images'])
                : [];

            // Nowe filmy
            $videos = isset($_FILES['videos'])
                ? normalizeUploadedFiles($_FILES['videos'])
                : [];

            if (count($images) > MAX_POST_IMAGES) {
                throw new MediaUploadException(
                    'Przekroczono limit zdjęć.'
                );
            }

            if (count($videos) > MAX_POST_VIDEOS) {
                throw new MediaUploadException(
                    'Przekroczono limit filmów.'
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
                    'Przekroczono limit filmów YouTube.'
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

            // Rozpoczęcie transakcji MySQL
            $db->beginTransaction();

            $lockedState = loadPost($db, $id, true);

            if ($lockedState === null) {
                $db->rollBack();

                http_response_code(404);
                exit('Aktualność została usunięta.');
            }

            // Sprawdzenie, czy post nie został zmieniony
            // w trakcie edytowania w innej karcie
            if (
                !is_string($submittedRevision)
                || !hash_equals(
                    postRevision($lockedState),
                    $submittedRevision
                )
            ) {
                $db->rollBack();

                http_response_code(409);
                exit(
                    'Aktualność została zmieniona w trakcie edycji. '
                    . 'Otwórz formularz ponownie.'
                );
            }

            // Multimedia już zapisane w bazie
            $existingByKey = [];

            foreach ($lockedState['media'] as $media) {

                $key = 'existing:' . $media['id'];

                $existingByKey[$key] = $media;
            }

            // Multimedia nowe
            $newByKey = [];

            foreach ($images as $index => $file) {

                $newByKey['image:' . $index] = [
                    'type' => 'image',
                    'file' => $file
                ];
            }

            foreach ($videos as $index => $file) {

                $newByKey['video:' . $index] = [
                    'type' => 'video',
                    'file' => $file
                ];
            }

            foreach ($youtubeUrls as $index => $url) {

                $newByKey['youtube:' . $index] = [
                    'type' => 'youtube',
                    'url' => $url
                ];
            }

            // Walidacja całej listy multimediów
            $seen = [];

            $counts = [
                'image' => 0,
                'video' => 0,
                'youtube' => 0
            ];

            foreach ($mediaOrder as $key) {

                if (!is_string($key) || isset($seen[$key])) {
                    throw new MediaUploadException(
                        'Nieprawidłowa kolejność multimediów.'
                    );
                }

                if (isset($existingByKey[$key])) {

                    $type = $existingByKey[$key]['media_type'];

                } elseif (isset($newByKey[$key])) {

                    $type = $newByKey[$key]['type'];

                } else {

                    throw new MediaUploadException(
                        'Nie znaleziono wskazanego pliku.'
                    );
                }

                if (!isset($counts[$type])) {
                    throw new MediaUploadException(
                        'Nieobsługiwany rodzaj multimediów.'
                    );
                }

                $counts[$type]++;
                $seen[$key] = true;
            }

            // Każdy nowy plik musi znajdować się na liście
            foreach ($newByKey as $key => $media) {

                if (!isset($seen[$key])) {
                    throw new MediaUploadException(
                        'Lista nowych multimediów jest niekompletna.'
                    );
                }
            }

            // Limity obejmują istniejące oraz nowe pliki
            if (
                $counts['image'] > MAX_POST_IMAGES
                || $counts['video'] > MAX_POST_VIDEOS
                || $counts['youtube'] > MAX_POST_YOUTUBE
            ) {
                throw new MediaUploadException(
                    'Przekroczono dopuszczalną liczbę multimediów.'
                );
            }

            // Aktualizacja posta
            $stmt = $db->prepare(
                "UPDATE posts
                 SET title = :title,
                     content = :content,
                     status = :status,
                     published_at = CASE
                         WHEN :publish_status = 'draft' THEN NULL
                         ELSE COALESCE(published_at, NOW())
                     END,
                     updated_at = NOW()
                 WHERE id = :id"
            );

            $stmt->execute([
                'title' => $title,
                'content' => $content,
                'status' => $status,
                'publish_status' => $status,
                'id' => $id
            ]);

            // Aktualizacja kolejności istniejących plików
            $updateMedia = $db->prepare(
                'UPDATE post_media
                 SET sort_order = :sort_order
                 WHERE id = :id AND post_id = :post_id'
            );

            // Dodawanie nowych multimediów
            $insertMedia = $db->prepare(
                'INSERT INTO post_media (
                    post_id,
                    media_type,
                    file_path,
                    external_url,
                    alt_text,
                    sort_order
                 )
                 VALUES (
                    :post_id,
                    :media_type,
                    :file_path,
                    :external_url,
                    :alt_text,
                    :sort_order
                 )'
            );

            foreach ($mediaOrder as $sortOrder => $key) {

                // Istniejące multimedia
                if (isset($existingByKey[$key])) {

                    $media = $existingByKey[$key];

                    $updateMedia->execute([
                        'sort_order' => $sortOrder,
                        'id' => $media['id'],
                        'post_id' => $id
                    ]);

                    continue;
                }

                // Nowe multimedia
                $media = $newByKey[$key];

                $filePath = null;
                $externalUrl = null;

                switch ($media['type']) {

                    case 'image':

                        $filePath = uploadPostImage(
                            $media['file']
                        );

                        break;

                    case 'video':

                        $filePath = uploadPostVideo(
                            $media['file']
                        );

                        break;

                    case 'youtube':

                        $externalUrl = $media['url'];

                        break;
                }

                if ($filePath !== null) {
                    $uploadedFiles[] = $filePath;
                }

                $insertMedia->execute([
                    'post_id' => $id,
                    'media_type' => $media['type'],
                    'file_path' => $filePath,
                    'external_url' => $externalUrl,
                    'alt_text' => null,
                    'sort_order' => $sortOrder
                ]);
            }

            // Usunięcie multimediów, których nie ma już na liście
            $deleteMedia = $db->prepare(
                'DELETE FROM post_media
                 WHERE id = :id AND post_id = :post_id'
            );

            foreach ($existingByKey as $key => $media) {

                if (isset($seen[$key])) {
                    continue;
                }

                $deleteMedia->execute([
                    'id' => $media['id'],
                    'post_id' => $id
                ]);

                if (!empty($media['file_path'])) {
                    $filesToDelete[] = $media['file_path'];
                }
            }

            // Zatwierdzenie zmian w bazie
            $db->commit();

            $saved = true;

        } catch (Throwable $e) {

            if ($db->inTransaction()) {
                $db->rollBack();
            }

            // Usuwamy tylko nowe pliki, których nie zapisano w bazie
            foreach ($uploadedFiles as $path) {
                deletePostMediaFile($path);
            }

            error_log($e->getMessage());

            $error = $e instanceof MediaUploadException
                ? $e->getMessage()
                : 'Nie udało się zapisać zmian.';

            $error .= ' Wybierz ponownie nowe multimedia, jeśli były dodawane.';
        }

        if ($saved) {

            // Dopiero po zatwierdzeniu transakcji
            // usuwamy stare, niepotrzebne pliki
            foreach ($filesToDelete as $path) {
                deletePostMediaFile($path);
            }

            header('Location: /admin/posts.php', true, 303);
            exit;
        }
    }
}

// Przygotowanie istniejących multimediów dla JavaScript
$mediaForJs = array_map(
    static function (array $media): array {
        $media['id'] = (string)$media['id'];

        return $media;
    },
    $existingMedia
);

$mediaJson = json_encode(
    $mediaForJs,
    JSON_UNESCAPED_UNICODE
    | JSON_INVALID_UTF8_SUBSTITUTE
    | JSON_THROW_ON_ERROR
);

?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Edytuj aktualność - TimSerwis</title>

    <link rel="stylesheet" href="/libs/quill/quill.snow.css">
    <link rel="stylesheet" href="/admin/admin.css">

    <script src="/libs/quill/quill.js" defer></script>
    <script src="/admin/post-form.js" defer></script>
</head>

<body>

<main class="admin-container">

    <header class="admin-header">

        <h1>Edytuj aktualność</h1>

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
        data-existing-media="<?= escapeValue($mediaJson) ?>"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeValue($_SESSION['post_csrf']) ?>"
        >

        <input
            type="hidden"
            name="revision"
            value="<?= escapeValue($revision) ?>"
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

        <label for="title">Tytuł aktualności</label>

        <input
            type="text"
            id="title"
            name="title"
            maxlength="200"
            value="<?= escapeValue($title) ?>"
            required
        >

        <!-- Edytor Quill -->

        <label id="content-label">Treść aktualności</label>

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
                Zarządzaj obecnymi multimediami i dodawaj nowe.
            </p>

            <label for="images">Dodaj zdjęcia</label>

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

            <label for="videos">Dodaj filmy</label>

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

            <small>Maksymalnie 3 filmy YouTube.</small>

            <p
                id="media-error"
                class="media-error"
                role="alert"
            ></p>

            <div class="media-list-header">

                <h3>Dodane multimedia</h3>

                <span id="media-count">0 / 16</span>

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

            <small>
                Usunięcie istniejących multimediów zostanie
                zatwierdzone dopiero po zapisaniu zmian.
            </small>

        </section>

        <!-- Status -->

        <label for="status">Status aktualności</label>

        <select id="status" name="status">

            <option
                value="draft"
                <?= $status === 'draft' ? 'selected' : '' ?>
            >
                Szkic
            </option>

            <option
                value="published"
                <?= $status === 'published' ? 'selected' : '' ?>
            >
                Opublikowany
            </option>

        </select>

        <button
            type="submit"
            class="admin-button"
            id="save-post"
            disabled
        >
            Zapisz zmiany
        </button>

    </form>

</main>

</body>
</html>