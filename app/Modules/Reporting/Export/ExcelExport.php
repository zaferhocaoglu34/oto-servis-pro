<?php

namespace App\Modules\Reporting\Export;

use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Reporting\Support\ReportResult;
use App\Modules\Reporting\Support\ReportTable;
use App\Modules\Reporting\Support\ValueType;
use DateTimeImmutable;
use Illuminate\Http\Response;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Raporun Excel dosyası: özet sayfası ve her tablo için bir sayfa, satır sınırı olmadan. Metinler her zaman StringCell
 * yazılır; "=" ile başlayan bir müşteri adı formül olarak çalışmaz. Dosya okunup hemen silinir, saklanmaz.
 */
class ExcelExport
{
    private const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** @var array<string, Style> */
    private array $styles = [];

    public function download(Report $report, ReportResult $result, ReportFilters $filters, string $business): Response
    {
        return new Response($this->content($report, $result, $filters, $business), 200, [
            'Content-Type' => self::MIME,
            'Content-Disposition' => 'attachment; filename="'.FileName::for($report, $filters, 'xlsx').'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function content(Report $report, ReportResult $result, ReportFilters $filters, string $business): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'rapor');
        $this->styles = [];

        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $this->summary($writer, $report, $result, $filters, $business);
            $names = ['özet' => true];

            foreach ($result->tables as $table) {
                $writer->addNewSheetAndMakeItCurrent()->setName($this->sheetName($table->title, $names));
                $this->table($writer, $table);
            }

            $writer->setCurrentSheet($writer->getSheets()[0]);
            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private function summary(Writer $writer, Report $report, ReportResult $result, ReportFilters $filters, string $business): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Özet');
        $sheet->setColumnWidth(38, 1);
        $sheet->setColumnWidth(22, 2);
        $sheet->setColumnWidth(60, 3);
        $line = fn (string ...$values): Row => new Row(array_map(fn (string $v): Cell => new StringCell($v, null), array_values($values)));

        $writer->addRow(new Row([new StringCell($report->title(), $this->style(null, true))]));
        $writer->addRow($line('İşletme', $business));
        $writer->addRow($line($report->usesPeriod() ? 'Dönem' : 'Tarih', $filters->period->label()));
        $writer->addRow($line('Şube', $filters->branchLabel));
        $writer->addRow($line('Alındığı zaman', now(ReportPeriod::TIMEZONE)->format('d.m.Y H:i')));
        $writer->addRow($line(''));

        foreach ($result->cards as $card) {
            $writer->addRow(new Row([new StringCell($card->label, null), $this->cell($card->value, $card->type), new StringCell((string) $card->hint, null)]));
        }

        $writer->addRow($line(''));

        foreach ($result->notes as $note) {
            $writer->addRow($line($note));
        }
    }

    private function table(Writer $writer, ReportTable $table): void
    {
        $sheet = $writer->getCurrentSheet();

        foreach ($table->columns as $i => $column) {
            $sheet->setColumnWidth($column->type === ValueType::Text ? ($i === 0 ? 32 : 24) : 18, $i + 1);
        }

        $writer->addRow(new Row(array_map(fn ($c): Cell => new StringCell($c->label, $this->style(null, true)), $table->columns)));

        foreach ($table->rows as $row) {
            $writer->addRow(new Row(array_map(fn ($c): Cell => $this->cell($row[$c->key] ?? null, $c->type), $table->columns)));
        }

        if ($table->total !== null && $table->rows !== []) {
            $writer->addRow(new Row(array_map(fn ($c): Cell => $this->cell($table->total[$c->key] ?? null, $c->type, true), $table->columns)));
        }

        if ($table->note !== null) {
            $writer->addRow(new Row([new StringCell('', null)]));
            $writer->addRow(new Row([new StringCell($table->note, null)]));
        }
    }

    private function cell(?string $value, ValueType $type, bool $bold = false): Cell
    {
        if ($value === null || $value === '') {
            return new StringCell('', $this->style(null, $bold));
        }

        if ($type === ValueType::Date) {
            return new DateTimeCell(new DateTimeImmutable($value.' 00:00:00'), $this->style('dd.mm.yyyy', $bold));
        }

        // Excel sayıları zaten kayan noktalı saklar; hesap bitmiştir, burada yalnız dosyaya yazılır.
        return $type->isNumeric()
            ? new NumericCell((float) $value, $this->style($type->excelFormat(), $bold))
            : new StringCell($value, $this->style(null, $bold));
    }

    private function style(?string $format, bool $bold): Style
    {
        return $this->styles[$format.($bold ? '|b' : '')] ??= $this->makeStyle($format, $bold);
    }

    private function makeStyle(?string $format, bool $bold): Style
    {
        $style = new Style;

        if ($format !== null) {
            $style->setFormat($format);
        }

        return $bold ? $style->setFontBold() : $style;
    }

    /**
     * Excel sayfa adı en çok 31 karakterdir, bazı işaretleri kabul etmez ve tekrar edemez.
     *
     * @param  array<string, bool>  $used
     */
    private function sheetName(string $title, array &$used): string
    {
        $base = trim(str_replace(['\\', '/', '?', '*', ':', '[', ']', "'"], ' ', $title));
        $name = mb_substr($base, 0, 31);

        for ($i = 2; isset($used[mb_strtolower($name)]); $i++) {
            $name = mb_substr($base, 0, 27)." ({$i})";
        }

        $used[mb_strtolower($name)] = true;

        return $name;
    }
}
