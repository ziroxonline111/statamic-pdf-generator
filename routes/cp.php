<?php

use Illuminate\Support\Facades\Route;
use KareliaLabs\PdfGenerator\Http\Controllers\OverviewController;

Route::prefix('pdf-generator')->name('pdf-generator.')->group(function () {
    Route::get('/', [OverviewController::class, 'index'])->name('index');
    Route::get('preview/entries/{id}', [OverviewController::class, 'entry'])->name('preview.entry');
    Route::get('preview/submissions/{handle}/{id}', [OverviewController::class, 'submission'])->name('preview.submission');
});
