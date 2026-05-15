<?php

namespace App\Services;

use App\Models\Esim;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\FromArray;
use Illuminate\Support\Facades\File;

class EsimImportService
{
    /**
     * Tải dữ liệu cấu hình kỹ thuật từ file CSV
     */
    public function getApnConfig()
    {
        $path = storage_path('data/apn_technical_config.csv');
        if (!file_exists($path)) {
            Log::error("APN config file not found at " . $path);
            return [];
        }

        $config = [];
        if (($handle = fopen($path, "r")) !== FALSE) {
            // Đọc dòng đầu tiên (header)
            $header = fgetcsv($handle, 0, ",");

            while (($data = fgetcsv($handle, 0, ",")) !== FALSE) {
                // Làm sạch tên APN: xóa khoảng trắng và xuống dòng
                $apnName = $this->cleanApnName($data[0] ?? '');

                if (empty($apnName))
                    continue;

                $config[$apnName] = [
                    'voice_sms' => trim($data[1] ?? ''),
                    'carrier' => trim($data[4] ?? ''),
                    'apn_detail' => trim($data[6] ?? ''),
                    'coverage_area' => trim($data[8] ?? ''),
                    'notes' => trim($data[9] ?? ''),
                    'data_reset' => trim($data[10] ?? ''),
                ];
            }
            fclose($handle);
        }
        return $config;
    }

    /**
     * Làm sạch tên APN để so khớp
     */
    private function cleanApnName($name)
    {
        if (empty($name))
            return '';
        // Xóa xuống dòng và thu gọn khoảng trắng
        $clean = preg_replace('/\s+/', ' ', $name);
        return trim($clean);
    }

    /**
     * Parse chuỗi coverage area thành mảng
     */
    public function parseCoverageArea($area)
    {
        if (empty($area))
            return [];

        // Tách theo dấu phẩy, chữ "and", "&", dấu phẩy Trung Quốc "、", dấu gạch đứng, dấu chấm phẩy, dấu ngoặc
        $countries = preg_split('/,| and |&|、|\||;|\n|\(|\)/', $area);

        return collect($countries)
            ->map(fn($c) => trim($c))
            ->filter(fn($c) => !empty($c))
            ->values()
            ->toArray();
    }

    /**
     * Tính toán chunk size tối ưu dựa trên kích thước file
     */
    public function calculateOptimalChunkSize($fileSize)
    {
        $fileSizeMB = $fileSize / 1024 / 1024;

        if ($fileSizeMB < 5) {
            return 1000;
        } elseif ($fileSizeMB < 20) {
            return 500;
        } elseif ($fileSizeMB < 50) {
            return 300;
        } else {
            return 200;
        }
    }

