<!doctype html>
<html lang="en"><head><title>Surface Laravel</title></head><body>
<h1>Laravel Blade fixture</h1>
<p id="count">Count: {{ $count }}</p>
<form method="post" action="/increment">@csrf<button>Increment</button></form>
<livewire:fixture-counter />
@livewireScripts
</body></html>
