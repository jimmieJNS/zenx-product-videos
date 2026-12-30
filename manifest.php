<?php
/**
 * @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE
 */
return [
    'pluginVersion' => 'v1.0.6',
    'pluginName' => 'zenX Product Videos',
    'pluginDescription' => 'Multiple product videos: MP4/WebM uploads, YouTube/Vimeo links, titles, posters, ordering, and gallery slides.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.6 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error); uninstall configuration-group cleanup. v1.0.5 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility (PHP 8.0 or later; Zen Cart 2.2.x itself requires PHP 8.2+). Installer no longer requires the ScriptedInstallHelpers added in 2.0.1 / changed in 2.1.0, and executeUpgrade signature matches the 2.0.x parent class. No settings, data or feature changes. v1.0.4 2026-12-21: admin layout only, same style as the other zenX modules - product-edit panel and Tools page get sticky big tabs (Videos / Upload / Add Link / Help & Settings on the panel; Overview / Add Videos / Settings & Help on the Tools page) each its own page, collapsible sections and one card per video with labels/help left and fields right, video/page search, expand/collapse, sticky save bar with unsaved-changes warning, count chips and status badges, dark/light readable. No configuration, data, handlers, fields or video behavior changes. v1.0.3 2026-12-17: plugin folder and internal names renamed to zenX (ZenxProductVideos folder, zenx_* classes/functions/admin page/CSS/JS/session/language names), with installer migration from the pre-rename registration, admin page and stored setting helpers - configuration keys, tables, settings and data unchanged, delete the old plugin folder after installing; v1.0.2 2026-12-17: restore zen_cfg_product_videos_version_display() so Configuration > zenX Product Videos renders (legacy set_function fataled, page empty); installer repairs/creates version+status settings and honours the status toggle in the catalog. v1.0.1 2026-12-17: database tables renamed to zenx_ prefix (installer migrates legacy table names preserving data; uninstall/purge lists zenx_ tables only). v1.0.0 initial release 2026-12-09',
    'pluginGroups' => [],
];
