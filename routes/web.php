<?php

use App\Http\Controllers\PreviewController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PreviewController::class, 'current']);

Route::middleware('preview.token')->group(function () {
    Route::get('/preview/{date}.png', [PreviewController::class, 'image'])
        ->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}');

    Route::get('/preview/{date}', [PreviewController::class, 'show'])
        ->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}');
});

Route::any('/preview/{path}', function () {
    abort(404);
})->where('path', '.*');
