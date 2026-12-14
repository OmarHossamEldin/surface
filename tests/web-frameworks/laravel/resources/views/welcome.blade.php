<!doctype html>
<html lang="en"><head><title>Surface Laravel</title></head><body>
<h1>Laravel Blade fixture</h1>
<p id="count">Count: {{ $count }}</p>
<form method="post" action="/increment">@csrf<button>Increment</button></form>
<form method="post" action="/login">@csrf
    <label for="pin">Passcode</label>
    <input id="pin" name="pin" type="password" autocomplete="current-password" required>
    <button>Login</button>
</form>
<p>User: {{ session('user', 'Guest') }} Saved: {{ session('saved') }}</p>
<livewire:fixture-counter />
<form method="post" action="/upload" enctype="multipart/form-data">
    @csrf
    <label for="document">Document</label><input id="document" name="document" type="file" required>
    <button>Upload</button>
</form>
<p><a href="/export">Export</a></p>
<p><a href="/report">Report</a></p>
@livewireScripts
</body></html>
