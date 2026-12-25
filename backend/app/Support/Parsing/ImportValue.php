<?php

namespace App\Support\Parsing;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Turns raw spreadsheet or AI-extracted cell values into clean strings,
 * decimals and dates. Handles Arabic-Indic digits and Excel date serials.
 */
final class ImportValue
{
    public static function stringOrNull(mixed $value): ?string
    {
        $string = trim((string) ($value ?? ''));

        return $string === '' ? null : $string;
    }

    /**
     * Four-decimal string, or null when the value is empty or not numeric.
     */
    public static function decimal(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $normalized = str_replace([',', ' '], '', self::normalizeArabicNumerals((string) $value));

        if (! is_numeric($normalized)) {
            return null;
        }

        return number_format((float) $normalized, 4, '.', '');
    }

    /**
     * Y-m-d date, or null when the value is empty or cannot be parsed.
     * Numbers above 20000 are read as Excel date serials.
     */
    public static function date(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value) && (float) $value > 20000) {
            return CarbonImmutable::instance(
                ExcelDate::excelToDateTimeObject((float) $value),
            )->toDateString();
        }

        try {
            return CarbonImmutable::parse(self::normalizeArabicNumerals((string) $value))->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Excel cells formatted under an Arabic locale can render numbers with
     * Arabic-Indic digits and the Arabic decimal/thousands separators
     * (٠١٢٣٤٥٦٧٨٩ ، ٫ ، ٬) instead of plain ASCII. PHP's is_numeric() and
     * Carbon's date parser reject those, so normalize them to ASCII first.
     */
    public static function normalizeArabicNumerals(string $value): string
    {
        return strtr($value, [
            "\u{0660}" => '0', "\u{0661}" => '1', "\u{0662}" => '2', "\u{0663}" => '3',
            "\u{0664}" => '4', "\u{0665}" => '5', "\u{0666}" => '6', "\u{0667}" => '7',
            "\u{0668}" => '8', "\u{0669}" => '9',
            "\u{066B}" => '.', "\u{066C}" => '',
        ]);
    }
}