    /**
     * Import một file đơn lẻ
     */
    public function importSingleFile($file, $customChunkSize = null)
    {
        $fileSize = is_string(value: $file) ? filesize($file) : $file->getSize();
        $autoChunkSize = $this->calculateOptimalChunkSize($fileSize);
        $chunkSize = $customChunkSize ?? $autoChunkSize;
        $apnConfig = $this->getApnConfig();

        $importer = new class ($chunkSize, $apnConfig, $this) implements ToCollection, WithChunkReading {
            public $importedCount = 0;
            public $skippedCount = 0;
            public $errorCount = 0;
            public $errors = [];
            public $totalRows = 0;
            public $isFirstChunk = true;
            private $chunkSize;
            private $apnConfig;
            private $service;

            public function __construct($chunkSize, $apnConfig, $service)
            {
                $this->chunkSize = $chunkSize;
                $this->apnConfig = $apnConfig;
                $this->service = $service;
            }

            public function collection(Collection $rows)
            {
                if ($this->isFirstChunk) {
                    $rows = $rows->skip(1);
                    $this->isFirstChunk = false;
                }

                $batchData = [];
                $batchSize = 100;

                foreach ($rows as $index => $row) {
                    $this->totalRows++;

                    try {
                        $wmproductId = $row[0] ?? null;

                        if (empty($wmproductId)) {
                            $this->errors[] = "Dòng " . ($this->totalRows + 1) . ": wmproduct_id không được để trống";
                            $this->errorCount++;
                            continue;
                        }

                        $apnNameInFile = $row[1] ?? '';
                        $productId = $row[2] ?? null;
                        $productName = $row[3] ?? null;
                        $productRegion = $row[4] ?? null;
                        $productTypeRaw = $row[5] ?? 'eSIM';
                        $priceCNY = isset($row[6]) ? (float) $row[6] : 0;

                        // Xử lý product_type: convert string thành integer
                        if (is_string($productTypeRaw)) {
                            $upperType = strtoupper($productTypeRaw);
                            // Only treat as Physical SIM if it is 'SIM VL' OR contains 'SIM' but is NOT 'ESIM'
                            if ($upperType === 'SIM VL' || ($upperType !== 'ESIM' && str_contains($upperType, 'SIM'))) {
                                $productType = 0;
                                $leSim = false;
                            } else {
                                $productType = 1; // ESIM hoặc các loại khác
                                $leSim = true;
                            }
                        } else {
                            $productType = (int) $productTypeRaw;
                            $leSim = $productType == 0 ? 0 : 1;
                        }

                        // Xử lý giá với tỷ giá TWD -> VND (User request: 915)
                        $rate = 915;
                        $basePriceVND = $priceCNY * $rate;

                        // Logic giá bán:
                        // < 50k: nhân 2
                        // >= 50k: nhân 1.45
                        // Làm tròn đơn vị 5000
                        if ($basePriceVND < 50000) {
                            $sellingPrice = $basePriceVND * 2;
                        } else {
                            $sellingPrice = $basePriceVND * 1.45;
                        }

                        // Round to nearest 5000
                        // Logic: round(price / 5000) * 5000
                        $priceVND = (int) (round($sellingPrice / 5000) * 5000);

                        $cleanApnName = preg_replace('/\s+/', ' ', trim($apnNameInFile));
                        $techInfo = $this->apnConfig[$cleanApnName] ?? null;

                        $isVoiceSmsSupported = false;
                        if ($techInfo && !empty($techInfo['voice_sms'])) {
                            $isVoiceSmsSupported = true;
                        }

                        $supportedCountries = $techInfo ? $this->service->parseCoverageArea($techInfo['coverage_area']) : [];

                        $existing = Esim::where('wmproduct_id', $wmproductId)->first();

                        $productNameVi = translate_name($productName);

                        $updateData = [
                        'product_price' => $existing && $existing->on_for_website_type ? $existing->product_price : $priceVND,
                        'updated_at' => now()->toDateTimeString(),
                        'le_sim' => $leSim ? 1 : 0,
                        'product_name_vi' => $productNameVi ?? null,
                        'is_voice_sms_supported' => $isVoiceSmsSupported ? 1 : 0,
                        'voice_sms_details' => $techInfo['voice_sms'] ?? null,
                        'apn_config_manual' => $techInfo['apn_detail'] ?? null,
                        'carrier_name' => $techInfo['carrier'] ?? null,
                        'supported_countries' => $supportedCountries,
                        'important_notes' => $techInfo['notes'] ?? null,
                        'data_reset_policy' => $techInfo['data_reset'] ?? null,
                        ];

                        if ($existing) {
                            $existing->update($updateData);
                            $this->skippedCount++;
                            continue;
                        }

                        $esimData = array_merge([
                            'wmproduct_id' => $wmproductId,
                            'product_id' => $productId,
                            'product_name' => $productName,
                            'product_region' => $productRegion,
                            'product_type' => $productType,
                            'product_c_price' => (int) $priceCNY,
                            'supplier' => 'fastmove',
                            'is_buy' => 0,
                            'created_at' => now()->toDateTimeString(),
                            'csight' => 0,
                        ], $updateData);

                        // Batch insert bypasses Eloquent casts, so we must encode JSON manually
                        if (isset($esimData['supported_countries'])) {
                            $esimData['supported_countries'] = json_encode($esimData['supported_countries']);
                        }

                        $batchData[] = $esimData;

                        if (count($batchData) >= $batchSize) {
                            Esim::insert($batchData);
                            $this->importedCount += count($batchData);
                            $batchData = [];
                        }

                    } catch (\Exception $e) {
                        $this->errors[] = "Dòng " . ($this->totalRows + 1) . ": " . $e->getMessage();
                        $this->errorCount++;
                    }
                }

                if (!empty($batchData)) {
                    Esim::insert($batchData);
                    $this->importedCount += count($batchData);
                }
            }

            public function chunkSize(): int
            {
                return $this->chunkSize;
            }
        };

        Excel::import($importer, $file);

        return [
            'imported' => $importer->importedCount,
            'skipped' => $importer->skippedCount,
            'errors' => $importer->errorCount,
            'error_details' => $importer->errors,
            'total_rows' => $importer->totalRows,
        ];
    }

