<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';

requireAdmin();

if (empty($_SESSION['post_csrf'])) {
    $_SESSION['post_csrf'] = bin2hex(random_bytes(32));
}

$db = getDatabaseConnection();

$stmt = $db->query(
    "SELECT
        p.id,
        p.title,
        p.status,
        p.created_at,
        p.published_at,
        COALESCE(m.image_count, 0) AS image_count,
        COALESCE(m.video_count, 0) AS video_count,
        COALESCE(m.youtube_count, 0) AS youtube_count
    FROM posts p
    LEFT JOIN (
        SELECT
            post_id,
            COUNT(CASE WHEN media_type = 'image' THEN 1 END) AS image_count,
            COUNT(CASE WHEN media_type = 'video' THEN 1 END) AS video_count,
            COUNT(CASE WHEN media_type = 'youtube' THEN 1 END) AS youtube_count
        FROM post_media
        GROUP BY post_id
    ) m ON m.post_id = p.id
    ORDER BY p.created_at DESC, p.id DESC"
);

$posts = $stmt->fetchAll();

function escapeHtml(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Aktualności - TimSerwis</title>

    <link rel="stylesheet" href="/admin/admin.css">
</head>
<body>

<main class="admin-container">

    <header class="admin-header">
        <h1>Zarządzanie aktualnościami</h1>
        <a href="/admin/dashboard.php">Panel główny</a>
    </header>

    <section class="admin-actions">
        <a class="admin-button" href="/admin/create-post.php">
            + Dodaj aktualność
        </a>
    </section>

    <?php if (empty($posts)): ?>

        <p>Nie masz jeszcze żadnych aktualności.</p>

    <?php else: ?>

        <div class="posts-list">

            <?php foreach ($posts as $post): ?>

                <article class="post-card">

                    <div class="post-info">

                        <h2><?= escapeHtml($post['title']) ?></h2>

                        <span class="post-status <?= $post['status'] === 'published'
                            ? 'status-published'
                            : 'status-draft' ?>">

                            <?= $post['status'] === 'published'
                                ? 'Opublikowany'
                                : 'Szkic' ?>

                        </span>

                        <div class="post-dates">

                            <small>
                                Utworzono:
                                <?= escapeHtml($post['created_at']) ?>
                            </small>

                            <?php if (!empty($post['published_at'])): ?>

                                <small>
                                    Opublikowano:
                                    <?= escapeHtml($post['published_at']) ?>
                                </small>

                            <?php endif; ?>

                        </div>

                        <div class="post-media-summary">

                            <span>
                                Zdjęcia: <?= (int)$post['image_count'] ?>
                            </span>

                            <span>
                                Filmy: <?= (int)$post['video_count'] ?>
                            </span>

                            <span>
                                YouTube: <?= (int)$post['youtube_count'] ?>
                            </span>

                        </div>

                    </div>

                    <div class="post-actions">

                        <a href="/admin/edit-post.php?id=<?= (int)$post['id'] ?>">
                            Edytuj
                        </a>

                        <form
                            method="POST"
                            action="/admin/delete-post.php"
                            onsubmit="return confirm('Czy na pewno chcesz usunąć tę aktualność?');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= escapeHtml($_SESSION['post_csrf']) ?>"
                            >

                            <input
                                type="hidden"
                                name="id"
                                value="<?= (int)$post['id'] ?>"
                            >

                            <button type="submit" class="delete-button">
                                Usuń
                            </button>

                        </form>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>

</body>
</html>