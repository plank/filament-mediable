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

    @if ($this->folders->isNotEmpty())
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-6">
            @foreach ($this->folders as $folder)
                <button
                    type="button"
                    wire:key="folder-{{ $folder['path'] }}"
                    wire:click="openDirectory(@js($folder['path']))"
                    class="flex items-center gap-2 rounded-lg bg-white p-3 text-left shadow-sm ring-1 ring-gray-950/5 hover:bg-gray-50 dark:bg-gray-900 dark:ring-white/10 dark:hover:bg-white/5"
                >
                    <x-filament::icon icon="heroicon-o-folder" class="size-6 shrink-0 text-gray-400" />
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium">{{ $folder['name'] }}</span>
                        <span class="block text-xs text-gray-500">{{ number_format($folder['count']) }} {{ str('file')->plural($folder['count']) }}</span>
                    </span>
                </button>
            @endforeach
        </div>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
