<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/admin/content.php';
require_once __DIR__ . '/admin/media.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo '{"error":"Niedozwolona metoda."}';
    exit;
}

try {
    $db = getDatabaseConnection();
    $rows = $db->query(
        "SELECT p.id, p.title, p.content, p.published_at,
                m.id AS media_id, m.media_type, m.file_path, m.external_url, m.alt_text
         FROM posts p
         LEFT JOIN post_media m ON m.post_id = p.id
         WHERE p.status = 'published'
           AND p.published_at IS NOT NULL AND p.published_at <= NOW()
         ORDER BY p.published_at DESC, p.id DESC, m.sort_order ASC, m.id ASC"
    );

    $posts = [];
    foreach ($rows as $row) {
        $id = (string)$row['id'];
        if (!isset($posts[$id])) {
            $posts[$id] = [
                'id' => $id,
                'title' => $row['title'],
                'content_html' => sanitizePostContent($row['content']),
                'published_at' => $row['published_at'],
                'media' => []
            ];
        }
        if ($row['media_id'] === null) {
            continue;
        }
        if ($row['media_type'] === 'youtube') {
            $videoId = extractYouTubeId((string)$row['external_url']);
            if ($videoId !== null) {
                $posts[$id]['media'][] = ['type' => 'youtube', 'video_id' => $videoId];
            }
        } elseif (in_array($row['media_type'], ['image', 'video'], true)
            && preg_match('~\A/uploads/posts/([a-f0-9]{32}\.(jpg|png|webp|mp4|webm))\z~', (string)$row['file_path'], $match)) {
            $imageExtension = in_array($match[2], ['jpg', 'png', 'webp'], true);
            if (($row['media_type'] === 'image') !== $imageExtension) {
                continue;
            }
            $posts[$id]['media'][] = [
                'type' => $row['media_type'],
                'filename' => $match[1],
                'alt' => $row['alt_text'] ?? ''
            ];
        }
    }
    echo json_encode(['posts' => array_values($posts)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('Błąd pobierania aktualności: ' . $e->getMessage());
    http_response_code(500);
    echo '{"error":"Nie udało się pobrać aktualności."}';
}