    /**
     * Tự động chia nhỏ và import file Excel lớn
     */
    public function autoSplitAndImport($file, $autoSplitThresholdMB = 50, $rowsPerChunk = 5000, $chunkSize = null)
    {
        $fileSize = $file->getSize();
        $fileSizeMB = round($fileSize / 1024 / 1024, 2);

        $totalImported = 0;
        $totalSkipped = 0;
        $totalErrors = 0;
        $allErrors = [];
        $totalRows = 0;
        $processingSteps = [];

        // Kiểm tra có cần chia nhỏ không
        if ($fileSizeMB > $autoSplitThresholdMB) {
            $processingSteps[] = "File {$fileSizeMB}MB > {$autoSplitThresholdMB}MB, tự động chia nhỏ";

            // Tạo thư mục tạm
            $tempDir = storage_path('app/temp/auto_split/' . uniqid());
            if (!file_exists($tempDir)) {
                mkdir($tempDir, 0755, true);
            }

            $originalFileName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $extension = $file->getClientOriginalExtension();

            // Chia file thành các phần nhỏ
            $splitFiles = [];

            $splitter = new class ($rowsPerChunk, $tempDir, $originalFileName, $extension) implements ToCollection {
                private $rowsPerChunk;
                private $tempDir;
                private $originalFileName;
                private $extension;
                private $currentFileIndex = 1;
                private $currentRowCount = 0;
                private $headerRow = null;
                private $currentFileData = [];
                private $splitFiles = [];
                private $totalRows = 0;

                public function __construct($rowsPerChunk, $tempDir, $originalFileName, $extension)
                {
                    $this->rowsPerChunk = $rowsPerChunk;
                    $this->tempDir = $tempDir;
                    $this->originalFileName = $originalFileName;
                    $this->extension = $extension;
                }

                public function collection(Collection $rows)
                {
                    foreach ($rows as $index => $row) {
                        if ($index === 0) {
                            $this->headerRow = $row->toArray();
                            $this->currentFileData[] = $this->headerRow;
                            continue;
                        }

                        $this->totalRows++;
                        $this->currentRowCount++;
                        $this->currentFileData[] = $row->toArray();

                        if ($this->currentRowCount >= $this->rowsPerChunk) {
                            $this->createSplitFile();
                        }
                    }

                    if ($this->currentRowCount > 0) {
                        $this->createSplitFile();
                    }
                }

                private function createSplitFile()
                {
                    $fileName = $this->originalFileName . '_part_' . $this->currentFileIndex . '.' . $this->extension;
                    $filePath = $this->tempDir . '/' . $fileName;

                    $export = new class ($this->currentFileData) implements FromArray {
                        private $data;

                        public function __construct($data)
                        {
                            $this->data = $data;
                        }

                        public function array(): array
                        {
                            return $this->data;
                        }
                    };

                    Excel::store($export, 'temp/auto_split/' . basename($this->tempDir) . '/' . $fileName);

                    $this->splitFiles[] = $filePath;
                    $this->currentFileIndex++;
                    $this->currentRowCount = 0;
                    $this->currentFileData = [$this->headerRow];
                }

                public function getSplitFiles()
                {
                    return $this->splitFiles;
                }

                public function getTotalRows()
                {
                    return $this->totalRows;
                }
            };

            Excel::import($splitter, $file);
            $splitFiles = $splitter->getSplitFiles();
            $totalRows = $splitter->getTotalRows();

            $processingSteps[] = "Đã chia thành " . count($splitFiles) . " file nhỏ";

            // Import từng file nhỏ
            foreach ($splitFiles as $index => $splitFilePath) {
                $processingSteps[] = "Đang import file " . ($index + 1) . "/" . count($splitFiles);

                $result = $this->importSingleFile($splitFilePath, $chunkSize);

                $totalImported += $result['imported'];
                $totalSkipped += $result['skipped'];
                $totalErrors += $result['errors'];
                $allErrors = array_merge($allErrors, $result['error_details']);
            }

            // Xóa thư mục tạm sau khi import xong
            File::deleteDirectory($tempDir);
            $processingSteps[] = "Đã xóa file tạm";

        } else {
            // File nhỏ, import trực tiếp
            $processingSteps[] = "File {$fileSizeMB}MB ≤ {$autoSplitThresholdMB}MB, import trực tiếp";

            $result = $this->importSingleFile($file, $chunkSize);

            $totalImported = $result['imported'];
            $totalSkipped = $result['skipped'];
            $totalErrors = $result['errors'];
            $allErrors = $result['error_details'];
            $totalRows = $result['total_rows'];
        }

        return [
            'summary' => [
                'original_file' => $file->getClientOriginalName(),
                'file_size_mb' => $fileSizeMB,
                'auto_split_used' => $fileSizeMB > $autoSplitThresholdMB,
                'split_threshold_mb' => $autoSplitThresholdMB,
                'total_rows' => $totalRows,
                'imported' => $totalImported,
                'skipped' => $totalSkipped,
                'errors' => $totalErrors,
            ],
            'processing_steps' => $processingSteps,
            'errors' => array_slice($allErrors, 0, 50),
            'performance_info' => [
                'method_used' => $fileSizeMB > $autoSplitThresholdMB ? 'auto_split_and_import' : 'direct_import',
                'recommendation' => 'Service này tự động xử lý file lớn, không cần can thiệp thủ công'
            ]
        ];
    }

