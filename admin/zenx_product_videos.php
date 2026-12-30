<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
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
    // Layout only (Jimmie style): tabs, cards/badges, search,
    // expand/collapse, dark/light. No settings are edited here.
    header('Content-Type: text/html; charset=utf-8');
    $zpvCounts = null;
    try {
        $zpvCounts = ZenxProductVideosManager::counts();
    } catch (Throwable $e) {
        $zpvCounts = null;
    }
    $zpvVersion = defined('PRODUCT_VIDEOS_VERSION') ? (string)PRODUCT_VIDEOS_VERSION : 'v1.0.5';
    $zpvEnabled = !defined('PRODUCT_VIDEOS_STATUS') || (string)PRODUCT_VIDEOS_STATUS === 'true';
    $zpvMaxMb = round(ZenxProductVideosManager::maxVideoBytes() / 1048576);
    $zpvE = static function ($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    };
    ?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<?php echo ZenxProductVideosManager::styles(); ?>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zpv no-js" id="zenxProductVideosAdmin">
<h1>zenX Product Videos</h1>
<p class="zpv-sub">Multiple videos per product: MP4/WebM uploads and YouTube/Vimeo links, with titles, poster images, sort order and show/hide. Videos are managed on each product's edit page.</p>
<div class="zpv-chips">
<span class="zpv-chip">Version: <?php echo $zpvE($zpvVersion); ?></span>
<?php if ($zpvCounts !== null) { ?>
<span class="zpv-chip">Videos: <?php echo (int)$zpvCounts['total']; ?></span>
<span class="zpv-chip zpv-good">Shown: <?php echo (int)$zpvCounts['shown']; ?></span>
<span class="zpv-chip">Products with videos: <?php echo (int)$zpvCounts['products']; ?></span>
<?php } ?>
<span class="zpv-chip <?php echo $zpvEnabled ? 'zpv-good' : 'zpv-bad'; ?>">Catalog: <?php echo $zpvEnabled ? 'ON' : 'OFF'; ?></span>
<span class="zpv-chip">Upload limit: <?php echo (int)$zpvMaxMb; ?> MB each</span>
</div>
<nav class="zpv-tabs" role="tablist" aria-label="Product Videos sections">
<button type="button" class="zpv-tab active" data-zpv-tab="zpv-overview" role="tab" aria-selected="true">Overview</button>
<button type="button" class="zpv-tab" data-zpv-tab="zpv-add" role="tab" aria-selected="false">Add Videos</button>
<button type="button" class="zpv-tab" data-zpv-tab="zpv-settings" role="tab" aria-selected="false">Settings &amp; Help</button>
</nav>
<div class="zpv-toolbar">
<div class="zpv-grow"><label for="zpvPageSearch">Search this page</label>
<input type="search" id="zpvPageSearch" class="form-control" placeholder="Try: upload, youtube, poster, sort, settings, limit"></div>
<div><button type="button" class="btn btn-default" id="zpvPageExpandAll">Expand all</button>
<button type="button" class="btn btn-default" id="zpvPageCollapseAll">Collapse all</button></div>
</div>

<div class="zpv-panel active" id="zpv-overview">
<details class="zpv-section" open><summary>Where videos are managed</summary><div class="zpv-rows">
<div class="zpv-row" data-search="product edit panel catalog categories"><div><label>Per product</label><div class="zpv-help">There is no central video list to edit here.</div></div>
<div>Go to <strong>Catalog &gt; Categories/Products</strong>, edit a product, then use the <strong>Product Videos</strong> panel: Videos / Upload / Add Link / Help &amp; Settings tabs.</div></div>
<div class="zpv-row" data-search="save immediately product"><div><label>Saving</label><div class="zpv-help">No need to save the whole product.</div></div>
<div>Changes in the panel save immediately: Save on a video card, Upload selected videos, or Add video link.</div></div>
</div></details>
<details class="zpv-section" open><summary>At a glance</summary><div class="zpv-rows">
<div class="zpv-row" data-search="count total shown products"><div><label>Videos</label><div class="zpv-help">Across the whole catalog.</div></div>
<div><?php if ($zpvCounts !== null) { ?><span class="zpv-badge"><?php echo (int)$zpvCounts['total']; ?> total</span> <span class="zpv-badge zpv-good"><?php echo (int)$zpvCounts['shown']; ?> shown</span> <span class="zpv-badge"><?php echo (int)$zpvCounts['products']; ?> products</span><?php } else { ?>Counts unavailable right now.<?php } ?></div></div>
<div class="zpv-row" data-search="catalog on off enable status"><div><label>Show in catalog</label><div class="zpv-help">Turning this off hides every video without deleting any.</div></div>
<div><span class="zpv-badge <?php echo $zpvEnabled ? 'zpv-good' : 'zpv-bad'; ?>"><?php echo $zpvEnabled ? 'ON' : 'OFF'; ?></span></div></div>
</div></details>
</div>

