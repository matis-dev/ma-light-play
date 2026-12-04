<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Schema\SchemaMigrator;
use TYPO3\CMS\Core\Database\Schema\SqlReader;
use TYPO3\CMS\Core\Resource\ResourceFactory;

$classLoader = require dirname(__DIR__) . '/vendor/autoload.php';
SystemEnvironmentBuilder::run(0, SystemEnvironmentBuilder::REQUESTTYPE_CLI);
$container = Bootstrap::init($classLoader);

// 1. Ensure TYPO3 schema is installed & updated
$schemaMigrator = $container->get(SchemaMigrator::class);
$sqlReader = $container->get(SqlReader::class);
$statements = $sqlReader->getCreateTableStatementArray($sqlReader->getTablesDefinitionString());
$schemaMigrator->install($statements);

$connectionPool = $container->get(ConnectionPool::class);
$conn = $connectionPool->getConnectionByName('Default');
$now = time();

// 2. Ensure default FAL storage (uid=1) exists
$storageExists = (int)$conn->fetchOne('SELECT COUNT(*) FROM sys_file_storage WHERE uid = 1 AND deleted = 0');
if ($storageExists === 0) {
    $conn->insert('sys_file_storage', [
        'uid' => 1,
        'pid' => 0,
        'tstamp' => $now,
        'crdate' => $now,
        'name' => 'fileadmin/ (auto-created)',
        'driver' => 'Local',
        'configuration' => '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="basePath"><value index="vDEF">fileadmin/</value></field><field index="pathType"><value index="vDEF">relative</value></field><field index="caseSensitive"><value index="vDEF">1</value></field></language></sheet></data></T3FlexForms>',
        'is_default' => 1,
        'is_browsable' => 1,
        'is_public' => 1,
        'is_writable' => 1,
        'is_online' => 1,
        'auto_extract_metadata' => 1,
    ]);
}

// 3. Copy local SVG placeholders & sample download files into fileadmin/ and index via FAL
$placeholderDir = dirname(__DIR__) . '/packages/ma_lighting_theme/Resources/Public/Images/Placeholders';
$targetImageDir = dirname(__DIR__) . '/public/fileadmin/ma_lighting/images';
$targetDownloadDir = dirname(__DIR__) . '/public/fileadmin/ma_lighting/downloads';
foreach ([$targetImageDir, $targetDownloadDir] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
}

$resourceFactory = $container->get(ResourceFactory::class);
$storage = $resourceFactory->getDefaultStorage();
$falImages = [];

foreach (['console-hero.svg', 'network-rack.svg', 'arena-show.svg', 'training-studio.svg'] as $fileName) {
    $src = $placeholderDir . '/' . $fileName;
    $dst = $targetImageDir . '/' . $fileName;
    if (is_file($src)) {
        copy($src, $dst);
        $file = $storage->getFile('/ma_lighting/images/' . $fileName);
        $falImages[$fileName] = $file->getUid();
    }
}

$sampleDownloads = [
    'grandMA3-v2.3.1-release-notes.txt' => [
        'title' => 'grandMA3 Software v2.3.1 Release Notes',
        'desc' => 'Firmware & onPC changelog for grandMA3 full-size, light, compact XT, and Processing Units.',
        'body' => "MA Lighting grandMA3 OS v2.3.1\n- Native GDTF 1.2 & MVR 1.6 support\n- Up to 250,000 DMX parameters\n- Synchronized MA-Net3 session stability improvements\n",
    ],
    'grandMA3-full-size-datasheet.txt' => [
        'title' => 'grandMA3 full-size Technical Datasheet',
        'desc' => 'Mechanical dimensions, power draw, DMX512 ports, and hardware telemetry specs.',
        'body' => "grandMA3 full-size Technical Datasheet\nDimensions: 1298 x 663 mm\nWeight: 32.7 kg\nParameters: 20,480 native / 250,000 max\nOutputs: 6x XLR 5-Pin + 1x In\n",
    ],
    'MA-Network-Switch-quickguide.txt' => [
        'title' => 'MA Network Switch VLAN Quick Guide',
        'desc' => 'Preconfigured VLAN profiles for MA-Net3, sACN, Art-Net, and Dante touring racks.',
        'body' => "MA Network Switch Quick Guide\nPorts: 8x EtherCON + 2x OpticalCON Fiber\nForm factor: 19 inch 1U\n",
    ],
];
foreach ($sampleDownloads as $fileName => $meta) {
    file_put_contents($targetDownloadDir . '/' . $fileName, $meta['body']);
    $file = $storage->getFile('/ma_lighting/downloads/' . $fileName);
    $conn->update(
        'sys_file_metadata',
        ['title' => $meta['title'], 'description' => $meta['desc']],
        ['file' => $file->getUid(), 'sys_language_uid' => 0]
    );
}

// 4. Ensure local backend admin user exists
$adminUser = getenv('TYPO3_ADMIN_USER') ?: 'admin';
$adminPassword = getenv('TYPO3_ADMIN_PASSWORD') ?: 'replace_with_local_admin_password';
$adminCount = (int)$conn->fetchOne('SELECT COUNT(*) FROM be_users WHERE username = ? AND deleted = 0', [$adminUser]);
if ($adminCount === 0) {
    $hashInstance = $container->get(PasswordHashFactory::class)->getDefaultHashInstance('BE');
    $conn->insert('be_users', [
        'pid' => 0,
        'tstamp' => $now,
        'crdate' => $now,
        'username' => $adminUser,
        'password' => $hashInstance->getHashedPassword($adminPassword),
        'admin' => 1,
        'realName' => 'MA Lighting Admin',
    ]);
}

// 5. Idempotently reset seeded tables
$resetTables = [
    'pages',
    'tt_content',
    'sys_file_reference',
    'sys_file_collection',
    'sys_category',
    'sys_category_record_mm',
    'tx_news_domain_model_news',
    'malighting_hero_telemetry_items',
    'malighting_consolecomparator_consoles',
    'malighting_networkspecs_spec_rows',
    'malighting_resourcegrid_cards',
    'malighting_productspecs_specs',
];
foreach ($resetTables as $table) {
    $conn->executeStatement('TRUNCATE TABLE ' . $conn->quoteIdentifier($table));
}

$insertPage = static function (array $row) use ($conn, $now): int {
    $defaults = [
        'tstamp' => $now,
        'crdate' => $now,
        'doktype' => 1,
        'hidden' => 0,
        'deleted' => 0,
        'nav_hide' => 0,
        'is_siteroot' => 0,
        'l18n_cfg' => 2,
        'sys_language_uid' => 0,
        'l10n_parent' => 0,
        'l10n_source' => 0,
        'backend_layout' => '',
        'backend_layout_next_level' => '',
    ];
    $conn->insert('pages', array_merge($defaults, $row));
    return (int)$conn->lastInsertId();
};

