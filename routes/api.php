<?php

use App\Http\Controllers\NewsController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\EsimImportController;
use App\Http\Controllers\EsimOnlyForCountryController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\permissionController;
use App\Http\Controllers\roleController;
use App\Http\Controllers\SePayWebhookController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\Api\CollaboratorAuthController;
use App\Http\Controllers\Api\CollaboratorDashboardController;
use App\Http\Controllers\Api\CollaboratorOrderController;
use App\Http\Controllers\Api\CollaboratorProductController;
use App\Http\Controllers\Api\CollaboratorWalletController;
use App\Http\Controllers\Api\CollaboratorIccidController;
use App\Http\Controllers\Api\EsimActivationController;
use App\Http\Controllers\Api\AdminCollaboratorController;
use App\Http\Controllers\Api\AdminCollaboratorLevelController;
use App\Http\Controllers\Api\AdminEsimController;
use App\Http\Controllers\EsimController;
use App\Http\Controllers\ExcelEsimDatasController;
use App\Http\Controllers\Pay2sWebhookController;
use App\Http\Controllers\Pay2sWebhookDepositCollaboratorController;
use App\Http\Controllers\SePayWebhookDepositCollaboratorController;
use App\Http\Controllers\RegionController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/


Route::post('login', [UserController::class, 'login']);
Route::post('register', [UserController::class, 'register']);
Route::post('auth/google', [UserController::class, 'loginWithGoogle']);
// sync data sim 
Route::get('/search-esim', [EsimImportController::class, 'search']);

Route::get('/esim-regions', [EsimController::class, 'getRegion']);



Route::get('/countries', [CountryController::class, 'index']);
Route::get('/countries/top', [CountryController::class, 'getTopCountries']);
Route::get('/countries/regions', [CountryController::class, 'getRegions']);

Route::post('/orders', [OrderController::class, 'store']);
Route::get('/orders/best-selling', [OrderController::class, 'getBestSellingPackages']);
Route::get('/orders/{id}', [OrderController::class, 'show']);

Route::post('/orders/{order}/send-bill', [OrderController::class, 'sendBill']);

Route::post('/orders/send-email', [OrderController::class, 'sendEmail']);
Route::get('/new/{slug}', [NewsController::class, 'show']);
Route::get('/news', [NewsController::class, 'index']);


Route::get('/posts', [NewsController::class, 'index']);

// lấy chi tiết bài viết 
Route::get('/post/{slug}', [NewsController::class, 'show']);

Route::get('/esim-info/{id}', [OrderController::class, 'exchangeQrCode']);



Route::get('/regions', [RegionController::class, 'index']);

// API 1: Lấy thông tin region khi click vào gói sim (dựa trên product_region/plan_name)
// PHẢI đặt TRƯỚC route /regions/{id}
Route::get('/regions/by-plan-name', [RegionController::class, 'getRegionByPlanName']);

// API 2 (NEW): Lấy danh sách các vùng có từ 2 quốc gia trở lên
Route::get('/regions/multi-country', [RegionController::class, 'getMultiCountryRegions']);

Route::get('/regions/{id}', [RegionController::class, 'show']);

// API 2: Lấy danh sách quốc gia trong region khi click vào region
Route::get('/regions/{id}/countries', [RegionController::class, 'getCountriesByRegion']);

// API 1 (NEW): Lấy danh sách gói sim Worldwide
Route::get('/esims/worldwide', [EsimController::class, 'getWorldwideEsims']);

// API 3 (NEW): Lấy danh sách gói sim theo vùng đa quốc gia
Route::get('/esims/by-region', [EsimController::class, 'getEsimsByMultiCountryRegion']);

// API Fixed eSIMs: Thống kê và danh sách sim có is_fixed = true
Route::get('/esims/fixed-statistics', [EsimImportController::class, 'getFixedEsimsStatistics']);
Route::get('/esims/fixed', [EsimImportController::class, 'getFixedEsims']);
Route::get('/esims/fixed-orders', [EsimImportController::class, 'getFixedOrders']);

// tìm danh sách theo ESIM cho duy nhất 1 quốc gia 


Route::get('/list-esim-by-country', [EsimOnlyForCountryController::class, 'search']);

// Get bestseller eSIMs
Route::get('/bestseller-esims', [EsimController::class, 'getBestsellers']);

