<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        //
        // 'api/orders',
        // 'api/login',
        // 'api/register',
        // 'api/order/*',
        // 'api/order',
        // 'api/block-account/*',
        // 'api/unblock-account/*',
        // 'api/news',
        // 'api/news/*',
        '*'
    ];
}
