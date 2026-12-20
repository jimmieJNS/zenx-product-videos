<?php
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
/** Adds the multiple-video manager to the admin product edit page. */
if (!defined('IS_ADMIN_FLAG')) { die('Illegal Access'); }

class zcObserverZenxProductVideos extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_PRODUCT_COLLECT_INFO_EXTRA_INPUTS']);
    }

    public function update(&$class, $eventID, $pInfo, &$extraProductInputs)
    {
        if ($eventID !== 'NOTIFY_ADMIN_PRODUCT_COLLECT_INFO_EXTRA_INPUTS') return;
        require_once dirname(__DIR__) . '/ZenxProductVideosManager.php';
        $productsId = isset($pInfo->products_id) ? (int)$pInfo->products_id : 0;
        $extraProductInputs[] = [
            'label' => [
                'text' => 'Product Videos:',
                'field_name' => 'zenxVideoFiles',
            ],
            'input' => ZenxProductVideosManager::renderPanel($productsId),
        ];
    }
}
