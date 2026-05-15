<?php

namespace App\Jobs;

use App\Mail\EsimInfoMail;
use App\Models\Esim;
use App\Models\Order;
use App\Models\EsimActivation;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Exception;

class UpdateEsimInfoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $orderCode;

    public function __construct($orderCode)
    {
        $this->orderCode = $orderCode;
    }

    public function handle(): void
    {
        $order = Order::where('order_code', $this->orderCode)->first();

        if (!$order) {
            throw new Exception('Order not found: ' . $this->orderCode);
        }

        // Detect supplier from product_list
        $supplier = $this->detectSupplier($order);
        
        Log::info('UpdateEsimInfoJob: processing', [
            'order_code' => $this->orderCode,
            'supplier' => $supplier,
        ]);

        $itemList = match ($supplier) {
            'billionconnect' => $this->queryBillionConnect($order),
            'simplifytrip' => $this->querySimplifyTrip($order),
            'joytel_esim' => $this->queryJoytel($order),
            default => $this->queryWorldmove($order),
        };

        if (empty($itemList)) {
            throw new Exception("No eSIM data received from {$supplier} API");
        }

        // Check if this is the first run before modifying the model
        $esimInfoWasEmpty = empty($order->esim_info) || $order->esim_info === '[]' || $order->esim_info === 'null';

        // Save esim_info
        $order->esim_info = json_encode($itemList);

        // Append to logs
        $existingLogs = $order->logs ? json_decode($order->logs, true) : [];
        if (!is_array($existingLogs)) $existingLogs = [];
        $existingLogs[] = [
            'timestamp' => now()->toDateTimeString(),
            'action' => 'update_esim_info',
            'supplier' => $supplier,
            'item_count' => count($itemList),
        ];
        $order->logs = json_encode($existingLogs);
        $order->save();

        // Save eSIM activations
        $this->saveActivations($order, $itemList);

        // Send email only on first run (prevent duplicate on retry)
        try {
            if ($order->customer_email && $esimInfoWasEmpty) { 
                Mail::to($order->customer_email)->send(new EsimInfoMail($order)); 
            }
        } catch (\Exception $e) {
            Log::error('Failed to send eSIM info email', [
                'order_code' => $order->order_code,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Detect supplier from order's product_list
     */
    private function detectSupplier(Order $order): string
    {
        $productList = is_string($order->product_list) 
            ? json_decode($order->product_list, true) 
            : $order->product_list;

        if (!empty($productList[0]['id'])) {
            $esim = Esim::where('wmproduct_id', $productList[0]['id'])->first();
            if (!$esim) {
                $esim = Esim::find($productList[0]['id']);
            }
            if ($esim && $esim->supplier) {
                return $esim->supplier;
            }
        }

        return 'worldmove';
    }

    /**
     * Worldmove — original flow (GIỮ NGUYÊN)
     */
    private function queryWorldmove(Order $order): array
    {
        if (!$order->partner_order_code) {
            throw new Exception('Missing partner_order_code for Worldmove');
        }

        $merchantId = env('MERCHANT_ID');
        $encStr = sha1($merchantId . $order->partner_order_code . env('TOKEN'));

        $response = Http::withoutVerifying()->post(env('API_QUERY_BUY_ESIM', 'https://fmshippingsys.fastmove.com.tw/Api/SOrder/querybuyesim'), [
            "merchantId" => $merchantId,
            "orderId" => $order->partner_order_code,
            "encStr" => $encStr
        ]);

        if (!$response->successful() || $response['code'] !== 0) {
            throw new Exception('Worldmove API error: ' . ($response->body() ?? 'unknown'));
        }

        return $response['itemList'] ?? [];
    }

    /**
     * BillionConnect — F041 query order detail
     */
    private function queryBillionConnect(Order $order): array
    {
        if (!$order->partner_order_code) {
            throw new Exception('Missing partner_order_code for BC');
        }

        $bcService = new \App\Services\BillionConnectService();
        $itemList = [];
        
        // 1. Try F042 query by channelOrderId (3 attempts)
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $result = $bcService->queryOrderDetails($order->partner_order_code);

            if (($result['tradeCode'] ?? '') === '1000') {
                $tradeData = $result['tradeData'] ?? [];
                if (!is_array($tradeData)) $tradeData = [$tradeData];
                $subOrders = $tradeData[0]['subOrderList'] ?? $tradeData;

                foreach ((array) $subOrders as $sub) {
                    $qrCode = $sub['qrCodeContent'] ?? $sub['lpaCode'] ?? $sub['qrCode'] ?? null;
                    $itemList[] = [
                        'iccid' => $sub['iccid'] ?? null,
                        'lpaCode' => $qrCode,
                        'productName' => $sub['productName'] ?? 'BillionConnect eSIM',
                        'redemptionCode' => $order->partner_order_code,
                    ];
                }
                if (!empty($itemList)) break;
            }
            sleep(2);
        }
        
        // 2. Fallback: Check N009 callback data in bc_esim_callbacks table
        if (empty($itemList)) {
            $callbacks = \Illuminate\Support\Facades\DB::table('bc_esim_callbacks')
                ->where('channel_order_id', $order->partner_order_code)
                ->where('callback_type', 'N009')
                ->whereNotNull('lpa_code')
                ->orderBy('created_at', 'desc')
                ->get();
            
            foreach ($callbacks as $cb) {
                $itemList[] = [
                    'iccid' => $cb->iccid,
                    'lpaCode' => $cb->lpa_code,
                    'productName' => 'BillionConnect eSIM',
                    'redemptionCode' => $order->partner_order_code,
                ];
            }
        }

        return $itemList;
    }

    /**
     * SimplifyTrip — query order
     */
    private function querySimplifyTrip(Order $order): array
    {
        if (!$order->partner_order_code) {
            throw new Exception('Missing partner_order_code for SimplifyTrip');
        }

        $stService = new \App\Services\SimplifyTripService();
        $itemList = [];

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $result = $stService->queryOrder($order->partner_order_code);

            if ($result['success'] ?? false) {
                $data = $result['data'] ?? [];
                $items = $data['items'] ?? $data['lineItems'] ?? [];

                foreach ($items as $item) {
                    $itemList[] = [
                        'iccid' => $item['iccid'] ?? null,
                        'lpaCode' => $item['lpaCode'] ?? $item['qrCode'] ?? null,
                        'productName' => $item['productName'] ?? 'SimplifyTrip eSIM',
                        'redemptionCode' => $order->partner_order_code,
                    ];
                }
                if (!empty($itemList)) break;
            }
            sleep(2);
        }

        return $itemList;
    }

    /**
     * Joytel eSIM — query resource
     */
    private function queryJoytel(Order $order): array
    {
        if ($order->esim_info) {
            $existing = is_string($order->esim_info) 
                ? json_decode($order->esim_info, true) 
                : $order->esim_info;
            if (!empty($existing)) {
                return is_array($existing) ? $existing : [$existing];
            }
        }

        $joytelService = new \App\Services\JoytelService();
        
        if ($order->partner_order_code) {
            $result = $joytelService->checkIccid($order->partner_order_code);
            if ($result['success'] ?? false) {
                $data = $result['data'] ?? [];
                return [[
                    'iccid' => $data['iccid'] ?? $order->partner_order_code,
                    'productName' => $data['product_name'] ?? 'Joytel eSIM',
                    'redemptionCode' => $order->partner_order_code,
                ]];
            }
        }

        return [];
    }

    /**
     * Save eSIM activations for all providers
     */
    private function saveActivations(Order $order, array $itemList): void
    {
        try {
            foreach ($itemList as $item) {
                EsimActivation::updateOrCreate(
                    ['iccid' => $item['iccid'] ?? null],
                    [
                        'redemption_code' => $item['redemptionCode'] ?? null,
                        'product_name' => $item['productName'] ?? null,
                        'partner_order_code' => $order->partner_order_code,
                        'order_id' => $order->id,
                        'order_code' => $order->order_code,
                        'collaborator_id' => $order->collaborator_id,
                        'customer_email' => $order->customer_email,
                        'customer_phone' => $order->customer_phone,
                        'status' => 'activated',
                        'activated_at' => now(),
                        'raw_data' => $item,
                    ]
                );
            }

            Log::info('eSIM activations saved', [
                'order_code' => $order->order_code,
                'count' => count($itemList),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to save eSIM activations', [
                'order_code' => $order->order_code,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
