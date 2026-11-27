<?php

use Illuminate\\Support\\Facades\\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'service' => 'campora-api',
            'status' => 'ok',
        ]);
    })->name('api.v1.health');
});
