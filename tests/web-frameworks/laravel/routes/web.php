<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return view('welcome', ['count' => $request->session()->get('count', 0)]);
});

Route::post('/increment', function (Request $request) {
    $request->session()->increment('count');
    return redirect('/');
});