// Page tree: EN (languageId=0) + DE (languageId=1)
$insertPage(['uid' => 1, 'pid' => 0, 'sorting' => 100, 'title' => 'Home', 'nav_title' => 'Home', 'slug' => '/', 'is_siteroot' => 1, 'backend_layout' => 'pagets__startseite', 'backend_layout_next_level' => 'pagets__legal', 'seo_title' => 'MA Lighting — Lighting Control for the World’s Largest Stages']);
$insertPage(['uid' => 101, 'pid' => 0, 'sorting' => 100, 'title' => 'Startseite', 'nav_title' => 'Startseite', 'slug' => '/', 'is_siteroot' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 1, 'l10n_source' => 1, 'backend_layout' => 'pagets__startseite', 'backend_layout_next_level' => 'pagets__legal', 'seo_title' => 'MA Lighting — Lichtsteuerung für professionelle Bühnen']);

$navPages = [
    [2, 102, 100, 'grandMA3', '/grandma3', 'grandMA3', '/grandma3', 'pagets__product_detail', 'Flagship lighting control architecture up to 250,000 DMX parameters.', 'Flaggschiff-Lichtsteuerung bis 250.000 DMX-Parameter.'],
    [3, 103, 200, 'Network', '/network', 'Netzwerk', '/netzwerk', 'pagets__product_detail', 'Deterministic MA-Net3, sACN, Art-Net, and Dante signal infrastructure.', 'Deterministische MA-Net3-, sACN-, Art-Net- und Dante-Infrastruktur.'],
    [4, 104, 300, 'Downloads', '/downloads', 'Downloads', '/downloads', 'pagets__downloads', 'Current grandMA3 releases, technical datasheets, and touring quick guides.', 'Aktuelle grandMA3 Software-Releases, Datenblätter und Touring-Kurzanleitungen.'],
    [5, 105, 400, 'MA University', '/ma-university', 'MA University', '/ma-university', 'pagets__legal', 'Certified e-learning and hands-on console training.', 'Zertifiziertes E-Learning und Präsenztrainings.'],
    [6, 106, 500, 'News', '/news', 'News', '/news', 'pagets__news', 'Production references and company news.', 'Produktionsberichte und Unternehmensmeldungen.'],
];
foreach ($navPages as [$uid, $deUid, $sorting, $enTitle, $enSlug, $deTitle, $deSlug, $layout, $enSub, $deSub]) {
    $insertPage(['uid' => $uid, 'pid' => 1, 'sorting' => $sorting, 'title' => $enTitle, 'subtitle' => $enSub, 'slug' => $enSlug, 'backend_layout' => $layout]);
    $insertPage(['uid' => $deUid, 'pid' => 1, 'sorting' => $sorting, 'title' => $deTitle, 'subtitle' => $deSub, 'slug' => $deSlug, 'sys_language_uid' => 1, 'l10n_parent' => $uid, 'l10n_source' => $uid, 'backend_layout' => $layout]);
}

// Legal folder + pages
$insertPage(['uid' => 7, 'pid' => 1, 'sorting' => 600, 'doktype' => 254, 'title' => 'Legal', 'slug' => '/legal']);
$insertPage(['uid' => 107, 'pid' => 1, 'sorting' => 600, 'doktype' => 254, 'title' => 'Rechtliches', 'slug' => '/rechtliches', 'sys_language_uid' => 1, 'l10n_parent' => 7, 'l10n_source' => 7]);

$legalPages = [
    [8, 108, 100, 'Imprint', '/imprint', 'Impressum', '/impressum'],
    [9, 109, 200, 'Privacy Policy', '/privacy', 'Datenschutz', '/datenschutz'],
    [10, 110, 300, 'Terms & Conditions', '/terms', 'AGB', '/agb'],
];
foreach ($legalPages as [$uid, $deUid, $sorting, $enTitle, $enSlug, $deTitle, $deSlug]) {
    $insertPage(['uid' => $uid, 'pid' => 7, 'sorting' => $sorting, 'title' => $enTitle, 'slug' => $enSlug, 'backend_layout' => 'pagets__legal']);
    $insertPage(['uid' => $deUid, 'pid' => 7, 'sorting' => $sorting, 'title' => $deTitle, 'slug' => $deSlug, 'sys_language_uid' => 1, 'l10n_parent' => $uid, 'l10n_source' => $uid, 'backend_layout' => 'pagets__legal']);
}

// News storage folder & hidden detail page
$insertPage(['uid' => 11, 'pid' => 1, 'sorting' => 700, 'doktype' => 254, 'title' => 'News Storage', 'slug' => '/news-storage', 'l18n_cfg' => 0]);
$insertPage(['uid' => 12, 'pid' => 6, 'sorting' => 100, 'nav_hide' => 1, 'title' => 'Article', 'slug' => '/news/article', 'backend_layout' => 'pagets__news']);
$insertPage(['uid' => 112, 'pid' => 6, 'sorting' => 100, 'nav_hide' => 1, 'title' => 'Beitrag', 'slug' => '/news/beitrag', 'sys_language_uid' => 1, 'l10n_parent' => 12, 'l10n_source' => 12, 'backend_layout' => 'pagets__news']);

// Strict EN-only page (no DE translation; verifies strict page translation mode on /de/)
$insertPage(['uid' => 13, 'pid' => 1, 'sorting' => 800, 'nav_hide' => 1, 'title' => 'EN-Only Release Notice', 'slug' => '/en-only-notice', 'backend_layout' => 'pagets__legal', 'l18n_cfg' => 2]);

// FAL File Collections (uid=1 populated folder, uid=2 empty static collection)
$conn->insert('sys_file_collection', [
    'uid' => 1, 'pid' => 4, 'tstamp' => $now, 'crdate' => $now,
    'title' => 'grandMA3 Software & Datasheets', 'type' => 'folder',
    'folder_identifier' => '1:/ma_lighting/downloads/', 'recursive' => 0,
]);
$conn->insert('sys_file_collection', [
    'uid' => 2, 'pid' => 4, 'tstamp' => $now, 'crdate' => $now,
    'title' => 'CAD & 3D Archive (Empty Collection)', 'type' => 'static', 'files' => 0,
]);

