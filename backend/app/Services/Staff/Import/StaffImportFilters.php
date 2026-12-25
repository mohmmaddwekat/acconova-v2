<?php

namespace App\Services\Staff\Import;

use App\Support\Parsing\ImportValue;

/**
 * Row filters applied to staff import previews.
 */
class StaffImportFilters
{
    /**
     * Keep only the rows that satisfy every row-level filter the user picked
     * in the preview step (e.g. one employee, or a date/amount range) before
     * they are matched and written.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $filters
     * @return list<array<string, mixed>>
     */
    public function applyFilters(array $rows, array $filters): array
    {
        if ($filters === []) {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            fn (array $row): bool => $this->rowMatchesFilters($row, $filters),
        ));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $filters
     */
    public function rowMatchesFilters(array $row, array $filters): bool
    {
        foreach ($filters as $filter) {
            if (! $this->rowMatchesFilter($row, $filter)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filter
     */
    public function rowMatchesFilter(array $row, array $filter): bool
    {
        $raw = $row[$filter['column']] ?? null;
        $operator = (string) $filter['operator'];
        $value = $filter['value'] ?? null;
        $value2 = $filter['value2'] ?? null;

        return match ($filter['type']) {
            'number' => $this->filterNumber($raw, $operator, $value, $value2),
            'date' => $this->filterDate($raw, $operator, $value, $value2),
            default => $this->filterText($raw, $operator, $value),
        };
    }

    public function filterText(mixed $raw, string $operator, ?string $value): bool
    {
        $haystack = mb_strtolower(trim((string) ($raw ?? '')));
        $needle = mb_strtolower(trim((string) ($value ?? '')));

        return match ($operator) {
            'equals' => $haystack === $needle,
            'not_equals' => $haystack !== $needle,
            'not_contains' => ! str_contains($haystack, $needle),
            default => str_contains($haystack, $needle),
        };
    }

    public function filterNumber(mixed $raw, string $operator, ?string $value, ?string $value2): bool
    {
        $rawDecimal = ImportValue::decimal($raw);
        if ($rawDecimal === null) {
            return false;
        }
        $rawValue = (float) $rawDecimal;

        if ($operator === 'between') {
            $low = ImportValue::decimal($value);
            $high = ImportValue::decimal($value2);
            if ($low === null || $high === null) {
                return false;
            }

            return $rawValue >= (float) $low && $rawValue <= (float) $high;
        }

        $compareDecimal = ImportValue::decimal($value);
        if ($compareDecimal === null) {
            return false;
        }
        $compareValue = (float) $compareDecimal;

        return match ($operator) {
            'eq' => abs($rawValue - $compareValue) < 0.0001,
            'neq' => abs($rawValue - $compareValue) >= 0.0001,
            'gt' => $rawValue > $compareValue,
            'gte' => $rawValue >= $compareValue,
            'lt' => $rawValue < $compareValue,
            'lte' => $rawValue <= $compareValue,
            default => false,
        };
    }

    public function filterDate(mixed $raw, string $operator, ?string $value, ?string $value2): bool
    {
        $rawDate = ImportValue::date($raw);
        if ($rawDate === null) {
            return false;
        }

        if ($operator === 'between') {
            $start = ImportValue::date($value);
            $end = ImportValue::date($value2);
            if ($start === null || $end === null) {
                return false;
            }

            return $rawDate >= $start && $rawDate <= $end;
        }

        $compare = ImportValue::date($value);
        if ($compare === null) {
            return false;
        }

        return match ($operator) {
            'eq' => $rawDate === $compare,
            'before' => $rawDate < $compare,
            'after' => $rawDate > $compare,
            default => false,
        };
    }
}
