<div class="flex flex-col gap-4">
    @include('filament-mediable::partials.breadcrumbs')

    {{ $this->table }}

    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; margin-top: 1rem; padding-bottom: 0.25rem;">
        @if ($multiple)
            <x-filament::button wire:click="confirm" :disabled="$selected === []">
                Use {{ count($selected) }} selected
            </x-filament::button>
        @endif

        <x-filament::button color="gray" x-on:click="$wire.$parent.unmountAction()">
            Close
        </x-filament::button>
    </div>

    <x-filament-actions::modals />
</div>
