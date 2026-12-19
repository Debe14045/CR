<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** Hanya loloskan properti CSS untuk format teks & tabel (tanpa position, url(), dst). */
class SafeStyleAttribute implements AttributeSanitizerInterface
{
    private const PROPERTIES = [
        'text-align', 'font-weight', 'font-style', 'text-decoration', 'text-decoration-line',
        'color', 'background-color', 'width', 'border', 'border-collapse', 'padding', 'margin', 'margin-left',
    ];

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $safe = [];
        foreach (explode(';', $value) as $declaration) {
            [$property, $content] = array_pad(explode(':', $declaration, 2), 2, '');
            $property = strtolower(trim($property));
            $content = trim($content);

            $isSafeValue = preg_match('/^(?:rgba?\([\d\s.,%]+\)|[a-z0-9#%.\s])+$/i', $content) === 1;
            if (in_array($property, self::PROPERTIES, true) && $isSafeValue) {
                $safe[] = $property . ': ' . $content;
            }
        }

        return $safe ? implode('; ', $safe) : null;
    }
}
