<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EndpointController;
use App\Http\Controllers\Api\KeyController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OperationsController;
use App\Http\Controllers\Api\ProjectController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware('throttle:auth')->prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('session/register', [AuthController::class, 'sessionRegister']);
        Route::post('session/login', [AuthController::class, 'sessionLogin']);
        Route::post('forgot-password', [AuthController::class, 'forgot']);
        Route::post('reset-password', [AuthController::class, 'reset']);
    });
    Route::middleware(['api.auth', 'throttle:api'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/session/logout', [AuthController::class, 'sessionLogout']);
        Route::put('auth/profile', [AuthController::class, 'profile']);
        Route::apiResource('projects', ProjectController::class);
        Route::apiResource('endpoints', EndpointController::class);
        Route::post('endpoints/{id}/test', [EndpointController::class, 'test'])->middleware('throttle:10,1');
        Route::get('analytics/dashboard', [AnalyticsController::class, 'dashboard']);
        foreach (['analytics', 'monitoring'] as $prefix) {
            Route::get("$prefix/uptime", [AnalyticsController::class, 'series']);
            Route::get("$prefix/response-time", [AnalyticsController::class, 'series']);
        }
        Route::get('monitoring/history', [OperationsController::class, 'logs']);
        Route::get('logs', [OperationsController::class, 'logs']);
        Route::get('logs/{id}', [OperationsController::class, 'log']);
        Route::get('incidents', [OperationsController::class, 'index']);
        Route::get('incidents/{id}', [OperationsController::class, 'show']);
        Route::patch('incidents/{id}', [OperationsController::class, 'update']);
        Route::get('api-keys', [KeyController::class, 'index']);
        Route::post('api-keys', [KeyController::class, 'store']);
        Route::delete('api-keys/{id}', [KeyController::class, 'destroy']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/configurations', [NotificationController::class, 'configurations']);
        Route::post('notifications/configurations', [NotificationController::class, 'store']);
        Route::put('notifications/configurations/{id}', [NotificationController::class, 'update']);
        Route::delete('notifications/configurations/{id}', [NotificationController::class, 'destroy']);
        Route::post('notifications/{id}/retry', [NotificationController::class, 'retry']);
        Route::get('admin/users', [AdminController::class, 'index']);
        Route::patch('admin/users/{id}', [AdminController::class, 'update']);
        Route::put('admin/configuration', [AdminController::class, 'saveConfiguration']);
        Route::get('admin/configuration', [AdminController::class, 'configuration']);
    });
});
