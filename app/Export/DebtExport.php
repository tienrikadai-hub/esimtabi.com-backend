<?php

namespace App\Export;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DebtExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnWidths
{
    protected $debts;

    public function __construct($debts)
    {
        $this->debts = $debts;
    }

    public function collection()
    {
        return $this->debts;
    }

    public function headings(): array
    {
        return [
            'ID',
            'Tên',
            'Ngân hàng',
            'Hạn mức',
            'Đại lý',
            'Máy POS',
            'Sao kê',
            'Ngày đến hạn',
            'Trạng thái',
            'Địa chỉ',
            'Đáo hạn thiếu',
            'Phí'
        ];
    }

    public function map($debt): array
    {
        return [
            $debt->id,
            $debt->name,
            $debt->bank ? $debt->bank->code : '',
            number_format($debt->limit, 0, ',', '.'),
            $debt->agency ? $debt->agency->name . ' - ' . $debt->agency->phone_number : '',
            $debt->machine ? $debt->machine->name : '',
            $debt->statement,
            $debt->due_date,
            $debt->status == 'ACTIVE' ? 'Đã xong' : 'Chưa xong',
            $debt->address,
            $debt->short_maturity ? number_format($debt->short_maturity, 0, ',', '.') : '0',
            $debt->percentage_discount ? number_format(($debt->limit * $debt->percentage_discount) / 100, 0, ',', '.') : '0 VNĐ',


        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '8B4513']
                ]
            ],
            'A:I' => [
                'minRowHeight' => 300,
                'minColumnWidth' => 300
            ]
        ];
    }



    public function columnWidths(): array
    {
        return [
            'A' => 15, // Mã công nợ
            'B' => 30, // Tên đại lý
            'C' => 20, // Số tiền
            'D' => 40, // Ghi chú
            'E' => 20, // Số tiền
            'F' => 20, // Số tiền
            'G' => 20, // Số tiền
            'H' => 20, // Số tiền
            'I' => 20, // Số tiền
            'J' => 20, // Số tiền
            'K' => 20, // Số tiền
            'L' => 20, // Số tiền
        ];
    }
}
