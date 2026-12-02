<div x-on:media-picked.window="if ($event.detail.statePath === @js($statePath)) { $wire.callMountedAction({ ids: $event.detail.ids }) }">
    @livewire(\Plank\FilamentMediable\Livewire\MediaBrowser::class, [
        'statePath' => $statePath,
        'multiple' => $multiple,
        'maxItems' => $maxItems,
        'selected' => $selected,
    ], 'media-browser-'.$statePath)
</div>
