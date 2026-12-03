<?php

namespace App\Services\Export;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;

/**
 * Baris OpenSpout yang aman: semua teks ditulis sebagai teks biasa. Row::fromValues mengubah teks berawalan "="
 * menjadi rumus, sehingga isian bebas (keterangan, nama, dsb.) bisa menitipkan rumus ke file export.
 */
class SafeRow
{
    /**
     * @param  array<int, bool|float|int|string|\DateTimeInterface|null>  $values
     */
    public static function fromValues(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(
            fn ($value) => is_string($value) && $value !== '' ? new StringCell($value, $style) : Cell::fromValue($value, $style),
            array_values($values),
        ));
    }
}