// Connected-mode FAL reference helper (links DE reference to EN reference via l10n_parent)
$attachImage = static function (int $foreignUid, int $pid, string $table, string $fieldName, string $fileName, int $langUid, string $alt, int $l10nParent = 0, int $showInPreview = 0) use ($conn, $falImages, $now): int {
    if (!isset($falImages[$fileName])) {
        return 0;
    }
    $row = [
        'pid' => $pid, 'tstamp' => $now, 'crdate' => $now,
        'uid_local' => $falImages[$fileName],
        'uid_foreign' => $foreignUid,
        'tablenames' => $table,
        'fieldname' => $fieldName,
        'sorting_foreign' => 1,
        'sys_language_uid' => $langUid,
        'l10n_parent' => $l10nParent,
        'alternative' => $alt,
    ];
    if ($table === 'tx_news_domain_model_news') {
        $row['showinpreview'] = $showInPreview;
    }
    $conn->insert('sys_file_reference', $row);
    return (int)$conn->lastInsertId();
};

// Seed ext:news categories & articles (Story 3 intentionally EN-only to verify DE->EN fallback)
$conn->insert('sys_category', ['uid' => 1, 'pid' => 11, 'tstamp' => $now, 'crdate' => $now, 'title' => 'Reference', 'sys_language_uid' => 0]);
$conn->insert('sys_category', ['uid' => 2, 'pid' => 11, 'tstamp' => $now, 'crdate' => $now, 'title' => 'Referenz', 'sys_language_uid' => 1, 'l10n_parent' => 1]);
$conn->insert('sys_category', ['uid' => 3, 'pid' => 11, 'tstamp' => $now, 'crdate' => $now, 'title' => 'Installation', 'sys_language_uid' => 0]);
$conn->insert('sys_category', ['uid' => 4, 'pid' => 11, 'tstamp' => $now, 'crdate' => $now, 'title' => 'Installation', 'sys_language_uid' => 1, 'l10n_parent' => 3]);
$conn->insert('sys_category', ['uid' => 5, 'pid' => 11, 'tstamp' => $now, 'crdate' => $now, 'title' => 'Company', 'sys_language_uid' => 0]);

$seedNews = static function (array $row) use ($conn, $now): int {
    $defaults = [
        'pid' => 11, 'tstamp' => $now, 'crdate' => $now, 'hidden' => 0, 'deleted' => 0, 'type' => '0',
        'sys_language_uid' => 0, 'l10n_parent' => 0, 'l10n_source' => 0, 'fal_media' => 0, 'categories' => 1,
    ];
    $conn->insert('tx_news_domain_model_news', array_merge($defaults, $row));
    return (int)$conn->lastInsertId();
};

$n1 = $seedNews([
    'uid' => 1, 'datetime' => strtotime('2026-11-13 10:00:00'),
    'title' => 'YOK Studios delivers stadium show with grandMA3', 'path_segment' => 'yok-studios-stadium-show',
    'teaser' => 'From 3D pre-visualization to live show programming, grandMA3 controls the entire stadium lighting rig.',
    'bodytext' => '<p>YOK Studios deployed redundant grandMA3 full-size consoles and Processing Unit XL nodes to manage over 140,000 DMX parameters across the stadium roof and floor trusses.</p><p>Using native GDTF 1.2 fixture profiles and MVR scene exchange, the programming team transferred pre-visualization cues straight into the live touring session.</p>',
    'fal_media' => 1,
]);
$n1Img = $attachImage($n1, 11, 'tx_news_domain_model_news', 'fal_media', 'arena-show.svg', 0, 'YOK Studios stadium show controlled by grandMA3', 0, 1);
$conn->insert('sys_category_record_mm', ['uid_local' => 1, 'uid_foreign' => $n1, 'tablenames' => 'tx_news_domain_model_news', 'fieldname' => 'categories', 'sorting' => 1]);

$n1De = $seedNews([
    'uid' => 101, 'sys_language_uid' => 1, 'l10n_parent' => 1, 'l10n_source' => 1,
    'datetime' => strtotime('2026-11-13 10:00:00'),
    'title' => 'YOK Studios setzt Stadion-Show mit grandMA3 um', 'path_segment' => 'yok-studios-stadion-show',
    'teaser' => 'Vom 3D-Vorvisualisierungsmodell bis zur Live-Programmierung steuert grandMA3 das gesamte Arena-Rigg.',
    'bodytext' => '<p>YOK Studios setzte redundante grandMA3 full-size Konsolen und Processing Unit XL ein, um über 140.000 DMX-Parameter synchron im Stadion zu steuern.</p><p>Dank nativer GDTF-1.2-Profile und MVR-Austausch gingen alle vorprogrammierten Cues nahtlos in die Live-Show über.</p>',
    'fal_media' => 1,
]);
$attachImage($n1De, 11, 'tx_news_domain_model_news', 'fal_media', 'arena-show.svg', 1, 'YOK Studios Stadion-Show mit grandMA3', $n1Img, 1);

$n2 = $seedNews([
    'uid' => 2, 'datetime' => strtotime('2026-10-27 10:00:00'),
    'title' => 'New Life Worship Center in Chennai chooses grandMA3', 'path_segment' => 'new-life-worship-center-chennai',
    'teaser' => 'Integrated lighting control for broadcast and live productions inside a 25,000-seat multi-purpose venue.',
    'bodytext' => '<p>The permanent installation combines grandMA3 light consoles with MA Network Switches and 8Port Nodes for deterministic sACN and MA-Net3 distribution.</p>',
]);
$conn->insert('sys_category_record_mm', ['uid_local' => 3, 'uid_foreign' => $n2, 'tablenames' => 'tx_news_domain_model_news', 'fieldname' => 'categories', 'sorting' => 1]);

$seedNews([
    'uid' => 102, 'sys_language_uid' => 1, 'l10n_parent' => 2, 'l10n_source' => 2,
    'datetime' => strtotime('2026-10-27 10:00:00'),
    'title' => 'New Life Worship Center in Chennai wählt grandMA3', 'path_segment' => 'new-life-worship-center-chennai',
    'teaser' => 'Integrierte Lichtsteuerung für Broadcast und Live-Veranstaltungen in einer 25.000-Plätze-Multifunktionshalle.',
    'bodytext' => '<p>Die Festinstallation kombiniert grandMA3 light Konsolen mit MA Network Switches und 8Port Nodes für ausfallsichere MA-Net3-Verteilung.</p>',
]);

