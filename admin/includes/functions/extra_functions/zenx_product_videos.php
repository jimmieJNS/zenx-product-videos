<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Product Videos — admin setting helpers.
 * @license GNU General Public License v2.0
 */

/**
 * Read-only display for the PRODUCT_VIDEOS_VERSION setting.
 * The legacy Product Videos module defined this function; when that
 * module was removed the stored set_function fataled and the whole
 * Configuration > zenX Product Videos page rendered empty.
 * The stored value rides along in a hidden field so saving the
 * settings page never blanks the version.
 */
function zen_cfg_product_videos_version_display($value, $key = '')
{
    $name = ($key !== '' && $key !== null) ? 'configuration[' . $key . ']' : 'configuration_value';
    return '<input type="hidden" name="' . htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8')
        . '" value="' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '">'
        . '<strong>' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '</strong>'
        . ' <span class="text-muted">(zenX Product Videos — set by the plugin, not editable)</span>';
}
