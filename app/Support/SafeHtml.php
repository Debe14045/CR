<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Penyaring HTML berbasis daftar izin (allowlist) untuk Detail CR.
 * Semua output HTML yang berasal dari pengguna wajib melewati kelas ini.
 */
class SafeHtml
{
    private const TEXT_ELEMENTS = [
        'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'ul', 'ol', 'li', 'span', 'div',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'hr',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
    ];

    /** Elemen yang dibuang beserta isinya. Elemen lain yang tidak dikenal hanya dilepas tag-nya. */
    private const DROPPED_ELEMENTS = [
        'script', 'style', 'iframe', 'frame', 'object', 'embed', 'applet', 'svg', 'math',
        'template', 'noscript', 'title', 'head', 'form', 'input', 'button', 'textarea', 'select',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    /** Bersihkan sebelum disimpan. Teks tanpa tag dibiarkan apa adanya (di-escape saat ditampilkan). */
    public static function clean(?string $value): ?string
    {
        if ($value === null || !self::hasTags($value)) {
            return $value;
        }

        return self::sanitizer()->sanitize($value);
    }

    /** Hasilkan HTML yang aman untuk dicetak dengan {!! !!}, termasuk untuk data lama. */
    public static function render(?string $value): string
    {
        $value = (string) $value;
        if (trim($value) === '') {
            return '';
        }

        if (self::hasTags($value)) {
            return self::sanitizer()->sanitize($value);
        }

        // Data lama dapat tersimpan sebagai entity, mis. "&lt;p&gt;...".
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::hasTags($decoded)
            ? self::sanitizer()->sanitize($decoded)
            : nl2br(htmlspecialchars($decoded, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    private static function hasTags(string $value): bool
    {
        return $value !== strip_tags($value);
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer) {
            return self::$sanitizer;
        }

        $config = (new HtmlSanitizerConfig())
            ->defaultAction(HtmlSanitizerAction::Block)
            ->withMaxInputLength(-1)
            ->withAttributeSanitizer(new SafeStyleAttribute())
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowRelativeLinks()
            ->allowRelativeMedias();

        foreach (self::TEXT_ELEMENTS as $element) {
            $config = $config->allowElement($element, ['style', 'align', 'colspan', 'rowspan', 'border']);
        }

        $config = $config
            ->allowElement('a', ['href', 'title', 'style'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->allowElement('img', ['src', 'alt', 'width', 'height', 'style']);

        foreach (self::DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        return self::$sanitizer = new HtmlSanitizer($config);
    }
}
