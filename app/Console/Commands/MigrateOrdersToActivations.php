<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\EsimActivation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateOrdersToActivations extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:migrate-orders-to-activations {--force : Force migration without confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate existing orders data to esim_activations table';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting migration from orders to esim_activations...');

        // Count total orders with esim_info
        $totalOrders = Order::whereNotNull('esim_info')
            ->where('esim_info', '!=', '')
            ->where('esim_info', '!=', '[]')
            ->count();

        if ($totalOrders === 0) {
            $this->warn('No orders with esim_info found.');
            return 0;
        }

        $this->info("Found {$totalOrders} orders with eSIM info.");

        // Ask for confirmation unless --force is used
        if (!$this->option('force')) {
            if (!$this->confirm('Do you want to proceed with the migration?')) {
                $this->info('Migration cancelled.');
                return 0;
            }
        }

        $bar = $this->output->createProgressBar($totalOrders);
        $bar->start();

        $migratedCount = 0;
        $skippedCount = 0;
        $errorCount = 0;
        $errors = [];

        // Process orders in chunks
        Order::whereNotNull('esim_info')
            ->where('esim_info', '!=', '')
            ->where('esim_info', '!=', '[]')
            ->chunk(100, function ($orders) use (&$migratedCount, &$skippedCount, &$errorCount, &$errors, $bar) {
                foreach ($orders as $order) {
                    try {
                        // esim_info might already be an array due to model casting
                        $esimInfo = is_string($order->esim_info) 
                            ? json_decode($order->esim_info, true) 
                            : $order->esim_info;

                        if (!is_array($esimInfo) || empty($esimInfo)) {
                            $skippedCount++;
                            $bar->advance();
                            continue;
                        }

                        // Handle both array of items and single item
                        $items = isset($esimInfo[0]) ? $esimInfo : [$esimInfo];

                        foreach ($items as $item) {
                            // Skip if no ICCID
                            if (empty($item['iccid'])) {
                                continue;
                            }

                            // Check if already exists
                            $exists = EsimActivation::where('iccid', $item['iccid'])->exists();
                            
                            if ($exists) {
                                $skippedCount++;
                                continue;
                            }

                            // Create activation record
                            EsimActivation::create([
                                'iccid' => $item['iccid'],
                                'redemption_code' => $item['redemptionCode'] ?? $item['redemption_code'] ?? null,
                                'product_name' => $item['productName'] ?? $item['product_name'] ?? null,
                                'partner_order_code' => $order->partner_order_code,
                                'order_id' => $order->id,
                                'order_code' => $order->order_code,
                                'collaborator_id' => $order->collaborator_id,
                                'customer_email' => $order->customer_email,
                                'customer_phone' => $order->customer_phone,
                                'status' => $this->mapOrderStatus($order->status),
                                'activated_at' => $order->status === 'activated' ? $order->updated_at : null,
                                'raw_data' => $item,
                            ]);

                            $migratedCount++;
                        }

                    } catch (\Exception $e) {
                        $errorCount++;
                        $errors[] = "Order {$order->order_code}: " . $e->getMessage();
                    }

                    $bar->advance();
                }
            });

        $bar->finish();
        $this->newLine(2);

        // Display results
        $this->info('Migration completed!');
        $this->table(
            ['Metric', 'Count'],
            [
                ['Total Orders Processed', $totalOrders],
                ['Activations Created', $migratedCount],
                ['Skipped (Already Exists)', $skippedCount],
                ['Errors', $errorCount],
            ]
        );

        // Display errors if any
        if ($errorCount > 0) {
            $this->warn("\nFirst 10 errors:");
            foreach (array_slice($errors, 0, 10) as $error) {
                $this->line("- {$error}");
            }
        }

        return 0;
    }

    /**
     * Map order status to activation status
     */
    private function mapOrderStatus($orderStatus)
    {
        $statusMap = [
            'pending' => 'pending',
            'activated' => 'activated',
            'completed' => 'activated',
            'processing' => 'activated',
            'cancelled' => 'cancelled',
            'failed' => 'cancelled',
        ];

        return $statusMap[$orderStatus] ?? 'pending';
    }
}
