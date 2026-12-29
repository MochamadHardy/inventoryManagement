<?php

namespace App\Exports;

use App\Models\Sale;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TransactionsSheet implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles, WithTitle
{
    public function __construct(protected array $filters = [])
    {
    }

    public function title(): string
    {
        return 'Rincian Transaksi';
    }

    public function headings(): array
    {
        return [
            'No. Invoice',
            'Tanggal & Waktu',
            'Cabang',
            'Kasir',
            'Pelanggan',
            'Metode Bayar',
            'Subtotal Item (Rp)',
            'Diskon Nota (Rp)',
            'Omzet Bersih (Rp)',
            'Total HPP Modal (Rp)',
            'Laba Kotor (Rp)',
        ];
    }

    public function array(): array
    {
        $sales = Sale::with(['branch', 'cashier', 'items'])
            ->when(! empty($this->filters['branch_id']), fn ($q) => $q->where('branch_id', (int) $this->filters['branch_id']))
            ->when(! empty($this->filters['cashier_id']), fn ($q) => $q->where('cashier_id', (int) $this->filters['cashier_id']))
            ->when(! empty($this->filters['payment_method']), fn ($q) => $q->where('payment_method', $this->filters['payment_method']))
            ->when(! empty($this->filters['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $this->filters['date_from']))
            ->when(! empty($this->filters['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $this->filters['date_to']))
            ->latest('id')
            ->get();

        return $sales->map(function ($sale) {
            $totalHpp = (float) $sale->items->sum(fn ($i) => (float) $i->hpp * (float) $i->quantity);
            $netRevenue = (float) $sale->subtotal - (float) $sale->discount_amount;
            $grossProfit = $netRevenue - $totalHpp;

            return [
                $sale->invoice_number,
                $sale->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-',
                $sale->branch?->name ?? '-',
                $sale->cashier?->name ?? '-',
                $sale->customer_name,
                strtoupper($sale->payment_method),
                (float) $sale->subtotal,
                (float) $sale->discount_amount,
                $netRevenue,
                $totalHpp,
                $grossProfit,
            ];
        })->all();
    }

    public function columnFormats(): array
    {
        return [
            'G' => '#,##0',
            'H' => '#,##0',
            'I' => '#,##0',
            'J' => '#,##0',
            'K' => '#,##0',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '405189']],
            ],
        ];
    }
}