<div class="zpv-panel" id="zpv-add">
<details class="zpv-section" open><summary>Upload MP4/WebM files</summary><div class="zpv-rows">
<div class="zpv-row" data-search="upload mp4 webm files limit size"><div><label>Upload tab</label><div class="zpv-help">On the product edit page.</div></div>
<div>Pick up to <?php echo (int)ZenxProductVideosManager::MAX_FILES; ?> MP4/WebM files at a time, <?php echo (int)$zpvMaxMb; ?> MB each, with an optional title and poster image, then press <strong>Upload selected videos</strong>.</div></div>
</div></details>
<details class="zpv-section" open><summary>Add a YouTube or Vimeo link</summary><div class="zpv-rows">
<div class="zpv-row" data-search="youtube vimeo link url add"><div><label>Add Link tab</label><div class="zpv-help">On the product edit page.</div></div>
<div>Paste the YouTube or Vimeo URL, add an optional title and poster, then press <strong>Add video link</strong>. YouTube thumbnails are used automatically when no poster is set.</div></div>
<div class="zpv-row" data-search="poster image replace thumbnail"><div><label>Posters</label><div class="zpv-help">JPG, PNG or WebP.</div></div>
<div>Replace a poster from its video card on the Videos tab; picking the image saves it right away.</div></div>
<div class="zpv-row" data-search="sort order show hide delete"><div><label>Order, show/hide, delete</label><div class="zpv-help">Per video card.</div></div>
<div>Lower sort numbers show first. Untick <strong>Show</strong> and Save to hide a video without deleting it. Delete asks first.</div></div>
</div></details>
</div>

<div class="zpv-panel" id="zpv-settings">
<details class="zpv-section" open><summary>Settings</summary><div class="zpv-rows">
<div class="zpv-row" data-search="settings configuration enable catalog status"><div><label>Enable Product Videos in Catalog</label><div class="zpv-help">Read-only here.</div></div>
<div><span class="zpv-badge <?php echo $zpvEnabled ? 'zpv-good' : 'zpv-bad'; ?>"><?php echo $zpvEnabled ? 'true (ON)' : 'false (OFF)'; ?></span></div></div>
<div class="zpv-row" data-search="settings configuration maximum upload size mb limit"><div><label>Maximum Uploaded Product Video Size (MB)</label><div class="zpv-help">The PHP upload limits must be at least this large.</div></div>
<div><span class="zpv-badge"><?php echo (int)$zpvMaxMb; ?> MB</span></div></div>
<div class="zpv-row" data-search="settings configuration where edit change"><div><label>Where to change settings</label><div class="zpv-help">Nothing is saved from this page.</div></div>
<div><strong>Configuration &gt; zenX Product Videos</strong></div></div>
<div class="zpv-row" data-search="version plugin"><div><label>Version</label><div class="zpv-help">Set by the plugin, not editable.</div></div>
<div><span class="zpv-badge"><?php echo $zpvE($zpvVersion); ?></span></div></div>
</div></details>
<details class="zpv-section" open><summary>Help</summary><div class="zpv-rows">
<div class="zpv-row" data-search="new product save first reopen"><div><label>New product?</label><div class="zpv-help">Videos attach to a saved product.</div></div>
<div>Save the new product first, then reopen it to add videos.</div></div>
<div class="zpv-row" data-search="unsaved warning leave page edits lost"><div><label>Unsaved edits</label><div class="zpv-help">The panel warns before you leave.</div></div>
<div>If you edit a video card and leave without pressing Save, the panel shows an unsaved-changes warning.</div></div>
</div></details>
</div>

<div class="zpv-savebar"><span class="zpv-help">Read-only overview: add and edit videos on each product's edit page; change settings under Configuration &gt; zenX Product Videos.</span></div>
</div>
<script>
(function () {
  var root = document.getElementById('zenxProductVideosAdmin');
  if (!root) return;
  root.classList.remove('no-js');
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
  var search = root.querySelector('#zpvPageSearch');
  if (search) {
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase();
      if (q) {
        root.querySelectorAll('.zpv-panel').forEach(function (p) { p.classList.add('active'); });
      }
      root.querySelectorAll('.zpv-section').forEach(function (sec) {
        var any = false;
        sec.querySelectorAll('.zpv-row').forEach(function (row) {
          var hit = !q || ((row.getAttribute('data-search') || '') + ' ' + row.textContent.toLowerCase()).indexOf(q) > -1;
          row.style.display = hit ? '' : 'none';
          if (hit) any = true;
        });
        sec.style.display = any ? '' : 'none';
        if (q && any) sec.open = true;
      });
      if (!q) {
        var current = root.querySelector('.zpv-tab.active');
        if (current) showTab(current.getAttribute('data-zpv-tab'));
      }
    });
  }
  var expand = root.querySelector('#zpvPageExpandAll');
  var collapse = root.querySelector('#zpvPageCollapseAll');
  if (expand) expand.addEventListener('click', function () {
    root.querySelectorAll('.zpv-section').forEach(function (s) { s.open = true; });
  });
  if (collapse) collapse.addEventListener('click', function () {
    root.querySelectorAll('.zpv-section').forEach(function (s) { s.open = false; });
  });
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
    <?php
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
