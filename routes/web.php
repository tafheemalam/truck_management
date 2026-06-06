<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| SPA catch-all: serve the Blade shell for every GET request so the
| React Router can handle client-side navigation.
|
*/

Route::get('/{any?}', function () {
    return view('app');
})->where('any', '.*');
