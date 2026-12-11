# zenX Product Videos — Instructions

Version v1.0.0 · Requires Zen Cart 2.2.0, 2.2.1 or 2.2.2 · Author: zenX

## What it does

Admin manager for multiple product videos: MP4/WebM uploads, YouTube/Vimeo links, titles, posters, ordering, and gallery slides. This package is the admin data manager only — see the note below about the storefront display.

## Requirements

Zen Cart 2.2.x only. **Storefront gallery display requires the zenX template** (or a template that reads the product videos tables this plugin creates). On any other template, the admin side works but shoppers will not see the videos unless your template is adapted to display them.

## Install

1. In your Zen Cart admin, go to **Modules > Plugin Manager**.
2. If the plugin is already listed, skip to step 4. Otherwise, upload the
   plugin folder (`JnsProductVideos`) into your store's
   `zc_plugins/` directory, keeping the version folder inside it
   (`zc_plugins/JnsProductVideos/v1.0.0/`).
3. In **Modules > Plugin Manager**, find the plugin in the list and click
   **Install**. The installer creates the tables and settings it needs.
4. If your admin profile does not see the new menu item, go to
   **Admin > Admins > Admin Profiles**, edit your profile, and tick the
   new page.
5. Test on a copy of your store first if you can, and take a backup
   (files + database) before installing any plugin.

## Uninstall

Go to **Modules > Plugin Manager**, select the plugin and click
**Uninstall**. Uninstalling removes the plugin's files from the store
and its admin pages. Check the plugin's own notes below for anything
it stores in the database that uninstalling does or does not remove.

## Configure

There are no settings to configure, except the maximum upload size, which is set by the `JNS_PRODUCT_VIDEOS_MAX_MB` configuration value if your installer created it. Video file size is also limited by your server's PHP upload limits.

## How to use it

1. Open the product videos manager in admin and pick the product.
2. Add a video: upload an MP4/WebM file, or paste a YouTube or Vimeo link, with a title and optional poster image.
3. Drag videos into the order you want them shown and save.

Day to day: add a manufacturer's video or your own demo video when a product has one, so shoppers can see the product in use.

## Notes and conflicts

Large video files are best hosted on YouTube or Vimeo and linked, rather than uploaded to your store. If your template does not show the videos, the data is still stored.
## Tested on a clean store

Test-installed Dec 11, 2026 on a fresh Zen Cart 2.2.2 store with only the demo catalog, with the zenX template installed. Same fix as Product Tabs: the Tools menu link originally answered `POST required` (HTTP 405); it now shows a short page pointing to the product edit page. Verified end to end: a YouTube link added from the product edit page shows in the product page gallery on the storefront.

---
*zenX plugin for Zen Cart. Install on a test copy of your store first, and keep a backup.*
