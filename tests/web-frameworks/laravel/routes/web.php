<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

final class FixtureCounter extends \Livewire\Component
{
    public int $total = 0;

    public function advance(): void
    {
        ++$this->total;
    }

    public function render()
    {
        return view('counter');
    }
}

\Livewire\Livewire::component('fixture-counter', FixtureCounter::class);

Route::get('/', function (Request $request) {
    return view('welcome', ['count' => $request->session()->get('count', 0)]);
});

Route::post('/increment', function (Request $request) {
    $request->session()->increment('count');
    return redirect('/');
});
