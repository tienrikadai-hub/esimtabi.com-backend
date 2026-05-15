<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class MergeEsimData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:merge-esim-data';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Merge eSIM product data with APN technical config from local CSV files';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting eSIM data merge...');

        $productsPath = storage_path('data/products_import_source.csv');

        if (!file_exists($productsPath)) {
            $this->error("Products source file not found at $productsPath");
            return 1;
        }

        $importService = new \App\Services\EsimImportService();
        $this->info("Importing from $productsPath...");

        $result = $importService->importSingleFile($productsPath);

        $this->info("Import completed!");
        $this->table(['Metric', 'Value'], [
            ['Total Rows', $result['total_rows']],
            ['Imported', $result['imported']],
            ['Skipped (Updated)', $result['skipped']],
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
