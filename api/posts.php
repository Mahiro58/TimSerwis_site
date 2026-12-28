<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../admin/content.php';
require_once __DIR__ . '/../admin/media.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {

    $db = getDatabaseConnection();

    // Pobranie opublikowanych aktualności

    $stmt = $db->query(
        "SELECT
            id,
            title,
            content,
            published_at,
            DATE(published_at) AS published_date
         FROM posts
         WHERE status = 'published'
           AND published_at IS NOT NULL
           AND published_at <= NOW()
         ORDER BY published_at DESC, id DESC
         LIMIT 20"
    );

    $posts = $stmt->fetchAll();

    if (empty($posts)) {

        echo json_encode([
            'success' => true,
            'posts' => []
        ]);

        exit;
    }

    // Identyfikatory pobranych aktualności

    $postIds = array_column($posts, 'id');

    $placeholders = implode(
        ',',
        array_fill(0, count($postIds), '?')
    );

    // Pobranie multimediów

    $stmt = $db->prepare(
        "SELECT
            id,
            post_id,
            media_type,
            file_path,
            external_url,
            alt_text,
            sort_order
         FROM post_media
         WHERE post_id IN ($placeholders)
         ORDER BY post_id, sort_order ASC, id ASC"
    );

    $stmt->execute($postIds);

    $mediaByPost = [];

    foreach ($stmt->fetchAll() as $media) {

        $postId = $media['post_id'];

        $item = [
            'id' => (string)$media['id'],
            'media_type' => $media['media_type'],
            'file_path' => null,
            'external_url' => null,
            'alt_text' => $media['alt_text'],
            'sort_order' => (int)$media['sort_order']
        ];

        switch ($media['media_type']) {

            case 'image':

                if (!preg_match(
                    '~\A/uploads/posts/[a-f0-9]{32}\.(jpg|png|webp)\z~',
                    $media['file_path'] ?? ''
                )) {
                    continue 2;
                }

                $item['file_path'] = $media['file_path'];

                break;

            case 'video':

                if (!preg_match(
                    '~\A/uploads/posts/[a-f0-9]{32}\.(mp4|webm)\z~',
                    $media['file_path'] ?? ''
                )) {
                    continue 2;
                }

                $item['file_path'] = $media['file_path'];

                break;

            case 'youtube':

                $videoId = extractYouTubeId(
                    $media['external_url'] ?? ''
                );

                if ($videoId === null) {
                    continue 2;
                }

                $item['youtube_id'] = $videoId;

                $item['external_url'] =
                    'https://www.youtube.com/watch?v=' . $videoId;

                break;

            default:

                continue 2;
        }

        $mediaByPost[$postId][] = $item;
    }

    // Połączenie aktualności z multimediami

    foreach ($posts as &$post) {

        // Ponowna sanitizacja HTML przed publicznym udostępnieniem

        $post['content'] = sanitizePostContent($post['content']);

        $post['media'] = $mediaByPost[$post['id']] ?? [];

        $post['id'] = (string)$post['id'];
    }

    unset($post);

    echo json_encode(
        [
            'success' => true,
            'posts' => $posts
        ],
        JSON_UNESCAPED_UNICODE
        | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_THROW_ON_ERROR
    );

} catch (Throwable $e) {

    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Nie udało się pobrać aktualności.'
    ]);
}