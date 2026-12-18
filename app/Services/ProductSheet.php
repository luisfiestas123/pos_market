<?php

namespace App\Services;

use DomainException;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Writer;
use ZipArchive;

/** El Excel para subir productos: arma la plantilla y lee lo que llenó el usuario. No toca la base de datos. */
class ProductSheet
{
    public const MAX_ROWS = 2000;
    private const SHEET = 'Productos';

    /** clave => [título, ancho, obligatorio, ayuda, ejemplo] */
    public const COLUMNS = [
        'type' => ['Pieza o tipo', 22, 'Sí', 'Elige de la lista o escribe uno nuevo.', 'Carenado completo'],
        'detail' => ['Detalle', 22, 'No', 'Algo que la distingue de otra parecida.', 'Con parabrisas'],
        'brand' => ['Marca de moto', 16, 'No', 'Si el sistema ya conoce la moto, puedes dejarla vacía.', 'Honda'],
        'model' => ['Modelo de moto', 22, 'No', 'Si entra en varias motos, sepáralas con /', 'Bross 125 / NXR'],
        'year_from' => ['Año desde', 11, 'No', 'Vacío si entra en todos los años.', '2018'],
        'year_to' => ['Año hasta', 11, 'No', 'Vacío si entra hasta los modelos actuales.', '2022'],
        'color' => ['Color', 16, 'No', 'Un color por fila. Para dos tonos escribe Rojo/Negro.', 'Rojo'],
        'price' => ['Precio de venta', 15, 'Sí', 'En soles, con IGV incluido.', '260'],
        'wholesale' => ['Precio por mayor', 15, 'No', 'No puede ser más alto que el precio de venta.', '220'],
        'cost' => ['Costo', 12, 'No', 'Lo que te cuesta hacerla o comprarla.', '120'],
        'stock' => ['Cuántas hay', 12, 'No', 'Piezas que hay hoy en el almacén. Vacío = 0.', '4'],
        'min' => ['Avisar si quedan', 15, 'No', 'El sistema avisa cuando queden estas o menos.', '1'],
        'barcode' => ['Código de barras', 20, 'No', 'Solo si ya trae uno. Vacío = el sistema lo crea.', '7750182000123'],
        'name' => ['Nombre propio', 30, 'No', 'Vacío = se arma solo con pieza, detalle, moto, años y color.', 'Casco LS2 Rapid'],
    ];

    /** @param array{types:array,colors:array,motos:array} $lists opciones que ya usa el negocio */
    public function template(array $lists, string $path): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle(self::SHEET);
        $keys = array_keys(self::COLUMNS);
        $col = fn (string $key) => Coordinate::stringFromColumnIndex(array_search($key, $keys, true) + 1);
        $last = self::MAX_ROWS + 1;

        $options = $book->createSheet()->setTitle('Listas');
        $sources = [
            'type' => $lists['types'],
            'brand' => array_values(array_unique(array_filter(array_column($lists['motos'], 'brand')))),
            'model' => array_values(array_unique(array_filter(array_column($lists['motos'], 'model')))),
            'color' => $lists['colors'],
        ];

