<?php

namespace App\Services\Export;

use App\Models\PackingVerification;
use App\Models\PackingVerificationItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Isi template kertas PRD/PP/27 (resources/templates/prd-pp-27.xlsx, dari lembar "VERIF OK" PRD) dengan Form Verifikasi
 * Quantity Hasil Packing. Satu form = satu lembar (maks. 25 baris, sama dengan kertas); export satu tanggal = satu lembar per form.
 * Kolom CHECKER berisi nama checker (paraf diisi manual setelah dicetak bila perlu).
 */
class PackingVerificationExport
{
    public const TEMPLATE = 'templates/prd-pp-27.xlsx';

    private const FIRST_ROW = 11;

    /** Kolom kiri tiap sel gabungan di baris data template. */
    private const COLS = [
        'date' => 'D', 'customer' => 'G', 'size' => 'J', 'rows' => 'P', 'columns' => 'S',
        'shaft_a' => 'V', 'shaft_b' => 'Y', 'shaft_c' => 'AB', 'shaft_d' => 'AE', 'shaft_e' => 'AH',
        'unset_qty' => 'AK', 'edge_qty' => 'AN', 'qty' => 'AQ', 'box_no' => 'AT', 'operator' => 'AW', 'checker' => 'BB',
    ];

    public function build(PackingVerification $form): Spreadsheet
    {
        return $this->buildMany(collect([$form]));
    }

    /**
     * @param  Collection<int, PackingVerification>  $forms
     */
    public function buildMany(Collection $forms): Spreadsheet
    {
        $book = IOFactory::load(resource_path(self::TEMPLATE));
        $master = $book->getSheet(0);
        $blank = clone $master; // salinan lembar kosong, diambil sebelum lembar pertama diisi
        foreach ($forms->values() as $i => $form) {
            $form->loadMissing(['user.employee', 'items.customer']);
            // judul diganti sebelum lembar salinan ditambahkan: nama lembar dalam satu file harus unik
            $ws = $i === 0 ? $master : clone $blank;
            $ws->setTitle(mb_substr(sprintf('%d. Shift %d %s', $i + 1, $form->shift, preg_replace('#[:\\\\/?*\[\]]+#', ' ', (string) $form->user?->name)), 0, 31));
            if ($i > 0) {
                $book->addSheet($ws);
            }
            $this->fill($ws, $form);
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    public function filename(PackingVerification $form): string
    {
        return sprintf('verifikasi-packing_%s_shift%d_%d.xlsx', $form->form_date->format('Y-m-d'), $form->shift, $form->id);
    }

    public function dayFilename(Carbon $date): string
    {
        return 'verifikasi-packing_'.$date->format('Y-m-d').'.xlsx';
    }

    private function fill(Worksheet $ws, PackingVerification $form): void
    {
        if (is_file($logo = resource_path(RepairReportExport::LOGO))) {
            (new Drawing)->setPath($logo)->setHeight(52)->setCoordinates('B2')->setOffsetX(6)->setOffsetY(6)->setWorksheet($ws);
        }
        $karu = trim(($form->user?->name ?? '').($form->substituteLabel() ? ' ('.$form->substituteLabel().')' : ''));
        $this->text($ws, 'B7', 'Shift : '.$form->shift.'     Kepala regu : '.$karu);

        foreach ($form->items->sortBy('seq')->values()->take(PackingVerification::MAX_ITEMS) as $i => $it) {
            /** @var PackingVerificationItem $it */
            $row = self::FIRST_ROW + $i;
            $c = fn (string $key) => self::COLS[$key].$row;
            $this->text($ws, $c('date'), $form->form_date->format('d/m/Y'));
            $this->text($ws, $c('customer'), $it->customer?->name ?? '');
            $this->text($ws, $c('size'), str_replace(' × ', ' X ', $it->sizeText()));
            $ws->setCellValue($c('rows'), (int) $it->rows);
            // "16" sebagai angka; "29/28" tetap teks (tidak dibaca Excel sebagai tanggal / pecahan)
            ctype_digit($it->columns) ? $ws->setCellValue($c('columns'), (int) $it->columns) : $this->text($ws, $c('columns'), $it->columns);
            foreach (['shaft_a', 'shaft_b', 'shaft_c', 'shaft_d', 'shaft_e', 'unset_qty', 'edge_qty'] as $key) {
                $ws->setCellValue($c($key), $it->{$key} === null ? null : (int) $it->{$key});
            }
            $ws->setCellValue($c('qty'), (int) $it->qty);
            $this->text($ws, $c('box_no'), $it->box_no);
            $this->text($ws, $c('operator'), $it->operator);
            $this->text($ws, $c('checker'), $it->checker);
        }
        $ws->getStyle('D'.self::FIRST_ROW.':BF'.(self::FIRST_ROW + PackingVerification::MAX_ITEMS - 1))->getAlignment()->setWrapText(true)->setShrinkToFit(false);
    }

    /** Isian karu selalu ditulis sebagai teks (isian berawalan "=" tidak menjadi rumus). */
    private function text(Worksheet $ws, string $cell, string $value): void
    {
        $ws->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }
}
