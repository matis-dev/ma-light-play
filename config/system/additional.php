<?php

declare(strict_types=1);

$dbHost = getenv('DB_HOST') ?: 'db';
$dbPort = (int)(getenv('DB_PORT') ?: 3306);
$dbName = getenv('DB_NAME') ?: 'typo3';
$dbUser = getenv('DB_USER') ?: 'typo3';
$dbPassword = getenv('DB_PASSWORD') ?: '';

$GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default'] = array_replace(
    $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default'] ?? [],
    [
        'host' => $dbHost,
        'port' => $dbPort,
        'dbname' => $dbName,
        'user' => $dbUser,
        'password' => $dbPassword,
    ]
);

if ($encryptionKey = getenv('TYPO3_ENCRYPTION_KEY')) {
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = $encryptionKey;
}

if ($installToolPassword = getenv('TYPO3_INSTALL_TOOL_PASSWORD')) {
    $GLOBALS['TYPO3_CONF_VARS']['BE']['installToolPassword'] = $installToolPassword;
}

$useViteDev = getenv('TYPO3_VITE_DEV_SERVER') === '1';
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['vite_asset_collector'] = [
    'useDevServer' => $useViteDev ? '1' : '0',
    'devServerUri' => getenv('TYPO3_VITE_DEV_ORIGIN') ?: 'http://localhost:5173',
    'defaultManifest' => 'EXT:ma_lighting_theme/Resources/Public/Vite/.vite/manifest.json',
];

if ($smtpServer = getenv('TYPO3_MAIL_SMTP_SERVER')) {
    $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = 'smtp';
    $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport_smtp_server'] = $smtpServer;
    $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport_smtp_encrypt'] = false;
}

// Fail closed: keep errors hidden outside explicit Development context
$context = getenv('TYPO3_CONTEXT') ?: 'Production';
$isDev = str_starts_with($context, 'Development');
$GLOBALS['TYPO3_CONF_VARS']['SYS']['displayErrors'] = $isDev ? 1 : 0;
$GLOBALS['TYPO3_CONF_VARS']['BE']['debug'] = $isDev;
$GLOBALS['TYPO3_CONF_VARS']['FE']['debug'] = $isDev;
