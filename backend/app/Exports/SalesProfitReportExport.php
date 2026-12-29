<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SalesProfitReportExport implements WithMultipleSheets
{
    public function __construct(protected array $filters = [])
    {
    }

    public function sheets(): array
    {
        return [
            new SummaryAndBranchSheet($this->filters),
            new TransactionsSheet($this->filters),
            new SaleItemsProfitSheet($this->filters),
        ];
    }
}
