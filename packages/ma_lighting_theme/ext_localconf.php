<?php

declare(strict_types=1);

use MaLighting\MaLightingTheme\Form\RequirePrivateUploadFolder;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// Backend: lets the form plugin list EXT:ma_lighting_theme forms so editors can override finisher options (e.g. the recipient)
ExtensionManagementUtility::addTypoScriptSetup('
module.tx_form.settings.yamlConfigurations {
    100 = EXT:ma_lighting_theme/Configuration/Form/FormSetup.yaml
}
');

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form']['afterSubmit'][1796515200] = RequirePrivateUploadFolder::class;
