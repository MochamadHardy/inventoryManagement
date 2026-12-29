<?php

namespace App\Exports;

use App\Models\SaleItem;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SaleItemsProfitSheet implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles, WithTitle
{
    public function __construct(protected array $filters = [])
    {
    }

    public function title(): string
    {
        return 'Rincian Item & HPP';
    }

    public function headings(): array
    {
        return [
            'No. Invoice',
            'Tanggal',
            'Cabang',
            'SKU',
            'Produk',
            'Varian',
            'Qty',
            'Satuan',
            'Harga Jual Satuan (Rp)',
            'Diskon/Unit (Rp)',
            'Subtotal Jual (Rp)',
            'HPP Snapshot/Unit (Rp)',
            'Total HPP (Rp)',
            'Laba Item (Rp)',
        ];
    }

    public function array(): array
    {
        $items = SaleItem::with(['sale.branch', 'variant.product', 'unit'])
            ->whereHas('sale', function ($q) {
                $q->when(! empty($this->filters['branch_id']), fn ($s) => $s->where('branch_id', (int) $this->filters['branch_id']))
                  ->when(! empty($this->filters['cashier_id']), fn ($s) => $s->where('cashier_id', (int) $this->filters['cashier_id']))
                  ->when(! empty($this->filters['payment_method']), fn ($s) => $s->where('payment_method', $this->filters['payment_method']))
                  ->when(! empty($this->filters['date_from']), fn ($s) => $s->whereDate('created_at', '>=', $this->filters['date_from']))
                  ->when(! empty($this->filters['date_to']), fn ($s) => $s->whereDate('created_at', '<=', $this->filters['date_to']));
            })
            ->latest('id')
            ->get();

        return $items->map(function ($item) {
            $qty = (float) $item->quantity;
            $hpp = (float) $item->hpp;

            return [
                $item->sale?->invoice_number ?? '-',
                $item->sale?->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-',
                $item->sale?->branch?->name ?? '-',
                $item->variant?->sku ?? '-',
                $item->variant?->product?->name ?? '-',
                $item->variant?->variant_name ?? '-',
                $qty,
                $item->unit?->short_name ?? 'pcs',
                (float) $item->unit_price,
                (float) $item->discount_per_item,
                (float) $item->subtotal,
                $hpp,
                $hpp * $qty,
                (float) $item->profit,
            ];
        })->all();
    }

    public function columnFormats(): array
    {
        return [
            'I' => '#,##0',
            'J' => '#,##0',
            'K' => '#,##0',
            'L' => '#,##0',
            'M' => '#,##0',
            'N' => '#,##0',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0AB39C']],
            ],
        ];
    }
}