// Story 3 (EN-ONLY -> verifies DE fallback to EN on /de/news!)
$n3 = $seedNews([
    'uid' => 3, 'datetime' => strtotime('2026-11-18 10:00:00'),
    'title' => 'MA Lighting secures design patent victory in China', 'path_segment' => 'ma-lighting-design-patent-china',
    'teaser' => 'Court confirms industrial design rights against counterfeit hardware, protecting original German engineering.',
    'bodytext' => '<p>The ruling reinforces MA Lighting International GmbH intellectual property protections for original grandMA3 console hardware designs worldwide.</p>',
]);
$conn->insert('sys_category_record_mm', ['uid_local' => 5, 'uid_foreign' => $n3, 'tablenames' => 'tx_news_domain_model_news', 'fieldname' => 'categories', 'sorting' => 1]);

// Helper returning connected EN+DE UID pairs so fallbackType: fallback resolves DE translations cleanly
$seedStartseite = static function (int $langUid, array $copy, array $enRefs = []) use ($conn, $attachImage, $now): array {
    $refs = [];

    // 1. Hero
    $enHero = $enRefs['hero'] ?? 0;
    $conn->insert('tt_content', [
        'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
        'CType' => 'malighting_hero', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enHero, 'l10n_source' => $enHero,
        'header' => $copy['hero']['header'], 'bodytext' => $copy['hero']['bodytext'],
        'malighting_hero_primary_cta_label' => $copy['hero']['primary_label'],
        'malighting_hero_primary_cta_link' => 't3://page?uid=2',
        'malighting_hero_secondary_cta_label' => $copy['hero']['secondary_label'],
        'malighting_hero_secondary_cta_link' => 't3://page?uid=4',
        'malighting_hero_image' => 1,
        'malighting_hero_image_caption_left' => $copy['hero']['caption_left'],
        'malighting_hero_image_caption_right' => $copy['hero']['caption_right'],
        'malighting_hero_telemetry_items' => count($copy['hero']['telemetry']),
    ]);
    $heroUid = (int)$conn->lastInsertId();
    $refs['hero'] = $heroUid;
    $refs['heroImg'] = $attachImage($heroUid, 1, 'tt_content', 'malighting_hero_image', 'console-hero.svg', $langUid, $copy['hero']['img_alt'], $enRefs['heroImg'] ?? 0);
    $refs['telemetry'] = [];
    foreach ($copy['hero']['telemetry'] as $i => [$val, $lbl, $tone]) {
        $enChild = $enRefs['telemetry'][$i] ?? 0;
        $conn->insert('malighting_hero_telemetry_items', [
            'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $heroUid, 'value' => $val, 'label' => $lbl, 'accent_tone' => $tone,
        ]);
        $refs['telemetry'][$i] = (int)$conn->lastInsertId();
    }

    // 2. Console Comparator
    $enComp = $enRefs['comp'] ?? 0;
    $conn->insert('tt_content', [
        'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 200,
        'CType' => 'malighting_console_comparator', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enComp, 'l10n_source' => $enComp,
        'header' => $copy['comparator']['header'], 'bodytext' => $copy['comparator']['bodytext'],
        'malighting_consolecomparator_version_badge' => 'grandMA3 OS v2.3.1',
        'malighting_consolecomparator_consoles' => count($copy['comparator']['consoles']),
    ]);
    $compUid = (int)$conn->lastInsertId();
    $refs['comp'] = $compUid;
    $refs['consoles'] = [];
    foreach ($copy['comparator']['consoles'] as $i => $c) {
        $enChild = $enRefs['consoles'][$i] ?? 0;
        $conn->insert('malighting_consolecomparator_consoles', [
            'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $compUid,
            'tab_label' => $c['tab'], 'model_name' => $c['name'], 'description' => $c['desc'],
            'cta_label' => $c['cta'], 'cta_link' => 't3://page?uid=4',
            'spec_1_label' => $c['s1l'], 'spec_1_value' => $c['s1v'],
            'spec_2_label' => $c['s2l'], 'spec_2_value' => $c['s2v'],
            'spec_3_label' => $c['s3l'], 'spec_3_value' => $c['s3v'],
            'spec_4_label' => $c['s4l'], 'spec_4_value' => $c['s4v'],
        ]);
        $refs['consoles'][$i] = (int)$conn->lastInsertId();
    }

    // 3. Network Specs
    $enNet = $enRefs['net'] ?? 0;
    $conn->insert('tt_content', [
        'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 300,
        'CType' => 'malighting_network_specs', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enNet, 'l10n_source' => $enNet,
        'header' => $copy['network']['header'], 'bodytext' => $copy['network']['bodytext'],
        'malighting_networkspecs_image' => 1,
        'malighting_networkspecs_spec_rows' => count($copy['network']['rows']),
    ]);
    $netUid = (int)$conn->lastInsertId();
    $refs['net'] = $netUid;
    $refs['netImg'] = $attachImage($netUid, 1, 'tt_content', 'malighting_networkspecs_image', 'network-rack.svg', $langUid, $copy['network']['img_alt'], $enRefs['netImg'] ?? 0);
    $refs['netRows'] = [];
    foreach ($copy['network']['rows'] as $i => [$title, $desc, $telemetry, $tone]) {
        $enChild = $enRefs['netRows'][$i] ?? 0;
        $conn->insert('malighting_networkspecs_spec_rows', [
            'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $netUid, 'title' => $title, 'description' => $desc, 'telemetry' => $telemetry, 'accent_tone' => $tone,
        ]);
        $refs['netRows'][$i] = (int)$conn->lastInsertId();
    }

    // 4. Live ext:news teaser on Startseite
    $enNews = $enRefs['news'] ?? 0;
    $conn->insert('tt_content', [
        'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 400,
        'CType' => 'news_newsliststicky', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enNews, 'l10n_source' => $enNews,
        'header' => $copy['news']['header'],
        'subheader' => $copy['news']['subheader'],
        'pages' => '11',
    ]);
    $refs['news'] = (int)$conn->lastInsertId();

    // 5. Resource Grid
    $enRes = $enRefs['res'] ?? 0;
    $conn->insert('tt_content', [
        'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 500,
        'CType' => 'malighting_resource_grid', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enRes, 'l10n_source' => $enRes,
        'header' => $copy['resources']['header'], 'bodytext' => $copy['resources']['bodytext'],
        'malighting_resourcegrid_image' => 1,
        'malighting_resourcegrid_cards' => count($copy['resources']['cards']),
    ]);
    $resUid = (int)$conn->lastInsertId();
    $refs['res'] = $resUid;
    $refs['resImg'] = $attachImage($resUid, 1, 'tt_content', 'malighting_resourcegrid_image', 'training-studio.svg', $langUid, $copy['resources']['img_alt'], $enRefs['resImg'] ?? 0);
    $refs['resCards'] = [];
    foreach ($copy['resources']['cards'] as $i => [$title, $sub, $tone, $cta, $link, $icon]) {
        $enChild = $enRefs['resCards'][$i] ?? 0;
        $conn->insert('malighting_resourcegrid_cards', [
            'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $resUid, 'title' => $title, 'subtitle' => $sub, 'accent_tone' => $tone,
            'cta_label' => $cta, 'cta_link' => $link, 'icon' => $icon,
        ]);
        $refs['resCards'][$i] = (int)$conn->lastInsertId();
    }

    return $refs;
};

