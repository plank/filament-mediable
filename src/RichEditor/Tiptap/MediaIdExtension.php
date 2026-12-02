<?php

namespace Plank\FilamentMediable\RichEditor\Tiptap;

use Tiptap\Core\Extension;

class MediaIdExtension extends Extension
{
    public static $name = 'mediaId';

    /**
     * @return list<array{types: list<string>, attributes: array<string, array<string, mixed>>}>
     */
    public function addGlobalAttributes()
    {
        return [
            [
                'types' => ['image'],
                'attributes' => [
                    'mediaId' => [
                        'default' => null,
                        'parseHTML' => fn ($DOMNode) => $DOMNode->getAttribute('data-media-id') ?: null,
                        'renderHTML' => fn ($attributes) => filled($attributes->mediaId ?? null) ? ['data-media-id' => (string) $attributes->mediaId] : null,
                    ],
                ],
            ],
        ];
    }
}