    /**
     * Chia file lớn thành nhiều file nhỏ
     */
    public function splitLargeFile($file, $rowsPerChunk = 5000)
    {
        $fileSize = $file->getSize();
        $fileSizeMB = round($fileSize / 1024 / 1024, 2);

        // Tạo thư mục tạm
        $tempDir = 'split_files/' . uniqid();
        $fullTempDir = storage_path('app/temp/' . $tempDir);

        if (!file_exists($fullTempDir)) {
            mkdir($fullTempDir, 0755, true);
        }

        $originalFileName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = $file->getClientOriginalExtension();

        $splitFiles = [];
        $totalRows = 0;

        $splitter = new class ($rowsPerChunk, $tempDir, $originalFileName, $extension) implements ToCollection {
            private $rowsPerChunk;
            private $tempDir;
            private $originalFileName;
            private $extension;
            private $currentFileIndex = 1;
            private $currentRowCount = 0;
            private $headerRow = null;
            private $currentFileData = [];
            private $splitFiles = [];
            private $totalRows = 0;

            public function __construct($rowsPerChunk, $tempDir, $originalFileName, $extension)
            {
                $this->rowsPerChunk = $rowsPerChunk;
                $this->tempDir = $tempDir;
                $this->originalFileName = $originalFileName;
                $this->extension = $extension;
            }

            public function collection(Collection $rows)
            {
                foreach ($rows as $index => $row) {
                    if ($index === 0) {
                        $this->headerRow = $row->toArray();
                        $this->currentFileData[] = $this->headerRow;
                        continue;
                    }

                    $this->totalRows++;
                    $this->currentRowCount++;
                    $this->currentFileData[] = $row->toArray();

                    if ($this->currentRowCount >= $this->rowsPerChunk) {
                        $this->createSplitFile();
                    }
                }

                if ($this->currentRowCount > 0) {
                    $this->createSplitFile();
                }
            }

            private function createSplitFile()
            {
                $fileName = $this->originalFileName . '_part_' . $this->currentFileIndex . '.' . $this->extension;

                $export = new class ($this->currentFileData) implements FromArray {
                    private $data;

                    public function __construct($data)
                    {
                        $this->data = $data;
                    }

                    public function array(): array
                    {
                        return $this->data;
                    }
                };

                Excel::store($export, 'temp/' . $this->tempDir . '/' . $fileName);

                $this->splitFiles[] = [
                'filename' => $fileName,
                'rows' => $this->currentRowCount,
                'download_url' => url('/api/download-split-file/' . basename($this->tempDir) . '/' . $fileName)
                ];

                $this->currentFileIndex++;
                $this->currentRowCount = 0;
                $this->currentFileData = [$this->headerRow];
            }

            public function getSplitFiles()
            {
                return $this->splitFiles;
            }

            public function getTotalRows()
            {
                return $this->totalRows;
            }
        };

        Excel::import($splitter, $file);

        return [
            'message' => 'File đã được chia nhỏ thành công',
            'original_file' => $file->getClientOriginalName(),
            'file_size_mb' => $fileSizeMB,
            'total_rows' => $splitter->getTotalRows(),
            'rows_per_chunk' => $rowsPerChunk,
            'split_files' => $splitter->getSplitFiles(),
            'temp_directory' => basename($tempDir),
            'expires_in' => '24 hours',
            'note' => 'Các file sẽ tự động bị xóa sau 24 giờ'
        ];
    }







