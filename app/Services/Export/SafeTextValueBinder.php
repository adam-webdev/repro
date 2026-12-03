<?php

namespace App\Services\Export;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Teks yang diawali "=" (mis. isian karu "=HYPERLINK(...)") ditulis sebagai teks biasa, bukan rumus,
 * supaya file export tidak menjalankan rumus titipan saat dibuka di Excel. Rumus bawaan template tidak tersentuh.
 */
class SafeTextValueBinder extends DefaultValueBinder
{
    public static function dataTypeForValue(mixed $value): string
    {
        if (is_string($value) && str_starts_with($value, '=')) {
            return DataType::TYPE_STRING;
        }

        return parent::dataTypeForValue($value);
    }
}
