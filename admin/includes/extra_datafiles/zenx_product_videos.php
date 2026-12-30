<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
define('FILENAME_ZENX_PRODUCT_VIDEOS', 'zenx_product_videos');
// Preserved configuration keys (see installer): expose zenx_ constant
// names aliasing the stored values so code reads the new names.
if (!defined('ZENX_PRODUCT_VIDEOS_MAX_MB') && defined('JNS_PRODUCT_VIDEOS_MAX_MB')) define('ZENX_PRODUCT_VIDEOS_MAX_MB', JNS_PRODUCT_VIDEOS_MAX_MB);
