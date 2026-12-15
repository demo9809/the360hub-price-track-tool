<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckNowController;
use App\Http\Controllers\CompetitorController;
use App\Http\Controllers\CostController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'form'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/account/password', [AuthController::class, 'password'])->name('account.password');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show')->whereNumber('product');
    Route::get('/search', SearchController::class)->name('search');
    Route::get('/recommendations', [RecommendationController::class, 'index'])->name('recommendations');
    Route::get('/price-updates', [RecommendationController::class, 'log'])->name('price-updates');
    Route::get('/competitors', [CompetitorController::class, 'index'])->name('competitors');
    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts');
    Route::post('/alerts/{alert}/read', [AlertController::class, 'read'])->name('alerts.read');
    Route::post('/alerts/read-all', [AlertController::class, 'readAll'])->name('alerts.read-all');
    Route::get('/export/comparison.{format}', [ExportController::class, 'comparison'])->whereIn('format', ['xlsx', 'csv'])->name('export.comparison');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');

    Route::middleware('manage')->group(function () {
        Route::get('/products-add', [ProductController::class, 'add'])->name('products.add');
        Route::post('/products/track', [ProductController::class, 'track'])->name('products.track');
        Route::post('/products/manual', [ProductController::class, 'manual'])->name('products.manual');
        Route::post('/monitoring/check-batch', [CheckNowController::class, 'batch'])->name('check.batch');
        Route::post('/products/sync', [ProductController::class, 'sync'])->name('products.sync');
        Route::post('/products/{product}/untrack', [ProductController::class, 'untrack'])->name('products.untrack');
        Route::post('/products/{product}/strategy', [ProductController::class, 'strategy'])->name('products.strategy');
        Route::post('/products/{product}/check', [ProductController::class, 'checkAll'])->name('products.check');
        Route::post('/products/{product}/links', [LinkController::class, 'store'])->name('links.store');
        Route::post('/links/{link}', [LinkController::class, 'update'])->name('links.update');
        Route::post('/links/{link}/check', [LinkController::class, 'check'])->name('links.check');
        Route::post('/links/{link}/manual', [LinkController::class, 'manual'])->name('links.manual');
        Route::post('/links/{link}/remove', [LinkController::class, 'remove'])->name('links.remove');
        Route::post('/products/{product}/costs', [CostController::class, 'store'])->name('costs.store');
        Route::post('/products/{product}/recalculate', [RecommendationController::class, 'recalculate'])->name('recalculate');
        Route::post('/products/{product}/publish', [RecommendationController::class, 'publish'])->name('publish');
        Route::post('/products/{product}/dismiss', [RecommendationController::class, 'dismiss'])->name('dismiss');
        Route::post('/competitors', [CompetitorController::class, 'store'])->name('competitors.store');
        Route::post('/competitors/{competitor}', [CompetitorController::class, 'update'])->name('competitors.update');
        Route::get('/import', [ImportController::class, 'index'])->name('import');
        Route::post('/import', [ImportController::class, 'upload'])->name('import.upload');
        Route::get('/import/{batch}', [ImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/{batch}/commit', [ImportController::class, 'commit'])->name('import.commit');
    });

    Route::middleware('admin')->group(function () {
        Route::post('/settings/{group}', [SettingsController::class, 'save'])->name('settings.save');
        Route::post('/settings-test-woo', [SettingsController::class, 'testWoo'])->name('settings.test-woo');
        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::post('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::get('/activity', [UserController::class, 'activity'])->name('activity');
    });
});
