<div>
    <p>Livewire: {{ $total }}</p>
    <button wire:click="advance">Advance</button>
    <form wire:submit="save" method="post">
        <label for="draft">Draft</label>
        <input id="draft" name="draft" wire:model.live.debounce.150ms="draft">
        <button type="submit">Save</button>
        <output>Preview: {{ $draft }}</output>
    </form>
</div>