// Debug route for multi-country search
Route::get('/debug-multi-country-search', [App\Http\Controllers\DebugEsimController::class, 'debugMultiCountrySearch']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('get/me', [UserController::class, 'showMe']);
    // update me 
    Route::post('update/me', [UserController::class, 'updateMe']);

    //show all users
    Route::get('users', [UserController::class, 'index']);

    //show user by id
    Route::get('user/{id}', [UserController::class, 'show']);

    //update user
    Route::put('user/{id}', [UserController::class, 'update']);

    //delete user
    Route::delete('user/{id}', [UserController::class, 'destroy']);

    //create user
    Route::post('user', [UserController::class, 'store']);

    //update user by id
    // Route::put('user/{id}', [UserController::class, 'updateUserById']);


    //show all roles
    Route::get('roles', [roleController::class, 'index']);

    //create role
    Route::post('role', [RoleController::class, 'store']);

    //show role by id
    Route::get('role/{id}', [RoleController::class, 'show']);

    //update role
    Route::put('role/{id}', [RoleController::class, 'update']);

    //delete role
    Route::delete('role/{id}', [RoleController::class, 'destroy']);

    //show all permissions
    Route::get('permissions', [permissionController::class, 'index']);



    //get my order
    Route::get('/my-order', [OrderController::class, 'myOrder']);
    Route::post('/orders/{id}/check-usage', [OrderController::class, 'checkUsage']);

    Route::put('user-update', [UserController::class, 'updateMe']);
});


