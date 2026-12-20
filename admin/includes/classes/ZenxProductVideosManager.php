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

    public static function renderPanel(int $productsId): string
    {
        $token = self::e($_SESSION['securityToken'] ?? '');
        $maxMb = round(self::maxVideoBytes() / 1048576);
        $html = '<div id="zenxProductVideos" class="well" data-products-id="' . $productsId . '" data-security-token="' . $token . '">';
        $html .= '<h4 style="margin-top:0">Product Videos</h4>';
        $html .= '<p class="help-block">Add multiple videos to this product. Upload MP4/WebM files (up to ' . $maxMb . ' MB each, ' . self::MAX_FILES . ' at a time) or add YouTube/Vimeo links. Changes here save immediately; you do not need to save the whole product.</p>';
        $html .= '<div class="zenx-video-message" role="status" aria-live="polite"></div>';
        if ($productsId <= 0) {
            $html .= '<p class="alert alert-info">Save this new product first, then reopen it to add videos.</p></div>';
            return $html;
        }
        $html .= '<div class="zenx-video-list">' . self::renderList($productsId) . '</div>';
        $html .= '<hr><h5>Upload videos</h5>';
        $html .= '<div class="form-group"><label for="zenxVideoFiles">Video files (MP4 or WebM)</label>';
        $html .= '<input id="zenxVideoFiles" class="form-control" type="file" name="zenx_video_files[]" accept="video/mp4,video/webm,.mp4,.webm" multiple></div>';
        $html .= '<div class="form-group"><label for="zenxVideoUploadTitle">Title for uploaded video(s) <span class="text-muted">(optional; file name is used if blank)</span></label>';
        $html .= '<input id="zenxVideoUploadTitle" class="form-control" type="text" maxlength="255"></div>';
        $html .= '<div class="form-group"><label for="zenxVideoUploadPoster">Poster image for uploaded video(s) <span class="text-muted">(optional JPG/PNG/WebP)</span></label>';
        $html .= '<input id="zenxVideoUploadPoster" class="form-control" type="file" accept="image/jpeg,image/png,image/webp"></div>';
        $html .= '<button type="button" class="btn btn-primary zenx-video-upload">Upload selected videos</button>';
        $html .= '<hr><h5>Add YouTube or Vimeo video</h5>';
        $html .= '<div class="form-group"><label for="zenxVideoUrl">Video URL</label>';
        $html .= '<input id="zenxVideoUrl" class="form-control" type="url" placeholder="https://www.youtube.com/watch?v=... or https://vimeo.com/..."></div>';
        $html .= '<div class="form-group"><label for="zenxVideoUrlTitle">Title <span class="text-muted">(optional)</span></label>';
        $html .= '<input id="zenxVideoUrlTitle" class="form-control" type="text" maxlength="255"></div>';
        $html .= '<div class="form-group"><label for="zenxVideoUrlPoster">Poster image <span class="text-muted">(optional; YouTube thumbnail is used automatically)</span></label>';
        $html .= '<input id="zenxVideoUrlPoster" class="form-control" type="file" accept="image/jpeg,image/png,image/webp"></div>';
        $html .= '<button type="button" class="btn btn-default zenx-video-add-url">Add video link</button>';
        $html .= '</div>';
        $html .= self::renderScript();
        return $html;
    }

    public static function renderList(int $productsId): string
    {
        $videos = self::videos($productsId);
        if (!$videos) return '<p class="text-muted">No videos yet for this product.</p>';
        $html = '<div class="table-responsive"><table class="table table-condensed table-striped"><thead><tr>';
        $html .= '<th>Poster</th><th>Video</th><th>Title</th><th style="width:6rem">Sort</th><th>Show</th><th>Actions</th></tr></thead><tbody>';
        foreach ($videos as $row) {
            $id = (int)$row['id'];
            $type = self::e($row['video_type'] ?: 'youtube');
            $poster = self::posterUrl($row);
            $html .= '<tr data-video-id="' . $id . '">';
            $html .= '<td>' . ($poster !== '' ? '<img src="' . self::e($poster) . '" alt="" style="width:96px;height:64px;object-fit:cover;border-radius:4px">' : '<span class="text-muted">No poster</span>');
            $html .= '<div style="margin-top:.35rem"><label class="small">Replace poster <input class="zenx-video-poster-file" type="file" accept="image/jpeg,image/png,image/webp"></label></div></td>';
            $html .= '<td><strong>' . strtoupper($type) . '</strong><br><a href="' . self::e(self::previewUrl($row)) . '" target="_blank" rel="noopener">Preview</a>';
            if (!empty($row['original_filename'])) $html .= '<br><span class="small text-muted">' . self::e($row['original_filename']) . '</span>';
            if (!empty($row['file_size'])) $html .= '<br><span class="small text-muted">' . number_format((int)$row['file_size'] / 1048576, 2) . ' MB</span>';
            $html .= '</td>';
            $html .= '<td><input class="form-control zenx-video-title" type="text" maxlength="255" value="' . self::e($row['title'] ?? '') . '" placeholder="Video title"></td>';
            $html .= '<td><input class="form-control zenx-video-sort" type="number" step="1" value="' . (int)($row['sort_order'] ?? 0) . '"></td>';
            $html .= '<td><label><input class="zenx-video-status" type="checkbox" value="1"' . ((int)($row['status'] ?? 1) ? ' checked' : '') . '> Show</label></td>';
            $html .= '<td><button type="button" class="btn btn-xs btn-primary zenx-video-save">Save</button> ';
            $html .= '<button type="button" class="btn btn-xs btn-danger zenx-video-delete">Delete</button></td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    private static function renderScript(): string
    {
        return <<<'HTML'
<script>
(function () {
  var root = document.getElementById('zenxProductVideos');
  if (!root || root.dataset.bound) return;
  root.dataset.bound = '1';
  var endpoint = 'index.php?cmd=zenx_product_videos';
  var message = root.querySelector('.zenx-video-message');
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
        show(data.message || 'Saved.', true);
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
      send(form, button).then(function () {
        root.querySelector('#zenxVideoFiles').value = '';
        root.querySelector('#zenxVideoUploadPoster').value = '';
      });
    } else if (button.classList.contains('zenx-video-add-url')) {
      form.append('action', 'add_url');
      form.append('video_url', root.querySelector('#zenxVideoUrl').value);
      form.append('title', root.querySelector('#zenxVideoUrlTitle').value);
      var urlPoster = root.querySelector('#zenxVideoUrlPoster').files[0];
      if (urlPoster) form.append('poster_file', urlPoster);
      send(form, button).then(function () {
        root.querySelector('#zenxVideoUrl').value = '';
        root.querySelector('#zenxVideoUrlTitle').value = '';
        root.querySelector('#zenxVideoUrlPoster').value = '';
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
