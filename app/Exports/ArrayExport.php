<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ArrayExport implements FromArray, ShouldAutoSize, WithStyles
{
    /**
     * @param array $rows    Raw 2-D array of rows.
     * @param int[] $headerRows  1-based row indexes that should be styled as bold section headers.
     * @param int|null $tableHeaderRow  1-based row index of the column-heading row (gets a coloured background).
     */
    public function __construct(
        private readonly array $rows,
        private readonly array $headerRows = [],
        private readonly ?int  $tableHeaderRow = null,
    ) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [];

        // Title / section header rows
        foreach ($this->headerRows as $row) {
            $styles[$row] = [
                'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '1E293B']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2FF']],
            ];
        }

        // Table column-header row
        if ($this->tableHeaderRow) {
            $styles[$this->tableHeaderRow] = [
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '475569']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                'borders' => [
                    'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ];
        }

        return $styles;
    }
}