// role super-admin mới truy cập được 
Route::middleware(['auth:sanctum', 'role:super-admin'])->group(function () {

    // đồng bộ sim từ đối tác về hệ thống
    Route::get('/import-esim', [EsimImportController::class, 'import']);


    // api translate name 
    Route::get('/translate-name', [EsimImportController::class, 'translateName']);

    // api update product_price
    Route::get('/update-product-price', [EsimImportController::class, 'updateProductPrice']);

    Route::get('/orders', [OrderController::class, 'index']);



    Route::get('/push-esims-to-sheet', [EsimImportController::class, 'pushToSheet']);


    // api lấy dữ liệu từ google đẩy vào bảng esims
    Route::get('/pull-esims-from-sheet', [EsimImportController::class, 'pullFromSheet']);

    // api import dữ liệu eSIM từ file Excel
    Route::post('/esims-file-from-excel', [EsimImportController::class, 'importFromExcel']);
    // Chia nhỏ file Excel lớn
    Route::post('/split-large-excel-file', [EsimImportController::class, 'splitLargeFile']);

    // Tải xuống file đã chia nhỏ
    Route::get('/download-split-file/{tempDir}/{fileName}', [EsimImportController::class, 'downloadSplitFile']);

    Route::post('/auto-split-and-import-excel', [EsimImportController::class, 'autoSplitAndImport']);

    // api tải file Excel mẫu để import
    Route::get('/download-esim-template', [EsimImportController::class, 'downloadTemplate']);

    // thấy thông tin đơn hàng
    Route::get('/order/{id}', [OrderController::class, 'show']);

    // update status order
    Route::put('/order/{id}', [OrderController::class, 'updateStatus']);

    // delete order
    // Route::delete('/order/{id}', [OrderController::class, 'destroy']);



    // update ctv price by file exel 


    Route::post('/ctv-price-from-excel', [EsimController::class, 'updateCtvPriceByExelFile']);



    //block account
    Route::post('/block-account/{id}', [UserController::class, 'blockAccount']);

    //unblock account
    Route::post('/unblock-account/{id}', [UserController::class, 'unblockAccount']);

    //thống kê 
    Route::get('/statistics', [OrderController::class, 'statistics']);


    // === Admin API Purchase (mua eSIM qua BC/ST/Joytel) ===
    Route::prefix('admin/api-purchase')->group(function () {
        Route::post('/purchase', [\App\Http\Controllers\Api\ApiPurchaseController::class, 'purchase']);
        Route::get('/list', [\App\Http\Controllers\Api\ApiPurchaseController::class, 'list']);
        Route::post('/import-to-fixed', [\App\Http\Controllers\Api\ApiPurchaseController::class, 'importToFixed']);
        Route::get('/stats', [\App\Http\Controllers\Api\ApiPurchaseController::class, 'stats']);
        // Lightweight: only API-supplier packages for the purchase page
        Route::get('/packages', [\App\Http\Controllers\Api\ApiPurchaseController::class, 'apiPackages']);
    });


    // thêm sửa xoá tin tức
    Route::get('/admin/news', [NewsController::class, 'index']);
    Route::post('/news', [NewsController::class, 'store']);
    Route::put('/news/{id}', [NewsController::class, 'update']);
    Route::delete('/news/{id}', [NewsController::class, 'destroy']);


    // chuyển bài viết về draft
    Route::post('/news/{id}/to-draft', [NewsController::class, 'toDraft']);

    // chuyển bài viết về published
    Route::post('/news/{id}/to-published', [NewsController::class, 'toPublished']);

    //tài khoản
    Route::get('/users', [UserController::class, 'index']);


    Route::post('/upload', [UploadController::class, 'uploadImage']);

    // Route::post('/users', [UserController::class, 'store']);
    // Route::put('/users/{id}', [UserController::class, 'update']);
    // Route::delete('/users/{id}', [UserController::class, 'destroy']);
    // Route::get('/users/{id}', [UserController::class, 'show']);

    // Quản lý eSIM
    Route::get('/esims', [EsimImportController::class, 'index']);
    Route::get('/esims/{id}', [EsimImportController::class, 'show']);
    Route::post('/esims', [EsimImportController::class, 'store']);
    Route::put('/esims/{id}', [EsimImportController::class, 'update']);
    Route::delete('/esims/{id}', [EsimImportController::class, 'destroy']);
    Route::post('/esims/{id}/mark-as-bought', [EsimImportController::class, 'markAsBought']);
    Route::put('/esims-update-price/{id}', [EsimImportController::class, 'updatePrice']);
    Route::post('/esims/{id}/toggle-bestseller', [EsimController::class, 'toggleBestseller']);
    Route::put('/esims/{id}/bestseller-order', [EsimController::class, 'updateBestsellerOrder']);


    // quản lý voucher

    Route::get('/vouchers', [VoucherController::class, 'index']);
    Route::post('/vouchers', [VoucherController::class, 'store']);
    Route::get('/vouchers/{id}', [VoucherController::class, 'show']);
    Route::put('/vouchers/{id}', [VoucherController::class, 'update']);
    Route::delete('/vouchers/{id}', [VoucherController::class, 'destroy']);


    // send info order
    Route::post('/send-order/{id}', [OrderController::class, 'sendInfoOrder']);


    // update slug countries
    Route::get('/update-slug-countries', [CountryController::class, 'updateSlugCountriesAll']);



    // Region management - specific routes MUST come before {id} routes
    Route::get('/regions', [RegionController::class, 'index']);
    Route::get('/regions/with-counts', [RegionController::class, 'getRegionsWithCounts']);
    Route::get('/regions/esims-by-plan', [RegionController::class, 'getEsimsByPlanName']);
    Route::post('/regions', [RegionController::class, 'store']);
    Route::post('/regions/import', [RegionController::class, 'importFromExcel']);
    Route::post('/regions/remove-chinese', [RegionController::class, 'removeChineseCharacters']);
    Route::get('/regions/{id}', [RegionController::class, 'show']);
    Route::get('/regions/{id}/esims', [RegionController::class, 'getEsimsByRegion']);
    Route::get('/regions/{id}/count-packages', [RegionController::class, 'countPackages']);
    Route::put('/regions/{id}', [RegionController::class, 'update']);
    Route::delete('/regions/{id}', [RegionController::class, 'destroy']);
});


// API kiểm tra và áp dụng voucher - Có thể truy cập công khai
Route::post('/vouchers/validate', [VoucherController::class, 'checkVoucher']);
Route::post('/vouchers/apply', [VoucherController::class, 'apply']);
Route::post('/sepay/webhook', [SePayWebhookController::class, 'handle']);
Route::post('/pay2s/webhook', [Pay2sWebhookController::class, 'handle']);

