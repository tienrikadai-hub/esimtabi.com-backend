<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Đã xóa phần require_once thủ công
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

// Đăng ký helper thủ công với đường dẫn tuyệt đối
$helperPath = base_path('app/Helpers/EsimHelper.php');
if (file_exists($helperPath)) {
    require_once $helperPath;
}
