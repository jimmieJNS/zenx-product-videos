# zenX Product Videos (v1.0.0)

Multiple videos per product from the admin product-edit page: MP4/WebM uploads (posters, titles, ordering) and YouTube/Vimeo links. Rendering on the product page is done by your template using the stored rows; this plugin provides the admin manager and data.

Requirements: Zen Cart 2.2.0–2.2.2, PHP 8.x. Encapsulated plugin — no core files are edited.

## Install

1. Back up your store files and database.
2. Unzip the package and copy the `JnsProductVideos` folder into your store so the plugin files sit at exactly `zc_plugins/JnsProductVideos/v1.0.0/` (i.e. `zc_plugins/JnsProductVideos/v1.0.0/manifest.php` must exist). Do not copy the `admin/` or `catalog/` folders into your store root — encapsulated plugins load from `zc_plugins/` only.
3. In Zen Cart admin go to **Modules > Plugin Manager**, find **zenX Product Videos** (v1.0.0), and click **Install**, then make sure it shows as enabled/installed.
4. Grant the plugin's admin page (if any) to other admin profiles under Admin Access if needed; the superuser profile is granted automatically.

## Configure

Configuration > Product Videos > Maximum Uploaded Product Video Size (MB) (`JNS_PRODUCT_VIDEOS_MAX_MB`, default 200). PHP `upload_max_filesize`/`post_max_size` must be at least that large. Uploads go to `images/product_videos/<products_id>/` (posters in `posters/`).

## Upgrade

1. Back up files and database.
2. Copy the new version folder alongside the old one (`zc_plugins/JnsProductVideos/<new-version>/`), then in **Modules > Plugin Manager** install/upgrade to the new version. Do not uninstall first — uninstalling removes settings (see below).
3. After Plugin Manager shows the new version installed, the old version folder may be deleted.
4. Reinstalling this same version (v1.0.0): replace the files in `zc_plugins/JnsProductVideos/v1.0.0/` and re-run Install in Plugin Manager if prompted; existing data and settings are preserved (installers are idempotent and never overwrite existing configuration values).

## Uninstall

In **Modules > Plugin Manager**, click **Uninstall** for zenX Product Videos, then optionally delete the `zc_plugins/JnsProductVideos/v1.0.0/` folder. No core files were edited, so nothing else needs reverting.

### Data retained on uninstall

`<DB_PREFIX>products_videos` table (all video rows), uploaded files under `images/product_videos/`, and the `Product Videos` configuration group. Only `JNS_PRODUCT_VIDEOS_MAX_MB` and the admin page registration are removed.

## Purge (delete retained data permanently)

Only do this after uninstalling, with a fresh database backup. In the SQL below replace `<DB_PREFIX>` with your store's table prefix from `includes/configure.php` (`DB_PREFIX`, often empty — then just remove the placeholder).

```sql
DROP TABLE IF EXISTS `<DB_PREFIX>products_videos`;
DELETE FROM `<DB_PREFIX>configuration` WHERE configuration_key = 'JNS_PRODUCT_VIDEOS_MAX_MB';
DELETE FROM `<DB_PREFIX>configuration_group` WHERE configuration_group_title = 'Product Videos';
```

Also remove any leftover admin-page rows if present: `DELETE FROM `<DB_PREFIX>admin_pages` WHERE page_key LIKE 'toolsJns%';` — only for this plugin's page key, and only if you are sure no other zenX plugin uses it.

## External services

YouTube and Vimeo only when an admin adds such a link: the storefront/template embeds or links `youtube.com`/`youtu.be`/`i.ytimg.com` thumbnails and `vimeo.com`/`player.vimeo.com` per the stored video; no API key and no server-side call to either service. Uploaded MP4/WebM files are served from your own store. No other external service.

## Notes

No core files are edited; the panel is added via the `NOTIFY_ADMIN_PRODUCT_COLLECT_INFO_EXTRA_INPUTS` notifier. Table name honors `DB_PREFIX`.

## License

GPL-2.0 — see LICENSE.