    /**
     * Cập nhật chỉ thông tin APN cho các eSIM đã có sẵn
     * KHÔNG thay đổi giá và tên sản phẩm
     * Logic giống importSingleFile nhưng CHỈ update, không insert
     */
    public function updateApnInfoOnly()
    {
        $productsPath = storage_path('data/products_import_source.csv');
        
        if (!file_exists($productsPath)) {
            return [
                'total' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => 1,
                'error_details' => ['Products source file not found']
            ];
        }

        $fileSize = filesize($productsPath);
        $autoChunkSize = $this->calculateOptimalChunkSize($fileSize);
        $apnConfig = $this->getApnConfig();

        if (empty($apnConfig)) {
            return [
                'total' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => 1,
                'error_details' => ['APN config file not found or empty']
            ];
        }

        $importer = new class ($autoChunkSize, $apnConfig, $this) implements ToCollection, WithChunkReading {
            public $updatedCount = 0;
            public $skippedCount = 0;
            public $errorCount = 0;
            public $errors = [];
            public $totalRows = 0;
            public $isFirstChunk = true;
            private $chunkSize;
            private $apnConfig;
            private $service;

            public function __construct($chunkSize, $apnConfig, $service)
            {
                $this->chunkSize = $chunkSize;
                $this->apnConfig = $apnConfig;
                $this->service = $service;
            }

            public function collection(Collection $rows)
            {
                if ($this->isFirstChunk) {
                    $rows = $rows->skip(1);
                    $this->isFirstChunk = false;
                }

                foreach ($rows as $index => $row) {
                    $this->totalRows++;

                    try {
                        $wmproductId = $row[0] ?? null;

                        if (empty($wmproductId)) {
                            $this->skippedCount++;
                            continue;
                        }

                        // Kiểm tra eSIM có tồn tại không
                        $existing = Esim::where('wmproduct_id', $wmproductId)->first();

                        if (!$existing) {
                            // Không tồn tại → Skip (không insert)
                            $this->skippedCount++;
                            continue;
                        }

                        // Lấy APN name từ CSV
                        $apnNameInFile = $row[1] ?? '';
                        $cleanApnName = preg_replace('/\s+/', ' ', trim($apnNameInFile));
                        
                        // Match với APN config
                        $techInfo = $this->apnConfig[$cleanApnName] ?? null;

                        $isVoiceSmsSupported = false;
                        if ($techInfo && !empty($techInfo['voice_sms'])) {
                            $isVoiceSmsSupported = true;
                        }

                        $supportedCountries = $techInfo ? $this->service->parseCoverageArea($techInfo['coverage_area']) : [];

                        // CHỈ update các trường APN, KHÔNG động đến giá và tên
                        $updateData = [
                            'is_voice_sms_supported' => $isVoiceSmsSupported ? 1 : 0,
                            'voice_sms_details' => $techInfo['voice_sms'] ?? null,
                            'apn_config_manual' => $techInfo['apn_detail'] ?? null,
                            'carrier_name' => $techInfo['carrier'] ?? null,
                            'supported_countries' => $supportedCountries,
                            'important_notes' => $techInfo['notes'] ?? null,
                            'data_reset_policy' => $techInfo['data_reset'] ?? null,
                            'updated_at' => now()->toDateTimeString(),
                        ];

                        $existing->update($updateData);
                        $this->updatedCount++;

                    } catch (\Exception $e) {
                        $this->errors[] = "Dòng " . ($this->totalRows + 1) . ": " . $e->getMessage();
                        $this->errorCount++;
                    }
                }
            }

            public function chunkSize(): int
            {
                return $this->chunkSize;
            }
        };

        Excel::import($importer, $productsPath);

        return [
            'total' => $importer->totalRows,
            'updated' => $importer->updatedCount,
            'skipped' => $importer->skippedCount,
            'errors' => $importer->errorCount,
            'error_details' => $importer->errors,
        ];
    }

