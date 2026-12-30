# zenX Product Videos — Instructions

## Install

Copy `ZenxProductVideos` into `zc_plugins/`, then install it in
Admin > Modules > Plugin Manager. The installer creates/repairs the
`zenx_products_videos` table (migrating the legacy table name,
preserving data), ensures the Configuration > zenX Product Videos
settings exist and render, and grants the hidden product-edit endpoint
page to the profiles that can already edit products.

## Use

On the admin product edit page, use the Product Videos panel tabs:
Videos (search, expand/collapse, one card per video), Upload
(MP4/WebM files, up to 10 at a time, size limit from
Configuration > zenX Product Videos), Add Link (YouTube/Vimeo), and
Help & Settings. Set title, sort order, poster and Show status per
video card; changes save immediately, no need to save the whole
product, and the sticky save bar warns about unsaved edits.
Tools > zenX Product Videos is a read-only overview (Overview /
Add Videos / Settings & Help tabs). Turning off "Enable Product
Videos in Catalog" hides videos storefront-wide without deleting
them.

## Uninstall

Admin > Modules > Plugin Manager > uninstall. Video data and uploaded
files are kept on uninstall. For complete removal, drop the
`zenx_products_videos` table, delete the uploaded video/poster files,
then delete `zc_plugins/ZenxProductVideos/`.

## Upgrading from v1.0.3

v1.0.4 is an admin-layout-only release (tabs, cards/badges, search,
expand/collapse, sticky save bar with unsaved warning, dark/light).
Upload `zc_plugins/ZenxProductVideos/v1.0.6/`, upgrade in
Admin > Modules > Plugin Manager, then delete the old v1.0.3
folder. Configuration, settings and video data are unchanged.

## Upgrading from v1.0.2 or earlier (plugin renamed in v1.0.3)

v1.0.3 ships under the new plugin folder `ZenxProductVideos` (earlier releases used a different folder name). Upload `zc_plugins/ZenxProductVideos/v1.0.3/`, then install it in Admin > Modules > Plugin Manager. The installer migrates the old registration automatically: the old plugin entry and admin page are removed, admin-profile access moves to the new zenX Product Videos page, and stored setting helpers are rewritten to the new names. Configuration keys, tables, settings and data are unchanged, so no setup is lost. The stored configuration keys (including the maximum upload size) and the `zenx_products_videos` data are unchanged. After the new version shows as installed and enabled, delete the old plugin folder from `zc_plugins/`.

## Compatibility and changelog

- **v1.0.5 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer compatibility for Zen Cart 2.0.0/2.0.1 (ScriptedInstallHelpers arrived in 2.0.1 and the configuration-group signature changed in 2.1.0). No settings, data or feature changes.


## v1.0.6 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
