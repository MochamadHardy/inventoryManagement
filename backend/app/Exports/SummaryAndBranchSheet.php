<?php

namespace App\Exports;

use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SummaryAndBranchSheet implements FromArray, ShouldAutoSize, WithColumnFormatting, WithStyles, WithTitle
{
    public function __construct(protected array $filters = [])
    {
    }

    public function title(): string
    {
        return 'Ringkasan & Cabang';
    }

    protected function filterSales($query)
    {
        return $query
            ->when(! empty($this->filters['branch_id']), fn ($q) => $q->where('sales.branch_id', (int) $this->filters['branch_id']))
            ->when(! empty($this->filters['cashier_id']), fn ($q) => $q->where('sales.cashier_id', (int) $this->filters['cashier_id']))
            ->when(! empty($this->filters['payment_method']), fn ($q) => $q->where('sales.payment_method', $this->filters['payment_method']))
            ->when(! empty($this->filters['date_from']), fn ($q) => $q->whereDate('sales.created_at', '>=', $this->filters['date_from']))
            ->when(! empty($this->filters['date_to']), fn ($q) => $q->whereDate('sales.created_at', '<=', $this->filters['date_to']));
    }

    public function array(): array
    {
        $itemHppPerSale = DB::table('sale_items')
            ->selectRaw('sale_id, SUM(hpp * quantity) as sale_hpp')
            ->groupBy('sale_id');

        $globalRow = $this->filterSales(
            DB::table('sales')->leftJoinSub($itemHppPerSale, 'si_agg', fn ($join) => $join->on('sales.id', '=', 'si_agg.sale_id'))
        )
            ->selectRaw('COUNT(*) as total_tx')
            ->selectRaw('COALESCE(SUM(sales.subtotal), 0) as gross_sales')
            ->selectRaw('COALESCE(SUM(sales.discount_amount), 0) as invoice_discount')
            ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount), 0) as net_revenue')
            ->selectRaw('COALESCE(SUM(si_agg.sale_hpp), 0) as total_hpp')
            ->first();

        $netRevenue = (float) ($globalRow->net_revenue ?? 0);
        $totalHpp = (float) ($globalRow->total_hpp ?? 0);
        $grossProfit = $netRevenue - $totalHpp;
        $marginPct = $netRevenue > 0 ? round(($grossProfit / $netRevenue) * 100, 2) : 0.0;

        $periodLabel = trim(($this->filters['date_from'] ?? 'Awal') . ' s/d ' . ($this->filters['date_to'] ?? 'Sekarang'));

        $rows = [
            ['LAPORAN OMZET & ANALISIS LABA KOTOR (HPP VS HARGA JUAL)'],
            ['Periode Filter', $periodLabel],
            [''],
            ['RINGKASAN EKSEKUTIF', 'Nilai'],
            ['Total Transaksi (Nota)', (int) ($globalRow->total_tx ?? 0)],
            ['Omzet Kotor (Subtotal Item)', (float) ($globalRow->gross_sales ?? 0)],
            ['Total Diskon Nota', (float) ($globalRow->invoice_discount ?? 0)],
            ['Omzet Bersih (Net Revenue)', $netRevenue],
            ['Total HPP Modal', $totalHpp],
            ['Laba Kotor (Gross Profit)', $grossProfit],
            ['Margin Keuntungan (%)', $marginPct / 100],
            [''],
            ['PERFORMA PER CABANG', 'Kode Cabang', 'Jumlah Nota', 'Omzet Bersih (Rp)', 'Total HPP (Rp)', 'Laba Kotor (Rp)', 'Margin (%)'],
        ];

        $branchRows = $this->filterSales(
            DB::table('sales')
                ->join('branches', 'sales.branch_id', '=', 'branches.id')
                ->leftJoinSub($itemHppPerSale, 'si_agg', fn ($join) => $join->on('sales.id', '=', 'si_agg.sale_id'))
        )
            ->groupBy('sales.branch_id', 'branches.name', 'branches.code')
            ->selectRaw('branches.name as branch_name, branches.code as branch_code')
            ->selectRaw('COUNT(*) as tx_count')
            ->selectRaw('COALESCE(SUM(sales.subtotal - sales.discount_amount), 0) as net_revenue')
            ->selectRaw('COALESCE(SUM(si_agg.sale_hpp), 0) as total_hpp')
            ->orderByDesc('net_revenue')
            ->get();

        foreach ($branchRows as $br) {
            $bRev = (float) $br->net_revenue;
            $bHpp = (float) $br->total_hpp;
            $bProfit = $bRev - $bHpp;
            $bMargin = $bRev > 0 ? ($bProfit / $bRev) : 0;

            $rows[] = [
                $br->branch_name,
                $br->branch_code,
                (int) $br->tx_count,
                $bRev,
                $bHpp,
                $bProfit,
                $bMargin,
            ];
        }

        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'B' => '#,##0',
            'D' => '#,##0',
            'E' => '#,##0',
            'F' => '#,##0',
            'G' => NumberFormat::FORMAT_PERCENTAGE_00,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('B11')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_00);

        return [
            1 => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '1E3A8A']]],
            4 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '405189']],
            ],
            10 => ['font' => ['bold' => true, 'color' => ['rgb' => '0A7B5C']]],
            13 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '405189']],
            ],
        ];
    }
}
