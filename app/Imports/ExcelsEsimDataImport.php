<?php

namespace App\Imports;

use App\Models\ExcelsEsimData;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ExcelsEsimDataImport implements ToModel, WithHeadingRow
{
    public function model(array $row)
    {
        // Nếu hàng trống hoàn toàn → bỏ qua
        if (empty(array_filter($row))) {
            return null;
        }

        // Lấy giá trị, nếu không có thì gán null để không lỗi
        $packageCode = $row['package_code'] ?? null;
        $qr          = $row['qr'] ?? null;
        $code        = $row['code'] ?? null;
        $dateRaw     = $row['date'] ?? null;

        // Nếu QR rỗng thì bỏ qua (coi như hàng không hợp lệ)
        if (empty($qr)) {
            Log::warning('Bỏ qua dòng vì thiếu QR', ['row' => $row]);
            return null;
        }

        // Nếu QR đã tồn tại thì bỏ qua
        if (ExcelsEsimData::where('qr', $qr)->exists()) {
            Log::info('Bỏ qua vì QR đã tồn tại', ['qr' => $qr]);
            return null;
        }

        // Xử lý cột ngày — nếu có thì parse, không thì để null
        $dateOfIssue = null;
        if (!empty($dateRaw)) {
            try {
                $dateOfIssue = Carbon::parse($dateRaw)->format('Y-m-d');
            } catch (\Exception $e) {
                Log::warning('Không parse được ngày, gán null', ['date' => $dateRaw]);
                $dateOfIssue = null;
            }
        }

        // Trả về model — cột nào không có dữ liệu thì sẽ là null
        return new ExcelsEsimData([
            'package_code'  => $packageCode,
            'qr'            => $qr,
            'code'          => $code,
            'date_of_issue' => $dateOfIssue,
            'is_buy'        => false,
        ]);
    }
}
