const { Node } = window.FilamentRichEditor.tiptap.core

const params = new URL(import.meta.url).searchParams
const wrapperClass = params.get('wrapper') || 'slider'
const trackClass = params.get('track') || 'bxslider'

const slideElements = (items) =>
    (items ?? []).map((item) => [
        'div',
        [
            'img',
            {
                src: item.src,
                alt: item.alt ?? '',
                ...(item.id ? { 'data-media-id': item.id } : {}),
            },
        ],
    ])

export default Node.create({
    name: 'mediaGallery',
    group: 'block',
    atom: true,
    selectable: true,
    draggable: true,

    addAttributes() {
        return {
            items: {
                default: [],
                rendered: false,
                parseHTML: (element) =>
                    [...element.querySelectorAll('img')].map((image) => ({
                        id: image.getAttribute('data-media-id'),
                        src: image.getAttribute('src'),
                        alt: image.getAttribute('alt'),
                    })),
            },
        }
    },

    parseHTML() {
        return [
            {
                tag: 'div',
                getAttrs: (element) =>
                    element.classList.contains(wrapperClass) ? null : false,
            },
        ]
    },

    renderHTML({ node }) {
        return [
            'div',
            { class: wrapperClass },
            ['div', { class: trackClass }, ...slideElements(node.attrs.items)],
        ]
    },

    addNodeView() {
        return ({ node }) => {
            const dom = document.createElement('div')
            dom.className = 'fi-fo-media-gallery'
            dom.style.cssText =
                'display:flex;flex-wrap:wrap;gap:.5rem;padding:.5rem;border:1px dashed rgb(0 0 0 / .25);border-radius:.5rem;margin:.5rem 0'

            for (const item of node.attrs.items ?? []) {
                const image = document.createElement('img')
                image.src = item.src
                image.alt = item.alt ?? ''
                image.style.cssText = 'height:6rem;width:auto;border-radius:.25rem'
                dom.appendChild(image)
            }

            return { dom }
        }
    },
})
