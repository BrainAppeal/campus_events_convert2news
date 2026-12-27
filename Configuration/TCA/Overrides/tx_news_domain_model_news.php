<?php

use BrainAppeal\CampusEventsConnector\Utility\TCAUtility;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * campus_events_convert2news comes with ABSOLUTELY NO WARRANTY
 * See the GNU GeneralPublic License for more details.
 * https://www.gnu.org/licenses/gpl-2.0
 *
 * Copyright (C) 2026 Brain Appeal GmbH
 *
 * @copyright 2019 Brain Appeal GmbH (www.brain-appeal.com)
 * @license   GPL-2 (www.gnu.org/licenses/gpl-2.0)
 * @link      https://www.campus-events.com/
 */
defined('TYPO3') || die();
/**
 * Add extra fields
 */
$importColumns = TCAUtility::getImportFieldConfiguration();
// The converter identifies its news records by the import source. Without this column neither the DataHandler nor Extbase
// store the value, so that every conversion would create new records instead of updating the existing ones
$importColumns['ce_import_source'] = [
    'config' => [
        'type' => 'passthrough',
    ],
];
ExtensionManagementUtility::addTCAcolumns('tx_news_domain_model_news', $importColumns);
