<?php

namespace App\Support;

class Csv
{
    /**
     * Cegah formula injection: teks yang diawali =, +, -, @, tab, atau baris baru (termasuk versi lebar penuh)
     * diberi tanda kutip tunggal agar Excel dan Google Sheets membacanya sebagai teks, bukan formula.
     */
    public static function safe(array $row): array
    {
        return array_map(fn ($value) => is_string($value) && $value !== '-' && !is_numeric($value)
            && preg_match('/^\s*[=+\-@＝＋－＠]|^[\t\r\n]/u', $value) ? "'" . $value : $value, $row);
    }
}
