<?php

namespace App\DataTransfer;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Writer;
use Throwable;
use ZipArchive;

class TabularFile
{
    public const ROWS = 1000;

    public const COLUMNS = 40;

    private const NUMERIC = ['quantity', 'on_hand', 'reserved', 'available', 'units_sold', 'units_returned', 'transactions', 'orders', 'reorder_point', 'safety_stock', 'lead_time_days', 'purchase_price', 'selling_price', 'unit_price', 'unit_cost', 'discount', 'total', 'cogs', 'gross_profit', 'revenue', 'amount', 'stock_value', 'spend', 'marketing_profit', 'average_check'];

    public function read(UploadedFile $file): array
    {
        try {
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, ['csv', 'xlsx'], true) || $file->getSize() > 2 * 1024 * 1024) {
                $this->fail('Нужен CSV или XLSX до 2 МБ.');
            }
            $rows = $extension === 'xlsx' ? $this->xlsx($file->getRealPath()) : $this->csv($file->getRealPath());
            $header = array_shift($rows);
            if (! $header || count($header) > self::COLUMNS) {
                $this->fail('Ожидается строка заголовков, не более 40 колонок.');
            }
            $header = array_map(fn ($s) => trim((string) $s), $header);
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            if (in_array('', $header, true) || count(array_unique($header)) !== count($header)) {
                $this->fail('Заголовки должны быть непустыми и уникальными.');
            }
            $data = [];
            $skipped = 0;
            foreach ($rows as $i => $row) {
                if (! count(array_filter($row, fn ($v) => $v !== null && $v !== ''))) {
                    $skipped++;

                    continue;
                }
                if (count($row) > count($header) && count(array_filter(array_slice($row, count($header)), fn ($v) => $v !== null && $v !== ''))) {
                    $this->fail('Строка '.($i + 2).': больше значений, чем заголовков.');
                }
                $row = array_pad(array_slice($row, 0, count($header)), count($header), '');
                $data[] = ['line' => $i + 2, 'cells' => array_map(fn ($v) => trim((string) $v), $row)];
            }
            if (! $data) {
                $this->fail('Файл не содержит данных.');
            }
            foreach (array_merge([$header], array_column($data, 'cells')) as $row) {
                foreach ($row as $cell) {
                    if (! mb_check_encoding($cell, 'UTF-8') || mb_strlen($cell) > 2000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $cell)) {
                        $this->fail('Используйте UTF-8, до 2000 символов в ячейке, без управляющих символов.');
                    }
                }
            }

            return ['headers' => $header, 'rows' => $data, 'skipped' => $skipped];
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            $this->fail('Не удалось прочитать файл. Используйте шаблон CSV/XLSX без формул, пароля и внешних ссылок.');
        }
    }

    private function csv(string $path): array
    {
        $h = fopen($path, 'r');
        try {
            $first = fgets($h);
            rewind($h);
            $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
            $rows = [];
            while (($row = fgetcsv($h, 0, $delimiter, '"', '')) !== false) {
                if (count($rows) > self::ROWS || count($row) > self::COLUMNS) {
                    $this->fail('Лимит: 1000 строк данных и 40 колонок.');
                }
                $rows[] = $row;
            }

            return $rows;
        } finally {
            fclose($h);
        }
    }

    private function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->fail('Некорректный XLSX.');
        }
        try {
            if ($zip->numFiles > 200) {
                $this->fail('Слишком сложная книга.');
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $total += $stat['size'];
                if ($total > 12 * 1024 * 1024 || $stat['size'] > 8 * 1024 * 1024 || str_contains(strtolower($stat['name']), 'vbaproject')) {
                    $this->fail('Книга превышает лимиты или содержит макросы.');
                }
                if (str_ends_with($stat['name'], '.rels') && preg_match('/TargetMode\s*=\s*["\']External/i', $zip->getFromIndex($i))) {
                    $this->fail('Удалите внешние ссылки из книги.');
                }
            }
        } finally {
            $zip->close();
        }
        $reader = new Reader;
        $info = $reader->listWorksheetInfo($path);
        if (count($info) !== 1 || $info[0]['totalRows'] > self::ROWS + 1 || $info[0]['totalColumns'] > self::COLUMNS) {
            $this->fail('Нужен один лист: до 1000 строк данных и 40 колонок.');
        }
        $reader->setReadDataOnly(true)->setReadEmptyCells(false);
        $book = $reader->load($path);
        try {
            $sheet = $book->getSheet(0);
            $rows = [];
            for ($r = 1; $r <= $info[0]['totalRows']; $r++) {
                $row = [];
                for ($c = 1; $c <= $info[0]['totalColumns']; $c++) {
                    $cell = $sheet->getCell([$c, $r]);
                    if ($cell->getDataType() === DataType::TYPE_FORMULA || $cell->getDataType() === DataType::TYPE_ERROR) {
                        $this->fail('Строка '.$r.': замените формулы и ошибки готовыми значениями.');
                    }
                    $value = $cell->getValue();
                    $row[] = $value instanceof RichText ? $value->getPlainText() : (string) ($value ?? '');
                }
                $rows[] = $row;
            }

            return $rows;
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function write(string $path, string $format, array $headers, iterable $rows): void
    {
        if ($format === 'csv') {
            $h = fopen($path, 'wb');
            try {
                fwrite($h, "\xEF\xBB\xBF");
                foreach ([$headers, ...$rows] as $row) {
                    fputcsv($h, array_map($this->safeCsv(...), $row), ',', '"', '');
                }
            } finally {
                fclose($h);
            }

            return;
        }
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Data');
        try {
            foreach ([$headers, ...$rows] as $index => $row) {
                foreach (array_values($row) as $col => $value) {
                    // IDs remain text. Only known metric columns can become numeric cells.
                    $text = (string) ($value ?? '');
                    $numeric = $index > 0 && in_array($headers[$col], self::NUMERIC, true) && preg_match('/^-?\d+(?:\.\d+)?$/D', $text) && strlen(preg_replace('/\D/', '', $text)) <= 15;
                    $sheet->setCellValueExplicit([$col + 1, $index + 1], $text, $numeric ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                }
            }
            $last = Coordinate::stringFromColumnIndex(count($headers));
            $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle('A1:'.$last.'1')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF225B42');
            $sheet->freezePane('A2');
            foreach (range(1, count($headers)) as $col) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setWidth(23);
            }
            $sheet->setAutoFilter('A1:'.$last.max(1, $sheet->getHighestRow()));
            (new Writer($book))->setPreCalculateFormulas(false)->save($path);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function safeCsv(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return ! preg_match('/^-\d+(?:\.\d+)?$/D', $text) && preg_match('/^[\s\x{FEFF}]*[=+\-@]/u', $text) ? "'".$text : $text;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
