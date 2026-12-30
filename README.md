# zenX Product Videos v1.0.5

Multiple product videos for Zen Cart 2.0.0 through 2.2.3: MP4/WebM uploads and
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
   `zc_plugins/ZenxProductVideos/v1.0.6/`.
2. Admin > Modules > Plugin Manager > install **zenX Product Videos**.
3. Edit a product in admin to add videos; changes save immediately.

## Admin layout (v1.0.4)

Layout only, same style as the other zenX modules. The product-edit
panel has sticky tabs (Videos / Upload / Add Link / Help & Settings),
one collapsible card per video with labels/help left and fields
right, video search, expand/collapse, a sticky save bar with an
unsaved-changes warning, count chips and status badges, dark/light
readable. The Tools > zenX Product Videos page is a read-only
overview with Overview / Add Videos / Settings & Help tabs, search
and expand/collapse. No configuration, data, handlers, fields or
video behavior changed.

## Upgrading from v1.0.3

Upload `zc_plugins/ZenxProductVideos/v1.0.6/`, then upgrade in
Admin > Modules > Plugin Manager. Settings and video data are
unchanged; delete the old v1.0.3 folder after upgrading.

## Upgrading from v1.0.2 or earlier (plugin renamed in v1.0.3)

v1.0.3 ships under the new plugin folder `ZenxProductVideos` (earlier releases used a different folder name). Upload `zc_plugins/ZenxProductVideos/v1.0.6/`, then install it in Admin > Modules > Plugin Manager. The installer migrates the old registration automatically: the old plugin entry and admin page are removed, admin-profile access moves to the new zenX Product Videos page, and stored setting helpers are rewritten to the new names. Configuration keys, tables, settings and data are unchanged, so no setup is lost. The stored configuration keys (including the maximum upload size) and the `zenx_products_videos` data are unchanged. After the new version shows as installed and enabled, delete the old plugin folder from `zc_plugins/`.

## Compatibility and changelog

- **v1.0.5 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer compatibility for Zen Cart 2.0.0/2.0.1 (ScriptedInstallHelpers arrived in 2.0.1 and the configuration-group signature changed in 2.1.0). No settings, data or feature changes.


## v1.0.6 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
