<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys)
     *  arrived in Zen Cart 2.0.1; on 2.0.0 do the same work directly. */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $exists = $db->Execute("SELECT configuration_id FROM " . $configTable
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform($configTable, $data);
    }

    private function zenxDeleteConfigurationKeys(array $keys): void
    {
        if (method_exists($this, 'deleteConfigurationKeys')) {
            $this->deleteConfigurationKeys($keys);
            return;
        }
        if (empty($keys)) return;
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $list = implode("','", array_map(static fn ($v) => $db->prepare_input((string)$v), $keys));
        $db->Execute("DELETE FROM " . $configTable
            . " WHERE configuration_key IN ('" . $list . "')");
    }

    /** Rename legacy (pre-zenx_) tables to zenx_ names, preserving data.
     *  Runs on install/upgrade before schema creation. If both legacy and
     *  zenx_ tables exist, nothing is renamed or dropped. */
    private function zenxRenameLegacyTables(): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $map = ['products_videos' => 'zenx_products_videos'];
        $exists = function (string $t) use ($db): bool {
            $r = $db->Execute("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . zen_db_input($t) . "'");
            return (int)$r->fields['c'] > 0;
        };
        foreach ($map as $legacy => $new) {
            foreach (array_unique([$prefix . $legacy, $legacy]) as $from) {
                $to = $prefix . $new;
                if ($from !== $to && $exists($from) && !$exists($to) && !$exists($new)) {
                    $db->Execute("RENAME TABLE `" . $from . "` TO `" . $to . "`");
                    break;
                }
            }
        }
    }


    /** Ensure Configuration group 61 and its settings exist and are
     *  renderable. The legacy Product Videos rows (version/status) are
     *  preserved; the version row's set_function points at
     *  zen_cfg_product_videos_version_display(), defined in this
     *  plugin's admin extra_functions (its absence fataled the whole
     *  configuration page). */
    private function zenxEnsureSettings(): void
    {
        global $db;
        $check = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP . " WHERE configuration_group_id = 61");
        if ($check->EOF) {
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP . "
                (configuration_group_id, configuration_group_title, configuration_group_description, sort_order, visible)
                VALUES (61, 'zenX Product Videos', 'zenX Product Videos settings', 61, 1)");
        } else {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP . "
                SET configuration_group_title = 'zenX Product Videos', visible = 1
                WHERE configuration_group_id = 61");
        }
        $this->zenxAddConfigurationKey('PRODUCT_VIDEOS_VERSION', [
            'configuration_title' => 'Product Videos Version',
            'configuration_value' => 'v1.0.6',
            'configuration_description' => 'zenX Product Videos plugin version (set by the plugin, not editable).',
            'configuration_group_id' => 61,
            'sort_order' => 0,
            'set_function' => 'zen_cfg_product_videos_version_display(',
        ]);
        $this->zenxAddConfigurationKey('PRODUCT_VIDEOS_STATUS', [
            'configuration_title' => 'Enable Product Videos in Catalog',
            'configuration_value' => 'true',
            'configuration_description' => 'Show product videos in the catalog gallery. Set to false to hide all product videos without deleting them.',
            'configuration_group_id' => 61,
            'sort_order' => 1,
            'set_function' => "zen_cfg_select_option(array('true', 'false'), ",
        ]);
        $this->zenxAddConfigurationKey('ZENX_PRODUCT_VIDEOS_MAX_MB', [
            'configuration_title' => 'Maximum Uploaded Product Video Size (MB)',
            'configuration_value' => '200',
            'configuration_description' => 'Maximum size for each MP4/WebM product video uploaded from the product edit page. The PHP upload limits must be at least this large.',
            'configuration_group_id' => 61,
            'sort_order' => 30,
        ]);
        // Repair legacy rows in place (addConfigurationKey does not
        // overwrite existing keys): current version + renderable
        // set_functions, preserving the admin's status choice.
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . "
            SET configuration_value = 'v1.0.6',
                set_function = 'zen_cfg_product_videos_version_display(',
                configuration_group_id = 61, sort_order = 0
            WHERE configuration_key = 'PRODUCT_VIDEOS_VERSION'");
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . "
            SET set_function = 'zen_cfg_select_option(array(''true'', ''false''), ',
                configuration_group_id = 61, sort_order = 1
            WHERE configuration_key = 'PRODUCT_VIDEOS_STATUS'");
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . "
            SET configuration_group_id = 61, sort_order = 30
            WHERE configuration_key = 'ZENX_PRODUCT_VIDEOS_MAX_MB'");
        // Carry a pre-rename JNS_ value into the zenX key, then remove it.
        $legacyMaxMb = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = 'JNS_PRODUCT_VIDEOS_MAX_MB'");
        if (!$legacyMaxMb->EOF) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION
                . " SET configuration_value = '" . zen_db_input($legacyMaxMb->fields['configuration_value']) . "'"
                . " WHERE configuration_key = 'ZENX_PRODUCT_VIDEOS_MAX_MB'");
            $db->Execute("DELETE FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = 'JNS_PRODUCT_VIDEOS_MAX_MB'");
        }
    }

    /**
     * v1.0.3 rename migration. Releases up to v1.0.2 shipped under
     * the legacy plugin folder/identity named in $legacy below;
     * v1.0.3 ships as ZenxProductVideos with zenx_* names throughout.
     * Configuration keys, tables and stored data did not change, so
     * all merchant settings and data carry over untouched. This
     * removes the legacy plugin registration and admin page(s),
     * moves admin-profile access to the new page key, and rewrites
     * any stored set_function strings that named renamed helpers.
     * The legacy strings in this one method are the only place the
     * old identity remains in the package, and they exist solely to
     * find and migrate it. After installing v1.0.3 the old plugin
     * folder can be deleted.
     */
    private function migrateRenamedPlugin(): void
    {
        global $db;
        $legacy = [
            'unique_key' => 'JnsProductVideos',
            'page_keys' => ['toolsJnsProductVideos'],
            'set_function' => ['jns_video_json' => 'zenx_video_json'],
        ];
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $tableExists = static function (string $table) use ($db): bool {
            $row = $db->Execute(
                "SELECT TABLE_NAME FROM information_schema.TABLES" .
                " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" .
                zen_db_input($table) . "' LIMIT 1"
            );
            return !$row->EOF;
        };
        $pluginTable = defined('TABLE_PLUGIN_CONTROL')
            ? TABLE_PLUGIN_CONTROL : $prefix . 'plugin_control';
        if ($tableExists($pluginTable)) {
            $db->Execute(
                "DELETE FROM " . $pluginTable .
                " WHERE unique_key = '" . zen_db_input($legacy['unique_key']) . "'"
            );
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
            ? TABLE_ADMIN_PAGES_TO_PROFILES : $prefix . 'admin_pages_to_profiles';
        foreach ($legacy['page_keys'] as $legacyPage) {
            if ($tableExists($profilesTable)) {
                $db->Execute(
                    "INSERT IGNORE INTO " . $profilesTable . " (profile_id, page_key)" .
                    " SELECT profile_id, 'toolsZenxProductVideos' FROM " . $profilesTable .
                    " WHERE page_key = '" . zen_db_input($legacyPage) . "'"
                );
                $db->Execute(
                    "DELETE FROM " . $profilesTable .
                    " WHERE page_key = '" . zen_db_input($legacyPage) . "'"
                );
            }
        }
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages($legacy['page_keys']);
        }
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION : $prefix . 'configuration';
        if ($tableExists($configTable)) {
            foreach ($legacy['set_function'] as $oldFn => $newFn) {
                $db->Execute(
                    "UPDATE " . $configTable .
                    " SET set_function = REPLACE(set_function, '" .
                    zen_db_input($oldFn) . "', '" . zen_db_input($newFn) . "')" .
                    " WHERE set_function LIKE '%" . zen_db_input($oldFn) . "%'"
                );
            }
        }
    }

    private function registerRenamedAdminPage(): void
    {
        global $db;
        zen_deregister_admin_pages(['toolsZenxProductVideos']);
        zen_register_admin_page('toolsZenxProductVideos', 'BOX_TOOLS_ZENX_PRODUCT_VIDEOS',
            'FILENAME_ZENX_PRODUCT_VIDEOS', '', 'tools', 'N', 16);
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
            ? TABLE_ADMIN_PAGES_TO_PROFILES
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'admin_pages_to_profiles';
        $db->Execute("INSERT IGNORE INTO " . $profilesTable .
            " (profile_id, page_key) VALUES (1, 'toolsZenxProductVideos')");
    }

    protected function executeInstall()
    {
        $this->migrateRenamedPlugin();
        $this->zenxRenameLegacyTables();
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/admin/includes/classes/ZenxProductVideosManager.php';
        ZenxProductVideosManager::ensureSchema();

        $this->zenxEnsureSettings();

        // Hidden endpoint page used by the product-edit video manager.
        zen_deregister_admin_pages(['toolsZenxProductVideos']);
        zen_register_admin_page('toolsZenxProductVideos', 'BOX_TOOLS_ZENX_PRODUCT_VIDEOS',
            'FILENAME_ZENX_PRODUCT_VIDEOS', '', 'tools', 'N', 16);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key)
            SELECT DISTINCT profile_id, 'toolsZenxProductVideos' FROM " . TABLE_ADMIN_PAGES_TO_PROFILES . "
            WHERE page_key IN ('toolsZenxTemplateSettings', 'toolsJnsTemplateSettings', 'configProductVideos', 'categoriesProductListing', 'product')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion = null)
    {
        $this->migrateRenamedPlugin();
        $this->registerRenamedAdminPage();
        $this->zenxRenameLegacyTables();
        $this->zenxEnsureSettings();
        parent::executeUpgrade($oldVersion);
    }
    /** Remove this plugin's Configuration section once its keys are
     *  gone. Only deletes the group row when no configuration rows
     *  remain in it, so a shared group (e.g. the common "zenX"
     *  group) survives while another plugin still uses it. */
    private function zenxDeleteEmptyConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION : $prefix . 'configuration';
        $db->Execute("DELETE FROM " . $groupTable
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'"
            . " AND NOT EXISTS (SELECT 1 FROM " . $configTable
            . " WHERE " . $configTable . ".configuration_group_id = "
            . $groupTable . ".configuration_group_id)");
    }

    /** Hide this plugin's Configuration section on uninstall while
     *  keeping its setting values for a reinstall (documented in
     *  README/INSTRUCTIONS, with purge SQL there). */
    private function zenxHideConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $db->Execute("UPDATE " . $groupTable . " SET visible = 0"
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'");
    }



    protected function executeUninstall()
    {
        // Keep zenx_products_videos data and uploaded files on uninstall so the
        // legacy 339 YouTube mappings can never be lost by removing the UI.
        zen_deregister_admin_pages(['toolsZenxProductVideos']);
        $this->zenxDeleteConfigurationKeys(['ZENX_PRODUCT_VIDEOS_MAX_MB', 'JNS_PRODUCT_VIDEOS_MAX_MB',
            'PRODUCT_VIDEOS_VERSION', 'PRODUCT_VIDEOS_STATUS']);
        $this->zenxDeleteEmptyConfigurationGroup('zenX Product Videos');
        parent::executeUninstall();
    }
}
