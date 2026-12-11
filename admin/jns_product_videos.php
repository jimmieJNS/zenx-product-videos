<?php
/** Authenticated JSON endpoint for the JNS product-video manager. */
require 'includes/application_top.php';
require_once __DIR__ . '/includes/classes/JnsProductVideosManager.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function jns_video_json(bool $success, string $message, int $productsId = 0, int $status = 200): void
{
    http_response_code($status);
    $payload = ['success' => $success, 'message' => $message];
    if ($productsId > 0) {
        $payload['list_html'] = JnsProductVideosManager::renderList($productsId);
        $payload['videos'] = array_map(static function ($row) {
            return [
                'id' => (int)$row['id'],
                'type' => $row['video_type'] ?: 'youtube',
                'title' => $row['title'] ?? '',
                'sort_order' => (int)($row['sort_order'] ?? 0),
                'status' => (int)($row['status'] ?? 1),
                'url' => JnsProductVideosManager::previewUrl($row),
                'poster' => JnsProductVideosManager::posterUrl($row),
            ];
        }, JnsProductVideosManager::videos($productsId));
    }
    echo json_encode($payload);
    require DIR_WS_INCLUDES . 'application_bottom.php';
    exit;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        // Direct visit (e.g. the Tools menu link): this file is a JSON endpoint
        // used by the product edit page, not a standalone page.
        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html><head><title>Product Videos</title></head><body style="font-family:sans-serif;margin:2em">'
            . '<h1>Product Videos</h1>'
            . '<p>This page is the behind-the-scenes endpoint for the product Videos manager. '
            . 'There is nothing to fill in here.</p>'
            . '<p>To manage a product\'s videos, go to <a href="index.php?cmd=categories">Catalog &gt; Categories / Products</a>, '
            . 'edit the product, and use the Videos panel on the edit page.</p>'
            . '</body></html>';
        require DIR_WS_INCLUDES . 'application_bottom.php';
        exit;
    }
    $token = (string)($_POST['securityToken'] ?? '');
    if (empty($_SESSION['securityToken']) || !hash_equals((string)$_SESSION['securityToken'], $token)) {
        jns_video_json(false, 'Security token mismatch. Reload the product page and try again.', 0, 403);
    }
    $productsId = (int)($_POST['products_id'] ?? 0);
    if (!JnsProductVideosManager::productExists($productsId)) {
        jns_video_json(false, 'Product not found.', 0, 404);
    }
    $action = (string)($_POST['action'] ?? '');
    JnsProductVideosManager::ensureSchema();

    if ($action === 'add_url') {
        $parsed = JnsProductVideosManager::parseExternalUrl((string)($_POST['video_url'] ?? ''));
        if (!$parsed) throw new RuntimeException('Enter a valid YouTube or Vimeo video URL.');
        $poster = '';
        if (!empty($_FILES['poster_file']) && ($_FILES['poster_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $poster = JnsProductVideosManager::storePosterUpload($productsId, $_FILES['poster_file']);
        }
        try {
            JnsProductVideosManager::insertExternal($productsId, $parsed, (string)($_POST['title'] ?? ''), $poster);
        } catch (Throwable $e) {
            if ($poster !== '') @unlink(DIR_FS_CATALOG_IMAGES . $poster);
            throw $e;
        }
        jns_video_json(true, ucfirst($parsed['type']) . ' video added.', $productsId);
    }

    if ($action === 'upload') {
        if (empty($_FILES['video_files']) || !is_array($_FILES['video_files']['name'] ?? null)) {
            throw new RuntimeException('Choose at least one MP4 or WebM file.');
        }
        $files = [];
        foreach ($_FILES['video_files']['name'] as $i => $name) {
            if (($name ?? '') === '' && (($_FILES['video_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE)) continue;
            $files[] = [
                'name' => $name,
                'type' => $_FILES['video_files']['type'][$i] ?? '',
                'tmp_name' => $_FILES['video_files']['tmp_name'][$i] ?? '',
                'error' => $_FILES['video_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $_FILES['video_files']['size'][$i] ?? 0,
            ];
        }
        if (!$files) throw new RuntimeException('Choose at least one MP4 or WebM file.');
        if (count($files) > JnsProductVideosManager::MAX_FILES) {
            throw new RuntimeException('Upload no more than ' . JnsProductVideosManager::MAX_FILES . ' videos at a time.');
        }
        // Validate every file before saving any of them.
        foreach ($files as $file) JnsProductVideosManager::validateVideoUpload($file);
        $poster = '';
        if (!empty($_FILES['poster_file']) && ($_FILES['poster_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $poster = JnsProductVideosManager::storePosterUpload($productsId, $_FILES['poster_file']);
        }
        $baseTitle = trim((string)($_POST['title'] ?? ''));
        $added = 0;
        try {
            foreach ($files as $index => $file) {
                $title = $baseTitle;
                if ($title !== '' && count($files) > 1) $title .= ' ' . ($index + 1);
                JnsProductVideosManager::storeVideoUpload($productsId, $file, $title, $poster);
                $added++;
            }
        } catch (Throwable $e) {
            if ($added === 0 && $poster !== '') @unlink(DIR_FS_CATALOG_IMAGES . $poster);
            throw new RuntimeException($added > 0 ? $added . ' video(s) added before an error: ' . $e->getMessage() : $e->getMessage());
        }
        jns_video_json(true, $added . ' video' . ($added === 1 ? '' : 's') . ' uploaded.', $productsId);
    }

    $videoId = (int)($_POST['video_id'] ?? 0);
    if ($action === 'update') {
        if (!JnsProductVideosManager::video($productsId, $videoId)) throw new RuntimeException('Video not found.');
        JnsProductVideosManager::updateVideo(
            $productsId,
            $videoId,
            (string)($_POST['title'] ?? ''),
            (int)($_POST['sort_order'] ?? 0),
            !empty($_POST['status'])
        );
        jns_video_json(true, 'Video saved.', $productsId);
    }
    if ($action === 'poster') {
        if (empty($_FILES['poster_file'])) throw new RuntimeException('Choose a poster image.');
        $poster = JnsProductVideosManager::storePosterUpload($productsId, $_FILES['poster_file']);
        if ($poster === '') throw new RuntimeException('Choose a poster image.');
        try {
            JnsProductVideosManager::replacePoster($productsId, $videoId, $poster);
        } catch (Throwable $e) {
            @unlink(DIR_FS_CATALOG_IMAGES . $poster);
            throw $e;
        }
        jns_video_json(true, 'Poster image saved.', $productsId);
    }
    if ($action === 'delete') {
        JnsProductVideosManager::deleteVideo($productsId, $videoId);
        jns_video_json(true, 'Video deleted.', $productsId);
    }

    jns_video_json(false, 'Unknown video action.', $productsId, 400);
} catch (Throwable $e) {
    $productsId = (int)($_POST['products_id'] ?? 0);
    jns_video_json(false, $e->getMessage(), JnsProductVideosManager::productExists($productsId) ? $productsId : 0, 422);
}
