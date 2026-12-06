<?php

declare(strict_types=1);

namespace MaLighting\MaLightingTheme\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Renders a JSON-LD <script> block. The encoder owns escaping: JSON_HEX_TAG/JSON_HEX_AMP turn < > & into
 * \u escapes, so editor text cannot close the script element, and templates never need f:format.raw.
 *
 *   <ma:jsonLd data="{'@context': 'https://schema.org', '@type': 'Organization', name: 'MA Lighting'}" />
 */
final class JsonLdViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('data', 'array', 'Structured data to encode', true);
    }

    public function render(): string
    {
        $json = json_encode(
            self::dropEmpty($this->arguments['data']),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        return '<script type="application/ld+json">' . $json . '</script>';
    }

    /**
     * Schema.org treats an empty property as a claim; leave unset fields out instead of emitting "".
     */
    private static function dropEmpty(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = self::dropEmpty($value);
            }
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $result[$key] = $value;
        }

        return array_is_list($data) ? array_values($result) : $result;
    }
}
