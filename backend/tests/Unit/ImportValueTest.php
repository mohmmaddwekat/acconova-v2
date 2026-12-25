<?php

namespace Tests\Unit;

use App\Support\Parsing\ImportValue;
use PHPUnit\Framework\TestCase;

final class ImportValueTest extends TestCase
{
    public function test_decimal_reads_arabic_digits_and_rejects_text(): void
    {
        $this->assertSame('1234.5000', ImportValue::decimal('١٬٢٣٤٫٥'));
        $this->assertSame('1200.0000', ImportValue::decimal('1,200'));
        $this->assertNull(ImportValue::decimal('abc'));
        $this->assertNull(ImportValue::decimal('  '));
    }

    public function test_date_reads_excel_serials_and_rejects_garbage(): void
    {
        $this->assertSame('2024-01-01', ImportValue::date(45292));
        $this->assertSame('2026-03-05', ImportValue::date('٢٠٢٦-٠٣-٠٥'));
        $this->assertNull(ImportValue::date('not a date'));
    }

    public function test_string_or_null_trims_empty_values(): void
    {
        $this->assertNull(ImportValue::stringOrNull('   '));
        $this->assertSame('x', ImportValue::stringOrNull(' x '));
    }
}
