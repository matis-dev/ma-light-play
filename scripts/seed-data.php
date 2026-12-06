<?php

declare(strict_types=1);

use GeorgRinger\News\Domain\Model\FileReference as NewsFileReference;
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

// 2b. Non-public FAL storage (uid=2) for support form uploads, outside public/ so attachments are never web-served.
// The form framework falls back to the PUBLIC 1:/user_upload/ when 2:/support/ is missing, so the folder must exist.
$formUploadPath = dirname(__DIR__) . '/var/form-uploads/';
if (!is_dir($formUploadPath . 'support')) {
    mkdir($formUploadPath . 'support', 0770, true);
}
// is_browsable must stay 1: FAL denies folder reads on non-browsable storages, which triggers the public fallback.
$formStorage = [
    'pid' => 0,
    'tstamp' => $now,
    'name' => 'Support form uploads (non-public)',
    'driver' => 'Local',
    'configuration' => '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="basePath"><value index="vDEF">' . htmlspecialchars($formUploadPath) . '</value></field><field index="pathType"><value index="vDEF">absolute</value></field><field index="caseSensitive"><value index="vDEF">1</value></field></language></sheet></data></T3FlexForms>',
    'is_default' => 0,
    'is_browsable' => 1,
    'is_public' => 0,
    'is_writable' => 1,
    'is_online' => 1,
    'auto_extract_metadata' => 0,
];
if ((int)$conn->fetchOne('SELECT COUNT(*) FROM sys_file_storage WHERE uid = 2') === 0) {
    $conn->insert('sys_file_storage', ['uid' => 2, 'crdate' => $now] + $formStorage);
} else {
    $conn->update('sys_file_storage', $formStorage + ['deleted' => 0], ['uid' => 2]);
}

// 3. Copy local SVG placeholders, optional gitignored scraped demo images & sample downloads into fileadmin/
$placeholderDir = dirname(__DIR__) . '/packages/ma_lighting_theme/Resources/Public/Images/Placeholders';
$targetImageDir = dirname(__DIR__) . '/public/fileadmin/ma_lighting/images';
$targetScrapedDir = dirname(__DIR__) . '/public/fileadmin/ma_lighting/scraped';
$targetDownloadDir = dirname(__DIR__) . '/public/fileadmin/ma_lighting/downloads';
foreach ([$targetImageDir, $targetScrapedDir, $targetDownloadDir] as $dir) {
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

// Optional gitignored scraped demo manifest & validated images (falls back cleanly to SVG placeholders if absent)
$demoImportDir = dirname(__DIR__) . '/var/demo-import';
$demoImagesDir = realpath($demoImportDir . '/images') ?: '';
$demoManifestPath = $demoImportDir . '/manifest.json';
$demoManifest = null;
if (is_file($demoManifestPath)) {
    $rawManifest = file_get_contents($demoManifestPath);
    $decoded = is_string($rawManifest) ? json_decode($rawManifest, true) : null;
    if (is_array($decoded) && ($decoded['version'] ?? null) === 1) {
        $demoManifest = $decoded;
    }
}

$allowedSlots = [
    'hero',
    'console-full-size',
    'console-light',
    'console-compact-xt',
    'console-pu-xl',
    'network-switch',
    'training-studio',
    'news-yok',
    'news-chennai',
    'news-patent',
];
$allowedImageExts = ['jpg', 'jpeg', 'png', 'webp'];
$allowedImageMimes = ['image/jpeg', 'image/png', 'image/webp'];
$scrapedFalImages = [];

if (is_array($demoManifest) && isset($demoManifest['images']) && is_array($demoManifest['images']) && $demoImagesDir !== '') {
    foreach ($allowedSlots as $slot) {
        $entry = $demoManifest['images'][$slot] ?? null;
        if (!is_array($entry) || !is_string($entry['file'] ?? null)) {
            continue;
        }
        $baseName = basename($entry['file']);
        $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedImageExts, true)) {
            continue;
        }
        $srcPath = realpath($demoImagesDir . '/' . $baseName);
        if ($srcPath === false || !str_starts_with($srcPath, $demoImagesDir . DIRECTORY_SEPARATOR) || !is_file($srcPath)) {
            continue;
        }
        $imgInfo = @getimagesize($srcPath);
        if (!is_array($imgInfo) || !in_array($imgInfo['mime'] ?? '', $allowedImageMimes, true)) {
            continue;
        }
        $safeTargetName = $slot . '.' . $ext;
        copy($srcPath, $targetScrapedDir . '/' . $safeTargetName);
        $file = $storage->getFile('/ma_lighting/scraped/' . $safeTargetName);
        $scrapedFalImages[$slot] = $file->getUid();
    }
}

$resolveImageUid = static function (string $slotOrFile, string $fallbackSvg = 'console-hero.svg') use ($scrapedFalImages, $falImages): int {
    if (isset($scrapedFalImages[$slotOrFile])) {
        return $scrapedFalImages[$slotOrFile];
    }
    if (isset($falImages[$slotOrFile])) {
        return $falImages[$slotOrFile];
    }
    return $falImages[$fallbackSvg] ?? 0;
};

$demoNewsById = [];
if (is_array($demoManifest) && isset($demoManifest['news']) && is_array($demoManifest['news'])) {
    foreach ($demoManifest['news'] as $item) {
        if (is_array($item) && is_string($item['id'] ?? null)) {
            $demoNewsById[$item['id']] = $item;
        }
    }
}

$formatLocaleNumbers = static function (string $value, bool $isDe): string {
    $sep = $isDe ? '.' : ',';
    return (string)preg_replace('/(?<=\d)\s+(?=\d{3}\b)/', $sep, $value);
};

