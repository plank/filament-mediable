@livewire(\Plank\FilamentMediable\Livewire\MediaBrowser::class, [
    'statePath' => $statePath,
    'multiple' => $multiple,
    'maxItems' => $maxItems,
    'selected' => $selected,
], key: 'media-browser-'.$statePath)
