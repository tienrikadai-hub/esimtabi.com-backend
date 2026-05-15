<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\EsimImportService;

class UpdateEsimApnInfo extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update-esim-apn-info';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update only APN technical info for existing eSIM products (keep price and name unchanged)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting eSIM APN info update...');

        $importService = new EsimImportService();
        
        $result = $importService->updateApnInfoOnly();

        $this->info("Update completed!");
        $this->table(['Metric', 'Value'], [
            ['Total eSIMs', $result['total']],
            ['Updated', $result['updated']],
            ['Skipped (No APN match)', $result['skipped']],
            ['Errors', $result['errors']],
        ]);

        if (!empty($result['error_details'])) {
            $this->warn("First 10 errors:");
            foreach (array_slice($result['error_details'], 0, 10) as $error) {
                $this->line("- $error");
            }
        }

        return 0;
    }
}
