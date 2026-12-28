<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';

requireAdmin();

$db = getDatabaseConnection();

$username = htmlspecialchars(
    $_SESSION['admin_username'] ?? 'Administrator',
    ENT_QUOTES,
    'UTF-8'
);

$stmt = $db->query(
    "SELECT
        COUNT(*) AS total,
        COUNT(CASE WHEN status = 'published' THEN 1 END) AS published,
        COUNT(CASE WHEN status = 'draft' THEN 1 END) AS drafts
     FROM posts"
);

$stats = $stmt->fetch();

$mediaCount = $db->query(
    'SELECT COUNT(*) FROM post_media'
)->fetchColumn();

?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Panel administratora - TimSerwis</title>

    <link rel="stylesheet" href="/admin/admin.css">
</head>
<body>

<main class="admin-container">

    <header class="admin-header">
        <h1>Panel administratora</h1>
        <form
            method="POST"
            action="/admin/logout.php"
            class="logout-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    getLogoutToken(),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <button type="submit" class="logout-button">
                Wyloguj się
            </button>

        </form>
    </header>

    <section class="dashboard-welcome">
        <h2>Witaj, <?= $username ?>!</h2>
        <p>Zarządzaj zawartością strony TimSerwis.</p>
    </section>

    <section class="dashboard-stats">

        <article class="stat-card">
            <span>Wszystkie aktualności</span>
            <strong><?= (int)$stats['total'] ?></strong>
        </article>

        <article class="stat-card">
            <span>Opublikowane</span>
            <strong><?= (int)$stats['published'] ?></strong>
        </article>

        <article class="stat-card">
            <span>Szkice</span>
            <strong><?= (int)$stats['drafts'] ?></strong>
        </article>

        <article class="stat-card">
            <span>Multimedia</span>
            <strong><?= (int)$mediaCount ?></strong>
        </article>

    </section>

    <section class="dashboard-navigation">

        <a class="dashboard-link" href="/admin/posts.php">
            <h2>Zarządzaj aktualnościami</h2>
            <p>Przeglądaj, edytuj i usuwaj aktualności.</p>
        </a>

        <a class="dashboard-link" href="/admin/create-post.php">
            <h2>Dodaj aktualność</h2>
            <p>Utwórz nowy post na stronie głównej.</p>
        </a>

        <a class="dashboard-link" href="/admin/change-password.php">

            <h2>Zmień hasło</h2>

            <p>Zaktualizuj hasło do swojego konta administratora.</p>

        </a>

        <a class="dashboard-link" href="/">
            <h2>Strona główna</h2>
            <p>Przejdź do publicznej strony TimSerwis.</p>
        </a>

    </section>

</main>

</body>
</html>