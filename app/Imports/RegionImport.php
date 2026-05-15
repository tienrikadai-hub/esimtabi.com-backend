<?php

namespace App\Imports;

use App\Models\Region;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Facades\Log;

class RegionImport implements ToModel, WithHeadingRow
{
    public function model(array $row)
    {
        // Nếu hàng trống hoàn toàn → bỏ qua
        if (empty(array_filter($row))) {
            return null;
        }

        // Lấy giá trị từ các cột (hỗ trợ nhiều tên cột khác nhau)
        $planName = $row['plan_name'] ?? $row['plan name'] ?? null;
        $name = $row['name'] ?? $planName ?? null;

        // Nếu thiếu name thì bỏ qua
        if (empty($name)) {
            Log::warning('Bỏ qua dòng vì thiếu name', ['row' => $row]);
            return null;
        }

        // Trả về model
        return new Region([
            'name' => $name,
            'total_esim' => $row['total_esim'] ?? 0,
            'plan_name' => $planName,
            'prepaid_card' => $row['prepaid_card'] ?? $row['prepaid card'] ?? null,
            'local_source' => $row['local_source'] ?? $row['local source'] ?? null,
            'telecommunication_providers' => $row['telecommunication_providers'] ?? $row['telecommunication providers'] ?? null,
            'network_types' => $row['network_types'] ?? $row['network types'] ?? null,
            'apn' => $row['apn'] ?? null,
            'roaming_carrier' => $row['roaming_carrier'] ?? $row['roaming carrier'] ?? null,
            'coverage_area' => $row['coverage_area'] ?? $row['coverage area'] ?? null,
        ]);
    }
}
