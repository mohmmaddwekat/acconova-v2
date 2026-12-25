<?php

namespace App\Services\Staff\Import;

/**
 * Header mapping and value normalization shared by every staff import.
 */
class StaffImportNormalizer
{
    /**
     * @param  array<int, mixed>  $row
     * @return list<string>
     */
    public function normalizeHeaders(array $row): array
    {
        $seen = [];
        $headers = [];
        foreach (array_values($row) as $index => $value) {
            $base = trim((string) ($value ?? ''));
            if ($base === '') {
                $base = 'Column '.($index + 1);
            }
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $headers[] = $seen[$base] === 1 ? $base : $base.' ('.$seen[$base].')';
        }

        return $headers;
    }

    /**
     * @param  list<string>  $headers
     * @param  array<int, mixed>  $row
     * @return array<string, mixed>
     */
    public function associateRow(array $headers, array $row): array
    {
        $values = array_values($row);
        $result = [];
        foreach ($headers as $index => $header) {
            $result[$header] = $values[$index] ?? null;
        }

        return $result;
    }

    /** @param  array<int, mixed>  $row */
    public function rowHasContent(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) ($value ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $mapping
     */
    public function mapped(array $row, array $mapping, string $field): mixed
    {
        $header = $mapping[$field] ?? null;
        if (! is_string($header) || $header === '') {
            return null;
        }

        return $row[$header] ?? null;
    }

    public function boolean(mixed $value, bool $default): bool
    {
        $normalized = mb_strtolower(trim((string) ($value ?? '')));
        if ($normalized === '') {
            return $default;
        }

        return in_array(
            $normalized,
            ['1', 'true', 'yes', 'active', 'enabled', 'نعم', 'نشط', 'فعال', 'على رأس العمل'],
            true,
        );
    }

    public function normalizeBasis(mixed $value): ?string
    {
        $normalized = mb_strtolower(trim((string) ($value ?? '')));

        return [
            'hour' => 'hour',
            'hourly' => 'hour',
            'ساعة' => 'hour',
            'بالساعة' => 'hour',
            'day' => 'day',
            'daily' => 'day',
            'يوم' => 'day',
            'باليوم' => 'day',
            'month' => 'month',
            'monthly' => 'month',
            'شهر' => 'month',
            'شهري' => 'month',
            'piece' => 'piece',
            'piece rate' => 'piece',
            'قطعة' => 'piece',
            'بالقطعة' => 'piece',
        ][$normalized] ?? null;
    }

    public function normalizeAttendanceStatus(mixed $value): ?string
    {
        $normalized = mb_strtolower(trim((string) ($value ?? '')));
        if (in_array($normalized, ['present', 'حاضر', 'دوام', '1'], true)) {
            return 'present';
        }
        if (in_array($normalized, ['absent', 'غائب', 'غياب', '0'], true)) {
            return 'absent';
        }
        if (in_array($normalized, ['holiday', 'day off', 'off', 'عطلة', 'عطله', 'إجازة', 'اجازة'], true)) {
            return 'holiday';
        }

        return null;
    }

    public function normalizeEntryKind(mixed $value): ?string
    {
        $normalized = mb_strtolower(trim((string) ($value ?? '')));

        return [
            'work' => 'work',
            'salary' => 'work',
            'wage' => 'work',
            'راتب' => 'work',
            'أجر' => 'work',
            'bonus' => 'bonus',
            'مكافأة' => 'bonus',
            'حافز' => 'bonus',
            'allowance' => 'allowance',
            'بدل' => 'allowance',
            'monthly allowance' => 'monthly_allowance',
            'علاوة شهرية' => 'monthly_allowance',
            'deduction' => 'deduction',
            'خصم' => 'deduction',
            'payment' => 'payment',
            'دفعة' => 'payment',
            'دفع' => 'payment',
            'advance' => 'advance',
            'سلفة' => 'advance',
            'overtime' => 'overtime',
            'إضافي' => 'overtime',
        ][$normalized] ?? null;
    }

    public function normalizePersonName(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value) ?? $value;
        $value = strtr($value, [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ٱ' => 'ا',
            'ى' => 'ي',
            'ة' => 'ه',
        ]);
        $value = str_replace('عبدال', 'عبد ال', $value);
        $value = str_replace('الرحمان', 'الرحمن', $value);

        return preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
    }

    public function prune(string $directory): void
    {
        foreach (glob($directory.'/*') ?: [] as $oldFile) {
            if (is_file($oldFile) && filemtime($oldFile) < now()->subDay()->getTimestamp()) {
                @unlink($oldFile);
            }
        }
    }

    /** @param  list<array{row: int, message: string}>  $errors */
    public function pushError(array &$errors, int $row, string $message): void
    {
        if (count($errors) >= 50) {
            return;
        }
        $errors[] = ['row' => $row, 'message' => $message];
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @param  list<string>  $fields
     */
    public function requireMappings(array $mapping, array $fields): void
    {
        foreach ($fields as $field) {
            abort_unless(
                isset($mapping[$field]) && trim((string) $mapping[$field]) !== '',
                422,
                'Missing required mapping: '.$field,
            );
        }
    }
}