// ── Proxy Callback: 4gmami → esimtabi (when SimplifyTrip webhook delivers eSIM data) ──
Route::post('/webhook/proxy-callback', function (\Illuminate\Http\Request $request) {
    // Auth: check X-Api-Key matches MAMI_PROXY_API_KEY
    $apiKey = $request->header('X-Api-Key');
    $expected = config('services.mami_proxy.api_key') ?: env('MAMI_PROXY_API_KEY');
    if (!$apiKey || $apiKey !== $expected) {
        return response()->json(['success' => false, 'message' => 'Invalid API key'], 401);
    }

    $orderCode = $request->input('order_code');
    $esims = $request->input('esims', []);

    if (!$orderCode || empty($esims)) {
        return response()->json(['success' => false, 'message' => 'Missing order_code or esims'], 400);
    }

    \Illuminate\Support\Facades\Log::info('Proxy callback received', [
        'order_code' => $orderCode,
        'esim_count' => count($esims),
    ]);

    // Find pending api_purchases for this order
    $purchases = \Illuminate\Support\Facades\DB::table('api_purchases')
        ->where('order_code', $orderCode)
        ->whereIn('status', ['pending', 'purchased'])
        ->orderBy('id', 'asc')
        ->get();

    if ($purchases->isEmpty()) {
        return response()->json(['success' => false, 'message' => 'No pending purchases for ' . $orderCode], 404);
    }

    $updated = 0;
    foreach ($esims as $i => $esim) {
        if ($i >= $purchases->count()) break;
        $purchase = $purchases[$i];
        
        // Only update if not already filled
        if (!empty($purchase->iccid)) continue;

        \Illuminate\Support\Facades\DB::table('api_purchases')
            ->where('id', $purchase->id)
            ->update([
                'iccid' => $esim['iccid'] ?? null,
                'lpa_code' => $esim['lpa_code'] ?? null,
                'qr_code' => $esim['qr_code'] ?? null,
                'smdp_address' => $esim['smdp_address'] ?? null,
                'activation_code' => $esim['activation_code'] ?? null,
                'apple_install_link' => $esim['apple_install_link'] ?? null,
                'status' => 'purchased',
                'updated_at' => now(),
            ]);
        $updated++;
    }

    \Illuminate\Support\Facades\Log::info('Proxy callback processed', [
        'order_code' => $orderCode,
        'updated' => $updated,
        'total_esims' => count($esims),
    ]);

    return response()->json([
        'success' => true,
        'message' => "Updated {$updated} purchases",
        'order_code' => $orderCode,
    ]);
});

Route::post('/send-status-order', [OrderController::class, 'sendStatusOrder']);

