<x-filament-panels::page>
    <nav class="flex flex-wrap items-center gap-1 text-sm" aria-label="Breadcrumb">
        <button type="button" wire:click="openDirectory('')" class="font-medium text-primary-600 hover:underline">Media</button>
        @foreach ($this->breadcrumbs as $crumb)
            <span class="text-gray-400">/</span>
            @if ($loop->last)
                <span class="font-medium">{{ $crumb['name'] }}</span>
            @else
                <button type="button" wire:click="openDirectory(@js($crumb['path']))" class="text-primary-600 hover:underline">{{ $crumb['name'] }}</button>
            @endif
        @endforeach
    </nav>

    {{ $this->table }}
</x-filament-panels::page>
