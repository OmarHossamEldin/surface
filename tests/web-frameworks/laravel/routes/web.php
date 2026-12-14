<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

\Livewire\Livewire::component('fixture-counter', \App\Livewire\FixtureCounter::class);

Route::get('/', function (Request $request) {
    return view('welcome', ['count' => $request->session()->get('count', 0)]);
});

Route::post('/increment', function (Request $request) {
    $request->session()->increment('count');
    return redirect('/');
});

Route::post('/login', function (Request $request) {
    abort_unless($request->input('pin') === '1234', 403);
    $request->session()->regenerate(true);
    $request->session()->put('user', 'Alice');
    return redirect('/');
});

Route::post('/upload', function (Request $request) {
    abort_unless($request->hasFile('document') && $request->file('document')->isValid(), 422);
    return response(hash_file('sha256', $request->file('document')->getPathname()));
});

Route::get('/export', function () {
    abort_unless(session('user') === 'Alice', 403);
    return response("user,count\n".session('user').','.session('count')."\n", 200, [
        'Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="laravel.csv"',
    ]);
});

Route::get('/report', function () {
    abort_unless(session('user') === 'Alice', 403);
    require_once base_path('report.php');
    return response(fixturePdf((int) session('count')), 200, [
        'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="laravel.pdf"',
    ]);
});
