<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('check-in');
});

Route::view('/check-in', 'check-in')->name('check-in');
