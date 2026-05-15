<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Carbon\Carbon;

class CleanupSplitFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cleanup:split-files {--hours=24 : Xóa file cũ hơn số giờ này}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Xóa các file Excel đã chia nhỏ cũ hơn 24 giờ để tiết kiệm dung lượng';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $hours = $this->option('hours');
        $splitFilesPath = storage_path('app/temp/split_files');
        
        if (!File::exists($splitFilesPath)) {
            $this->info('Thư mục split_files không tồn tại.');
            return 0;
        }
        
        $deletedCount = 0;
        $totalSize = 0;
        $cutoffTime = Carbon::now()->subHours($hours);
        
        $directories = File::directories($splitFilesPath);
        
        foreach ($directories as $directory) {
            $directoryTime = Carbon::createFromTimestamp(File::lastModified($directory));
            
            if ($directoryTime->lt($cutoffTime)) {
                // Tính tổng kích thước trước khi xóa
                $files = File::allFiles($directory);
                foreach ($files as $file) {
                    $totalSize += $file->getSize();
                    $deletedCount++;
                }
                
                // Xóa toàn bộ thư mục
                File::deleteDirectory($directory);
                
                $this->info("Đã xóa thư mục: " . basename($directory));
            }
        }
        
        $totalSizeMB = round($totalSize / 1024 / 1024, 2);
        
        $this->info("Hoàn thành cleanup:");
        $this->info("- Đã xóa {$deletedCount} file");
        $this->info("- Tiết kiệm được {$totalSizeMB} MB dung lượng");
        $this->info("- Xóa các file cũ hơn {$hours} giờ");
        
        return 0;
    }
}
