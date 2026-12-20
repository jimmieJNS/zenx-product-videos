<?php
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
/** Authenticated JSON endpoint for the zenX product-video manager. */
require 'includes/application_top.php';
require_once __DIR__ . '/includes/classes/ZenxProductVideosManager.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function zenx_video_json(bool $success, string $message, int $productsId = 0, int $status = 200): void
{
    http_response_code($status);
    $payload = ['success' => $success, 'message' => $message];
    if ($productsId > 0) {
        $payload['list_html'] = ZenxProductVideosManager::renderList($productsId);
        $payload['videos'] = array_map(static function ($row) {
            return [
                'id' => (int)$row['id'],
                'type' => $row['video_type'] ?: 'youtube',
                'title' => $row['title'] ?? '',
                'sort_order' => (int)($row['sort_order'] ?? 0),
                'status' => (int)($row['status'] ?? 1),
                'url' => ZenxProductVideosManager::previewUrl($row),
                'poster' => ZenxProductVideosManager::posterUrl($row),
            ];
        }, ZenxProductVideosManager::videos($productsId));
    }
    echo json_encode($payload);
    require DIR_WS_INCLUDES . 'application_bottom.php';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    // Direct visit (e.g. Tools menu): videos are managed per product.
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html><head><meta charset="utf-8"><title>zenX Product Videos</title></head><body style="font-family:sans-serif;padding:24px;color:#222;background:#fff">'
        . '<h1>zenX Product Videos</h1><p>Product Videos are managed on each product\'s edit page: '
        . 'Catalog &gt; Categories/Products &gt; edit a product, then use the Product Videos panel to add '
        . 'YouTube/Vimeo links or upload MP4/WebM files.</p>'
        . '<p>Settings (enable in catalog, maximum upload size) are under Configuration &gt; zenX Product Videos.</p>'
        . '</body></html>';
    require DIR_WS_INCLUDES . 'application_bottom.php';
    exit;
}
try {
    $token = (string)($_POST['securityToken'] ?? '');
    if (empty($_SESSION['securityToken']) || !hash_equals((string)$_SESSION['securityToken'], $token)) {
        zenx_video_json(false, 'Security token mismatch. Reload the product page and try again.', 0, 403);
    }
    $productsId = (int)($_POST['products_id'] ?? 0);
    if (!ZenxProductVideosManager::productExists($productsId)) {
        zenx_video_json(false, 'Product not found.', 0, 404);
    }
    $action = (string)($_POST['action'] ?? '');
    ZenxProductVideosManager::ensureSchema();

    if ($action === 'add_url') {
        $parsed = ZenxProductVideosManager::parseExternalUrl((string)($_POST['video_url'] ?? ''));
        if (!$parsed) throw new RuntimeException('Enter a valid YouTube or Vimeo video URL.');
        $poster = '';
        if (!empty($_FILES['poster_file']) && ($_FILES['poster_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $poster = ZenxProductVideosManager::storePosterUpload($productsId, $_FILES['poster_file']);
        }
        try {
            ZenxProductVideosManager::insertExternal($productsId, $parsed, (string)($_POST['title'] ?? ''), $poster);
        } catch (Throwable $e) {
            if ($poster !== '') @unlink(DIR_FS_CATALOG_IMAGES . $poster);
            throw $e;
        }
        zenx_video_json(true, ucfirst($parsed['type']) . ' video added.', $productsId);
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
        if (count($files) > ZenxProductVideosManager::MAX_FILES) {
            throw new RuntimeException('Upload no more than ' . ZenxProductVideosManager::MAX_FILES . ' videos at a time.');
        }
        // Validate every file before saving any of them.
        foreach ($files as $file) ZenxProductVideosManager::validateVideoUpload($file);
        $poster = '';
        if (!empty($_FILES['poster_file']) && ($_FILES['poster_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $poster = ZenxProductVideosManager::storePosterUpload($productsId, $_FILES['poster_file']);
        }
        $baseTitle = trim((string)($_POST['title'] ?? ''));
        $added = 0;
        try {
            foreach ($files as $index => $file) {
                $title = $baseTitle;
                if ($title !== '' && count($files) > 1) $title .= ' ' . ($index + 1);
                ZenxProductVideosManager::storeVideoUpload($productsId, $file, $title, $poster);
                $added++;
            }
        } catch (Throwable $e) {
            if ($added === 0 && $poster !== '') @unlink(DIR_FS_CATALOG_IMAGES . $poster);
            throw new RuntimeException($added > 0 ? $added . ' video(s) added before an error: ' . $e->getMessage() : $e->getMessage());
        }
        zenx_video_json(true, $added . ' video' . ($added === 1 ? '' : 's') . ' uploaded.', $productsId);
    }

    $videoId = (int)($_POST['video_id'] ?? 0);
    if ($action === 'update') {
        if (!ZenxProductVideosManager::video($productsId, $videoId)) throw new RuntimeException('Video not found.');
        ZenxProductVideosManager::updateVideo(
            $productsId,
            $videoId,
            (string)($_POST['title'] ?? ''),
            (int)($_POST['sort_order'] ?? 0),
            !empty($_POST['status'])
        );
        zenx_video_json(true, 'Video saved.', $productsId);
    }
    if ($action === 'poster') {
        if (empty($_FILES['poster_file'])) throw new RuntimeException('Choose a poster image.');
        $poster = ZenxProductVideosManager::storePosterUpload($productsId, $_FILES['poster_file']);
        if ($poster === '') throw new RuntimeException('Choose a poster image.');
        try {
            ZenxProductVideosManager::replacePoster($productsId, $videoId, $poster);
        } catch (Throwable $e) {
            @unlink(DIR_FS_CATALOG_IMAGES . $poster);
            throw $e;
        }
        zenx_video_json(true, 'Poster image saved.', $productsId);
    }
    if ($action === 'delete') {
        ZenxProductVideosManager::deleteVideo($productsId, $videoId);
        zenx_video_json(true, 'Video deleted.', $productsId);
    }

    zenx_video_json(false, 'Unknown video action.', $productsId, 400);
} catch (Throwable $e) {
    $productsId = (int)($_POST['products_id'] ?? 0);
    zenx_video_json(false, $e->getMessage(), ZenxProductVideosManager::productExists($productsId) ? $productsId : 0, 422);
}