// CTV Authentication Routes (Public)
Route::prefix('ctv')->group(function () {
    Route::post('/login', [CollaboratorAuthController::class, 'login']);
    Route::post('/forgot-password', [CollaboratorAuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [CollaboratorAuthController::class, 'resetPassword']);
    Route::post('/sepay/webhook-deposit', [SePayWebhookDepositCollaboratorController::class, 'handle']);
    Route::post('/pay2s/webhook-deposit', [Pay2sWebhookDepositCollaboratorController::class, 'handle']);
});

// CTV Protected Routes
Route::prefix('ctv')->middleware(['collaborator.auth'])->group(function () {
    // Authentication
    Route::post('/logout', [CollaboratorAuthController::class, 'logout']);
    Route::get('/me', [CollaboratorAuthController::class, 'me']);
    Route::post('/change-password', [CollaboratorAuthController::class, 'changePassword']);

    // Dashboard
    Route::get('/dashboard/overview', [CollaboratorDashboardController::class, 'overview']);
    Route::get('/dashboard/charts', [CollaboratorDashboardController::class, 'charts']);

    // Products
    Route::get('/products', [CollaboratorProductController::class, 'index']);
    Route::get('/products/by-country', [CollaboratorProductController::class, 'byCountry']);
    Route::get('/products/{id}', [CollaboratorProductController::class, 'show']);
    Route::get('/products/regions', [CollaboratorProductController::class, 'regions']);
    Route::get('/products/suppliers', [CollaboratorProductController::class, 'suppliers']);
    Route::get('/products/pricing-comparison', [CollaboratorProductController::class, 'pricingComparison']);

    // Orders
    Route::get('/orders', [CollaboratorOrderController::class, 'index']);
    Route::post('/orders', [CollaboratorOrderController::class, 'store']);
    Route::get('/orders/{id}', [CollaboratorOrderController::class, 'show']);
    Route::put('/orders/{id}/status', [CollaboratorOrderController::class, 'updateStatus']);
    Route::get('/orders/statistics', [CollaboratorOrderController::class, 'statistics']);
    Route::get('/orders-esim-info', [CollaboratorOrderController::class, 'getListEsimOrderByPartnerCode']);

    // Wallet
    Route::get('/wallet/balance', [CollaboratorWalletController::class, 'balance']);
    Route::get('/wallet/transactions', [CollaboratorWalletController::class, 'transactions']);
    Route::post('/wallet/topup', [CollaboratorWalletController::class, 'requestTopup']);
    Route::get('/wallet/transactions/{id}', [CollaboratorWalletController::class, 'transactionDetail']);
    Route::get('/wallet/statistics', [CollaboratorWalletController::class, 'statistics']);
    Route::get('/wallet/payment-methods', [CollaboratorWalletController::class, 'paymentMethods']);

    // Statistics Dashboard
    Route::get('/dashboard', [CollaboratorWalletController::class, 'dashboard']);


    // push sim number to phycial sim
    Route::post('/physical-sim/push', [CollaboratorOrderController::class, 'registerSimNumberToPhysicalSim']);

    // Check ICCID usage
    Route::post('/check-iccid-usage', [CollaboratorIccidController::class, 'checkUsage']);
    Route::post('/check-iccid-billion', [CollaboratorIccidController::class, 'checkBillionConnect']);

    // Phase 4: Smart Auto Check — tự động nhận dạng provider
    Route::post('/check-iccid-auto', [CollaboratorIccidController::class, 'autoCheck']);
    
    // Test BillionConnect API (for debugging)
    Route::post('/test-billion', [\App\Http\Controllers\Api\BillionConnectTestController::class, 'test']);

    // eSIM Activations
    Route::get('/activations', [EsimActivationController::class, 'index']);
    Route::get('/activations/search', [EsimActivationController::class, 'search']);
    Route::get('/activations/statistics', [EsimActivationController::class, 'statistics']);
    Route::post('/activations/check-usage', [EsimActivationController::class, 'checkUsageFromActivation']);
    Route::get('/activations/{iccid}', [EsimActivationController::class, 'show']);
});

// Admin CTV Management Routes
Route::prefix('admin/collaborators')->middleware(['auth:sanctum', 'role:super-admin'])->group(function () {
    Route::get('/', [AdminCollaboratorController::class, 'index']);
    Route::post('/', [AdminCollaboratorController::class, 'store']);
    Route::get('/levels', [AdminCollaboratorController::class, 'getLevels']);
    Route::get('/statistics', [AdminCollaboratorController::class, 'statistics']);
    Route::get('/wallet-transactions', [AdminCollaboratorController::class, 'getAllWalletTransactions']);
    Route::get('/{id}', [AdminCollaboratorController::class, 'show']);
    Route::put('/{id}', [AdminCollaboratorController::class, 'update']);
    Route::delete('/{id}', [AdminCollaboratorController::class, 'destroy']);
    Route::put('/{id}/password', [AdminCollaboratorController::class, 'updatePassword']);
    Route::put('/{id}/wallet', [AdminCollaboratorController::class, 'updateWalletBalance']);
});


Route::prefix('admin/ctv')->middleware(['auth:sanctum', 'role:super-admin'])->group(function () {
    Route::get('/esims', [AdminEsimController::class, 'index']);
    Route::patch('/{id}/toggle-is-show-on-ctv', [AdminEsimController::class, 'toggleIsShowOnCtv']);
    Route::put('/{id}/ctv-price', [AdminEsimController::class, 'updateCtvPrice']);

    // Phase 3: Admin eSIM Management
    Route::get('/esims/manage', [AdminEsimController::class, 'manageList']);
    Route::put('/esims/{id}/supplier', [AdminEsimController::class, 'updateSupplier']);

    //import excel esim data
    Route::post('/excels-esim/import', [ExcelEsimDatasController::class, 'importFromExcel']);
    // Routes for Excel eSIM data management
    Route::get('/excels-esim', [ExcelEsimDatasController::class, 'index']);
    Route::get('/excels-esim/statistics', [ExcelEsimDatasController::class, 'statistics']);
    Route::post('/excels-esim', [ExcelEsimDatasController::class, 'store']);
    Route::get('/excels-esim/{id}', [ExcelEsimDatasController::class, 'show']);
    Route::put('/excels-esim/{id}', [ExcelEsimDatasController::class, 'update']);
    Route::delete('/excels-esim/{id}', [ExcelEsimDatasController::class, 'destroy']);


    //delete all esim buyed
    Route::delete('/delete-esim-buyed', [ExcelEsimDatasController::class, 'deleteEsimBuyed']);

    // accept wallet transaction
    Route::post('/wallet-transactions/accept', [CollaboratorWalletController::class, 'acceptTransaction']);
});

// Admin CTV Level Management Routes
Route::prefix('admin/collaborator-levels')->middleware(['auth:sanctum', 'role:super-admin'])->group(function () {
    Route::get('/', [AdminCollaboratorLevelController::class, 'index']);
    Route::post('/', [AdminCollaboratorLevelController::class, 'store']);
    Route::get('/statistics', [AdminCollaboratorLevelController::class, 'statistics']);
    Route::post('/bulk-update', [AdminCollaboratorLevelController::class, 'bulkUpdateLevels']);
    Route::get('/{id}', [AdminCollaboratorLevelController::class, 'show']);
    Route::put('/{id}', [AdminCollaboratorLevelController::class, 'update']);
    Route::delete('/{id}', [AdminCollaboratorLevelController::class, 'destroy']);
    Route::put('/{id}/toggle-status', [AdminCollaboratorLevelController::class, 'toggleStatus']);
});

// ===============================================
// Phase 5: BC Hub Proxy Routes
// ===============================================

// BC N009 Callback — nhận từ BC server (no auth)
Route::post('/bc/callback', [\App\Http\Controllers\Api\BcProxyController::class, 'callback']);

// BC Proxy API — auth bằng X-Api-Key header
Route::prefix('bc-proxy')->middleware(\App\Http\Middleware\ApiKeyAuth::class)->group(function () {
    Route::get('/esim-info', [\App\Http\Controllers\Api\BcProxyController::class, 'getEsimInfo']);
    Route::post('/check-iccid', [\App\Http\Controllers\Api\BcProxyController::class, 'checkIccid']);
    Route::get('/callbacks', [\App\Http\Controllers\Api\BcProxyController::class, 'listCallbacks']);
});

// ===============================================
// Centralized eSIM Proxy Hub — DISABLED (moved to 4gmami)
// ===============================================
// Route::prefix('esim-proxy')->middleware(\App\Http\Middleware\ApiKeyAuth::class)->group(function () {
//     Route::post('/purchase', [\App\Http\Controllers\Api\EsimProxyController::class, 'purchase']);
//     Route::get('/check-iccid/{iccid}', [\App\Http\Controllers\Api\EsimProxyController::class, 'checkIccid']);
//     Route::get('/query-order/{orderCode}', [\App\Http\Controllers\Api\EsimProxyController::class, 'queryOrder']);
//     Route::get('/orders', [\App\Http\Controllers\Api\EsimProxyController::class, 'listOrders']);
// });

// TEMP DEBUG — remove after debugging BC N009 issue
Route::get('/bc-debug/{orderCode}', function ($orderCode) {
    $order = \App\Models\Order::where('order_code', $orderCode)->first();
    $callbacks = \Illuminate\Support\Facades\DB::table('bc_esim_callbacks')
        ->where('channel_order_id', $orderCode)
        ->orWhere('channel_order_id', 'like', '%' . substr($orderCode, -8) . '%')
        ->orderBy('created_at', 'desc')
        ->limit(10)
        ->get();
    
    $allCallbacks = \Illuminate\Support\Facades\DB::table('bc_esim_callbacks')
        ->orderBy('created_at', 'desc')
        ->limit(10)
        ->get();
    
    // Read last 100 lines of laravel log
    $logFile = storage_path('logs/laravel.log');
    $logLines = [];
    if (file_exists($logFile)) {
        $lines = file($logFile);
        $relevantLines = array_filter($lines, fn($l) => 
            str_contains($l, $orderCode) || str_contains($l, 'BC F040') || str_contains($l, 'BC F041') || str_contains($l, 'N009')
        );
        $logLines = array_values(array_slice($relevantLines, -50));
    }
    
    return response()->json([
        'order' => $order ? [
            'id' => $order->id,
            'order_code' => $order->order_code,
            'partner_order_code' => $order->partner_order_code,
            'status' => $order->status,
            'esim_info' => $order->esim_info,
            'logs' => $order->logs,
            'created_at' => $order->created_at,
        ] : null,
        'bc_callbacks_for_order' => $callbacks,
        'all_recent_callbacks' => $allCallbacks,
        'relevant_logs' => $logLines,
    ]);
});
