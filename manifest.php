<?php
/**
 * @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE
 */
return [
    'pluginVersion' => 'v1.0.3',
    'pluginName' => 'zenX Product Videos',
    'pluginDescription' => 'Multiple product videos: MP4/WebM uploads, YouTube/Vimeo links, titles, posters, ordering, and gallery slides.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v220', 'v221', 'v222'],
    'changelog' => 'v1.0.3 2026-12-17: plugin folder and internal names renamed to zenX (ZenxProductVideos folder, zenx_* classes/functions/admin page/CSS/JS/session/language names), with installer migration from the pre-rename registration, admin page and stored setting helpers - configuration keys, tables, settings and data unchanged, delete the old plugin folder after installing; v1.0.2 2026-12-17: restore zen_cfg_product_videos_version_display() so Configuration > zenX Product Videos renders (legacy set_function fataled, page empty); installer repairs/creates version+status settings and honours the status toggle in the catalog. v1.0.1 2026-12-17: database tables renamed to zenx_ prefix (installer migrates legacy table names preserving data; uninstall/purge lists zenx_ tables only). v1.0.0 initial release 2026-12-09',
    'pluginGroups' => [],
];
