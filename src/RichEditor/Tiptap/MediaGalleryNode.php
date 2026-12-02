<?php

namespace Plank\FilamentMediable\RichEditor\Tiptap;

use DOMElement;
use Tiptap\Core\Node;

class MediaGalleryNode extends Node
{
    public static $name = 'mediaGallery';

    /**
     * @return array<string, string>
     */
    public function addOptions()
    {
        return [
            'wrapperClass' => 'slider',
            'trackClass' => 'bxslider',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function parseHTML()
    {
        return [
            [
                'tag' => 'div',
                'getAttrs' => fn (DOMElement $DOMNode): ?bool => $this->hasClass($DOMNode, $this->options['wrapperClass']) ? null : false,
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function addAttributes()
    {
        return [
            'items' => [
                'default' => [],
                'parseHTML' => function (DOMElement $DOMNode): array {
                    $items = [];

                    foreach ($DOMNode->getElementsByTagName('img') as $image) {
                        $items[] = [
                            'id' => $image->getAttribute('data-media-id') ?: null,
                            'src' => $image->getAttribute('src'),
                            'alt' => $image->getAttribute('alt') ?: null,
                        ];
                    }

                    return $items;
                },
                'renderHTML' => fn (): null => null,
            ],
        ];
    }

    /**
     * @param  object  $node
     * @param  array<string, mixed>  $HTMLAttributes
     * @return array{content: string}
     */
    public function renderHTML($node, $HTMLAttributes = [])
    {
        $slides = '';

        foreach ((array) ($node->attrs->items ?? []) as $item) {
            $item = (array) $item;

            $slides .= sprintf(
                '<div><img src="%s" alt="%s"%s></div>',
                e($item['src'] ?? ''),
                e($item['alt'] ?? ''),
                filled($item['id'] ?? null) ? ' data-media-id="'.e($item['id']).'"' : '',
            );
        }

        return [
            'content' => sprintf(
                '<div class="%s"><div class="%s">%s</div></div>',
                e($this->options['wrapperClass']),
                e($this->options['trackClass']),
                $slides,
            ),
        ];
    }

    protected function hasClass(DOMElement $element, string $class): bool
    {
        return in_array($class, preg_split('/\s+/', $element->getAttribute('class')) ?: [], true);
    }
}