$enStartRefs = $seedStartseite(0, [
    'hero' => [
        'header' => 'Lighting control for the world’s largest stages.',
        'bodytext' => 'grandMA3 combines German mechanical precision with a scalable system architecture up to 250,000 DMX parameters.',
        'primary_label' => 'Explore grandMA3',
        'secondary_label' => 'Download Software v2.3',
        'caption_left' => 'grandMA3 full-size · Made in Germany',
        'caption_right' => '20,480 parameters native',
        'img_alt' => 'grandMA3 full-size lighting console technical schematic with three multi-touch displays and motorized faders',
        'telemetry' => [['250,000', 'Max. Parameters', 'default'], ['16 Bit', 'Encoder Resolution', 'default'], ['GDTF 1.2', 'Native Standard', 'amber']],
    ],
    'comparator' => [
        'header' => 'One system, four hardware tiers.',
        'bodytext' => 'Every grandMA3 console runs the same software architecture, identical showfile format, and full multi-user session compatibility.',
        'consoles' => [
            ['tab' => 'grandMA3 full-size', 'name' => 'grandMA3 full-size', 'desc' => 'The flagship console for stadium tours, broadcast studios, and opera houses. Three integrated 15.6-inch multi-touch monitors and 120 physical playbacks.', 'cta' => 'Download datasheet & CAD', 's1l' => 'DMX Parameters (native / max)', 's1v' => '20,480 / 250,000', 's2l' => 'Motorized Faders & Encoders', 's2v' => '30 Faders · 90 Encoders', 's3l' => 'DMX512 Outputs', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Dimensions / Weight', 's4v' => '1298 × 663 mm · 32.7 kg'],
            ['tab' => 'grandMA3 light', 'name' => 'grandMA3 light', 'desc' => 'The versatile workhorse for festivals, theatre, and mid-size touring. Compact footprint with two 15.6-inch touchscreens and 60 playbacks.', 'cta' => 'Download datasheet & CAD', 's1l' => 'DMX Parameters (native / max)', 's1v' => '16,384 / 250,000', 's2l' => 'Motorized Faders & Encoders', 's2v' => '15 Faders · 60 Encoders', 's3l' => 'DMX512 Outputs', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Dimensions / Weight', 's4v' => '860 × 663 mm · 21.5 kg'],
            ['tab' => 'grandMA3 compact XT', 'name' => 'grandMA3 compact XT', 'desc' => 'Maximum mobility in fly-pack format with two integrated multi-touch screens and the complete grandMA3 command section.', 'cta' => 'Download datasheet & CAD', 's1l' => 'DMX Parameters (native / max)', 's1v' => '8,192 / 250,000', 's2l' => 'Motorized Faders & Encoders', 's2v' => '10 Faders · 40 Encoders', 's3l' => 'DMX512 Outputs', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Dimensions / Weight', 's4v' => '655 × 501 mm · 16.3 kg'],
            ['tab' => 'Processing Unit XL', 'name' => 'grandMA3 processing unit XL', 'desc' => 'Dedicated 2U rack computing power to expand large sessions up to 250,000 synchronized DMX parameters.', 'cta' => 'Download datasheet & CAD', 's1l' => 'Parameter Expansion', 's1v' => '+16,384 Parameters', 's2l' => 'Network Interfaces', 's2v' => '2x EtherCON 1 Gbit/s', 's3l' => 'DMX512 Outputs', 's3v' => '8x XLR 5-Pin (optically isolated)', 's4l' => 'Form Factor / Weight', 's4v' => '19" 2U · 6.4 kg'],
        ],
    ],
    'network' => [
        'header' => 'MA Network Solutions',
        'bodytext' => 'Deterministic signal distribution for MA-Net3, sACN, Art-Net, and Dante — preconfigured for high-pressure show environments.',
        'img_alt' => 'MA Network Switch and DMX distribution inside a 19-inch touring rack schematic',
        'rows' => [
            ['MA Network Switch', 'Preconfigured VLANs and group filtering', '8x EtherCON · 2x Fiber', 'tertiary'],
            ['grandMA3 8Port Node', 'Synchronized DMX conversion in 1U chassis', '4,096 Parameters', 'tertiary'],
            ['grandMA3 onPC', 'Complete control software for macOS & Windows', 'up to 4,096 Parameters', 'tertiary'],
            ['MA Fixture Share', 'Central database for GDTF and fixture profiles', 'GDTF & MVR', 'amber'],
        ],
    ],
    'news' => [
        'header' => 'Latest Productions & News',
        'subheader' => 'Field reports from stadium tours, broadcast installations, and company updates.',
    ],
    'resources' => [
        'header' => 'Software, Manuals & MA University',
        'bodytext' => 'Essential tools for daily production workflows: current software releases, online manuals, and certified training courses.',
        'img_alt' => 'MA University training studio schematic with grandMA3 desks and 3D pre-visualization wall',
        'cards' => [
            ['Software & Firmware', 'grandMA3 v2.3.1', 'tertiary', 'Open downloads', 't3://page?uid=4', 'download'],
            ['MA University', 'E-Learning & On-Site', 'default', 'Start courses', 't3://page?uid=5', 'arrow_forward'],
            ['Online Manuals', 'grandMA3 · grandMA2 · dot2', 'default', 'Open manual', 't3://page?uid=4', 'menu_book'],
            ['Demo Showfiles', 'Production templates', 'default', 'Download showfiles', 't3://page?uid=4', 'folder_open'],
        ],
    ],
]);

$seedStartseite(1, [
    'hero' => [
        'header' => 'Lichtsteuerung für die größten Bühnen der Welt.',
        'bodytext' => 'grandMA3 verbindet mechanische Präzision aus Deutschland mit einer skalierbaren Systemarchitektur bis zu 250.000 DMX-Parametern.',
        'primary_label' => 'grandMA3 entdecken',
        'secondary_label' => 'Software v2.3 laden',
        'caption_left' => 'grandMA3 full-size · Made in Germany',
        'caption_right' => '20.480 Parameter nativ',
        'img_alt' => 'grandMA3 full-size Lichtstellpult mit drei Multi-Touch-Displays und Motorfadern',
        'telemetry' => [['250.000', 'Max. Parameter', 'default'], ['16 Bit', 'Encoder-Auflösung', 'default'], ['GDTF 1.2', 'Nativer Standard', 'amber']],
    ],
    'comparator' => [
        'header' => 'Ein System, vier Ausbaustufen.',
        'bodytext' => 'Jede grandMA3 Konsole nutzt dieselbe Software-Architektur, dasselbe Showfile-Format und volle Session-Kompatibilität.',
        'consoles' => [
            ['tab' => 'grandMA3 full-size', 'name' => 'grandMA3 full-size', 'desc' => 'Das Flaggschiff für internationale Stadion-Tourneen, TV-Studios und Opernhäuser. Drei integrierte 15,6-Zoll-Multi-Touch-Monitore und 120 physische Playbacks.', 'cta' => 'Datenblatt & CAD laden', 's1l' => 'DMX-Parameter (nativ / max)', 's1v' => '20.480 / 250.000', 's2l' => 'Motorfader & Encoder', 's2v' => '30 Fader · 90 Drehgeber', 's3l' => 'DMX512-Ausgänge', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Abmessungen / Gewicht', 's4v' => '1298 × 663 mm · 32,7 kg'],
            ['tab' => 'grandMA3 light', 'name' => 'grandMA3 light', 'desc' => 'Das universelle Arbeitspferd für Festivals, Theater und mittlere Tourneen. Kompakte Stellfläche mit zwei 15,6-Zoll-Touchscreens und 60 Playbacks.', 'cta' => 'Datenblatt & CAD laden', 's1l' => 'DMX-Parameter (nativ / max)', 's1v' => '16.384 / 250.000', 's2l' => 'Motorfader & Encoder', 's2v' => '15 Fader · 60 Drehgeber', 's3l' => 'DMX512-Ausgänge', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Abmessungen / Gewicht', 's4v' => '860 × 663 mm · 21,5 kg'],
            ['tab' => 'grandMA3 compact XT', 'name' => 'grandMA3 compact XT', 'desc' => 'Maximale Mobilität im Handgepäck-Format mit zwei integrierten Multi-Touch-Bildschirmen und vollwertigem grandMA3 Kommando-Layout.', 'cta' => 'Datenblatt & CAD laden', 's1l' => 'DMX-Parameter (nativ / max)', 's1v' => '8.192 / 250.000', 's2l' => 'Motorfader & Encoder', 's2v' => '10 Fader · 40 Drehgeber', 's3l' => 'DMX512-Ausgänge', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Abmessungen / Gewicht', 's4v' => '655 × 501 mm · 16,3 kg'],
            ['tab' => 'Processing Unit XL', 'name' => 'grandMA3 processing unit XL', 'desc' => 'Rechenleistung im 2HE-Rackformat zur Erweiterung großer Sessions auf bis zu 250.000 synchronisierte DMX-Parameter.', 'cta' => 'Datenblatt & CAD laden', 's1l' => 'Parameter-Erweiterung', 's1v' => '+16.384 Parameter', 's2l' => 'Netzwerk-Interfaces', 's2v' => '2x EtherCON 1 Gbit/s', 's3l' => 'DMX512-Ausgänge', 's3v' => '8x XLR 5-Pin (optisch isoliert)', 's4l' => 'Bauform / Gewicht', 's4v' => '19" 2HE · 6,4 kg'],
        ],
    ],
    'network' => [
        'header' => 'MA Network Solutions',
        'bodytext' => 'Deterministische Signalverteilung für MA-Net3, sACN, Art-Net und Dante — vorkonfiguriert für den Einsatz unter Zeitdruck.',
        'img_alt' => 'MA Network Switch und DMX-Verteilung im 19-Zoll-Touring-Rack',
        'rows' => [
            ['MA Network Switch', 'Vorkonfigurierte VLANs und Gruppenfilter', '8x EtherCON · 2x Fiber', 'tertiary'],
            ['grandMA3 8Port Node', 'Synchronisierte DMX-Wandlung im 1HE-Gehäuse', '4.096 Parameter', 'tertiary'],
            ['grandMA3 onPC', 'Vollständige Software für macOS & Windows', 'bis 4.096 Parameter', 'tertiary'],
            ['MA Fixture Share', 'Zentrale Datenbank für GDTF- und Fixture-Profile', 'GDTF & MVR', 'amber'],
        ],
    ],
    'news' => [
        'header' => 'Aktuelle Produktionen & News',
        'subheader' => 'Einsatzberichte aus Stadion-Tourneen, Broadcast-Produktionen und Unternehmensmeldungen.',
    ],
    'resources' => [
        'header' => 'Software, Manuals & MA University',
        'bodytext' => 'Alle Werkzeuge für den täglichen Produktionseinsatz: aktuelle Software-Releases, Online-Handbücher und zertifizierte Trainings.',
        'img_alt' => 'MA University Trainingsstudio mit grandMA3 Konsolen und 3D-Visualisierung',
        'cards' => [
            ['Software & Firmware', 'grandMA3 v2.3.1', 'tertiary', 'Downloads öffnen', 't3://page?uid=4', 'download'],
            ['MA University', 'E-Learning & Präsenz', 'default', 'Kurse starten', 't3://page?uid=5', 'arrow_forward'],
            ['Online Manuals', 'grandMA3 · grandMA2 · dot2', 'default', 'Handbuch öffnen', 't3://page?uid=4', 'menu_book'],
            ['Demo-Showfiles', 'Praxis-Vorlagen', 'default', 'Showfiles laden', 't3://page?uid=4', 'folder_open'],
        ],
    ],
], $enStartRefs);

// Stage 2: Seed connected EN + DE subpage content
$enSub = [];
foreach ([0, 1] as $langUid) {
    $isDe = $langUid === 1;

    // Product Hero (colPos 1) on uid=2
    $enParent = $isDe ? $enSub['pHero'] : 0;
    $conn->insert('tt_content', [
        'pid' => 2, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 1, 'sorting' => 100,
        'CType' => 'malighting_hero', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enParent, 'l10n_source' => $enParent,
        'header' => 'grandMA3 full-size',
        'bodytext' => $isDe
            ? 'Das Flaggschiff für internationale Stadion-Tourneen, Broadcast-Studios und Opernhäuser mit 120 physischen Playbacks.'
            : 'The flagship console for stadium tours, broadcast studios, and opera houses with 120 physical playbacks.',
        'malighting_hero_primary_cta_label' => $isDe ? 'Datenblatt & Software laden' : 'Download Datasheet & Software',
        'malighting_hero_primary_cta_link' => 't3://page?uid=4',
        'malighting_hero_image' => 1,
        'malighting_hero_image_caption_left' => 'Art. No. 4010506 · Made in Germany',
        'malighting_hero_image_caption_right' => $isDe ? '20.480 Parameter nativ' : '20,480 parameters native',
        'malighting_hero_telemetry_items' => 3,
    ]);
    $pHeroUid = (int)$conn->lastInsertId();
    if (!$isDe) {
        $enSub['pHero'] = $pHeroUid;
    }
    $imgId = $attachImage($pHeroUid, 2, 'tt_content', 'malighting_hero_image', 'console-hero.svg', $langUid, 'grandMA3 full-size', $isDe ? $enSub['pHeroImg'] : 0);
    if (!$isDe) {
        $enSub['pHeroImg'] = $imgId;
    }
    foreach ([
        [$isDe ? '20.480 / 250.000' : '20,480 / 250,000', $isDe ? 'DMX-Parameter' : 'DMX Parameters', 'default'],
        ['30 / 90', $isDe ? 'Fader / Drehgeber' : 'Faders / Encoders', 'tertiary'],
        ['32,7 kg', $isDe ? 'Gewicht' : 'Weight', 'amber'],
    ] as $i => [$v, $l, $t]) {
        $enChild = $isDe ? $enSub['pHeroTel'][$i] : 0;
        $conn->insert('malighting_hero_telemetry_items', [
            'pid' => 2, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $pHeroUid, 'value' => $v, 'label' => $l, 'accent_tone' => $t,
        ]);
        if (!$isDe) {
            $enSub['pHeroTel'][$i] = (int)$conn->lastInsertId();
        }
    }

    // Product Specs table (colPos 0) on uid=2
    $specs = [
        [$isDe ? 'System' : 'System', $isDe ? 'Parameter nativ' : 'Real-time Parameters (native)', $isDe ? '20.480' : '20,480'],
        [$isDe ? 'System' : 'System', $isDe ? 'Max. Session-Parameter' : 'Max. Session Parameters', $isDe ? '250.000' : '250,000'],
        [$isDe ? 'Steuerung' : 'Control', $isDe ? 'Motorfader (60 mm)' : 'Motorized Faders (60 mm)', '30'],
        [$isDe ? 'Steuerung' : 'Control', $isDe ? 'Dual-Encoder (16 Bit)' : 'Dual Encoders (16 Bit)', '5 + 90 Rotary'],
        [$isDe ? 'Anschlüsse' : 'Connectors', 'DMX512-A', '6x XLR 5-Pin Out · 1x In'],
        [$isDe ? 'Anschlüsse' : 'Connectors', 'Ethernet (MA-Net3 / sACN / Art-Net)', '3x EtherCON 1 Gbit/s'],
        [$isDe ? 'Mechanik' : 'Mechanical', $isDe ? 'Abmessungen (B × T × H)' : 'Dimensions (W × D × H)', '1298 × 663 × 187 mm'],
        [$isDe ? 'Elektrik' : 'Electrical', $isDe ? 'Netzspannung' : 'Operating Voltage', '100–240 V AC · 50/60 Hz'],
    ];
    $enSpecParent = $isDe ? $enSub['pSpec'] : 0;
    $conn->insert('tt_content', [
        'pid' => 2, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
        'CType' => 'malighting_product_specs', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enSpecParent, 'l10n_source' => $enSpecParent,
        'header' => $isDe ? 'Technische Daten — grandMA3 full-size' : 'Technical Specifications — grandMA3 full-size',
        'bodytext' => $isDe ? 'Vollständige Hardwarespezifikationen für Ausschreibungen, Case-Bau und Systemplanung.' : 'Complete hardware specifications for tenders, flight-case planning, and system design.',
        'malighting_productspecs_model_code' => 'ART. 4010506 · OS v2.3.1',
        'malighting_productspecs_datasheet_label' => $isDe ? 'Datenblatt laden' : 'Download Datasheet',
        'malighting_productspecs_datasheet_link' => 't3://page?uid=4',
        'malighting_productspecs_specs' => count($specs),
    ]);
    $specUid = (int)$conn->lastInsertId();
    if (!$isDe) {
        $enSub['pSpec'] = $specUid;
    }
    foreach ($specs as $i => [$cat, $param, $val]) {
        $enChild = $isDe ? $enSub['pSpecRows'][$i] : 0;
        $conn->insert('malighting_productspecs_specs', [
            'pid' => 2, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $specUid, 'category' => $cat, 'parameter' => $param, 'value' => $val,
        ]);
        if (!$isDe) {
            $enSub['pSpecRows'][$i] = (int)$conn->lastInsertId();
        }
    }

    // Network page (uid=3)
    $enNetHero = $isDe ? $enSub['nHero'] : 0;
    $conn->insert('tt_content', [
        'pid' => 3, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 1, 'sorting' => 100,
        'CType' => 'malighting_hero', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enNetHero, 'l10n_source' => $enNetHero,
        'header' => 'MA Network Switch',
        'bodytext' => $isDe
            ? 'Vorkonfigurierte VLANs und Gruppenfilter für deterministische MA-Net3-, sACN-, Art-Net- und Dante-Verteilung.'
            : 'Preconfigured VLANs and group filters for deterministic MA-Net3, sACN, Art-Net, and Dante signal routing.',
        'malighting_hero_primary_cta_label' => $isDe ? 'Kurzanleitung laden' : 'Download Quick Guide',
        'malighting_hero_primary_cta_link' => 't3://page?uid=4',
        'malighting_hero_image' => 1,
        'malighting_hero_image_caption_left' => '19" 1U Touring Switch',
        'malighting_hero_image_caption_right' => '8x EtherCON · 2x Fiber',
        'malighting_hero_telemetry_items' => 0,
    ]);
    $nHeroUid = (int)$conn->lastInsertId();
    if (!$isDe) {
        $enSub['nHero'] = $nHeroUid;
    }
    $nImgId = $attachImage($nHeroUid, 3, 'tt_content', 'malighting_hero_image', 'network-rack.svg', $langUid, 'MA Network Switch', $isDe ? $enSub['nHeroImg'] : 0);
    if (!$isDe) {
        $enSub['nHeroImg'] = $nImgId;
    }

    // Downloads page (uid=4): populated collection + empty archive collection
    $enDl1 = $isDe ? $enSub['dl1'] : 0;
    $conn->insert('tt_content', [
        'pid' => 4, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
        'CType' => 'malighting_downloads_collection', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enDl1, 'l10n_source' => $enDl1,
        'header' => $isDe ? 'grandMA3 Software, Datenblätter & Guides' : 'grandMA3 Software, Datasheets & Guides',
        'bodytext' => $isDe ? 'Verifizierte Release-Pakete und technische Dokumentation direkt aus TYPO3 FAL.' : 'Verified release packages and technical documentation served directly from TYPO3 FAL.',
        'malighting_downloadscollection_release_tag' => 'grandMA3 v2.3.1',
        'file_collections' => '1',
    ]);
    if (!$isDe) {
        $enSub['dl1'] = (int)$conn->lastInsertId();
    }

    $enDl2 = $isDe ? $enSub['dl2'] : 0;
    $conn->insert('tt_content', [
        'pid' => 4, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 200,
        'CType' => 'malighting_downloads_collection', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enDl2, 'l10n_source' => $enDl2,
        'header' => $isDe ? 'CAD- & 3D-Archiv' : 'CAD & 3D Archive',
        'bodytext' => $isDe ? 'Technische 3D-STEP-Modelle für Vorvisualisierung und Case-Planung.' : 'Technical 3D STEP models for pre-visualization and flight-case planning.',
        'malighting_downloadscollection_release_tag' => 'STEP / DWG',
        'file_collections' => '2',
    ]);
    if (!$isDe) {
        $enSub['dl2'] = (int)$conn->lastInsertId();
    }

    // News List page (uid=6) & News Detail page (uid=12)
    $enNl = $isDe ? $enSub['newsList'] : 0;
    $conn->insert('tt_content', [
        'pid' => 6, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
        'CType' => 'news_newsliststicky', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enNl, 'l10n_source' => $enNl,
        'header' => $isDe ? 'Aktuelle Produktionen & News' : 'Latest Productions & News',
        'subheader' => $isDe ? 'Einsatzberichte aus Stadion-Tourneen, Broadcast-Produktionen und Unternehmensmeldungen.' : 'Field reports from stadium tours, broadcast productions, and company announcements.',
        'pages' => '11',
    ]);
    if (!$isDe) {
        $enSub['newsList'] = (int)$conn->lastInsertId();
    }

    $enNd = $isDe ? $enSub['newsDetail'] : 0;
    $conn->insert('tt_content', [
        'pid' => 12, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
        'CType' => 'news_newsdetail', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enNd, 'l10n_source' => $enNd,
        'header' => '',
    ]);
    if (!$isDe) {
        $enSub['newsDetail'] = (int)$conn->lastInsertId();
    }

    // Legal pages (uid=5, 8, 9, 10)
    $legalContent = [
        5 => [
            'h' => $isDe ? 'Zertifiziertes Training für Lichtprogrammierer' : 'Certified Training for Lighting Programmers',
            'b' => $isDe
                ? '<p>Die MA University bietet strukturierte E-Learning-Module und Präsenzkurse für grandMA3 Einsteiger, Umsteiger und Systemtechniker.</p><h2>Kursmodule</h2><ul><li>grandMA3 User Training (Grundlagen &amp; Patch)</li><li>grandMA3 Advanced Programming &amp; Timecode</li><li>MA-Net3 Netzwerkplanung für Touring &amp; Broadcast</li></ul>'
                : '<p>MA University provides structured e-learning modules and hands-on studio courses for grandMA3 operators and system engineers.</p><h2>Course Tracks</h2><ul><li>grandMA3 User Training (Fundamentals &amp; Patch)</li><li>grandMA3 Advanced Programming &amp; Timecode</li><li>MA-Net3 Network Engineering for Touring &amp; Broadcast</li></ul>',
        ],
        8 => [
            'h' => $isDe ? 'Angaben gemäß § 5 DDG' : 'Corporate Information',
            'b' => $isDe
                ? '<p><strong>MA Lighting International GmbH</strong><br>Barkhauser Straße 14<br>33106 Paderborn, Deutschland</p><h2>Kontakt</h2><p>Telefon: +49 52 51 68 88 65 10<br>E-Mail: sales@malighting.com</p>'
                : '<p><strong>MA Lighting International GmbH</strong><br>Barkhauser Straße 14<br>33106 Paderborn, Germany</p><h2>Contact</h2><p>Phone: +49 52 51 68 88 65 10<br>Email: sales@malighting.com</p>',
        ],
        9 => [
            'h' => $isDe ? 'Datenschutz & DSGVO-Grundsätze' : 'Privacy & GDPR Principles',
            'b' => $isDe
                ? '<p>Diese Website bindet sämtliche Schriftarten, Icons und Medien lokal ein und überträgt keine Daten an externe Schriftarten-CDNs.</p><h2>Server-Logfiles</h2><p>Technische Zugriffsdaten werden ausschließlich zur Ausfallsicherheit verarbeitet.</p>'
                : '<p>This website self-hosts all typography, inline SVG icons, and local FAL assets without external font CDNs.</p><h2>Server Logs</h2><p>Technical access logs are processed strictly for operational stability.</p>',
        ],
        10 => [
            'h' => $isDe ? 'Allgemeine Geschäftsbedingungen' : 'General Terms & Conditions',
            'b' => $isDe
                ? '<p>Es gelten die aktuellen Liefer- und Leistungsbedingungen der MA Lighting International GmbH für gewerbliche Kunden.</p>'
                : '<p>Current commercial supply and service terms of MA Lighting International GmbH apply to business customers.</p>',
        ],
    ];
    foreach ($legalContent as $pid => $doc) {
        $enLegal = $isDe ? $enSub['legal'][$pid] : 0;
        $conn->insert('tt_content', [
            'pid' => $pid, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
            'CType' => 'text', 'sys_language_uid' => $langUid,
            'l18n_parent' => $enLegal, 'l10n_source' => $enLegal,
            'header' => $doc['h'], 'header_layout' => 2, 'bodytext' => $doc['b'],
        ]);
        if (!$isDe) {
            $enSub['legal'][$pid] = (int)$conn->lastInsertId();
        }
    }
}

// Strict EN-only page content
$conn->insert('tt_content', [
    'pid' => 13, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
    'CType' => 'text', 'sys_language_uid' => 0,
    'header' => 'English-Only Release Notice',
    'header_layout' => 2,
    'bodytext' => '<p>This page exists only in English to verify strict translation enforcement on /de/.</p>',
]);

echo "SEED_STAGE2_OK\n";