        foreach (self::COLUMNS as $key => [$title, $width, $required, $help]) {
            $c = $col($key);
            $sheet->setCellValue("{$c}1", $title.($required === 'Sí' ? ' *' : ''));
            $sheet->getColumnDimension($c)->setWidth($width);
            $sheet->getStyle("{$c}1")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $required === 'Sí' ? '166534' : '374151']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);

            $rule = (new DataValidation())->setAllowBlank(true)->setShowInputMessage(true)->setPromptTitle($title)->setPrompt($help);
            if (isset($sources[$key])) {
                $o = Coordinate::stringFromColumnIndex(count($options->toArray()[0] ?? []) + ($options->getCell('A1')->getValue() === null ? 0 : 1));
                $options->setCellValueExplicit("{$o}1", $title, DataType::TYPE_STRING);
                foreach (array_values($sources[$key]) as $i => $value) {
                    $options->setCellValueExplicit($o.($i + 2), (string) $value, DataType::TYPE_STRING);
                }
                if ($sources[$key]) {
                    // Sin mensaje de error: se puede escribir una opción nueva
                    $rule->setType(DataValidation::TYPE_LIST)->setShowDropDown(true)->setShowErrorMessage(false)
                        ->setFormula1('Listas!$'.$o.'$2:$'.$o.'$'.(count($sources[$key]) + 1));
                }
            } elseif (in_array($key, ['price', 'wholesale', 'cost'], true)) {
                $this->number($rule, DataValidation::TYPE_DECIMAL, '0', '999999', 'Escribe solo el número, por ejemplo 260 o 260.50');
            } elseif (in_array($key, ['stock', 'min'], true)) {
                $this->number($rule, DataValidation::TYPE_WHOLE, '0', '99999', 'Escribe un número entero, desde 0.');
            } elseif (in_array($key, ['year_from', 'year_to'], true)) {
                $this->number($rule, DataValidation::TYPE_WHOLE, '1950', '2100', 'Escribe el año con cuatro números, por ejemplo 2018.');
            }
            $sheet->setDataValidation("{$c}2:{$c}{$last}", $rule);

            if (in_array($key, ['price', 'wholesale', 'cost'], true)) {
                $sheet->getStyle("{$c}2:{$c}{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
            } elseif (! in_array($key, ['stock', 'min', 'year_from', 'year_to'], true)) {
                // Como texto: Excel no cambia «CB110» ni recorta los códigos de barras largos
                $sheet->getStyle("{$c}2:{$c}{$last}")->getNumberFormat()->setFormatCode('@');
            }
        }
        $sheet->getRowDimension(1)->setRowHeight(34);
        $sheet->freezePane('B2');
        $sheet->setSelectedCell('A2');

        $this->help($book->createSheet()->setTitle('Cómo llenar'));
        $options->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $book->setIndexByName('Cómo llenar', 1);
        $book->setActiveSheetIndex(0);
        (new Writer($book))->save($path);
        $book->disconnectWorksheets();
    }

    private function number(DataValidation $rule, string $type, string $min, string $max, string $error): void
    {
        $rule->setType($type)->setOperator(DataValidation::OPERATOR_BETWEEN)->setFormula1($min)->setFormula2($max)
            ->setShowErrorMessage(true)->setErrorStyle(DataValidation::STYLE_STOP)->setErrorTitle('Revisa este dato')->setError($error);
    }

    private function help(Worksheet $sheet): void
    {
        $text = fn (string $cell, string $value) => $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
        $head = ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '374151']]];
        $grid = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]], 'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_TOP]];

        $text('A1', 'Cómo llenar la hoja «Productos»');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        foreach ([
            'Cada fila es un producto. Si la misma pieza viene en 3 colores, son 3 filas: copia la fila y cambia el color y la cantidad.',
            'Solo son obligatorias las columnas verdes: la pieza y el precio de venta.',
            'No cambies los títulos de la primera fila. Lo que escribas en esta hoja de ayuda no se sube.',
            'Antes de guardar, el sistema te muestra qué está bien y qué fila hay que corregir.',
        ] as $i => $line) {
            $text('A'.($i + 2), '• '.$line);
        }

        $row = 8;
        foreach (['Columna', '¿Obligatoria?', 'Qué va', 'Ejemplo'] as $i => $title) {
            $text(Coordinate::stringFromColumnIndex($i + 1).$row, $title);
        }
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($head);
        foreach (self::COLUMNS as [$title, , $required, $help, $example]) {
            $row++;
            foreach ([$title, $required, $help, $example] as $i => $value) {
                $text(Coordinate::stringFromColumnIndex($i + 1).$row, $value);
            }
        }
        $sheet->getStyle("A8:D{$row}")->applyFromArray($grid);

        $row += 2;
        $text("A{$row}", 'Ejemplos (así quedan los nombres)');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;
        $first = $row;
        $examples = [
            ['Pieza o tipo', 'Moto y años', 'Detalle, color y cantidad', 'Nombre que arma el sistema'],
            ['Carenado completo', 'Honda · Bross 125 · 2018 a 2022', 'Rojo · 4', 'Carenado completo Bross 125 2018–2022 Rojo'],
            ['Carenado completo', 'Honda · Bross 125 · 2018 a 2022', 'Azul · 2', 'Carenado completo Bross 125 2018–2022 Azul'],
            ['Máscara', 'Yamaha · FZ16', 'Con faro · Sin pintar · 6', 'Máscara Con faro FZ16 Sin pintar'],
            ['Accesorio', '(vacío)', 'Puños deportivos · Negro · 10', 'Accesorio Puños deportivos Negro'],
        ];
        foreach ($examples as $line) {
            foreach ($line as $i => $value) {
                $text(Coordinate::stringFromColumnIndex($i + 1).$row, $value);
            }
            $row++;
        }
        $sheet->getStyle("A{$first}:D{$first}")->applyFromArray($head);
        $sheet->getStyle("A{$first}:D".($row - 1))->applyFromArray($grid);
        foreach (['A' => 22, 'B' => 32, 'C' => 56, 'D' => 46] as $c => $width) {
            $sheet->getColumnDimension($c)->setWidth($width);
        }
        $sheet->setSelectedCell('A1');
    }

    /**
     * Filas con algo escrito, sin interpretar. Los números llegan como número y lo demás como texto.
     *
     * @return array<int,array<string,int|float|string|null>> número de fila de Excel => datos
     */
    public function rows(string $path): array
    {
        $sheet = $this->open($path);
        [$headRow, $columns] = $this->header($sheet);

        $rows = [];
        for ($n = $headRow + 1, $last = $sheet->getHighestDataRow(); $n <= $last; $n++) {
            $data = [];
            foreach ($columns as $key => $letter) {
                $data[$key] = $sheet->cellExists($letter.$n) ? $this->value($sheet->getCell($letter.$n)) : null;
            }
            if (array_filter($data, fn ($v) => $v !== null)) {
                $rows[$n] = $data + array_fill_keys(array_keys(self::COLUMNS), null);
            }
        }
        if (! $rows) {
            throw new DomainException('El Excel no tiene productos. Escríbelos en la hoja «Productos», debajo de los títulos, guarda el archivo y vuelve a subirlo.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new DomainException('El Excel tiene '.count($rows).' productos. Súbelos en partes de hasta '.self::MAX_ROWS.'.');
        }

        return $rows;
    }

    private function open(string $path): Worksheet
    {
        $unreadable = 'No se pudo leer el archivo. Ábrelo en Excel, guárdalo como «Libro de Excel (.xlsx)» y vuelve a subirlo.';

        // Un .xlsx es un zip: se comprueba cuánto ocupa abierto antes de leerlo
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new DomainException($unreadable);
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }
        $zip->close();
        if ($size > 60 * 1024 * 1024) {
            throw new DomainException('El archivo es demasiado grande. Copia los productos a una plantilla nueva y súbela.');
        }

        try {
            $reader = new Reader();
            $names = $reader->listWorksheetNames($path);
            $reader->setReadDataOnly(true)->setReadEmptyCells(false)
                ->setLoadSheetsOnly([in_array(self::SHEET, $names, true) ? self::SHEET : ($names[0] ?? self::SHEET)])
                ->setReadFilter(new class implements IReadFilter
                {
                    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                    {
                        return $row <= 10000 && strlen($columnAddress) === 1;
                    }
                });

            return $reader->load($path)->getActiveSheet();
        } catch (\Throwable) {
            throw new DomainException($unreadable);
        }
    }

    /** Busca los títulos: no importa si cambiaron de orden o si se borró una columna opcional. @return array{0:int,1:array<string,string>} */
    private function header(Worksheet $sheet): array
    {
        $known = [];
        foreach (self::COLUMNS as $key => [$title]) {
            $known[self::key($title)] = $key;
        }
        for ($row = 1; $row <= 10; $row++) {
            $columns = [];
            foreach (range('A', 'Z') as $letter) {
                $title = $sheet->cellExists($letter.$row) ? self::key((string) $this->value($sheet->getCell($letter.$row))) : '';
                if (isset($known[$title])) {
                    $columns[$known[$title]] ??= $letter;
                }
            }
            if (isset($columns['price']) && (isset($columns['type']) || isset($columns['name']))) {
                return [$row, $columns];
            }
        }

        throw new DomainException('Este Excel no tiene los títulos de la plantilla. Descarga la plantilla, copia ahí tus productos y súbela.');
    }

    private function value(Cell $cell): int|float|string|null
    {
        // De una fórmula se toma el resultado que guardó Excel: aquí no se ejecuta nada
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        $value = is_string($value) ? trim((string) preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $value)) : '';

        return $value === '' ? null : $value;
    }

    /** Para comparar textos sin fijarse en tildes, mayúsculas ni signos: «Máscara » = «mascara». */
    public static function key(?string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $text))));
    }
}
