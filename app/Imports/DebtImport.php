<?php

namespace App\Imports;

use App\Models\Agency;
use App\Models\Banks;
use App\Models\Debt;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
class DebtImport implements ToModel, WithHeadingRow
{
    public function model(array $row)
    {
        // Map Excel columns by heading row keys (as shown in the image)
        $findAgency = Agency::where('name', $row['dai_ly'])->first();

        $findBank = Banks::where('code', $row['ten_ngan_hang'])->first();
        if (!$findBank) {
           return response()->json(['message' => 'Bank not found'], 404);
        }
        $status = match($row['trang_thai']) {
            'Đã xong' => 'ACTIVE',
            'Chưa xong' => 'INACTIVE',
            default => 'INACTIVE'
        };
        if ($findAgency && $findBank) {
            $user = Auth::user();
            return new Debt([
                'name' => $row['ten'],
                'bank_id' => $findBank->id,
                'limit' => $row['han_muc'],
                'agency_debt_id' => $findAgency->id,
                'status' => $status,
                'due_date' => $row['ngay_den_han'],
                'statement' => $row['sao_ke'],
                'address' => $row['dia_chi'],
                'user_id' => $user->id,
                'percentage_discount' => $row['phan_tram_phi'],
                'main_percent' => $row['phan_tram_goc'],
                'histories' => json_encode([
                    [
                        'month' => date('m'),
                        'year' => date('Y'),
                        'fee' => $row['han_muc'] * $row['phan_tram_phi'] / 100,
                    ]
                ]),
            ]);
        }
    }
    public function startRow(): int
    {
        return 2; // Bắt đầu từ dòng 2
    }
}