$sampleDownloads = [
    'grandMA3-v2.3.1-release-notes.txt' => [
        'title' => 'grandMA3 Software v2.3.1 Release Notes',
        'desc' => 'Firmware & onPC changelog for grandMA3 full-size, light, compact XT, and Processing Units.',
        'body' => "MA Lighting grandMA3 OS v2.3.1\n- Native GDTF 1.2 & MVR 1.6 support\n- Up to 250,000 DMX parameters\n- Synchronized MA-Net3 session stability improvements\n",
    ],
    'grandMA3-full-size-datasheet.txt' => [
        'title' => 'grandMA3 full-size Technical Datasheet',
        'desc' => 'Mechanical dimensions, power draw, DMX512 ports, and hardware telemetry specs.',
        'body' => "grandMA3 full-size Technical Datasheet\nDimensions: 1256 x 539 mm\nWeight: 44 kg\nParameters: 20,480 native / 250,000 max\nOutputs: 6x XLR 5-Pin + 1x In\n",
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
    'malighting_resourcegrid_levels',
    'malighting_productspecs_specs',
    'malighting_linkledger_rows',
];
foreach ($resetTables as $table) {
    $conn->executeStatement('TRUNCATE TABLE ' . $conn->quoteIdentifier($table));
}

// Meta descriptions (EXT:seo `description`; also the og:description fallback), keyed by page uid
$pageDescriptions = [
    1 => 'MA Lighting builds the grandMA3 lighting control system: consoles, processing units, and network products for touring, broadcast, and theatre, made in Germany.',
    101 => 'MA Lighting entwickelt das grandMA3 Lichtsteuersystem: Pulte, Processing Units und Netzwerkprodukte für Touring, Broadcast und Theater, made in Germany.',
    2 => 'grandMA3 full-size technical specifications: 20,480 native DMX parameters (250,000 max), 30 motorized faders, 90 encoders, connectors, power, and dimensions.',
    102 => 'Technische Daten des grandMA3 full-size: 20.480 DMX-Parameter nativ (250.000 max.), 30 motorisierte Fader, 90 Drehgeber, Anschlüsse, Leistung und Abmessungen.',
    3 => 'MA network products for MA-Net3, sACN, Art-Net, and Dante: the MA Network Switch with preconfigured VLANs, grandMA3 nodes, and grandMA3 onPC software.',
    103 => 'MA Netzwerkprodukte für MA-Net3, sACN, Art-Net und Dante: der MA Network Switch mit vorkonfigurierten VLANs, grandMA3 Nodes und grandMA3 onPC Software.',
    5 => 'MA University offers free grandMA3 e-learning, hands-on console training, and software downloads for lighting programmers at every level.',
    105 => 'Die MA University bietet kostenloses grandMA3 E-Learning, Präsenztrainings am Pult und Software-Downloads für Lichtprogrammierer jeder Erfahrungsstufe.',
    14 => 'MA Lighting support: the 24/7 emergency hotline, support requests with file upload, online manuals, fixture libraries, and grandMA3 downloads.',
    114 => 'MA Lighting Support: 24/7-Notfall-Hotline, Support-Anfragen mit Datei-Upload, Online-Manuals, Fixture-Bibliotheken und grandMA3 Downloads.',
    6 => 'News from MA Lighting: production reports from stadium tours and broadcast installations, grandMA3 references, and company announcements.',
    106 => 'Neuigkeiten von MA Lighting: Produktionsberichte von Stadiontourneen und Broadcast-Installationen, grandMA3 Referenzen und Unternehmensmeldungen.',
    15 => 'Online help and user manuals for the MA Lighting grandMA3, grandMA2, and dot2 consoles and the MA Network Switch.',
    115 => 'Online-Hilfe und Handbücher für die MA Lighting Pulte grandMA3, grandMA2 und dot2 sowie den MA Network Switch.',
    16 => 'Fixture type libraries for grandMA3, grandMA2, and dot2, plus GDTF Share for downloading and sharing fixture profiles.',
    116 => 'Fixture-Bibliotheken für grandMA3, grandMA2 und dot2 sowie GDTF Share zum Herunterladen und Teilen von Fixture-Profilen.',
    4 => 'Download current grandMA3 software releases and release notes, grandMA3 full-size technical datasheets, and MA Network Switch quick guides.',
    104 => 'Aktuelle grandMA3 Software-Releases und Release Notes, technische Datenblätter zum grandMA3 full-size und Kurzanleitungen zum MA Network Switch.',
    17 => 'Contact MA Lighting: local specialists, central support, and the 24/7 emergency hotline for live shows.',
    117 => 'Kontakt zu MA Lighting: lokale Spezialisten, zentraler Support und die 24/7-Notfall-Hotline für laufende Shows.',
    18 => 'Send a support request to MA Lighting support with your device details and attached show files or logs, up to 15 MB.',
    118 => 'Sende eine Support-Anfrage an den MA Lighting Support, mit Gerätedaten und angehängten Showfiles oder Logs bis 15 MB.',
    8 => 'Legal notice for MA Lighting: company details, registered address, and contact information.',
    108 => 'Impressum der MA Lighting: Unternehmensangaben, Anschrift und Kontaktdaten.',
    9 => 'How MA Lighting processes personal data on this website, including support requests, and your rights under the GDPR.',
    109 => 'Wie MA Lighting personenbezogene Daten auf dieser Website verarbeitet, einschließlich Support-Anfragen, und deine Rechte nach der DSGVO.',
    10 => 'General terms and conditions of MA Lighting for products, software, and services.',
    110 => 'Allgemeine Geschäftsbedingungen der MA Lighting für Produkte, Software und Dienstleistungen.',
    19 => 'How MA Lighting protects its intellectual property, including patents, design rights, and trademarks, and acts against counterfeit products.',
    119 => 'Wie MA Lighting sein geistiges Eigentum schützt, darunter Patente, Designrechte und Marken, und gegen Produktfälschungen vorgeht.',
    20 => 'Overview of all pages on the MA Lighting website: products, support, news, and legal information.',
    120 => 'Übersicht aller Seiten der MA Lighting Website: Produkte, Support, News und rechtliche Informationen.',
];

// Product pages carry the product's own name (matches the hero H1; feeds <title> and the Product JSON-LD name)
$pageSeoTitles = [2 => 'grandMA3 full-size', 102 => 'grandMA3 full-size', 3 => 'MA Network Switch', 103 => 'MA Network Switch'];

$insertPage = static function (array $row) use ($conn, $now, $pageDescriptions, $pageSeoTitles): int {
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
    $row['description'] ??= $pageDescriptions[$row['uid']] ?? '';
    $row['seo_title'] ??= $pageSeoTitles[$row['uid']] ?? '';
    $conn->insert('pages', array_merge($defaults, $row));
    return (int)$conn->lastInsertId();
};

// Page tree: EN (languageId=0) + DE (languageId=1)
$insertPage(['uid' => 1, 'pid' => 0, 'sorting' => 100, 'title' => 'Home', 'nav_title' => 'Home', 'slug' => '/', 'is_siteroot' => 1, 'backend_layout' => 'pagets__startseite', 'backend_layout_next_level' => 'pagets__legal', 'seo_title' => 'Lighting Control for the World’s Largest Stages']);
$insertPage(['uid' => 101, 'pid' => 0, 'sorting' => 100, 'title' => 'Startseite', 'nav_title' => 'Startseite', 'slug' => '/', 'is_siteroot' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 1, 'l10n_source' => 1, 'backend_layout' => 'pagets__startseite', 'backend_layout_next_level' => 'pagets__legal', 'seo_title' => 'Lichtsteuerung für die größten Bühnen der Welt']);

$navPages = [
    [2, 102, 100, 'grandMA3', '/grandma3', 'grandMA3', '/grandma3', 'pagets__product_detail', 'Flagship lighting control architecture up to 250,000 DMX parameters.', 'Flaggschiff-Lichtsteuerung bis 250.000 DMX-Parameter.'],
    [3, 103, 200, 'Network', '/network', 'Netzwerk', '/netzwerk', 'pagets__product_detail', 'Deterministic MA-Net3, sACN, Art-Net, and Dante signal infrastructure.', 'Deterministische MA-Net3-, sACN-, Art-Net- und Dante-Infrastruktur.'],
    [5, 105, 400, 'MA University', '/ma-university', 'MA University', '/ma-university', 'pagets__startseite', 'Certified e-learning and hands-on console training.', 'Zertifiziertes E-Learning und Präsenztrainings.'],
    [14, 114, 450, 'Support', '/support', 'Support', '/support', 'pagets__support', 'Emergency hotline, support requests, manuals, and fixture libraries.', 'Notfall-Hotline, Support-Anfragen, Handbücher und Fixture-Bibliotheken.'],
    [6, 106, 500, 'News', '/news', 'News', '/news', 'pagets__news', 'Production references and company news.', 'Produktionsberichte und Unternehmensmeldungen.'],
];
foreach ($navPages as [$uid, $deUid, $sorting, $enTitle, $enSlug, $deTitle, $deSlug, $layout, $enSub, $deSub]) {
    $insertPage(['uid' => $uid, 'pid' => 1, 'sorting' => $sorting, 'title' => $enTitle, 'subtitle' => $enSub, 'slug' => $enSlug, 'backend_layout' => $layout]);
    $insertPage(['uid' => $deUid, 'pid' => 1, 'sorting' => $sorting, 'title' => $deTitle, 'subtitle' => $deSub, 'slug' => $deSlug, 'sys_language_uid' => 1, 'l10n_parent' => $uid, 'l10n_source' => $uid, 'backend_layout' => $layout]);
}

// Support section children (Downloads keeps its /downloads slug after moving under Support)
$supportPages = [
    [15, 115, 100, 'Online Manuals', '/support/online-manuals', 'Online-Manuals', '/support/online-manuals', 'pagets__support', 'Online help for grandMA3, grandMA2, dot2, and MA Network Switch.', 'Online-Hilfe für grandMA3, grandMA2, dot2 und MA Network Switch.'],
    [16, 116, 200, 'Fixture Share', '/support/fixture-share', 'Fixture Share', '/support/fixture-share', 'pagets__support', 'Fixture type libraries for grandMA3, grandMA2, and dot2, plus GDTF Share.', 'Fixture-Bibliotheken für grandMA3, grandMA2 und dot2 sowie GDTF Share.'],
    [4, 104, 300, 'Downloads', '/downloads', 'Downloads', '/downloads', 'pagets__downloads', 'Current grandMA3 releases, technical datasheets, and touring quick guides.', 'Aktuelle grandMA3 Software-Releases, Datenblätter und Touring-Kurzanleitungen.'],
    [17, 117, 400, 'Contact & Hotline', '/support/contact', 'Kontakt & Hotline', '/support/kontakt', 'pagets__support', 'Local specialists, central support, and the 24/7 emergency hotline.', 'Lokale Spezialisten, zentraler Support und die 24/7-Notfall-Hotline.'],
    [18, 118, 500, 'Support Request', '/support/request', 'Support-Anfrage', '/support/anfrage', 'pagets__support', 'Send a support request with files to MA Support.', 'Support-Anfrage mit Dateien an den MA Support senden.'],
];
foreach ($supportPages as [$uid, $deUid, $sorting, $enTitle, $enSlug, $deTitle, $deSlug, $layout, $enSub, $deSub]) {
    $insertPage(['uid' => $uid, 'pid' => 14, 'sorting' => $sorting, 'title' => $enTitle, 'subtitle' => $enSub, 'slug' => $enSlug, 'backend_layout' => $layout]);
    $insertPage(['uid' => $deUid, 'pid' => 14, 'sorting' => $sorting, 'title' => $deTitle, 'subtitle' => $deSub, 'slug' => $deSlug, 'sys_language_uid' => 1, 'l10n_parent' => $uid, 'l10n_source' => $uid, 'backend_layout' => $layout]);
}

// Legal folder + pages
$insertPage(['uid' => 7, 'pid' => 1, 'sorting' => 600, 'doktype' => 254, 'title' => 'Legal', 'slug' => '/legal']);
$insertPage(['uid' => 107, 'pid' => 1, 'sorting' => 600, 'doktype' => 254, 'title' => 'Rechtliches', 'slug' => '/rechtliches', 'sys_language_uid' => 1, 'l10n_parent' => 7, 'l10n_source' => 7]);

$legalPages = [
    [8, 108, 100, 'Imprint', '/imprint', 'Impressum', '/impressum'],
    [9, 109, 200, 'Privacy Policy', '/privacy', 'Datenschutz', '/datenschutz'],
    [10, 110, 300, 'Terms & Conditions', '/terms', 'AGB', '/agb'],
    [19, 119, 400, 'Intellectual Property', '/intellectual-property', 'Intellectual Property', '/intellectual-property'],
    [20, 120, 500, 'Sitemap', '/sitemap', 'Sitemap', '/sitemap'],
];
foreach ($legalPages as [$uid, $deUid, $sorting, $enTitle, $enSlug, $deTitle, $deSlug]) {
    $insertPage(['uid' => $uid, 'pid' => 7, 'sorting' => $sorting, 'title' => $enTitle, 'slug' => $enSlug, 'backend_layout' => 'pagets__legal']);
    $insertPage(['uid' => $deUid, 'pid' => 7, 'sorting' => $sorting, 'title' => $deTitle, 'slug' => $deSlug, 'sys_language_uid' => 1, 'l10n_parent' => $uid, 'l10n_source' => $uid, 'backend_layout' => 'pagets__legal']);
}

// News storage folder & hidden detail page
$insertPage(['uid' => 11, 'pid' => 1, 'sorting' => 700, 'doktype' => 254, 'title' => 'News Storage', 'slug' => '/news-storage', 'l18n_cfg' => 0]);
$insertPage(['uid' => 12, 'pid' => 6, 'sorting' => 100, 'nav_hide' => 1, 'title' => 'Article', 'slug' => '/news/article', 'backend_layout' => 'pagets__news']);
$insertPage(['uid' => 112, 'pid' => 6, 'sorting' => 100, 'nav_hide' => 1, 'title' => 'Beitrag', 'slug' => '/news/beitrag', 'sys_language_uid' => 1, 'l10n_parent' => 12, 'l10n_source' => 12, 'backend_layout' => 'pagets__news']);

// Strict EN-only fixture page (no DE translation; verifies strict page translation mode on /de/); no_index keeps it out of sitemap.xml
$insertPage(['uid' => 13, 'pid' => 1, 'sorting' => 800, 'nav_hide' => 1, 'no_index' => 1, 'title' => 'EN-Only Release Notice', 'slug' => '/en-only-notice', 'backend_layout' => 'pagets__legal', 'l18n_cfg' => 2]);
// Hidden EN-only e2e fixture: a form whose upload folder never exists, proving uploads fail closed (no_index keeps it out of sitemap.xml)
$insertPage(['uid' => 21, 'pid' => 1, 'sorting' => 900, 'nav_hide' => 1, 'no_index' => 1, 'no_follow' => 1, 'title' => 'Upload Guard Fixture', 'slug' => '/e2e-upload-guard', 'backend_layout' => 'pagets__legal', 'l18n_cfg' => 2]);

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
$attachImage = static function (int $foreignUid, int $pid, string $table, string $fieldName, string $slotOrFile, int $langUid, string $alt, int $l10nParent = 0, int $showInPreview = 0, string $fallbackSvg = 'console-hero.svg') use ($conn, $resolveImageUid, $now): int {
    $uidLocal = $resolveImageUid($slotOrFile, $fallbackSvg);
    if ($uidLocal === 0) {
        return 0;
    }
    $row = [
        'pid' => $pid, 'tstamp' => $now, 'crdate' => $now,
        'uid_local' => $uidLocal,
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

// og_image on the EN-only fixture page: proves a page's own share image replaces the default card rather than joining it
if ($attachImage(13, 13, 'pages', 'og_image', 'console-full-size', 0, 'grandMA3 full-size lighting console') > 0) {
    $conn->update('pages', ['og_image' => 1], ['uid' => 13]);
}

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

$pickNewsField = static function (string $id, string $lang, string $field, string $default) use ($demoNewsById): string {
    $val = $demoNewsById[$id][$lang][$field] ?? null;
    return is_string($val) && trim($val) !== '' ? $val : $default;
};
$pickNewsDate = static function (string $id, string $lang, string $defaultIso) use ($demoNewsById): int {
    $val = $demoNewsById[$id][$lang]['date'] ?? null;
    if (is_string($val) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val) === 1) {
        return (int)strtotime($val . ' 10:00:00');
    }
    return (int)strtotime($defaultIso . ' 10:00:00');
};

$yokEnTitle = $pickNewsField('yok', 'en', 'title', 'YOK Studios delivers stadium show with grandMA3');
$yokDeScrapedTitle = $pickNewsField('yok', 'de', 'title', '');
// Keep localized German title when malighting.com/de/ publishes an untranslated English headline
$yokDeTitle = ($yokDeScrapedTitle !== '' && $yokDeScrapedTitle !== $yokEnTitle)
    ? $yokDeScrapedTitle
    : 'YOK Studios setzt Stadion-Show mit grandMA3 um';

$n1 = $seedNews([
    'uid' => 1, 'datetime' => $pickNewsDate('yok', 'en', '2026-11-13'),
    'title' => $yokEnTitle, 'path_segment' => 'yok-studios-stadium-show',
    'teaser' => $pickNewsField('yok', 'en', 'teaser', 'From 3D pre-visualization to live show programming, grandMA3 controls the entire stadium lighting rig.'),
    'bodytext' => $pickNewsField('yok', 'en', 'bodyHtml', '<p>YOK Studios deployed redundant grandMA3 full-size consoles and Processing Unit XL nodes to manage over 140,000 DMX parameters across the stadium roof and floor trusses.</p><p>Using native GDTF 1.2 fixture profiles and MVR scene exchange, the programming team transferred pre-visualization cues straight into the live touring session.</p>'),
    'fal_media' => 1,
]);
$n1Img = $attachImage($n1, 11, 'tx_news_domain_model_news', 'fal_media', 'news-yok', 0, 'YOK Studios stadium show controlled by grandMA3', 0, NewsFileReference::VIEW_LIST_AND_DETAIL, 'arena-show.svg');
$conn->insert('sys_category_record_mm', ['uid_local' => 1, 'uid_foreign' => $n1, 'tablenames' => 'tx_news_domain_model_news', 'fieldname' => 'categories', 'sorting' => 1]);

$n1De = $seedNews([
    'uid' => 101, 'sys_language_uid' => 1, 'l10n_parent' => 1, 'l10n_source' => 1,
    'datetime' => $pickNewsDate('yok', 'de', '2026-11-13'),
    'title' => $yokDeTitle, 'path_segment' => 'yok-studios-stadion-show',
    'teaser' => $pickNewsField('yok', 'de', 'teaser', 'Vom 3D-Vorvisualisierungsmodell bis zur Live-Programmierung steuert grandMA3 das gesamte Arena-Rigg.'),
    'bodytext' => $pickNewsField('yok', 'de', 'bodyHtml', '<p>YOK Studios setzte redundante grandMA3 full-size Konsolen und Processing Unit XL ein, um über 140.000 DMX-Parameter synchron im Stadion zu steuern.</p><p>Dank nativer GDTF-1.2-Profile und MVR-Austausch gingen alle vorprogrammierten Cues nahtlos in die Live-Show über.</p>'),
    'fal_media' => 1,
]);
$attachImage($n1De, 11, 'tx_news_domain_model_news', 'fal_media', 'news-yok', 1, 'YOK Studios Stadion-Show mit grandMA3', $n1Img, NewsFileReference::VIEW_LIST_AND_DETAIL, 'arena-show.svg');

$chennaiEnTitle = $pickNewsField('chennai', 'en', 'title', 'New Life Worship Center in Chennai chooses grandMA3');
$chennaiDeScrapedTitle = $pickNewsField('chennai', 'de', 'title', '');
$chennaiDeTitle = ($chennaiDeScrapedTitle !== '' && $chennaiDeScrapedTitle !== $chennaiEnTitle)
    ? $chennaiDeScrapedTitle
    : 'New Life Worship Center in Chennai wählt grandMA3';

$n2 = $seedNews([
    'uid' => 2, 'datetime' => $pickNewsDate('chennai', 'en', '2026-10-27'),
    'title' => $chennaiEnTitle, 'path_segment' => 'new-life-worship-center-chennai',
    'teaser' => $pickNewsField('chennai', 'en', 'teaser', 'Integrated lighting control for broadcast and live productions inside a 25,000-seat multi-purpose venue.'),
    'bodytext' => $pickNewsField('chennai', 'en', 'bodyHtml', '<p>The permanent installation combines grandMA3 light consoles with MA Network Switches and 8Port Nodes for deterministic sACN and MA-Net3 distribution.</p>'),
    'fal_media' => 1,
]);
$n2Img = $attachImage($n2, 11, 'tx_news_domain_model_news', 'fal_media', 'news-chennai', 0, 'New Life Worship Center in Chennai lighting rig controlled by grandMA3', 0, NewsFileReference::VIEW_LIST_AND_DETAIL, 'arena-show.svg');
$conn->insert('sys_category_record_mm', ['uid_local' => 3, 'uid_foreign' => $n2, 'tablenames' => 'tx_news_domain_model_news', 'fieldname' => 'categories', 'sorting' => 1]);

$n2De = $seedNews([
    'uid' => 102, 'sys_language_uid' => 1, 'l10n_parent' => 2, 'l10n_source' => 2,
    'datetime' => $pickNewsDate('chennai', 'de', '2026-10-27'),
    'title' => $chennaiDeTitle, 'path_segment' => 'new-life-worship-center-chennai',
    'teaser' => $pickNewsField('chennai', 'de', 'teaser', 'Integrierte Lichtsteuerung für Broadcast und Live-Veranstaltungen in einer 25.000-Plätze-Multifunktionshalle.'),
    'bodytext' => $pickNewsField('chennai', 'de', 'bodyHtml', '<p>Die Festinstallation kombiniert grandMA3 light Konsolen mit MA Network Switches und 8Port Nodes für ausfallsichere MA-Net3-Verteilung.</p>'),
    'fal_media' => 1,
]);
$attachImage($n2De, 11, 'tx_news_domain_model_news', 'fal_media', 'news-chennai', 1, 'New Life Worship Center in Chennai mit grandMA3 Lichtsteuerung', $n2Img, NewsFileReference::VIEW_LIST_AND_DETAIL, 'arena-show.svg');

// Story 3 (EN-ONLY -> verifies DE fallback to EN on /de/news!)
$n3 = $seedNews([
    'uid' => 3, 'datetime' => $pickNewsDate('patent', 'en', '2026-11-18'),
    'title' => 'MA Lighting secures design patent victory in China', 'path_segment' => 'ma-lighting-design-patent-china',
    'teaser' => $pickNewsField('patent', 'en', 'teaser', 'Court confirms industrial design rights against counterfeit hardware, protecting original German engineering.'),
    'bodytext' => $pickNewsField('patent', 'en', 'bodyHtml', '<p>The ruling reinforces MA Lighting International GmbH intellectual property protections for original grandMA3 console hardware designs worldwide.</p>'),
    'fal_media' => 1,
]);
$attachImage($n3, 11, 'tx_news_domain_model_news', 'fal_media', 'news-patent', 0, 'MA Lighting grandMA3 original industrial design protection notice', 0, NewsFileReference::VIEW_LIST_AND_DETAIL, 'console-hero.svg');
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
    $refs['heroImg'] = $attachImage($heroUid, 1, 'tt_content', 'malighting_hero_image', 'hero', $langUid, $copy['hero']['img_alt'], $enRefs['heroImg'] ?? 0, 0, 'console-hero.svg');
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
    $refs['consoleImgs'] = [];
    foreach ($copy['comparator']['consoles'] as $i => $c) {
        $enChild = $enRefs['consoles'][$i] ?? 0;
        $conn->insert('malighting_consolecomparator_consoles', [
            'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $compUid,
            'tab_label' => $c['tab'], 'model_name' => $c['name'], 'description' => $c['desc'],
            'image' => 1,
            'cta_label' => $c['cta'], 'cta_link' => 't3://page?uid=4',
            'spec_1_label' => $c['s1l'], 'spec_1_value' => $c['s1v'],
            'spec_2_label' => $c['s2l'], 'spec_2_value' => $c['s2v'],
            'spec_3_label' => $c['s3l'], 'spec_3_value' => $c['s3v'],
            'spec_4_label' => $c['s4l'], 'spec_4_value' => $c['s4v'],
        ]);
        $consoleUid = (int)$conn->lastInsertId();
        $refs['consoles'][$i] = $consoleUid;
        $refs['consoleImgs'][$i] = $attachImage(
            $consoleUid,
            1,
            'malighting_consolecomparator_consoles',
            'image',
            $c['slot'],
            $langUid,
            $c['img_alt'],
            $enRefs['consoleImgs'][$i] ?? 0,
            0,
            $c['fallback_svg']
        );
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
    $refs['netImg'] = $attachImage($netUid, 1, 'tt_content', 'malighting_networkspecs_image', 'network-switch', $langUid, $copy['network']['img_alt'], $enRefs['netImg'] ?? 0, 0, 'network-rack.svg');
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

    // 4. Live ext:news teaser on Startseite (header_layout=100 prevents duplicate FSC wrapper header)
    $enNews = $enRefs['news'] ?? 0;
    $conn->insert('tt_content', [
        'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 400,
        'CType' => 'news_newsliststicky', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enNews, 'l10n_source' => $enNews,
        'header' => $copy['news']['header'],
        'header_layout' => 100,
        'subheader' => $copy['news']['subheader'],
        'pages' => '11',
    ]);
    $refs['news'] = (int)$conn->lastInsertId();

    // 5. Resource Grid / MA University stepped progression ladder
    $enRes = $enRefs['res'] ?? 0;
    $conn->insert('tt_content', [
        'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 500,
        'CType' => 'malighting_resource_grid', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enRes, 'l10n_source' => $enRes,
        'header' => $copy['resources']['header'], 'bodytext' => $copy['resources']['bodytext'],
        'malighting_resourcegrid_image' => 1,
        'malighting_resourcegrid_cards' => count($copy['resources']['cards']),
        'malighting_resourcegrid_levels' => count($copy['resources']['levels']),
    ]);
    $resUid = (int)$conn->lastInsertId();
    $refs['res'] = $resUid;
    $refs['resImg'] = $attachImage($resUid, 1, 'tt_content', 'malighting_resourcegrid_image', 'training-studio', $langUid, $copy['resources']['img_alt'], $enRefs['resImg'] ?? 0, 0, 'training-studio.svg');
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
    $refs['resLevels'] = [];
    foreach ($copy['resources']['levels'] as $i => [$code, $title, $desc, $link, $isCapstone]) {
        $enChild = $enRefs['resLevels'][$i] ?? 0;
        $conn->insert('malighting_resourcegrid_levels', [
            'pid' => 1, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $resUid,
            'step_code' => $code, 'title' => $title, 'description' => $desc,
            'link' => $link, 'is_capstone' => $isCapstone,
        ]);
        $refs['resLevels'][$i] = (int)$conn->lastInsertId();
    }

    return $refs;
};

$enStartRefs = $seedStartseite(0, [
    'hero' => [
        'header' => 'Lighting control for the world’s largest stages.',
        'bodytext' => 'MA Lighting’s grandMA3 combines German mechanical precision with a scalable system architecture up to 250,000 DMX parameters.',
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
            ['slot' => 'console-full-size', 'fallback_svg' => 'console-hero.svg', 'img_alt' => 'grandMA3 full-size lighting console hardware view', 'tab' => 'grandMA3 full-size', 'name' => 'grandMA3 full-size', 'desc' => 'The flagship console for stadium tours, broadcast studios, and opera houses. Three integrated 15.6-inch multi-touch monitors and 120 physical playbacks.', 'cta' => 'Download datasheet & CAD', 's1l' => 'DMX Parameters (native / max)', 's1v' => '20,480 / 250,000', 's2l' => 'Motorized Faders & Encoders', 's2v' => '30 Faders · 90 Encoders', 's3l' => 'DMX512 Outputs', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Dimensions / Weight', 's4v' => '1256 × 539 mm · 44 kg'],
            ['slot' => 'console-light', 'fallback_svg' => 'console-hero.svg', 'img_alt' => 'grandMA3 light lighting console hardware view', 'tab' => 'grandMA3 light', 'name' => 'grandMA3 light', 'desc' => 'The versatile workhorse for festivals, theatre, and mid-size touring. Compact footprint with two 15.6-inch touchscreens and 60 playbacks.', 'cta' => 'Download datasheet & CAD', 's1l' => 'DMX Parameters (native / max)', 's1v' => '16,384 / 250,000', 's2l' => 'Motorized Faders & Encoders', 's2v' => '15 Faders · 60 Encoders', 's3l' => 'DMX512 Outputs', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Dimensions / Weight', 's4v' => '860 × 663 mm · 21.5 kg'],
            ['slot' => 'console-compact-xt', 'fallback_svg' => 'console-hero.svg', 'img_alt' => 'grandMA3 compact XT portable lighting console hardware view', 'tab' => 'grandMA3 compact XT', 'name' => 'grandMA3 compact XT', 'desc' => 'Maximum mobility in fly-pack format with two integrated multi-touch screens and the complete grandMA3 command section.', 'cta' => 'Download datasheet & CAD', 's1l' => 'DMX Parameters (native / max)', 's1v' => '8,192 / 250,000', 's2l' => 'Motorized Faders & Encoders', 's2v' => '10 Faders · 40 Encoders', 's3l' => 'DMX512 Outputs', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Dimensions / Weight', 's4v' => '655 × 501 mm · 16.3 kg'],
            ['slot' => 'console-pu-xl', 'fallback_svg' => 'network-rack.svg', 'img_alt' => 'grandMA3 processing unit XL 2U rack hardware view', 'tab' => 'Processing Unit XL', 'name' => 'grandMA3 processing unit XL', 'desc' => 'Dedicated 2U rack computing power to expand large sessions up to 250,000 synchronized DMX parameters.', 'cta' => 'Download datasheet & CAD', 's1l' => 'Parameter Expansion', 's1v' => '+16,384 Parameters', 's2l' => 'Network Interfaces', 's2v' => '2x EtherCON 1 Gbit/s', 's3l' => 'DMX512 Outputs', 's3v' => '8x XLR 5-Pin (optically isolated)', 's4l' => 'Form Factor / Weight', 's4v' => '19" 2U · 6.4 kg'],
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
        'header' => 'MA University — Be your Best.',
        'bodytext' => 'Build your success brick by brick with globally standardized hands-on training, free e-learning, and grandMA3 software tools.',
        'img_alt' => 'grandMA3 onPC command wing XT hardware for MA University training and software workflows',
        'cards' => [
            ['E-Learning', 'Free self-paced modules', 'tertiary', 'Start e-learning', 't3://page?uid=5', 'arrow_forward'],
            ['Software & Downloads', 'grandMA3 v2.3.1 · Startshow', 'default', 'Open downloads', 't3://page?uid=4', 'download'],
            ['Online Manuals & Edutainment', 'grandMA3 · Video Tutorials', 'default', 'Open manuals', 't3://page?uid=4', 'menu_book'],
            ['MA Forum', 'Direct operator & trainer exchange', 'default', 'Visit MA University', 't3://page?uid=5', 'arrow_forward'],
        ],
        'levels' => [
            ['', 'First steps', 'MA Starter Pack, free e-learning, built-in MA Startshow & DMX-key starter', 't3://page?uid=5', 0],
            ['', 'grandMA3 Essentials Training', 'Basics · Simple Programming · Presets and Cues · Phaser', 't3://page?uid=5', 0],
            ['', 'grandMA3 User Training', 'Basics · Simple Programming · Presets and Sequences · Phaser · Further Functions and Settings', 't3://page?uid=5', 0],
            ['', 'grandMA3 Advanced Training', 'Fixture Type Editing · Phasers · Recipes · Masks and Worlds · Timecode', 't3://page?uid=5', 0],
            ['', 'MA System Specialist', 'Basics · Systems — dedicated system & network training with MA certified trainers', 't3://page?uid=5', 1],
        ],
    ],
]);

$seedStartseite(1, [
    'hero' => [
        'header' => 'Lichtsteuerung für die größten Bühnen der Welt.',
        'bodytext' => 'grandMA3 von MA Lighting verbindet mechanische Präzision aus Deutschland mit einer skalierbaren Systemarchitektur bis zu 250.000 DMX-Parametern.',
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
            ['slot' => 'console-full-size', 'fallback_svg' => 'console-hero.svg', 'img_alt' => 'grandMA3 full-size Lichtstellpult Produktansicht', 'tab' => 'grandMA3 full-size', 'name' => 'grandMA3 full-size', 'desc' => 'Das Flaggschiff für internationale Stadion-Tourneen, TV-Studios und Opernhäuser. Drei integrierte 15,6-Zoll-Multi-Touch-Monitore und 120 physische Playbacks.', 'cta' => 'Datenblatt & CAD laden', 's1l' => 'DMX-Parameter (nativ / max)', 's1v' => '20.480 / 250.000', 's2l' => 'Motorfader & Encoder', 's2v' => '30 Fader · 90 Drehgeber', 's3l' => 'DMX512-Ausgänge', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Abmessungen / Gewicht', 's4v' => '1256 × 539 mm · 44 kg'],
            ['slot' => 'console-light', 'fallback_svg' => 'console-hero.svg', 'img_alt' => 'grandMA3 light Lichtstellpult Produktansicht', 'tab' => 'grandMA3 light', 'name' => 'grandMA3 light', 'desc' => 'Das universelle Arbeitspferd für Festivals, Theater und mittlere Tourneen. Kompakte Stellfläche mit zwei 15,6-Zoll-Touchscreens und 60 Playbacks.', 'cta' => 'Datenblatt & CAD laden', 's1l' => 'DMX-Parameter (nativ / max)', 's1v' => '16.384 / 250.000', 's2l' => 'Motorfader & Encoder', 's2v' => '15 Fader · 60 Drehgeber', 's3l' => 'DMX512-Ausgänge', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Abmessungen / Gewicht', 's4v' => '860 × 663 mm · 21,5 kg'],
            ['slot' => 'console-compact-xt', 'fallback_svg' => 'console-hero.svg', 'img_alt' => 'grandMA3 compact XT mobiles Lichtstellpult Produktansicht', 'tab' => 'grandMA3 compact XT', 'name' => 'grandMA3 compact XT', 'desc' => 'Maximale Mobilität im Handgepäck-Format mit zwei integrierten Multi-Touch-Bildschirmen und vollwertigem grandMA3 Kommando-Layout.', 'cta' => 'Datenblatt & CAD laden', 's1l' => 'DMX-Parameter (nativ / max)', 's1v' => '8.192 / 250.000', 's2l' => 'Motorfader & Encoder', 's2v' => '10 Fader · 40 Drehgeber', 's3l' => 'DMX512-Ausgänge', 's3v' => '6x XLR 5-Pin + 1x In', 's4l' => 'Abmessungen / Gewicht', 's4v' => '655 × 501 mm · 16,3 kg'],
            ['slot' => 'console-pu-xl', 'fallback_svg' => 'network-rack.svg', 'img_alt' => 'grandMA3 processing unit XL 2HE-Rack Produktansicht', 'tab' => 'Processing Unit XL', 'name' => 'grandMA3 processing unit XL', 'desc' => 'Rechenleistung im 2HE-Rackformat zur Erweiterung großer Sessions auf bis zu 250.000 synchronisierte DMX-Parameter.', 'cta' => 'Datenblatt & CAD laden', 's1l' => 'Parameter-Erweiterung', 's1v' => '+16.384 Parameter', 's2l' => 'Netzwerk-Interfaces', 's2v' => '2x EtherCON 1 Gbit/s', 's3l' => 'DMX512-Ausgänge', 's3v' => '8x XLR 5-Pin (optisch isoliert)', 's4l' => 'Bauform / Gewicht', 's4v' => '19" 2HE · 6,4 kg'],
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
        'header' => 'MA University — Be your Best.',
        'bodytext' => 'Bau dir deinen Erfolg — Stein für Stein mit unseren zertifizierten Präsenzschulungen, kostenlosem E-Learning und grandMA3 Software-Tools.',
        'img_alt' => 'grandMA3 onPC command wing XT Hardware für MA University Trainings und Software-Workflows',
        'cards' => [
            ['E-Learning', 'Kostenlose Online-Module', 'tertiary', 'E-Learning starten', 't3://page?uid=5', 'arrow_forward'],
            ['Software & Downloads', 'grandMA3 v2.3.1 · Startshow', 'default', 'Downloads öffnen', 't3://page?uid=4', 'download'],
            ['Online Manuals & Edutainment', 'grandMA3 · Video-Tutorials', 'default', 'Handbücher öffnen', 't3://page?uid=4', 'menu_book'],
            ['MA Forum', 'Austausch mit Trainern & Anwendern', 'default', 'MA University öffnen', 't3://page?uid=5', 'arrow_forward'],
        ],
        'levels' => [
            ['', 'First steps', 'MA Starter Pack, kostenloses E-Learning, MA Startshow & DMX-key starter', 't3://page?uid=5', 0],
            ['', 'grandMA3 Essentials Training', 'Grundlagen · Einfache Programmierung · Presets und Cues · Phaser', 't3://page?uid=5', 0],
            ['', 'grandMA3 User Training', 'Grundlagen · Einfache Programmierung · Presets und Sequenzen · Phaser · Weitere Funktionen und Einstellungen', 't3://page?uid=5', 0],
            ['', 'grandMA3 Advanced Training', 'Fixture Type Editing · Phasers · Recipes · Masks and Worlds · Timecode', 't3://page?uid=5', 0],
            ['', 'MA System Specialist', 'Grundlagen · Systems — dediziertes System- & Netzwerk-Training mit zertifizierten MA Trainern', 't3://page?uid=5', 1],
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
    $imgId = $attachImage($pHeroUid, 2, 'tt_content', 'malighting_hero_image', 'console-full-size', $langUid, 'grandMA3 full-size', $isDe ? $enSub['pHeroImg'] : 0, 0, 'console-hero.svg');
    if (!$isDe) {
        $enSub['pHeroImg'] = $imgId;
    }
    foreach ([
        [$isDe ? '20.480 / 250.000' : '20,480 / 250,000', $isDe ? 'DMX-Parameter' : 'DMX Parameters', 'default'],
        ['30 / 90', $isDe ? 'Fader / Drehgeber' : 'Faders / Encoders', 'tertiary'],
        ['44 kg', $isDe ? 'Gewicht' : 'Weight', 'amber'],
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

    // Product Specs table (colPos 0) on uid=2 — prefers live-scraped grandMA3 specs when available
    $scrapedSpecsKey = $isDe ? 'deSpecs' : 'enSpecs';
    $scrapedFullSizeSpecs = is_array($demoManifest) && isset($demoManifest['products']['full-size'][$scrapedSpecsKey]) && is_array($demoManifest['products']['full-size'][$scrapedSpecsKey])
        ? $demoManifest['products']['full-size'][$scrapedSpecsKey]
        : [];

    if (count($scrapedFullSizeSpecs) > 0) {
        $specs = [];
        foreach (array_slice($scrapedFullSizeSpecs, 0, 10) as $row) {
            $param = is_string($row['label'] ?? null) ? mb_strimwidth($row['label'], 0, 240, '…', 'UTF-8') : '';
            $val = is_string($row['value'] ?? null) ? mb_strimwidth($formatLocaleNumbers($row['value'], $isDe), 0, 1000, '…', 'UTF-8') : '';
            if ($param !== '' && $val !== '') {
                $cat = match (true) {
                    stripos($param, 'parameter') !== false => 'System',
                    stripos($param, 'volt') !== false || stripos($param, 'power') !== false || stripos($param, 'leistung') !== false || stripos($param, 'spannung') !== false => $isDe ? 'Elektrik' : 'Electrical',
                    stripos($param, 'connector') !== false || stripos($param, 'anschl') !== false => $isDe ? 'Anschlüsse' : 'Connectors',
                    default => $isDe ? 'Mechanik' : 'Mechanical',
                };
                $specs[] = [$cat, $param, $val];
            }
        }
    } else {
        $specs = [
            [$isDe ? 'System' : 'System', $isDe ? 'Parameter nativ' : 'Real-time Parameters (native)', $isDe ? '20.480' : '20,480'],
            [$isDe ? 'System' : 'System', $isDe ? 'Max. Session-Parameter' : 'Max. Session Parameters', $isDe ? '250.000' : '250,000'],
            [$isDe ? 'Steuerung' : 'Control', $isDe ? 'Motorfader (60 mm)' : 'Motorized Faders (60 mm)', '30'],
            [$isDe ? 'Steuerung' : 'Control', $isDe ? 'Dual-Encoder (16 Bit)' : 'Dual Encoders (16 Bit)', '5 + 90 Rotary'],
            [$isDe ? 'Anschlüsse' : 'Connectors', 'DMX512-A', '6x XLR 5-Pin Out · 1x In'],
            [$isDe ? 'Anschlüsse' : 'Connectors', 'Ethernet (MA-Net3 / sACN / Art-Net)', '3x EtherCON 1 Gbit/s'],
            [$isDe ? 'Mechanik' : 'Mechanical', $isDe ? 'Abmessungen (B × T × H)' : 'Dimensions (W × D × H)', '1256 × 539 × 181 mm'],
            [$isDe ? 'Elektrik' : 'Electrical', $isDe ? 'Netzspannung' : 'Operating Voltage', '100–240 V AC · 50/60 Hz'],
        ];
    }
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
    $nImgId = $attachImage($nHeroUid, 3, 'tt_content', 'malighting_hero_image', 'network-switch', $langUid, 'MA Network Switch', $isDe ? $enSub['nHeroImg'] : 0, 0, 'network-rack.svg');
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
        'header_layout' => 100,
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

    // Dedicated MA University page (uid=5): stepped 5-level ladder + onPC training hardware band
    $uniCards = $isDe
        ? [
            ['E-Learning', 'Kostenlose Online-Module', 'tertiary', 'E-Learning starten', 't3://page?uid=4', 'arrow_forward'],
            ['Edutainment — Watch and learn', 'Video-Tutorials & MA Tips', 'default', 'Tutorials ansehen', 't3://page?uid=4', 'menu_book'],
            ['Software & Demo-Showfiles', 'grandMA3 onPC & Startshow', 'default', 'Downloads öffnen', 't3://page?uid=4', 'download'],
            ['MA Forum', 'Weltweiter Experten-Austausch', 'default', 'Community entdecken', 't3://page?uid=6', 'arrow_forward'],
        ]
        : [
            ['E-Learning', 'Free self-paced modules', 'tertiary', 'Start e-learning', 't3://page?uid=4', 'arrow_forward'],
            ['Edutainment — Watch and learn', 'Video tutorials & MA Tips', 'default', 'Watch tutorials', 't3://page?uid=4', 'menu_book'],
            ['Software & Demo Showfiles', 'grandMA3 onPC & Startshow', 'default', 'Open downloads', 't3://page?uid=4', 'download'],
            ['MA Forum', 'Global operator community', 'default', 'Explore community', 't3://page?uid=6', 'arrow_forward'],
        ];
    $uniLevels = $isDe
        ? [
            ['', 'First steps', 'MA Starter Pack, kostenloses E-Learning, MA Startshow & DMX-key starter', 't3://page?uid=4', 0],
            ['', 'grandMA3 Essentials Training', 'Grundlagen · Einfache Programmierung · Presets und Cues · Phaser', 't3://page?uid=4', 0],
            ['', 'grandMA3 User Training', 'Grundlagen · Einfache Programmierung · Presets und Sequenzen · Phaser · Weitere Funktionen und Einstellungen', 't3://page?uid=4', 0],
            ['', 'grandMA3 Advanced Training', 'Fixture Type Editing · Phasers · Recipes · Masks and Worlds · Timecode', 't3://page?uid=4', 0],
            ['', 'MA System Specialist', 'Grundlagen · Systems — dediziertes System- & Netzwerk-Training mit zertifizierten MA Trainern', 't3://page?uid=4', 1],
        ]
        : [
            ['', 'First steps', 'MA Starter Pack, free e-learning, built-in MA Startshow & DMX-key starter', 't3://page?uid=4', 0],
            ['', 'grandMA3 Essentials Training', 'Basics · Simple Programming · Presets and Cues · Phaser', 't3://page?uid=4', 0],
            ['', 'grandMA3 User Training', 'Basics · Simple Programming · Presets and Sequences · Phaser · Further Functions and Settings', 't3://page?uid=4', 0],
            ['', 'grandMA3 Advanced Training', 'Fixture Type Editing · Phasers · Recipes · Masks and Worlds · Timecode', 't3://page?uid=4', 0],
            ['', 'MA System Specialist', 'Basics · Systems — dedicated system & network training with MA certified trainers', 't3://page?uid=4', 1],
        ];

    $enUniRes = $isDe ? $enSub['uniRes'] : 0;
    $conn->insert('tt_content', [
        'pid' => 5, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
        'CType' => 'malighting_resource_grid', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enUniRes, 'l10n_source' => $enUniRes,
        'header' => 'MA University — Be your Best.',
        'bodytext' => $isDe
            ? 'Bau dir deinen Erfolg — Stein für Stein mit den weltweit einheitlich zertifizierten Präsenz- und E-Learning-Kursen der MA University.'
            : 'Build your success — brick by brick with globally standardized hands-on training and free e-learning from MA University.',
        'malighting_resourcegrid_image' => 0,
        'malighting_resourcegrid_cards' => count($uniCards),
        'malighting_resourcegrid_levels' => count($uniLevels),
    ]);
    $uniResUid = (int)$conn->lastInsertId();
    if (!$isDe) {
        $enSub['uniRes'] = $uniResUid;
    }
    foreach ($uniCards as $i => [$title, $sub, $tone, $cta, $link, $icon]) {
        $enChild = $isDe ? $enSub['uniCards'][$i] : 0;
        $conn->insert('malighting_resourcegrid_cards', [
            'pid' => 5, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $uniResUid, 'title' => $title, 'subtitle' => $sub, 'accent_tone' => $tone,
            'cta_label' => $cta, 'cta_link' => $link, 'icon' => $icon,
        ]);
        if (!$isDe) {
            $enSub['uniCards'][$i] = (int)$conn->lastInsertId();
        }
    }
    foreach ($uniLevels as $i => [$code, $title, $desc, $link, $isCapstone]) {
        $enChild = $isDe ? $enSub['uniLevels'][$i] : 0;
        $conn->insert('malighting_resourcegrid_levels', [
            'pid' => 5, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $uniResUid,
            'step_code' => $code, 'title' => $title, 'description' => $desc,
            'link' => $link, 'is_capstone' => $isCapstone,
        ]);
        if (!$isDe) {
            $enSub['uniLevels'][$i] = (int)$conn->lastInsertId();
        }
    }

    // Second band on MA University page: Hands-on Training & Starter Pack hardware showcase
    $uniLabRows = $isDe
        ? [
            ['MA Starter Pack', 'Kostenlose onPC Software + vorprogrammierte Startshow', 'grandMA3 onPC', 'tertiary'],
            ['E-Learning Plattform', 'Interaktive Module, Videos und Wissens-Quizzes', '24/7 kostenlos', 'tertiary'],
            ['Zertifizierte Trainer', 'Einheitliches Curriculum über weltweite Partner', 'MA Certified', 'amber'],
            ['Hands-on Hardware', 'Praxis-Übungen an echten grandMA3 Konsolen & Wings', 'Vor Ort', 'default'],
        ]
        : [
            ['MA Starter Pack', 'Free onPC software paired with pre-built startshow', 'grandMA3 onPC', 'tertiary'],
            ['E-Learning Platform', 'Self-paced interactive modules, videos & quizzes', 'Free 24/7', 'tertiary'],
            ['Certified Trainers', 'Globally standardized curriculum via local distributors', 'MA Certified', 'amber'],
            ['Hands-On Hardware', 'In-person labs on real grandMA3 consoles & wings', 'On-site Labs', 'default'],
        ];
    $enUniLab = $isDe ? $enSub['uniLab'] : 0;
    $conn->insert('tt_content', [
        'pid' => 5, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 200,
        'CType' => 'malighting_network_specs', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enUniLab, 'l10n_source' => $enUniLab,
        'header' => $isDe ? 'Software. Hardware. Praxis-Training.' : 'Software. Hardware. Hands-On Practice.',
        'bodytext' => $isDe
            ? 'Starte am eigenen Laptop mit grandMA3 onPC und steige im zertifizierten Präsenztraining nahtlos auf das Pult um.'
            : 'Start on your own laptop with grandMA3 onPC, then step straight onto certified hardware desks with MA trainers worldwide.',
        'malighting_networkspecs_image' => 1,
        'malighting_networkspecs_spec_rows' => count($uniLabRows),
    ]);
    $uniLabUid = (int)$conn->lastInsertId();
    if (!$isDe) {
        $enSub['uniLab'] = $uniLabUid;
    }
    $uniLabImg = $attachImage($uniLabUid, 5, 'tt_content', 'malighting_networkspecs_image', 'training-studio', $langUid, $isDe ? 'grandMA3 onPC command wing XT Trainings-Hardware' : 'grandMA3 onPC command wing XT training hardware', $isDe ? $enSub['uniLabImg'] : 0, 0, 'training-studio.svg');
    if (!$isDe) {
        $enSub['uniLabImg'] = $uniLabImg;
    }
    foreach ($uniLabRows as $i => [$title, $desc, $telemetry, $tone]) {
        $enChild = $isDe ? $enSub['uniLabRows'][$i] : 0;
        $conn->insert('malighting_networkspecs_spec_rows', [
            'pid' => 5, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $uniLabUid, 'title' => $title, 'description' => $desc, 'telemetry' => $telemetry, 'accent_tone' => $tone,
        ]);
        if (!$isDe) {
            $enSub['uniLabRows'][$i] = (int)$conn->lastInsertId();
        }
    }

    // Legal pages (uid=8, 9, 10)
    $legalContent = [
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

// Support section (uid=14..18): link-ledger Content Blocks, EN parents first, DE overlays second
$seedLedger = static function (int $pid, int $sorting, int $langUid, array $enRef, string $header, string $bodytext, array $rows) use ($conn, $now): array {
    $enParent = $enRef['uid'] ?? 0;
    $conn->insert('tt_content', [
        'pid' => $pid, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => $sorting,
        'CType' => 'malighting_link_ledger', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enParent, 'l10n_source' => $enParent,
        'header' => $header, 'bodytext' => $bodytext,
        'malighting_linkledger_rows' => count($rows),
    ]);
    $ref = ['uid' => (int)$conn->lastInsertId(), 'rows' => []];
    foreach ($rows as $i => [$title, $meta, $link, $tone]) {
        $enChild = $enRef['rows'][$i] ?? 0;
        $conn->insert('malighting_linkledger_rows', [
            'pid' => $pid, 'tstamp' => $now, 'crdate' => $now, 'sorting' => ($i + 1) * 100,
            'sys_language_uid' => $langUid, 'l10n_parent' => $enChild, 'l10n_source' => $enChild,
            'foreign_table_parent_uid' => $ref['uid'], 'title' => $title, 'meta' => $meta, 'link' => $link, 'accent_tone' => $tone,
        ]);
        $ref['rows'][$i] = (int)$conn->lastInsertId();
    }
    return $ref;
};

$enLedgers = [];
foreach ([0, 1] as $langUid) {
    $isDe = $langUid === 1;
    $ledgers = [
        'fixtureShare' => [16, 100,
            'MA Fixture Share',
            $isDe
                ? 'Fixture-Bibliothek für die grandMA3-, grandMA2- und dot2-Serie, inklusive grandMA2 GDTF Converter, der eine hochgeladene GDTF-Datei in ein grandMA2-Fixture-Profil umwandelt.'
                : 'Fixture type library for the grandMA3, grandMA2, and dot2 series, including a grandMA2 GDTF converter that turns an uploaded GDTF file into a grandMA2 fixture profile.',
            [
                [$isDe ? 'MA Fixture Share öffnen' : 'Open MA Fixture Share', 'fixtureshare.malighting.com', 'https://fixtureshare.malighting.com', 'tertiary'],
                [$isDe ? 'Benutzerhandbuch MA Fixture Share' : 'MA Fixture Share user manual', 'help.malighting.com', 'https://help.malighting.com/utility/en/help/ma_fixture_share/index.html', 'default'],
            ],
        ],
        'gdtfShare' => [16, 200,
            'GDTF Share',
            $isDe
                ? 'Bibliothek mit GDTF-Dateien für relevante Modi und Firmware-Versionen. Beide Datenbanken werden laufend aktualisiert.'
                : 'Library of GDTF files covering the relevant modes and firmware versions. Both databases are updated continuously.',
            [
                [$isDe ? 'GDTF Share öffnen' : 'Open GDTF Share', 'gdtf-share.com', 'https://gdtf-share.com/?cont=share', 'tertiary'],
            ],
        ],

        // Hub (uid 14)
        'hubUrgent' => [14, 100,
            $isDe ? 'Hilfe jetzt' : 'Get help now',
            $isDe
                ? 'Problem während einer Show? Ruf die Hotline an. Alles andere geht über die Support-Anfrage.'
                : 'Problem during a show? Call the hotline. Everything else goes through a support request.',
            [
                [$isDe ? '24/7-Notfall-Hotline' : '24/7 emergency hotline', '+49 5251 68 88 65 99 · ' . ($isDe ? 'nur für Notfälle' : 'emergencies only'), 'tel:+49525168886599', 'amber'],
                [$isDe ? 'Support-Anfrage senden' : 'Send a support request', $isDe ? 'Mo–Fr, 8:30–17:00 Uhr' : 'Mon–Fri, 8:30–17:00', 't3://page?uid=18', 'default'],
                [$isDe ? 'Lokalen MA-Spezialisten finden' : 'Find your local MA specialist', 'malighting.com', $isDe ? 'https://www.malighting.com/de/unternehmen/ma-weltweit/weltweite-praesenz/' : 'https://www.malighting.com/company/ma-worldwide/worldwide-presence/', 'default'],
            ],
        ],
        'hubSelf' => [14, 200,
            $isDe ? 'Selbst nachschlagen' : 'Help yourself',
            $isDe
                ? 'Handbücher, Fixture-Bibliotheken, Software und die Community.'
                : 'Manuals, fixture libraries, software, and the community.',
            [
                [$isDe ? 'Online-Manuals' : 'Online manuals', 'help.malighting.com', 't3://page?uid=15', 'default'],
                ['Fixture Share', 'fixtureshare.malighting.com · gdtf-share.com', 't3://page?uid=16', 'default'],
                ['Downloads', $isDe ? 'Software, Datenblätter, Kurzanleitungen' : 'Software, datasheets, quick guides', 't3://page?uid=4', 'default'],
                [$isDe ? 'MA Forum' : 'MA forum', 'forum.malighting.com', 'https://forum.malighting.com/', 'tertiary'],
                ['MA Tips', 'youtube.com', 'https://www.youtube.com/playlist?list=PL4Z9H4cy8XwxpV9wMLUWeuhKWY2TI_ipT', 'tertiary'],
            ],
        ],
        // Contact & Hotline (uid 17): three channels, ordered by urgency
        'contactLocal' => [17, 100,
            $isDe ? 'Lokaler Support' : 'Local support',
            $isDe
                ? 'Dein lokaler MA-Produktspezialist kennt deine Region und Sprache. Die Seite MA Weltweit führt dich zum richtigen Kontakt.'
                : 'Your local MA product specialist knows your region and language. The MA Worldwide page leads you to the right contact.',
            [
                [$isDe ? 'MA Weltweit' : 'MA Worldwide', 'malighting.com', $isDe ? 'https://www.malighting.com/de/unternehmen/ma-weltweit/weltweite-praesenz/' : 'https://www.malighting.com/company/ma-worldwide/worldwide-presence/', 'default'],
            ],
        ],
        'contactCentral' => [17, 200,
            $isDe ? 'Zentraler Support' : 'Central support',
            $isDe
                ? 'Support-Anfragen per Formular beantwortet der zentrale Support in Paderborn, Montag bis Freitag von 8:30 bis 17:00 Uhr.'
                : 'Central support in Paderborn answers support requests sent through the form, Monday to Friday from 8:30 to 17:00.',
            [
                [$isDe ? 'Support-Anfrage senden' : 'Send a support request', $isDe ? 'Mo–Fr, 8:30–17:00 Uhr' : 'Mon–Fri, 8:30–17:00', 't3://page?uid=18', 'default'],
                [$isDe ? 'Telefon Zentrale' : 'Phone, main office', '+49 52 51 68 88 65 10', 'tel:+49525168886510', 'default'],
                ['E-Mail', 'sales@malighting.com', 'mailto:sales@malighting.com', 'default'],
            ],
        ],
        'contactEmergency' => [17, 300,
            $isDe ? 'Notfall-Hotline' : 'Emergency hotline',
            $isDe
                ? 'Rund um die Uhr besetzt, ausschließlich für Notfälle, zum Beispiel ein Konsolenausfall während einer laufenden Show.'
                : 'Staffed around the clock, for emergencies only, for example a console failure during a live show.',
            [
                ['+49 5251 68 88 65 99', $isDe ? '24 Stunden, 7 Tage · nur für Notfälle' : '24 hours, 7 days · emergencies only', 'tel:+49525168886599', 'amber'],
            ],
        ],
        // Support request (uid 18): intro above the form
        'requestIntro' => [18, 100,
            $isDe ? 'Beschreibe dein Problem' : 'Describe your problem',
            $isDe
                ? 'Nenne Produkt und Software-Version und hänge wenn möglich ein Log oder einen Screenshot an. Der zentrale Support antwortet Montag bis Freitag von 8:30 bis 17:00 Uhr. Bei einem Notfall während einer Show ruf stattdessen die 24/7-Hotline an.'
                : 'Name the product and software version and attach a log or screenshot if you can. Central support answers Monday to Friday from 8:30 to 17:00. For an emergency during a show, call the 24/7 hotline instead.',
            [],
        ],
    ];

    // Online Manuals (uid 15): one ledger per product family, URLs from the live /training-support/online-manuals/ page
    $manualFamilies = [
        'manualsMa3' => [100, 'grandMA3', $isDe
            ? 'Das frühere System help2.malighting.com ist abgeschaltet. Alle Inhalte liegen auf help.malighting.com; alte Lesezeichen leiten automatisch weiter.'
            : 'The previous system help2.malighting.com is no longer available. All content is now at help.malighting.com, and old bookmarks redirect automatically.', 'https://help.malighting.com/grandMA3/latest/?p=', [
            ['grandMA3 User Manual', 'help.html'], ['grandMA3 Quick Start Guide', 'qsg.html'],
            ['grandMA3 Quick Manual consoles', 'grandma3_quick_manual_consoles.html'],
            ['grandMA3 Quick Manual processing units', 'grandma3_quick_manual_processing_units.html'],
            ['grandMA3 Quick Manual Nodes', 'grandma3_quick_manual_nodes.html'],
            ['grandMA3 Quick Manual Nodes DIN-Rail', 'grandma3_quick_manual_nodes_din-rail.html'],
            ['grandMA3 Quick Manual onPC command wing XT', 'grandma3_quick_manual_onpc_command_wing_xt.html'],
            ['grandMA3 Quick Manual onPC command wing', 'grandma3_quick_manual_onpc_command_wing.html'],
            ['grandMA3 Quick Manual onPC fader wing', 'grandma3_quick_manual_onpc_fader_wing.html'],
            ['grandMA3 Quick Manual onPC rack-unit', 'grandma3_quick_manual_onpc_rack-unit.html'],
            ['grandMA3 Quick Manual viz-key', 'grandma3_quick_manual_viz-key.html'],
            ['grandMA3 Quick Manual I/O Nodes', 'grandma3_quick_manual_i_o_nodes.html'],
            ['grandMA3 Quick Manual onPC DMX-key + starter', 'grandma3_quick_manual_dmxkey-1.html'],
            ['grandMA3 Release Notes', 'release_notes.html'],
        ]],
        'manualsMa2' => [200, 'grandMA2', '', 'https://help.malighting.com/', [
            ['grandMA2 User Manual', 'grandMA2/en/help/'], ['grandMA3 Mode2', 'grandMA2/en/help/grandma3_mode2/index.html'],
            ['grandMA2 Quick Start Guide', 'grandMA2/en/help/grandma2_quick_start_guide/index.html'],
            ['grandMA2 Quick Manual onPC solutions', 'grandMA2/en/help/grandma2_quick_manual_onpc_solutions/index.html'],
            ['MA 3D User Manual', 'grandMA2/en/help/ma_3d/index.html'], ['MA VPU User Manual', 'grandMA2/en/help/ma_vpu/index.html'],
            ['grandMA2 Release Notes', 'grandMA2/en/help/release_notes/index.html'],
            ['MA Vectorworks Spotlight Plugin', 'utility/en/help/ma_vectorworks_spotlight_plugin/index.html'],
        ]],
        'manualsDot2' => [300, 'dot2', '', 'https://help.malighting.com/', [
            ['dot2 User Manual', 'dot2/de/help/index.html'], ['dot2 Quick Start Guide', 'dot2/de/help/dot2_quick_start_guide/index.html'],
            ['dot2 3D', 'dot2/de/help/dot2_3d/index.html'], ['dot2 Release Notes', 'dot2/de/help/dot2_release_notes/index.html'],
            ['MA Fixture Builder Manual', 'utility/en/help/index.html'],
        ]],
        'manualsSwitch' => [400, 'MA Network Switch', '', 'https://help.malighting.com/', [
            ['MA Network Switch User Manual', 'network/en/help/'],
        ]],
    ];
    foreach ($manualFamilies as $key => [$sorting, $header, $intro, $base, $docs]) {
        $rows = array_map(static fn(array $doc): array => [$doc[0], 'help.malighting.com', $base . $doc[1], 'default'], $docs);
        $ledgers[$key] = [15, $sorting, $header, $intro, $rows];
    }
    foreach ($ledgers as $key => [$pid, $sorting, $header, $bodytext, $rows]) {
        $ref = $seedLedger($pid, $sorting, $langUid, $isDe ? $enLedgers[$key] : [], $header, $bodytext, $rows);
        if (!$isDe) {
            $enLedgers[$key] = $ref;
        }
    }
}

// Intellectual Property (uid 19/119) and Sitemap (uid 20/120): both use the Legal layout, so plain text and menu_sitemap
$enLegalExtra = [];
foreach ([0, 1] as $langUid) {
    $isDe = $langUid === 1;
    $ipLink = $isDe ? 'https://www.malighting.com/de/intellectual-property/' : 'https://www.malighting.com/intellectual-property/';
    $extra = [
        19 => ['CType' => 'text', 'header' => 'Intellectual Property', 'header_layout' => 2, 'bodytext' => $isDe
            ? '<p>MA Lighting schützt seine Produkte weltweit durch eingetragene Patente, Marken, Designs (Geschmacksmuster) und Gebrauchsmuster. Eine Marke ist ein Wort, eine Wortfolge, ein Symbol oder eine Gestaltung, die die Herkunft von Waren oder Dienstleistungen kennzeichnet, bis hin zum Aussehen oder zur Verpackung eines Produkts.</p><p>Fehlt ein Produktname oder Logo in den offiziellen Listen, verzichtet MA Lighting damit nicht auf Marken- oder sonstige Schutzrechte.</p><p>Bei Verletzungen leitet MA Lighting rechtliche Schritte ein. Die Software von MA Lighting ist durch eingetragene oder nicht eingetragene Urheberrechte geschützt.</p><h2>Registrierungen</h2><p>Die vollständigen Listen der Marken-, Design-, Gebrauchsmuster- und Patentregistrierungen nach Land führt MA Lighting auf der <a href="' . $ipLink . '">offiziellen Website</a>.</p>'
            : '<p>MA Lighting protects its products worldwide with registered patents, trademarks, design registrations, and utility models. A trademark is a word, phrase, symbol, or design that identifies the source of goods or services, including the appearance or packaging of a product.</p><p>A product name or logo missing from the official lists does not waive MA Lighting’s trademark or other intellectual property rights.</p><p>MA Lighting takes legal action against infringement. MA Lighting software is protected by registered or unregistered copyrights.</p><h2>Registrations</h2><p>MA Lighting maintains the complete lists of trademark, design, utility model, and patent registrations by country on the <a href="' . $ipLink . '">official website</a>.</p>'],
        20 => ['CType' => 'menu_sitemap', 'header' => '', 'header_layout' => 0, 'bodytext' => '', 'pages' => '1'],
    ];
    foreach ($extra as $pid => $row) {
        $enRow = $isDe ? $enLegalExtra[$pid] : 0;
        $conn->insert('tt_content', $row + [
            'pid' => $pid, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
            'sys_language_uid' => $langUid, 'l18n_parent' => $enRow, 'l10n_source' => $enRow,
        ]);
        if (!$isDe) {
            $enLegalExtra[$pid] = (int)$conn->lastInsertId();
        }
    }
}

// Support request form plugin (uid=18 / DE 118 overlay)
$supportFormFlexForm = '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="settings.persistenceIdentifier"><value index="vDEF">EXT:ma_lighting_theme/Resources/Private/Forms/SupportRequest.form.yaml</value></field><field index="settings.overrideFinishers"><value index="vDEF">0</value></field></language></sheet></data></T3FlexForms>';
$enFormUid = 0;
foreach ([0, 1] as $langUid) {
    $conn->insert('tt_content', [
        'pid' => 18, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 200,
        'CType' => 'form_formframework', 'sys_language_uid' => $langUid,
        'l18n_parent' => $enFormUid, 'l10n_source' => $enFormUid,
        'pi_flexform' => $supportFormFlexForm,
    ]);
    if ($langUid === 0) {
        $enFormUid = (int)$conn->lastInsertId();
    }
}

$conn->insert('tt_content', [
    'pid' => 21, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
    'CType' => 'form_formframework', 'sys_language_uid' => 0,
    'pi_flexform' => str_replace('SupportRequest.form.yaml', 'UploadGuardFixture.form.yaml', $supportFormFlexForm),
]);

// Empty ledger grey path on the EN-only fixture page (renders headline + intro, never an empty list)
$seedLedger(13, 200, 0, [], 'Release channels', 'No release channels are listed yet.', []);

// Strict EN-only page content
$conn->insert('tt_content', [
    'pid' => 13, 'tstamp' => $now, 'crdate' => $now, 'colPos' => 0, 'sorting' => 100,
    'CType' => 'text', 'sys_language_uid' => 0,
    'header' => 'English-Only Release Notice',
    'header_layout' => 2,
    'bodytext' => '<p>This page exists only in English to verify strict translation enforcement on /de/.</p>',
]);

echo "SEED_STAGE2_OK\n";
