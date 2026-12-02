@php
    $statePath = $getStatePath();
    $media = $getSelectedMedia();
    $plugin = \Plank\FilamentMediable\FilamentMediablePlugin::get();
    $isMultiple = $isMultiple();
    $isDisabled = $isDisabled();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            path: @js($statePath),
            ids() {
                return [...($wire.$get(this.path) ?? [])]
            },
            remove(id) {
                $wire.$set(this.path, this.ids().filter((item) => String(item) !== String(id)))
            },
            move(id, position) {
                const ids = this.ids()
                const current = ids.find((item) => String(item) === String(id))
                const next = ids.filter((item) => item !== current)
                next.splice(position, 0, current)
                $wire.$set(this.path, next)
            },
        }"
        x-on:media-picked.window="if ($event.detail.statePath === path) { $wire.$set(path, $event.detail.ids).then(() => $wire.unmountAction()) }"
        style="display: flex; flex-direction: column; gap: 0.75rem;"
    >
        @if ($media->isNotEmpty())
            <ul
                style="display: flex; flex-wrap: wrap; gap: 0.75rem; margin: 0; padding: 0; list-style: none;"
                @if ($isMultiple && ! $isDisabled) x-sort="(id, position) => move(id, position)" @endif
            >
                @foreach ($media as $item)
                    <li
                        wire:key="{{ $statePath }}-{{ $item->getKey() }}"
                        @if ($isMultiple && ! $isDisabled) x-sort:item="@js((string) $item->getKey())" @endif
                        class="fi-fo-media-picker-item"
                        style="position: relative; width: 9rem; border: 1px solid rgb(0 0 0 / 0.1); border-radius: 0.5rem; padding: 0.5rem; display: flex; flex-direction: column; gap: 0.5rem; {{ $isMultiple && ! $isDisabled ? 'cursor: grab;' : '' }}"
                    >
                        @if ($item->aggregate_type === \Plank\Mediable\Media::TYPE_IMAGE && ($url = $plugin->getPreviewUrl($item)))
                            <img src="{{ $url }}" alt="" loading="lazy" style="width: 100%; height: 6rem; object-fit: contain;" />
                        @else
                            <div style="height: 6rem; display: flex; align-items: center; justify-content: center; font-size: 0.75rem;">{{ $item->mime_type }}</div>
                        @endif

                        <span style="font-size: 0.75rem; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $item->{$plugin->getSearchField()} ?: $item->basename }}">
                            {{ $item->{$plugin->getSearchField()} ?: $item->basename }}
                        </span>

                        @unless ($isDisabled)
                            <div style="position: absolute; top: 0.25rem; right: 0.25rem;">
                                <x-filament::icon-button
                                    icon="heroicon-m-x-mark"
                                    color="danger"
                                    size="sm"
                                    label="Remove"
                                    x-on:click="remove('{{ $item->getKey() }}')"
                                />
                            </div>
                        @endunless
                    </li>
                @endforeach
            </ul>
        @endif

        @if (! $isDisabled && ($isMultiple ? $getMaxItems() === null || $media->count() < $getMaxItems() : true))
            <div>{{ $getAction('chooseMedia') }}</div>
        @endif
    </div>
</x-dynamic-component>
