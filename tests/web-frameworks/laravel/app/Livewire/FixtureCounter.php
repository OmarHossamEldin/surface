<?php

namespace App\Livewire;

use Livewire\Component;

final class FixtureCounter extends Component
{
    public int $total = 0;
    public string $draft = '';

    public function save()
    {
        session(['saved' => $this->draft]);
        return redirect('/');
    }

    public function advance(): void
    {
        ++$this->total;
    }

    public function render()
    {
        return view('counter');
    }
}
