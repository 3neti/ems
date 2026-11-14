<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\EmsCompilationController;
use App\Http\Controllers\EmsOperatorController;

Route::get('/', function () {
    return to_route('ems.compile.index');
});

Route::prefix('ems')->name('ems.')->group(function (): void {
    Route::get('/operator/login', [EmsOperatorController::class, 'login'])->name('operator.login');
    Route::post('/operator/login', [EmsOperatorController::class, 'authenticate'])->name('operator.authenticate');
    Route::post('/operator/logout', [EmsOperatorController::class, 'logout'])->name('operator.logout');
    Route::middleware(\App\Http\Middleware\EmsOperatorGate::class)->group(function (): void {
        Route::get('/compile', [EmsCompilationController::class, 'index'])->name('compile.index');
        Route::post('/compile/preview', [EmsCompilationController::class, 'preview'])->name('compile.preview');
        Route::post('/compile', [EmsCompilationController::class, 'compile'])->name('compile.store');
        Route::post('/compile/batch', [EmsCompilationController::class, 'batch'])->name('compile.batch');
    });
});
