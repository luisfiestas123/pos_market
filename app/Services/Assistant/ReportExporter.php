<?php

namespace App\Services\Assistant;

use App\Models\Sale;
use App\Models\User;
use App\Support\PeriodResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIO;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings as WordSettings;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Genera informes descargables (Excel, Word o PDF).
 * La IA NO escribe el contenido: solo pide un informe y este servicio lo arma con las mismas consultas
 * que usa el asistente, así que las cifras son reales. Los archivos viven en storage/app/private/exports.
 */
class ReportExporter
{
    public const REPORTS = ['sales', 'sales_detail', 'top_products', 'sales_by_user', 'payment_methods', 'low_stock', 'stock', 'orders', 'receivables', 'accounts'];
    public const FORMATS = ['xlsx', 'docx', 'pdf'];
    public const LINK_MINUTES = 10;

    /** Máximo de ventas que se listan en el informe de detalle (el resto se avisa en el documento). */
    private const DETAIL_LIMIT = 500;

    private const XLSX_FORMATS = ['int' => '#,##0', 'money' => '#,##0.00', 'qty' => '#,##0.###', 'text' => '@'];

    private const PAYMENT_NAMES = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'yape' => 'Yape', 'plin' => 'Plin', 'transfer' => 'Transferencia', 'other' => 'Otro'];

    /**
     * @param  array<string,mixed>  $input  period / from / to (low_stock no usa periodo) y, opcional, user (sales_detail y sales_by_user)
     * @return array<string,mixed>
     */
    public function generate(string $report, string $format, array $input, User $user): array
    {
        if (! in_array($report, self::REPORTS, true)) {
            throw new InvalidArgumentException('Informe desconocido: '.$report.'. Opciones: '.implode(', ', self::REPORTS));
        }
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException('Formato no soportado: '.$format.'. Opciones: '.implode(', ', self::FORMATS));
        }

        $company = $user->branch->company;
        // El archivo se queda en el servidor (no viaja a la IA), por eso lleva los nombres reales
        $analytics = new SalesAnalytics($user->branch_id, (float) $company->igv_rate, true);
        $people = new UserAnalytics($user->branch_id, true);

        $data = $this->dataset($report, $input, $analytics, $people, $user);
        $data['company'] = $company->trade_name ?: $company->legal_name;
        $data['generated'] = now()->format('d/m/Y H:i');
        $data['landscape'] = count($data['headings']) >= 6; // muchas columnas: hoja horizontal
        $data['fmt_rows'] = array_map(
            fn (array $row) => array_map(fn ($v, $i) => self::fmt($v, $data['headings'][$i][1]), $row, array_keys($row)),
            $data['rows'],
        );
        $data['fmt_summary'] = array_map(fn (array $s) => [$s[0], self::fmt($s[1], $s[2])], $data['summary']);

        $disk = Storage::disk('local');
        $disk->makeDirectory('exports');
        $this->cleanup();

        $id = (string) Str::uuid();
        $path = "exports/{$id}.{$format}";
        $absolute = $disk->path($path);

        match ($format) {
            'xlsx' => $this->xlsx($data, $absolute),
            'docx' => $this->docx($data, $absolute),
            'pdf' => $this->pdf($data, $absolute),
        };

        $filename = Str::slug($data['title']).'-'.now()->format('Ymd-His').'.'.$format;
        $url = URL::temporarySignedRoute(
            'assistant.export',
            now()->addMinutes(self::LINK_MINUTES),
            ['file' => "{$id}.{$format}", 'uid' => $user->id, 'n' => $filename],
        );

        return [
            'file' => $filename,
            'format' => $format,
            'rows' => count($data['rows']),
            'expires_in_minutes' => self::LINK_MINUTES,
            'note' => 'El documento está listo. El sistema mostrará un botón de descarga; no escribas ningún enlace.',
            // El servicio del asistente lo retira antes de enviarle el resultado al modelo
            'download' => ['name' => $filename, 'url' => $url, 'path' => $path],
        ];
    }

    public static function fmt(mixed $value, string $type): string
    {
        return match ($type) {
            'money' => number_format((float) $value, 2),
            'int' => number_format((float) $value, 0),
            'qty' => rtrim(rtrim(number_format((float) $value, 3), '0'), '.'),
            default => (string) $value,
        };
    }

    /** @return array<string,mixed> */
    private function dataset(string $report, array $input, SalesAnalytics $analytics, UserAnalytics $people, User $user): array
    {
        if ($report === 'low_stock') {
            $rows = array_map(fn ($r) => [$r['product'], $r['stock'], $r['minimum']], $analytics->lowStock(50));

            return [
                'title' => 'Productos con stock bajo',
                'period' => 'Al '.now()->format('d/m/Y'),
                'summary' => [['Productos por reponer', count($rows), 'int']],
                'headings' => [['Producto', 'text'], ['Stock', 'qty'], ['Mínimo', 'qty']],
                'rows' => $rows,
            ];
        }

        $workshop = new WorkshopAnalytics($user->branch_id, true);
        $now = 'Al '.now()->format('d/m/Y');
        $day = fn (?string $d) => $d ? Carbon::parse($d)->format('d/m/Y') : '-';

        if ($report === 'stock') {
            $rows = $workshop->stockRows(2000);
            $t = $workshop->inventory(false);

            return [
                'title' => 'Inventario', 'period' => $now,
                'summary' => [['Productos', $t['products'], 'int'], ['Unidades en stock', $t['units_in_stock'], 'qty'], ['Valor a precio de venta (S/)', $t['value_at_sale_price_pen'], 'money'], ['Valor a costo (S/)', $t['value_at_cost_pen'], 'money']],
                'headings' => [['Producto', 'text'], ['Código', 'text'], ['Tipo', 'text'], ['Stock', 'qty'], ['Mínimo', 'qty'], ['Precio (S/)', 'money'], ['Costo (S/)', 'money']],
                'widths' => [46, 22, 20, 10, 10, 14, 14],
                'rows' => $rows,
            ];
        }
        if ($report === 'orders') {
            $orders = $workshop->orders('active', null, 500)['orders'];

            return [
                'title' => 'Pedidos en curso', 'period' => $now,
                'summary' => [['Pedidos', count($orders), 'int'], ['Saldo por cobrar (S/)', round(array_sum(array_column($orders, 'balance_pen')), 2), 'money']],
                'headings' => [['Pedido', 'text'], ['Cliente', 'text'], ['Estado', 'text'], ['Entrega', 'text'], ['Productos', 'text'], ['Total (S/)', 'money'], ['Pagado (S/)', 'money'], ['Saldo (S/)', 'money']],
                'widths' => [12, 26, 20, 12, 60, 14, 14, 14],
                'rows' => array_map(fn ($o) => [$o['order'], $o['customer'], $o['status'].($o['is_late'] ? ' (atrasado)' : ''), $day($o['promised_date']), implode('; ', $o['products']), $o['total_pen'], $o['paid_pen'], $o['balance_pen']], $orders),
            ];
        }
        if ($report === 'receivables') {
            $r = $workshop->receivables(500);

            return [
                'title' => 'Cuentas por cobrar', 'period' => $now,
                'summary' => [['Total por cobrar (S/)', $r['total_owed_pen'], 'money'], ['Vencido (S/)', $r['overdue_pen'], 'money']],
                'headings' => [['Cliente', 'text'], ['Debe (S/)', 'money'], ['Pedidos', 'text'], ['Fecha límite', 'text'], ['Vencido', 'text']],
                'rows' => array_map(fn ($d) => [$d['customer'], $d['owes_pen'], $d['orders'], $day($d['oldest_due_date']), $d['overdue'] ? 'Sí' : 'No'], $r['debtors']),
            ];
        }

        $p = PeriodResolver::resolve((string) ($input['period'] ?? ''), $input['from'] ?? null, $input['to'] ?? null);
        $period = $this->range($p['from'], $p['to']);

        if ($report === 'accounts') {
            $m = $workshop->money($p['from'], $p['to'], true);

            return [
                'title' => 'Cuentas', 'period' => $period,
                'summary' => [
                    ['Cobrado (S/)', $m['collected_pen'], 'money'], ...collect($m['collected_by_method'])->map(fn ($v, $k) => ["Cobrado en {$k} (S/)", $v, 'money'])->values()->all(),
                    ['Otros ingresos (S/)', $m['other_income_pen'], 'money'], ['Gastos (S/)', $m['expenses_pen'], 'money'], ['Queda (S/)', $m['net_pen'], 'money'],
                    ['Vendido y entregado (S/)', $m['sold_delivered_pen'], 'money'], ['Ganancia aproximada (S/)', $m['estimated_profit_pen'], 'money'],
                ],
                'headings' => [['Fecha', 'text'], ['Entró (S/)', 'money'], ['Salió (S/)', 'money'], ['Queda (S/)', 'money']],
                'rows' => array_map(fn ($d) => [$day($d['date']), $d['in_pen'], $d['out_pen'], round($d['in_pen'] - $d['out_pen'], 2)], $m['by_day']),
            ];
        }

        if ($report === 'sales') {
            $s = $analytics->summary($p['from'], $p['to'], true);

            return [
                'title' => 'Ventas del periodo',
                'period' => $period,
                'summary' => [
                    ['Comprobantes', $s['sales_count'], 'int'],
                    ['Total vendido (S/)', $s['total_sales_pen'], 'money'],
                    ['IGV (S/)', $s['igv_pen'], 'money'],
                    ['Ticket promedio (S/)', $s['average_ticket_pen'], 'money'],
                    ['Utilidad bruta estimada (S/)', $s['estimated_gross_profit_pen'], 'money'],
                    ['Ventas anuladas', $s['voided_count'], 'int'],
                    ['Descuentos otorgados (S/)', $s['discounts_total_pen'], 'money'],
                ],
                'headings' => [['Fecha', 'text'], ['Comprobantes', 'int'], ['Total (S/)', 'money']],
                'rows' => array_map(fn ($d) => [Carbon::parse($d['date'])->format('d/m/Y'), $d['sales'], $d['total_pen']], $s['by_day'] ?? []),
            ];
        }

        if ($report === 'sales_detail') {
            return $this->salesDetail($user, $p, $period, isset($input['user']) ? (string) $input['user'] : null);
        }

        if ($report === 'top_products') {
            $rows = array_map(
                fn ($r) => [$r['product'], $r['units_sold'], $r['amount_pen'], $r['estimated_profit_pen']],
                $analytics->topProducts($p['from'], $p['to'], 50, 'amount'),
            );

            return [
                'title' => 'Productos más vendidos',
                'period' => $period,
                'summary' => [['Productos listados', count($rows), 'int']],
                'headings' => [['Producto', 'text'], ['Cantidad', 'qty'], ['Venta (S/)', 'money'], ['Utilidad estimada (S/)', 'money']],
                'rows' => $rows,
            ];
        }

        if ($report === 'sales_by_user') {
            // Con "user" solo se incluye a esa persona (por nombre o parte del nombre)
            $filter = trim((string) ($input['user'] ?? ''));
            $rows = array_map(
                fn ($r) => [$r['name'], $r['role'], $r['sales_count'], $r['total_sales_pen'], $r['average_ticket_pen'], $r['sales_with_discount_count'], $r['discounts_total_pen']],
                $people->salesByUser($p['from'], $p['to'], $filter !== '' ? $filter : null)['users'],
            );

            return [
                'title' => 'Ventas por usuario',
                'period' => $filter !== '' ? $period.' · Usuario: '.$this->userLabel($user, $filter) : $period,
                'summary' => [
                    ['Total vendido (S/)', round(array_sum(array_column($rows, 3)), 2), 'money'],
                    ['Ventas registradas', array_sum(array_column($rows, 2)), 'int'],
                ],
                'headings' => [['Usuario', 'text'], ['Rol', 'text'], ['Ventas', 'int'], ['Total (S/)', 'money'], ['Ticket promedio (S/)', 'money'], ['Ventas con descuento', 'int'], ['Descuentos (S/)', 'money']],
                'rows' => $rows,
            ];
        }

        // payment_methods
        $rows = array_map(fn ($r) => [$r['method'], $r['payments'], $r['total_pen']], $analytics->paymentMethods($p['from'], $p['to']));

        return [
            'title' => 'Ventas por medio de pago',
            'period' => $period,
            'summary' => [['Total cobrado (S/)', round(array_sum(array_column($rows, 2)), 2), 'money']],
            'headings' => [['Medio de pago', 'text'], ['Pagos', 'int'], ['Total (S/)', 'money']],
            'rows' => $rows,
        ];
    }

    /** Nombre real de la persona que coincide con el filtro (el usuario puede escribir «jorge» y el nombre ser «Jorge»). */
    private function userLabel(User $user, string $filter): string
    {
        $names = User::query()
            ->where('branch_id', $user->branch_id)
            ->where('name', 'like', '%'.addcslashes($filter, '%_\\').'%')
            ->orderBy('name')->limit(5)->pluck('name');

        return $names->isNotEmpty() ? $names->implode(', ') : $filter;
    }

    /**
     * Detalle de cada venta: fecha, comprobante, usuario, cliente, medio de pago, total y productos.
     * Con $userFilter se limita a las ventas de esa persona (por nombre o parte del nombre).
     *
     * @return array<string,mixed>
     */
    private function salesDetail(User $user, array $p, string $period, ?string $userFilter): array
    {
        $filter = $userFilter !== null ? trim($userFilter) : '';

        $sales = Sale::query()
            ->where('branch_id', $user->branch_id)
            ->where('status', 'completed')
            ->whereBetween('issue_date', [$p['from'], $p['to']])
            ->when($filter !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.addcslashes($filter, '%_\\').'%')))
            ->with(['user', 'customer', 'payments', 'items'])
            ->orderBy('issue_date')->orderBy('issue_time')->orderBy('id')
            ->limit(self::DETAIL_LIMIT + 1)
            ->get();

        $truncated = $sales->count() > self::DETAIL_LIMIT;

        $rows = $sales->take(self::DETAIL_LIMIT)->map(fn (Sale $s) => [
            $s->issue_date->format('d/m/Y'),
            substr((string) $s->issue_time, 0, 5),
            $s->full_number,
            $s->user?->name ?? '-',
            $s->customer?->name ?? '-',
            $s->payments->map(function ($pay) {
                $method = $pay->method instanceof \BackedEnum ? $pay->method->value : (string) $pay->method;

                return self::PAYMENT_NAMES[$method] ?? $method;
            })->unique()->implode(' + ') ?: ($s->order_id ? sprintf('Pedido P-%06d', $s->order_id) : '-'),
            (float) $s->total,
            Str::limit($s->items->map(function ($i) {
                $qty = self::fmt($i->quantity, 'qty');

                return ($i->unit_code === 'KGM' ? "{$qty} kg" : $qty).' x '.$i->description;
            })->implode('; '), 150),
            (float) $s->discount_amount,
            (string) ($s->discount_reason ?? ''),
        ])->values()->all();

        $summary = [
            ['Ventas listadas', count($rows), 'int'],
            ['Total (S/)', round(array_sum(array_column($rows, 6)), 2), 'money'],
        ];
        if ($truncated) {
            $summary[] = ['Aviso', 'Se muestran las primeras '.self::DETAIL_LIMIT.' ventas del periodo', 'text'];
        }

        return [
            'title' => 'Detalle de ventas',
            'period' => $filter !== '' ? "{$period} · Usuario: ".$this->userLabel($user, $filter) : $period,
            'summary' => $summary,
            'headings' => [
                ['Fecha', 'text'], ['Hora', 'text'], ['Comprobante', 'text'], ['Usuario', 'text'],
                ['Cliente', 'text'], ['Medio de pago', 'text'], ['Total (S/)', 'money'], ['Productos', 'text'], ['Descuento (S/)', 'money'], ['Motivo del descuento', 'text'],
            ],
            'widths' => [12, 8, 18, 18, 26, 20, 14, 70, 14, 28],
            'rows' => $rows,
        ];
    }

    private function range(string $from, string $to): string
    {
        $a = Carbon::parse($from);
        $b = Carbon::parse($to);

        return $a->isSameDay($b) ? $a->format('d/m/Y') : $a->format('d/m/Y').' al '.$b->format('d/m/Y');
    }

    /** Borra los archivos de más de un día: los enlaces duran minutos, no hace falta conservarlos. */
    private function cleanup(): void
    {
        $disk = Storage::disk('local');
        $limit = now()->subDay()->getTimestamp();

        foreach ($disk->files('exports') as $file) {
            if ($disk->lastModified($file) < $limit) {
                $disk->delete($file);
            }
        }
    }

    private function xlsx(array $d, string $path): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr($d['title'], 0, 31));

        $sheet->setCellValueExplicit('A1', $d['company'], DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValueExplicit('A2', $d['title'].' · '.$d['period'], DataType::TYPE_STRING);
        $sheet->getStyle('A2')->getFont()->setBold(true);
        $sheet->setCellValueExplicit('A3', 'Generado el '.$d['generated'], DataType::TYPE_STRING);

        $row = 5;
        foreach ($d['summary'] as [$label, $value, $type]) {
            $sheet->setCellValueExplicit("A{$row}", $label, DataType::TYPE_STRING);
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            if ($type === 'text') {
                $sheet->setCellValueExplicit("B{$row}", (string) $value, DataType::TYPE_STRING);
            } else {
                $sheet->setCellValue("B{$row}", $value);
                $sheet->getStyle("B{$row}")->getNumberFormat()->setFormatCode(self::XLSX_FORMATS[$type]);
            }
            $row++;
        }
        $row++;

        $columns = count($d['headings']);
        $last = Coordinate::stringFromColumnIndex($columns);
        foreach ($d['headings'] as $i => [$label]) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).$row, $label, DataType::TYPE_STRING);
        }
        $sheet->getStyle("A{$row}:{$last}{$row}")->getFont()->setBold(true);
        $sheet->getStyle("A{$row}:{$last}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE8E8E8');
        $row++;

        foreach ($d['rows'] as $values) {
            foreach ($values as $i => $value) {
                $cell = Coordinate::stringFromColumnIndex($i + 1).$row;
                $type = $d['headings'][$i][1];
                if ($type === 'text') {
                    // Como texto explícito: un nombre que empiece con "=" o "+" no se interpreta como fórmula
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $value);
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::XLSX_FORMATS[$type]);
                }
            }
            $row++;
        }
        if (! $d['rows']) {
            $sheet->setCellValueExplicit("A{$row}", 'Sin datos en este periodo.', DataType::TYPE_STRING);
        }

        for ($i = 1; $i <= $columns; $i++) {
            $width = $d['widths'][$i - 1] ?? ($i === 1 ? 36 : 20);
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth($width);
        }

        (new Xlsx($book))->save($path);
    }

    private function docx(array $d, string $path): void
    {
        WordSettings::setOutputEscapingEnabled(true); // nombres con "&" o "<" no deben romper el archivo

        $word = new PhpWord();
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize($d['landscape'] ? 8 : 10);
        $section = $word->addSection([
            'orientation' => $d['landscape'] ? 'landscape' : 'portrait',
            'marginLeft' => 900, 'marginRight' => 900, 'marginTop' => 900, 'marginBottom' => 900,
        ]);

        $section->addText($d['company'], ['bold' => true, 'size' => 14]);
        $section->addText($d['title'].' · '.$d['period'], ['bold' => true, 'size' => 12]);
        $section->addText('Generado el '.$d['generated'], ['size' => 9, 'color' => '666666']);
        $section->addTextBreak();

        foreach ($d['fmt_summary'] as [$label, $value]) {
            $run = $section->addTextRun();
            $run->addText($label.': ', ['bold' => true]);
            $run->addText($value);
        }
        if ($d['fmt_summary']) {
            $section->addTextBreak();
        }

        $n = count($d['headings']);
        $total = $d['landscape'] ? 14500 : 10000;
        if ($d['landscape']) {
            $first = $other = intdiv($total, $n); // muchas columnas: todas del mismo ancho
        } else {
            $first = $n > 1 ? 4200 : $total;
            $other = $n > 1 ? (int) floor(($total - $first) / ($n - 1)) : 0;
        }
        $right = ['alignment' => Jc::END];

        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 60]);
        $table->addRow();
        foreach ($d['headings'] as $i => [$label, $type]) {
            $table->addCell($i === 0 ? $first : $other, ['bgColor' => 'EEEEEE'])
                ->addText($label, ['bold' => true], $type === 'text' ? [] : $right);
        }
        foreach ($d['fmt_rows'] as $values) {
            $table->addRow();
            foreach ($values as $i => $value) {
                $table->addCell($i === 0 ? $first : $other)
                    ->addText($value, [], $d['headings'][$i][1] === 'text' ? [] : $right);
            }
        }
        if (! $d['fmt_rows']) {
            $section->addText('Sin datos en este periodo.');
        }

        WordIO::createWriter($word, 'Word2007')->save($path);
    }

    private function pdf(array $d, string $path): void
    {
        $pdf = Pdf::loadView('exports.report', ['d' => $d])->setPaper('a4', $d['landscape'] ? 'landscape' : 'portrait');

        file_put_contents($path, $pdf->output());
    }
}