# zenX Product Videos v1.0.3

Multiple product videos for Zen Cart 2.2.x: MP4/WebM uploads and
YouTube/Vimeo links per product, with titles, poster images, sort
order, status and gallery slides, managed from the admin product edit
page.

Encapsulated plugin, no core file changes. Data lives in the
`zenx_products_videos` table. Settings are under
Configuration > zenX Product Videos (enable/disable in catalog and
maximum uploaded video size in MB; the PHP upload limits must be at
least that large).

## Install

1. Copy `ZenxProductVideos` into `zc_plugins/` so the plugin lives at
   `zc_plugins/ZenxProductVideos/v1.0.3/`.
2. Admin > Modules > Plugin Manager > install **zenX Product Videos**.
3. Edit a product in admin to add videos; changes save immediately.

## Upgrading from v1.0.2 or earlier (plugin renamed in v1.0.3)

v1.0.3 ships under the new plugin folder `ZenxProductVideos` (earlier releases used a different folder name). Upload `zc_plugins/ZenxProductVideos/v1.0.3/`, then install it in Admin > Modules > Plugin Manager. The installer migrates the old registration automatically: the old plugin entry and admin page are removed, admin-profile access moves to the new zenX Product Videos page, and stored setting helpers are rewritten to the new names. Configuration keys, tables, settings and data are unchanged, so no setup is lost. The stored configuration keys (including the maximum upload size) and the `zenx_products_videos` data are unchanged. After the new version shows as installed and enabled, delete the old plugin folder from `zc_plugins/`.
