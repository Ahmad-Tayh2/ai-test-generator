<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\FastPipelineController;
use App\Http\Controllers\Api\FileUploadController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Controllers\Api\TestGenerationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public routes
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// System routes (public)
Route::prefix('system')->group(function () {
    Route::get('/health', [SystemController::class, 'health']);
    Route::get('/models', [SystemController::class, 'models']);
});

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    
    // Auth routes
    Route::prefix('auth')->name('api.auth.')->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });
    
    // File upload routes
    Route::prefix('files')->name('api.files.')->group(function () {
        Route::post('/upload', [FileUploadController::class, 'upload'])->name('upload');
        Route::get('/', [FileUploadController::class, 'index'])->name('index');
        Route::get('/{id}', [FileUploadController::class, 'show'])->name('show');
        Route::delete('/{id}', [FileUploadController::class, 'destroy'])->name('destroy');
    });
    
    // Test generation routes
    Route::prefix('tests')->name('api.tests.')->group(function () {
        Route::post('/generate-from-file', [TestGenerationController::class, 'generateFromFile'])->name('generate-from-file');
        Route::post('/generate', [TestGenerationController::class, 'generate'])->name('generate');
        Route::get('/status/{jobId}', [TestGenerationController::class, 'status'])->name('status');
        Route::get('/download/{jobId}', [TestGenerationController::class, 'download'])->name('download');
        Route::get('/', [TestGenerationController::class, 'index'])->name('index');
    });
    
    // Fast Pipeline routes (v1)
    Route::prefix('v1/fast-pipeline')->name('api.fast-pipeline.')->group(function () {
        Route::get('/status', [FastPipelineController::class, 'status'])->name('status');
        Route::post('/generate', [FastPipelineController::class, 'generate'])->name('generate');
        Route::get('/metrics', [FastPipelineController::class, 'metrics'])->name('metrics');
    });
    
    // Billing routes
    Route::prefix('billing')->name('api.billing.')->group(function () {
        Route::get('/plans', [BillingController::class, 'plans'])->name('plans');
        Route::post('/subscribe', [BillingController::class, 'subscribe'])->name('subscribe');
        Route::get('/subscription', [BillingController::class, 'currentSubscription'])->name('subscription');
        Route::post('/cancel', [BillingController::class, 'cancel'])->name('cancel');
    });
    
    // Analytics routes
    Route::get('/analytics/usage', [BillingController::class, 'usage'])->name('api.analytics.usage');
});

// Stripe webhook (not protected by auth)
Route::post('/billing/stripe/webhook', [BillingController::class, 'webhook']);
