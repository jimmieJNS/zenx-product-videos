<?php
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
/** zenX Product Videos: shared admin data/rendering helpers. */
if (!defined('IS_ADMIN_FLAG')) { die('Illegal Access'); }

class ZenxProductVideosManager
{
    private static function table(): string
    {
        return (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'zenx_products_videos';
    }

    public const MAX_FILES = 10;
    public const MAX_POSTER_BYTES = 10485760; // 10 MB

    public static function maxVideoBytes(): int
    {
        $mb = defined('ZENX_PRODUCT_VIDEOS_MAX_MB') ? (int)ZENX_PRODUCT_VIDEOS_MAX_MB : 200;
        return max(1, min(1024, $mb)) * 1024 * 1024;
    }

    public static function ensureSchema(): void
    {
        global $db;
        $db->Execute("CREATE TABLE IF NOT EXISTS " . self::table() . " (
            id INT NOT NULL AUTO_INCREMENT,
            products_id INT NOT NULL,
            youtube_id TEXT NULL,
            dimensions VARCHAR(10) NOT NULL DEFAULT '530x320',
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $columns = [];
        $r = $db->Execute("SHOW COLUMNS FROM " . self::table() . "");
        while (!$r->EOF) { $columns[$r->fields['Field']] = true; $r->MoveNext(); }
        $add = [
            'video_type' => "VARCHAR(20) NOT NULL DEFAULT 'youtube'",
            'video_url' => "TEXT NULL",
            'title' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'poster_image' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'sort_order' => "INT NOT NULL DEFAULT 0",
            'status' => "TINYINT(1) NOT NULL DEFAULT 1",
            'original_filename' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'mime_type' => "VARCHAR(100) NOT NULL DEFAULT ''",
            'file_size' => "BIGINT UNSIGNED NOT NULL DEFAULT 0",
            'date_added' => "DATETIME NULL",
            'last_modified' => "DATETIME NULL",
        ];
        foreach ($add as $name => $definition) {
            if (!isset($columns[$name])) {
                $db->Execute("ALTER TABLE " . self::table() . " ADD COLUMN `$name` $definition");
            }
        }
        $indexes = [];
        $r = $db->Execute("SHOW INDEX FROM " . self::table() . "");
        while (!$r->EOF) { $indexes[$r->fields['Key_name']] = true; $r->MoveNext(); }
        if (!isset($indexes['idx_zenx_product_videos_product_sort']) && !isset($indexes['idx_jns_product_videos_product_sort'])) {
            $db->Execute("ALTER TABLE " . self::table() . " ADD INDEX idx_zenx_product_videos_product_sort (products_id, status, sort_order, id)");
        }
        $db->Execute("UPDATE " . self::table() . " SET video_type='youtube' WHERE video_type='' OR video_type IS NULL");
    }

    public static function videos(int $productsId): array
    {
        global $db;
        self::ensureSchema();
        $rows = [];
        $r = $db->Execute("SELECT * FROM " . self::table() . " WHERE products_id=" . $productsId . " ORDER BY sort_order, id");
        while (!$r->EOF) { $rows[] = $r->fields; $r->MoveNext(); }
        return $rows;
    }

    public static function productExists(int $productsId): bool
    {
        global $db;
        if ($productsId <= 0) return false;
        $r = $db->Execute("SELECT products_id FROM " . TABLE_PRODUCTS . " WHERE products_id=" . $productsId . " LIMIT 1");
        return !$r->EOF;
    }

    public static function parseExternalUrl(string $url): ?array
    {
        $url = trim($url);
        if ($url === '') return null;
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) {
            return ['type' => 'youtube', 'id' => $url, 'url' => 'https://www.youtube.com/watch?v=' . $url];
        }
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) return null;
        $host = strtolower($parts['host'] ?? '');
        $path = trim($parts['path'] ?? '', '/');
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com'], true)) {
            parse_str($parts['query'] ?? '', $query);
            $id = (string)($query['v'] ?? '');
            if ($id === '' && preg_match('#^(?:shorts|embed|live)/([A-Za-z0-9_-]{6,20})#', $path, $m)) $id = $m[1];
            if (preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) {
                return ['type' => 'youtube', 'id' => $id, 'url' => 'https://www.youtube.com/watch?v=' . $id];
            }
        }
        if ($host === 'youtu.be' && preg_match('#^([A-Za-z0-9_-]{6,20})#', $path, $m)) {
            return ['type' => 'youtube', 'id' => $m[1], 'url' => 'https://www.youtube.com/watch?v=' . $m[1]];
        }
        if (in_array($host, ['vimeo.com', 'www.vimeo.com'], true) && preg_match('#^(?:video/)?(\d{5,20})(?:/|$)#', $path, $m)) {
            return ['type' => 'vimeo', 'id' => $m[1], 'url' => 'https://vimeo.com/' . $m[1]];
        }
        if ($host === 'player.vimeo.com' && preg_match('#^video/(\d{5,20})#', $path, $m)) {
            return ['type' => 'vimeo', 'id' => $m[1], 'url' => 'https://vimeo.com/' . $m[1]];
        }
        return null;
    }

    public static function nextSortOrder(int $productsId): int
    {
        global $db;
        $r = $db->Execute("SELECT COALESCE(MAX(sort_order), -1) + 1 AS next_sort FROM " . self::table() . " WHERE products_id=" . $productsId);
        return $r->EOF ? 0 : (int)$r->fields['next_sort'];
    }

    public static function insertExternal(int $productsId, array $parsed, string $title, string $poster = ''): int
    {
        global $db;
        self::ensureSchema();
        $data = [
            'products_id' => $productsId,
            'youtube_id' => $parsed['type'] === 'youtube' ? $parsed['id'] : '',
            'dimensions' => '530x320',
            'video_type' => $parsed['type'],
            'video_url' => $parsed['url'],
            'title' => mb_substr(trim($title), 0, 255),
            'poster_image' => $poster,
            'sort_order' => self::nextSortOrder($productsId),
            'status' => 1,
            'date_added' => 'now()',
            'last_modified' => 'now()',
        ];
        zen_db_perform('zenx_products_videos', $data);
        return (int)$db->insert_ID();
    }

    public static function storageDir(int $productsId, bool $poster = false): string
    {
        $dir = DIR_FS_CATALOG_IMAGES . 'product_videos/' . $productsId . ($poster ? '/posters' : '') . '/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        self::protectStorageRoot();
        return $dir;
    }

    private static function protectStorageRoot(): void
    {
        $root = DIR_FS_CATALOG_IMAGES . 'product_videos/';
        if (!is_dir($root)) mkdir($root, 0755, true);
        if (!file_exists($root . 'index.html')) file_put_contents($root . 'index.html', '');
        if (!file_exists($root . '.htaccess')) {
            file_put_contents($root . '.htaccess', "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(?:php[0-9]*|phtml|phar|cgi|pl|py|asp|aspx|shtml|sh)$\">\n  Require all denied\n</FilesMatch>\n");
        }
    }

    public static function validateVideoUpload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException(self::uploadErrorMessage((int)($file['error'] ?? UPLOAD_ERR_NO_FILE)));
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) throw new RuntimeException('The uploaded video is empty.');
        if ($size > self::maxVideoBytes()) {
            throw new RuntimeException('Video is larger than the ' . round(self::maxVideoBytes() / 1048576) . ' MB limit.');
        }
        $name = (string)($file['name'] ?? 'video');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4', 'webm'], true)) {
            throw new RuntimeException('Only MP4 and WebM videos can be uploaded.');
        }
        $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 32);
        $isMp4 = strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp';
        $isWebm = str_starts_with($head, "\x1A\x45\xDF\xA3");
        if (($ext === 'mp4' && !$isMp4) || ($ext === 'webm' && !$isWebm)) {
            throw new RuntimeException('The file contents do not match its MP4/WebM extension.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        $allowed = $ext === 'mp4' ? ['video/mp4', 'application/mp4'] : ['video/webm'];
        if (!in_array($mime, $allowed, true)) {
            throw new RuntimeException('The uploaded file was not recognized as a valid ' . strtoupper($ext) . ' video.');
        }
        return ['ext' => $ext, 'mime' => $mime, 'size' => $size, 'name' => basename($name)];
    }

    public static function storeVideoUpload(int $productsId, array $file, string $title, string $poster = ''): int
    {
        global $db;
        $valid = self::validateVideoUpload($file);
        $filename = bin2hex(random_bytes(16)) . '.' . $valid['ext'];
        $relative = 'product_videos/' . $productsId . '/' . $filename;
        $destination = self::storageDir($productsId) . $filename;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException('Could not save the uploaded video.');
        }
        chmod($destination, 0644);
        if ($title === '') {
            $title = trim(str_replace(['_', '-'], ' ', pathinfo($valid['name'], PATHINFO_FILENAME)));
        }
        try {
            zen_db_perform('zenx_products_videos', [
                'products_id' => $productsId,
                'youtube_id' => '',
                'dimensions' => '530x320',
                'video_type' => 'upload',
                'video_url' => $relative,
                'title' => mb_substr($title, 0, 255),
                'poster_image' => $poster,
                'sort_order' => self::nextSortOrder($productsId),
                'status' => 1,
                'original_filename' => mb_substr($valid['name'], 0, 255),
                'mime_type' => $valid['mime'],
                'file_size' => $valid['size'],
                'date_added' => 'now()',
                'last_modified' => 'now()',
            ]);
        } catch (Throwable $e) {
            @unlink($destination);
            throw $e;
        }
        return (int)$db->insert_ID();
    }

    public static function storePosterUpload(int $productsId, array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Poster upload failed: ' . self::uploadErrorMessage((int)($file['error'] ?? UPLOAD_ERR_NO_FILE)));
        }
        if ((int)($file['size'] ?? 0) > self::MAX_POSTER_BYTES) {
            throw new RuntimeException('Poster image is larger than 10 MB.');
        }
        $info = @getimagesize($file['tmp_name']);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]])) {
            throw new RuntimeException('Poster must be a JPG, PNG, or WebP image.');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $types[$info[2]];
        $destination = self::storageDir($productsId, true) . $filename;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException('Could not save the poster image.');
        }
        chmod($destination, 0644);
        return 'product_videos/' . $productsId . '/posters/' . $filename;
    }

    public static function updateVideo(int $productsId, int $videoId, string $title, int $sortOrder, bool $status): void
    {
        global $db;
        self::ensureSchema();
        zen_db_perform('zenx_products_videos', [
            'title' => mb_substr(trim($title), 0, 255),
            'sort_order' => $sortOrder,
            'status' => $status ? 1 : 0,
            'last_modified' => 'now()',
        ], 'update', 'id=' . $videoId . ' AND products_id=' . $productsId);
    }

    public static function replacePoster(int $productsId, int $videoId, string $poster): void
    {
        global $db;
        $old = self::video($productsId, $videoId);
        if (!$old) throw new RuntimeException('Video not found.');
        zen_db_perform('zenx_products_videos', ['poster_image' => $poster, 'last_modified' => 'now()'], 'update', 'id=' . $videoId . ' AND products_id=' . $productsId);
        if (!empty($old['poster_image']) && $old['poster_image'] !== $poster) {
            self::deleteStoredFileIfUnused((string)$old['poster_image'], 'poster_image');
        }
    }

    public static function deleteVideo(int $productsId, int $videoId): void
    {
        global $db;
        $row = self::video($productsId, $videoId);
        if (!$row) throw new RuntimeException('Video not found.');
        $db->Execute("DELETE FROM " . self::table() . " WHERE id=" . $videoId . " AND products_id=" . $productsId);
        if (($row['video_type'] ?? '') === 'upload' && !empty($row['video_url'])) {
            self::deleteStoredFileIfUnused((string)$row['video_url'], 'video_url');
        }
        if (!empty($row['poster_image'])) {
            self::deleteStoredFileIfUnused((string)$row['poster_image'], 'poster_image');
        }
    }

    public static function video(int $productsId, int $videoId): ?array
    {
        global $db;
        self::ensureSchema();
        $r = $db->Execute("SELECT * FROM " . self::table() . " WHERE id=" . $videoId . " AND products_id=" . $productsId . " LIMIT 1");
        return $r->EOF ? null : $r->fields;
    }

    private static function deleteStoredFileIfUnused(string $relative, string $column): void
    {
        global $db;
        if (!preg_match('#^product_videos/\d+/(?:posters/)?[A-Za-z0-9._-]+$#', $relative)) return;
        $r = $db->Execute("SELECT COUNT(*) AS total FROM " . self::table() . " WHERE `$column`='" . zen_db_input($relative) . "'");
        if (!$r->EOF && (int)$r->fields['total'] > 0) return;
        $path = DIR_FS_CATALOG_IMAGES . $relative;
        if (is_file($path)) @unlink($path);
    }

    public static function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file exceeds the server upload limit (' . ini_get('upload_max_filesize') . ').',
            UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was selected.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary directory is missing.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
            UPLOAD_ERR_EXTENSION => 'The upload was stopped by a server extension.',
            default => 'The upload failed.',
        };
    }

    public static function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    public static function previewUrl(array $row): string
    {
        $type = $row['video_type'] ?: 'youtube';
        if ($type === 'youtube') return 'https://www.youtube.com/watch?v=' . rawurlencode((string)$row['youtube_id']);
        if ($type === 'upload') return DIR_WS_CATALOG_IMAGES . ltrim((string)$row['video_url'], '/');
        return (string)$row['video_url'];
    }

    public static function posterUrl(array $row): string
    {
        if (!empty($row['poster_image'])) return DIR_WS_CATALOG_IMAGES . ltrim((string)$row['poster_image'], '/');
        if (($row['video_type'] ?: 'youtube') === 'youtube' && !empty($row['youtube_id'])) {
            return 'https://i.ytimg.com/vi/' . rawurlencode((string)$row['youtube_id']) . '/hqdefault.jpg';
        }
        return '';
    }

    /** Read-only totals for the admin overview badges. */
    public static function counts(): array
    {
        global $db;
        self::ensureSchema();
        $r = $db->Execute("SELECT COUNT(*) AS total, COALESCE(SUM(status), 0) AS shown, COUNT(DISTINCT products_id) AS products FROM " . self::table());
        if ($r->EOF) return ['total' => 0, 'shown' => 0, 'products' => 0];
        return [
            'total' => (int)$r->fields['total'],
            'shown' => (int)$r->fields['shown'],
            'products' => (int)$r->fields['products'],
        ];
    }

    /** Scoped admin styles (Jimmie style): sticky pill tabs, cards,
     *  badges, label/help left + field right rows, sticky toolbar and
     *  save bar, dark/light readable. Layout only. */
    public static function styles(): string
    {
        return <<<'CSS'
<style>
.zpv{color:#1c2733}
.zpv h4{font-size:20px;font-weight:700;margin:0 0 4px}
.zpv .zpv-sub{opacity:.75;margin:0 0 10px}
.zpv .zpv-tabs{position:sticky;top:0;z-index:30;display:flex;gap:10px;flex-wrap:wrap;padding:10px 0;background:#f4f6f9}
.zpv .zpv-tab{padding:11px 24px;font-size:16px;font-weight:700;border-radius:999px;border:2px solid #2b6cb0;color:#2b6cb0;background:#fff;cursor:pointer}
.zpv .zpv-tab:hover{background:#e8f1fa;color:#1d4e79}
.zpv .zpv-tab.active{background:#2b6cb0;color:#fff}
.zpv .zpv-panel{display:none}
.zpv .zpv-panel.active{display:block}
.zpv.no-js .zpv-panel{display:block}
.zpv .zpv-chips{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}
.zpv .zpv-chip{background:#eef3f8;border:1px solid #cfdce9;border-radius:999px;padding:7px 16px;font-weight:700;color:#1b3a5c}
.zpv .zpv-chip.zpv-good{background:#e6f7df;border-color:#a9d69b;color:#14532d}
.zpv .zpv-chip.zpv-bad{background:#fde8ea;border-color:#f0b6bc;color:#7f1d2d}
.zpv .zpv-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700;white-space:nowrap;vertical-align:middle}
.zpv .zpv-badge.zpv-good{background:#dff2e2;color:#14532d}
.zpv .zpv-badge.zpv-bad{background:#fbe0e0;color:#7f1d1d}
.zpv .zpv-card{border:1px solid #dbe3ec;border-radius:12px;background:#fff;padding:16px 18px;margin:14px 0;color:#1c2733}
.zpv .zpv-card h5,.zpv .zpv-section h5{margin-top:0;font-size:17px;font-weight:700}
.zpv .zpv-toolbar{position:sticky;top:64px;z-index:20;display:flex;gap:12px;flex-wrap:wrap;align-items:end;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:14px 16px;margin:14px 0;color:#1c2733}
.zpv .zpv-toolbar label{display:block;font-weight:700;margin:0 0 4px}
.zpv .zpv-toolbar .zpv-grow{flex:1 1 260px}
.zpv .zpv-section{border:1px solid #dbe3ec;border-radius:12px;margin:14px 0;background:#fff;overflow:hidden;color:#1c2733}
.zpv .zpv-section>summary{cursor:pointer;font-size:17px;font-weight:700;padding:15px 18px;list-style:none}
.zpv .zpv-section>summary::-webkit-details-marker{display:none}
.zpv .zpv-section>summary:before{content:"\25B8 ";color:#2b6cb0}
.zpv .zpv-section[open]>summary:before{content:"\25BE "}
.zpv .zpv-rows{padding:2px 18px 14px}
.zpv .zpv-row{display:grid;grid-template-columns:minmax(200px,1fr) minmax(220px,1.2fr);gap:18px;padding:13px 0;border-top:1px solid #e6edf4;align-items:start}
.zpv .zpv-row:first-child{border-top:0}
.zpv .zpv-row label{font-weight:700;display:block;margin:0}
.zpv .zpv-help{opacity:.72;font-size:13px;margin-top:3px}
.zpv .zpv-video-card{padding:0;overflow:hidden}
.zpv .zpv-video-card>summary{cursor:pointer;list-style:none;display:flex;gap:14px;align-items:center;padding:12px 16px}
.zpv .zpv-video-card>summary::-webkit-details-marker{display:none}
.zpv .zpv-video-card>summary:before{content:"\25B8";color:#2b6cb0;font-weight:700}
.zpv .zpv-video-card[open]>summary:before{content:"\25BE"}
.zpv .zpv-thumb{width:96px;height:64px;object-fit:cover;border-radius:6px;flex:0 0 auto;background:#e8eef5}
.zpv .zpv-no-thumb{width:96px;height:64px;border-radius:6px;flex:0 0 auto;background:#e8eef5;color:#5b6b7c;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;text-align:center}
.zpv .zpv-video-head{min-width:0}
.zpv .zpv-video-title-text{font-weight:700;font-size:16px;overflow-wrap:anywhere}
.zpv .zpv-video-body{padding:2px 18px 16px}
.zpv .zpv-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:6px}
.zpv .zpv-savebar{position:sticky;bottom:0;z-index:25;display:flex;gap:14px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:13px 16px;margin-top:16px;box-shadow:0 -2px 10px rgba(0,0,0,.08);color:#1c2733}
.zpv .zpv-unsaved{display:none;font-weight:700;color:#92400e;background:#fef3c7;border-radius:999px;padding:5px 13px}
.zpv .zpv-unsaved.on{display:inline-block}
.zpv .zpv-empty{border:1px dashed #b9c9da;border-radius:12px;padding:18px;margin:14px 0;background:#fff;color:#41556b}
body.zenx-admin-skin.zenx-dark .zpv,body.zenx-dark .zpv,html[data-theme="dark"] .zpv{color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zpv .zpv-tabs,body.zenx-dark .zpv .zpv-tabs,html[data-theme="dark"] .zpv .zpv-tabs{background:#161b22}
body.zenx-admin-skin.zenx-dark .zpv .zpv-tab,body.zenx-dark .zpv .zpv-tab,html[data-theme="dark"] .zpv .zpv-tab{background:#1e242e;color:#8fc1f0;border-color:#8fc1f0}
body.zenx-admin-skin.zenx-dark .zpv .zpv-tab:hover,body.zenx-dark .zpv .zpv-tab:hover,html[data-theme="dark"] .zpv .zpv-tab:hover{background:#27313f;color:#bcd9f7}
body.zenx-admin-skin.zenx-dark .zpv .zpv-tab.active,body.zenx-dark .zpv .zpv-tab.active,html[data-theme="dark"] .zpv .zpv-tab.active{background:#2b6cb0;color:#fff;border-color:#2b6cb0}
body.zenx-admin-skin.zenx-dark .zpv .zpv-chip,body.zenx-dark .zpv .zpv-chip,html[data-theme="dark"] .zpv .zpv-chip{background:#27313f;border-color:#3d4a5a;color:#cfe2f5}
body.zenx-admin-skin.zenx-dark .zpv .zpv-chip.zpv-good,body.zenx-dark .zpv .zpv-chip.zpv-good,html[data-theme="dark"] .zpv .zpv-chip.zpv-good{background:#24402a;color:#b7e4c7;border-color:#3d6a46}
body.zenx-admin-skin.zenx-dark .zpv .zpv-chip.zpv-bad,body.zenx-dark .zpv .zpv-chip.zpv-bad,html[data-theme="dark"] .zpv .zpv-chip.zpv-bad{background:#4a2430;color:#f3c2c2;border-color:#7a3a46}
body.zenx-admin-skin.zenx-dark .zpv .zpv-badge,body.zenx-dark .zpv .zpv-badge,html[data-theme="dark"] .zpv .zpv-badge{background:#31435a;color:#d6e7f8}
body.zenx-admin-skin.zenx-dark .zpv .zpv-badge.zpv-good,body.zenx-dark .zpv .zpv-badge.zpv-good,html[data-theme="dark"] .zpv .zpv-badge.zpv-good{background:#1d4028;color:#b7e4c7}
body.zenx-admin-skin.zenx-dark .zpv .zpv-badge.zpv-bad,body.zenx-dark .zpv .zpv-badge.zpv-bad,html[data-theme="dark"] .zpv .zpv-badge.zpv-bad{background:#4a2222;color:#f3c2c2}
body.zenx-admin-skin.zenx-dark .zpv .zpv-card,body.zenx-dark .zpv .zpv-card,html[data-theme="dark"] .zpv .zpv-card,
body.zenx-admin-skin.zenx-dark .zpv .zpv-toolbar,body.zenx-dark .zpv .zpv-toolbar,html[data-theme="dark"] .zpv .zpv-toolbar,
body.zenx-admin-skin.zenx-dark .zpv .zpv-section,body.zenx-dark .zpv .zpv-section,html[data-theme="dark"] .zpv .zpv-section{background:#1e242e;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zpv .zpv-row,body.zenx-dark .zpv .zpv-row,html[data-theme="dark"] .zpv .zpv-row{border-top-color:#333c48}
body.zenx-admin-skin.zenx-dark .zpv .zpv-savebar,body.zenx-dark .zpv .zpv-savebar,html[data-theme="dark"] .zpv .zpv-savebar{background:#232b36;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zpv .zpv-unsaved,body.zenx-dark .zpv .zpv-unsaved,html[data-theme="dark"] .zpv .zpv-unsaved{color:#fde68a;background:#4a3a17}
body.zenx-admin-skin.zenx-dark .zpv .zpv-empty,body.zenx-dark .zpv .zpv-empty,html[data-theme="dark"] .zpv .zpv-empty{background:#1e242e;border-color:#39434f;color:#cbd5e1}
body.zenx-admin-skin.zenx-dark .zpv .zpv-no-thumb,body.zenx-dark .zpv .zpv-no-thumb,html[data-theme="dark"] .zpv .zpv-no-thumb{background:#27313f;color:#a9b8c7}
body.zenx-admin-skin.zenx-dark .zpv .form-control,body.zenx-dark .zpv .form-control,html[data-theme="dark"] .zpv .form-control{background:#161b22;color:#e2e8f0;border-color:#39434f}
@media(max-width:760px){.zpv .zpv-row{grid-template-columns:1fr;gap:6px}.zpv .zpv-toolbar{top:0}.zpv .zpv-tab{padding:9px 17px;font-size:15px}.zpv .zpv-thumb,.zpv .zpv-no-thumb{width:72px;height:48px}}
</style>
CSS;
    }

    public static function renderPanel(int $productsId): string
    {
        $token = self::e($_SESSION['securityToken'] ?? '');
        $maxMb = round(self::maxVideoBytes() / 1048576);
        $videos = $productsId > 0 ? self::videos($productsId) : [];
        $shown = 0;
        foreach ($videos as $row) {
            if ((int)($row['status'] ?? 1)) $shown++;
        }
        $html = self::styles();
        $html .= '<div id="zenxProductVideos" class="zpv no-js" data-products-id="' . $productsId . '" data-security-token="' . $token . '">';
        $html .= '<h4>Product Videos</h4>';
        $html .= '<p class="zpv-sub">Add multiple videos to this product. Upload MP4/WebM files (up to ' . $maxMb . ' MB each, ' . self::MAX_FILES . ' at a time) or add YouTube/Vimeo links. Changes here save immediately; you do not need to save the whole product.</p>';
        $html .= '<div class="zpv-chips">';
        $html .= '<span class="zpv-chip" id="zpvChipTotal">Videos: ' . count($videos) . '</span>';
        $html .= '<span class="zpv-chip zpv-good" id="zpvChipShown">Shown: ' . $shown . '</span>';
        $html .= '<span class="zpv-chip' . (count($videos) - $shown > 0 ? ' zpv-bad' : '') . '" id="zpvChipHidden">Hidden: ' . (count($videos) - $shown) . '</span>';
        $html .= '<span class="zpv-chip">Upload limit: ' . $maxMb . ' MB each</span>';
        $html .= '</div>';
        $html .= '<div class="zenx-video-message" role="status" aria-live="polite"></div>';
        if ($productsId <= 0) {
            $html .= '<p class="alert alert-info">Save this new product first, then reopen it to add videos.</p></div>';
            return $html;
        }
        $html .= '<nav class="zpv-tabs" role="tablist" aria-label="Product Videos sections">';
        $html .= '<button type="button" class="zpv-tab active" data-zpv-tab="zpv-videos" role="tab" aria-selected="true">Videos (' . count($videos) . ')</button>';
        $html .= '<button type="button" class="zpv-tab" data-zpv-tab="zpv-upload" role="tab" aria-selected="false">Upload</button>';
        $html .= '<button type="button" class="zpv-tab" data-zpv-tab="zpv-link" role="tab" aria-selected="false">Add Link</button>';
        $html .= '<button type="button" class="zpv-tab" data-zpv-tab="zpv-help" role="tab" aria-selected="false">Help &amp; Settings</button>';
        $html .= '</nav>';

        // Videos tab: search + expand/collapse + one card per video.
        $html .= '<div class="zpv-panel active" id="zpv-videos">';
        $html .= '<div class="zpv-toolbar"><div class="zpv-grow"><label for="zpvSearch">Search this product\'s videos</label>';
        $html .= '<input type="search" id="zpvSearch" class="form-control" placeholder="Try: title, youtube, vimeo, upload, shown, hidden"></div>';
        $html .= '<div><button type="button" class="btn btn-default" id="zpvExpandAll">Expand all</button> ';
        $html .= '<button type="button" class="btn btn-default" id="zpvCollapseAll">Collapse all</button></div></div>';
        $html .= '<div class="zenx-video-list">' . self::renderList($productsId, $videos) . '</div>';
        $html .= '<p class="zpv-empty zpv-no-match" style="display:none">No videos match that search.</p>';
        $html .= '</div>';

        // Upload tab.
        $html .= '<div class="zpv-panel" id="zpv-upload">';
        $html .= '<details class="zpv-section" open><summary>Upload videos</summary><div class="zpv-rows">';
        $html .= '<div class="zpv-row"><div><label for="zenxVideoFiles">Video files (MP4 or WebM)</label>';
        $html .= '<div class="zpv-help">Up to ' . self::MAX_FILES . ' files at a time, ' . $maxMb . ' MB each.</div></div>';
        $html .= '<div><input id="zenxVideoFiles" class="form-control" type="file" name="zenx_video_files[]" accept="video/mp4,video/webm,.mp4,.webm" multiple></div></div>';
        $html .= '<div class="zpv-row"><div><label for="zenxVideoUploadTitle">Title for uploaded video(s)</label>';
        $html .= '<div class="zpv-help">Optional; the file name is used if blank. With several files the title gets 1, 2, 3 added.</div></div>';
        $html .= '<div><input id="zenxVideoUploadTitle" class="form-control" type="text" maxlength="255"></div></div>';
        $html .= '<div class="zpv-row"><div><label for="zenxVideoUploadPoster">Poster image for uploaded video(s)</label>';
        $html .= '<div class="zpv-help">Optional JPG/PNG/WebP shown before the video plays.</div></div>';
        $html .= '<div><input id="zenxVideoUploadPoster" class="form-control" type="file" accept="image/jpeg,image/png,image/webp"></div></div>';
        $html .= '</div></details>';
        $html .= '<div class="zpv-actions"><button type="button" class="btn btn-primary zenx-video-upload">Upload selected videos</button></div>';
        $html .= '</div>';

        // Add Link tab.
        $html .= '<div class="zpv-panel" id="zpv-link">';
        $html .= '<details class="zpv-section" open><summary>Add YouTube or Vimeo video</summary><div class="zpv-rows">';
        $html .= '<div class="zpv-row"><div><label for="zenxVideoUrl">Video URL</label>';
        $html .= '<div class="zpv-help">Paste a YouTube or Vimeo link.</div></div>';
        $html .= '<div><input id="zenxVideoUrl" class="form-control" type="url" placeholder="https://www.youtube.com/watch?v=... or https://vimeo.com/..."></div></div>';
        $html .= '<div class="zpv-row"><div><label for="zenxVideoUrlTitle">Title</label>';
        $html .= '<div class="zpv-help">Optional.</div></div>';
        $html .= '<div><input id="zenxVideoUrlTitle" class="form-control" type="text" maxlength="255"></div></div>';
        $html .= '<div class="zpv-row"><div><label for="zenxVideoUrlPoster">Poster image</label>';
        $html .= '<div class="zpv-help">Optional; the YouTube thumbnail is used automatically.</div></div>';
        $html .= '<div><input id="zenxVideoUrlPoster" class="form-control" type="file" accept="image/jpeg,image/png,image/webp"></div></div>';
        $html .= '</div></details>';
        $html .= '<div class="zpv-actions"><button type="button" class="btn btn-default zenx-video-add-url">Add video link</button></div>';
        $html .= '</div>';

        // Help & Settings tab (read-only; settings live in Configuration).
        $html .= '<div class="zpv-panel" id="zpv-help">';
        $html .= '<details class="zpv-section" open><summary>How it works</summary><div class="zpv-rows">';
        $html .= '<div class="zpv-row"><div><label>Save</label><div class="zpv-help">Every change here saves right away.</div></div>';
        $html .= '<div>Use <strong>Save</strong> on a video card after editing its title, sort order or Show tick. Uploads and links save when you press their button. You do not need to save the whole product.</div></div>';
        $html .= '<div class="zpv-row"><div><label>Order</label><div class="zpv-help">Lower sort numbers show first.</div></div>';
        $html .= '<div>Videos show in sort order, then oldest first. Untick <strong>Show</strong> and Save to hide one video without deleting it.</div></div>';
        $html .= '<div class="zpv-row"><div><label>Posters</label><div class="zpv-help">The picture shown before play.</div></div>';
        $html .= '<div>Replace a poster from its video card; it saves as soon as you pick the image. YouTube videos use their YouTube thumbnail when no poster is set.</div></div>';
        $html .= '</div></details>';
        $html .= '<details class="zpv-section" open><summary>Settings</summary><div class="zpv-rows">';
        $html .= '<div class="zpv-row"><div><label>Where settings live</label><div class="zpv-help">Nothing to set on this panel.</div></div>';
        $html .= '<div>Enable/disable in the catalog and the maximum upload size are under <strong>Configuration &gt; zenX Product Videos</strong>. Current upload limit: <span class="zpv-badge">' . $maxMb . ' MB</span></div></div>';
        $html .= '</div></details>';
        $html .= '</div>';

        $html .= '<div class="zpv-savebar"><span class="zpv-unsaved" id="zpvUnsaved">Unsaved changes</span>';
        $html .= '<span class="zpv-help">Changes save immediately: Save on a video card, Upload selected videos, or Add video link. Unsaved edits here are lost if you leave this page.</span></div>';
        $html .= '</div>';
        $html .= self::renderScript();
        return $html;
    }

    public static function renderList(int $productsId, ?array $videos = null): string
    {
        $videos = $videos ?? self::videos($productsId);
        if (!$videos) return '<p class="zpv-empty">No videos yet for this product. Use the Upload or Add Link tab.</p>';
        $html = '';
        foreach ($videos as $row) {
            $id = (int)$row['id'];
            $type = self::e($row['video_type'] ?: 'youtube');
            $title = (string)($row['title'] ?? '');
            $status = (int)($row['status'] ?? 1);
            $poster = self::posterUrl($row);
            $search = self::e(strtolower(trim($title . ' ' . ($row['video_type'] ?: 'youtube') . ' ' . ($row['original_filename'] ?? '') . ' ' . ($status ? 'shown show' : 'hidden hide'))));
            $html .= '<details class="zpv-card zpv-video-card" open data-video-id="' . $id . '" data-search="' . $search . '">';
            $html .= '<summary>';
            $html .= $poster !== ''
                ? '<img class="zpv-thumb" src="' . self::e($poster) . '" alt="">'
                : '<span class="zpv-no-thumb">No poster</span>';
            $html .= '<span class="zpv-video-head"><span class="zpv-video-title-text">' . self::e($title !== '' ? $title : strtoupper($type) . ' video') . '</span><br>';
            $html .= '<span class="zpv-badge">' . strtoupper($type) . '</span> ';
            $html .= '<span class="zpv-badge ' . ($status ? 'zpv-good' : 'zpv-bad') . '">' . ($status ? 'Shown' : 'Hidden') . '</span> ';
            $html .= '<span class="zpv-badge">Sort ' . (int)($row['sort_order'] ?? 0) . '</span></span>';
            $html .= '</summary>';
            $html .= '<div class="zpv-video-body"><div class="zpv-rows">';
            $html .= '<div class="zpv-row"><div><label>Title</label><div class="zpv-help">Shown with the video in the catalog.</div></div>';
            $html .= '<div><input class="form-control zenx-video-title" type="text" maxlength="255" value="' . self::e($title) . '" placeholder="Video title"></div></div>';
            $html .= '<div class="zpv-row"><div><label>Sort order</label><div class="zpv-help">Lower numbers show first.</div></div>';
            $html .= '<div><input class="form-control zenx-video-sort" type="number" step="1" value="' . (int)($row['sort_order'] ?? 0) . '"></div></div>';
            $html .= '<div class="zpv-row"><div><label>Show in catalog</label><div class="zpv-help">Untick and Save to hide without deleting.</div></div>';
            $html .= '<div><label><input class="zenx-video-status" type="checkbox" value="1"' . ($status ? ' checked' : '') . '> Show</label></div></div>';
            $html .= '<div class="zpv-row"><div><label>Poster image</label><div class="zpv-help">Picking a new poster saves it right away.</div></div>';
            $html .= '<div>' . ($poster !== '' ? '<img class="zpv-thumb" src="' . self::e($poster) . '" alt=""><br>' : '<span class="zpv-help">No poster</span><br>');
            $html .= '<label class="small">Replace poster <input class="zenx-video-poster-file" type="file" accept="image/jpeg,image/png,image/webp"></label></div></div>';
            $html .= '<div class="zpv-row"><div><label>Video</label><div class="zpv-help">Source of this video.</div></div>';
            $html .= '<div><span class="zpv-badge">' . strtoupper($type) . '</span> ';
            $html .= '<a href="' . self::e(self::previewUrl($row)) . '" target="_blank" rel="noopener">Preview</a>';
            if (!empty($row['original_filename'])) $html .= '<br><span class="small zpv-help">' . self::e($row['original_filename']) . '</span>';
            if (!empty($row['file_size'])) $html .= '<br><span class="small zpv-help">' . number_format((int)$row['file_size'] / 1048576, 2) . ' MB</span>';
            $html .= '</div></div>';
            $html .= '</div>';
            $html .= '<div class="zpv-actions"><button type="button" class="btn btn-primary zenx-video-save">Save</button>';
            $html .= '<button type="button" class="btn btn-danger zenx-video-delete">Delete</button></div>';
            $html .= '</div></details>';
        }
        return $html;
    }

    private static function renderScript(): string
    {
        return <<<'HTML'
<script>
(function () {
  var root = document.getElementById('zenxProductVideos');
  if (!root || root.dataset.bound) return;
  root.dataset.bound = '1';
  root.classList.remove('no-js');
  var endpoint = 'index.php?cmd=zenx_product_videos';
  var message = root.querySelector('.zenx-video-message');
  var unsaved = root.querySelector('#zpvUnsaved');
  var dirty = new Set();
  function refreshDirty() {
    dirty.forEach(function (el) { if (!el.isConnected) dirty.delete(el); });
    if (unsaved) unsaved.classList.toggle('on', dirty.size > 0);
  }
  function markDirty(el) { if (el) dirty.add(el); refreshDirty(); }
  function clearDirty(el) { if (el) dirty.delete(el); refreshDirty(); }
  window.addEventListener('beforeunload', function (e) {
    refreshDirty();
    if (dirty.size > 0) { e.preventDefault(); e.returnValue = ''; }
  });
  root.addEventListener('input', function (event) {
    if (event.target.id === 'zpvSearch') return;
    markDirty(event.target);
  });
  root.addEventListener('change', function (event) {
    if (event.target.classList.contains('zenx-video-poster-file')) return;
    markDirty(event.target);
  });
  root.addEventListener('keydown', function (event) {
    if (event.key === 'Enter' && event.target.matches('input')) event.preventDefault();
  });
  var tabs = root.querySelectorAll('.zpv-tab');
  function showTab(id) {
    tabs.forEach(function (t) {
      var on = t.getAttribute('data-zpv-tab') === id;
      t.classList.toggle('active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    root.querySelectorAll('.zpv-panel').forEach(function (p) { p.classList.toggle('active', p.id === id); });
  }
  tabs.forEach(function (t) {
    t.addEventListener('click', function () { showTab(t.getAttribute('data-zpv-tab')); });
  });
  var search = root.querySelector('#zpvSearch');
  function applySearch() {
    var q = search.value.trim().toLowerCase();
    var any = false;
    root.querySelectorAll('.zpv-video-card').forEach(function (card) {
      var hit = !q || (card.getAttribute('data-search') || '').indexOf(q) > -1;
      card.style.display = hit ? '' : 'none';
      if (hit) { any = true; if (q) card.open = true; }
    });
    var none = root.querySelector('.zpv-no-match');
    if (none) none.style.display = any ? 'none' : '';
  }
  if (search) search.addEventListener('input', applySearch);
  var expand = root.querySelector('#zpvExpandAll');
  var collapse = root.querySelector('#zpvCollapseAll');
  if (expand) expand.addEventListener('click', function () {
    root.querySelectorAll('.zpv-video-card').forEach(function (c) { c.open = true; });
  });
  if (collapse) collapse.addEventListener('click', function () {
    root.querySelectorAll('.zpv-video-card').forEach(function (c) { c.open = false; });
  });
  function show(text, ok) {
    message.innerHTML = '<div class="alert alert-' + (ok ? 'success' : 'danger') + '">' + text.replace(/[&<>"']/g, function (c) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c];
    }) + '</div>';
  }
  function send(form, button) {
    form.append('products_id', root.dataset.productsId);
    form.append('securityToken', root.dataset.securityToken);
    if (button) button.disabled = true;
    return fetch(endpoint, {method: 'POST', body: form, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
      .then(function (response) { return response.json(); })
      .then(function (data) {
        if (!data.success) throw new Error(data.message || 'Video update failed.');
        if (data.list_html) root.querySelector('.zenx-video-list').innerHTML = data.list_html;
        if (Array.isArray(data.videos)) {
          var shownCount = data.videos.filter(function (v) { return v.status; }).length;
          var chipTotal = root.querySelector('#zpvChipTotal');
          var chipShown = root.querySelector('#zpvChipShown');
          var chipHidden = root.querySelector('#zpvChipHidden');
          var tabCount = root.querySelector('#zpvTabCount');
          if (chipTotal) chipTotal.textContent = 'Videos: ' + data.videos.length;
          if (chipShown) chipShown.textContent = 'Shown: ' + shownCount;
          if (chipHidden) {
            chipHidden.textContent = 'Hidden: ' + (data.videos.length - shownCount);
            chipHidden.classList.toggle('zpv-bad', data.videos.length - shownCount > 0);
          }
          if (tabCount) tabCount.textContent = 'Videos (' + data.videos.length + ')';
        }
        applySearch();
        show(data.message || 'Saved.', true);
        refreshDirty();
        return data;
      })
      .catch(function (error) { show(error.message || 'Video update failed.', false); })
      .finally(function () { if (button) button.disabled = false; });
  }
  root.addEventListener('click', function (event) {
    var button = event.target.closest('button');
    if (!button || !root.contains(button)) return;
    var form = new FormData();
    if (button.classList.contains('zenx-video-upload')) {
      var files = root.querySelector('#zenxVideoFiles').files;
      if (!files.length) { show('Choose at least one MP4 or WebM file.', false); return; }
      form.append('action', 'upload');
      Array.prototype.forEach.call(files, function (file) { form.append('video_files[]', file); });
      form.append('title', root.querySelector('#zenxVideoUploadTitle').value);
      var poster = root.querySelector('#zenxVideoUploadPoster').files[0];
      if (poster) form.append('poster_file', poster);
      send(form, button).then(function (data) {
        root.querySelector('#zenxVideoFiles').value = '';
        root.querySelector('#zenxVideoUploadPoster').value = '';
        clearDirty(root.querySelector('#zenxVideoFiles'));
        clearDirty(root.querySelector('#zenxVideoUploadTitle'));
        clearDirty(root.querySelector('#zenxVideoUploadPoster'));
        if (data && data.success) showTab('zpv-videos');
      });
    } else if (button.classList.contains('zenx-video-add-url')) {
      form.append('action', 'add_url');
      form.append('video_url', root.querySelector('#zenxVideoUrl').value);
      form.append('title', root.querySelector('#zenxVideoUrlTitle').value);
      var urlPoster = root.querySelector('#zenxVideoUrlPoster').files[0];
      if (urlPoster) form.append('poster_file', urlPoster);
      send(form, button).then(function (data) {
        root.querySelector('#zenxVideoUrl').value = '';
        root.querySelector('#zenxVideoUrlTitle').value = '';
        root.querySelector('#zenxVideoUrlPoster').value = '';
        clearDirty(root.querySelector('#zenxVideoUrl'));
        clearDirty(root.querySelector('#zenxVideoUrlTitle'));
        clearDirty(root.querySelector('#zenxVideoUrlPoster'));
        if (data && data.success) showTab('zpv-videos');
      });
    } else if (button.classList.contains('zenx-video-save') || button.classList.contains('zenx-video-delete')) {
      var row = button.closest('[data-video-id]');
      form.append('video_id', row.dataset.videoId);
      if (button.classList.contains('zenx-video-delete')) {
        if (!window.confirm('Delete this product video?')) return;
        form.append('action', 'delete');
      } else {
        form.append('action', 'update');
        form.append('title', row.querySelector('.zenx-video-title').value);
        form.append('sort_order', row.querySelector('.zenx-video-sort').value);
        form.append('status', row.querySelector('.zenx-video-status').checked ? '1' : '0');
      }
      send(form, button);
    }
  });
  root.addEventListener('change', function (event) {
    if (!event.target.classList.contains('zenx-video-poster-file') || !event.target.files.length) return;
    var row = event.target.closest('[data-video-id]');
    var form = new FormData();
    form.append('action', 'poster');
    form.append('video_id', row.dataset.videoId);
    form.append('poster_file', event.target.files[0]);
    send(form, null);
  });
})();
</script>
HTML;
    }
}
