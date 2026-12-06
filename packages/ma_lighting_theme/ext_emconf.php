<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'MA Lighting — Vantage Stage System Theme',
    'description' => 'Bilingual TYPO3 v13.4 LTS site package implementing the MA Lighting Vantage Stage System design.',
    'category' => 'templates',
    'state' => 'beta',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-13.4.99',
            'fluid_styled_content' => '13.4.0-13.4.99',
            'form' => '13.4.0-13.4.99',
            'content_blocks' => '1.1.0-1.99.99',
            'news' => '12.3.0-13.99.99',
            'vite_asset_collector' => '1.10.0-2.99.99',
        ],
    ],
];
