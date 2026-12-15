<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/admin/includes/classes/JnsProductVideosManager.php';
        JnsProductVideosManager::ensureSchema();

        // Resolve the configuration group by title so a preferred id already
        // used by another plugin on a vanilla store is never hijacked.
        $groupId = 0;
        $check = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'Product Videos' LIMIT 1");
        if (!$check->EOF) {
            $groupId = (int)$check->fields['configuration_group_id'];
        } else {
            $idCheck = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
                . " WHERE configuration_group_id = 61 LIMIT 1");
            if ($idCheck->EOF) {
                $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP
                    . " (configuration_group_id, configuration_group_title, configuration_group_description, sort_order, visible)"
                    . " VALUES (61, 'Product Videos', 'Product video settings', 61, 1)");
                $groupId = 61;
            } else {
                $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP
                    . " (configuration_group_title, configuration_group_description, sort_order, visible)"
                    . " VALUES ('Product Videos', 'Product video settings', 61, 1)");
                $groupId = (int)$db->Insert_ID();
            }
        }
        $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP . " SET visible = 1 WHERE configuration_group_id = " . $groupId);
        $this->addConfigurationKey('JNS_PRODUCT_VIDEOS_MAX_MB', [
            'configuration_title' => 'Maximum Uploaded Product Video Size (MB)',
            'configuration_value' => '200',
            'configuration_description' => 'Maximum size for each MP4/WebM product video uploaded from the product edit page. The PHP upload limits must be at least this large.',
            'configuration_group_id' => $groupId,
            'sort_order' => 30,
        ]);

        // Hidden endpoint page used by the product-edit video manager.
        zen_deregister_admin_pages(['toolsJnsProductVideos']);
        zen_register_admin_page('toolsJnsProductVideos', 'BOX_TOOLS_JNS_PRODUCT_VIDEOS',
            'FILENAME_JNS_PRODUCT_VIDEOS', '', 'tools', 'N', 16);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key) VALUES (1, 'toolsJnsProductVideos')");
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key)
            SELECT DISTINCT profile_id, 'toolsJnsProductVideos' FROM " . TABLE_ADMIN_PAGES_TO_PROFILES . "
            WHERE page_key IN ('toolsJnsTemplateSettings', 'configProductVideos', 'categoriesProductListing', 'product')");
        parent::executeInstall();
    }

    protected function executeUninstall()
    {
        // Keep products_videos data and uploaded files on uninstall so the
        // existing video mappings can never be lost by removing the UI.
        zen_deregister_admin_pages(['toolsJnsProductVideos']);
        $this->deleteConfigurationKeys(['JNS_PRODUCT_VIDEOS_MAX_MB']);
        parent::executeUninstall();
    }
}
