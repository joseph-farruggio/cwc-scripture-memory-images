<?php

use App\Http\Controllers\ScriptureController;
use Illuminate\Support\Facades\Route;

/*
| The Kindle requests these URLs directly. They are registered on the API
| middleware group: no session, no cookies, no authentication.
| /scripture/current.png is registered before /scripture/current so the
| extension is a literal suffix and not a format negotiation suffix.
*/

Route::get('/scripture/current.png', [ScriptureController::class, 'image']);
Route::get('/scripture/current', [ScriptureController::class, 'metadata']);