    public function importSingleForUpdateCtvPriceFile($file, $customChunkSize = null)
    {
        $fileSize = is_string($file) ? filesize($file) : $file->getSize();
        $autoChunkSize = $this->calculateOptimalChunkSize($fileSize);
        $chunkSize = $customChunkSize ?? $autoChunkSize;

        $importer = new class ($chunkSize) implements ToCollection, WithChunkReading {
            public $importedCount = 0;
            public $skippedCount = 0;
            public $errorCount = 0;
            public $errors = [];
            public $totalRows = 0;
            public $isFirstChunk = true;
            private $chunkSize;

            public function __construct($chunkSize)
            {
                $this->chunkSize = $chunkSize;
            }

            public function collection(Collection $rows)
            {
                if ($this->isFirstChunk) {
                    $rows = $rows->skip(1);
                    $this->isFirstChunk = false;
                }

                foreach ($rows as $index => $row) {
                    $this->totalRows++;

                    try {
                        $name = $row[0] ?? null;
                        $price = (int) ($row[3] ?? null);

                        if (!$name) {
                            $this->skippedCount++;
                            continue;
                        }

                        $esim = Esim::where('product_name', $name)->where('on_for_website_type', '=', null)->first();

                        if (!$esim) {
                            $this->skippedCount++;
                            continue;
                        }

                        // Cập nhật trực tiếp từng bản ghi, không dùng batch insert
                        $esim->update(['ctv_price' => $price]);
                        $this->importedCount++;

                    } catch (\Exception $e) {
                        $this->errors[] = "Dòng " . ($this->totalRows + 1) . ": " . $e->getMessage();
                        $this->errorCount++;
                    }
                }
            }

            public function chunkSize(): int
            {
                return $this->chunkSize;
            }
        };

        Excel::import($importer, $file);

        return [
            'imported' => $importer->importedCount,
            'skipped' => $importer->skippedCount,
            'errors' => $importer->errorCount,
            'error_details' => $importer->errors,
            'total_rows' => $importer->totalRows,
        ];
    }



}