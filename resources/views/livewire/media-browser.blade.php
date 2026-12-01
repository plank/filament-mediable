<div class="flex flex-col gap-4">
    @include('filament-mediable::partials.breadcrumbs')

    {{ $this->table }}

    @if ($multiple)
        <div class="flex justify-end">
            <x-filament::button wire:click="confirm" :disabled="$selected === []">
                Use {{ count($selected) }} selected
            </x-filament::button>
        </div>
    @endif

    <x-filament-actions::modals />
</div>
