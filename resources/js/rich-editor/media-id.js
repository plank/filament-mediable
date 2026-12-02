const { Extension } = window.FilamentRichEditor.tiptap.core

export default Extension.create({
    name: 'mediaId',

    addGlobalAttributes() {
        return [
            {
                types: ['image'],
                attributes: {
                    mediaId: {
                        default: null,
                        parseHTML: (element) =>
                            element.getAttribute('data-media-id'),
                        renderHTML: (attributes) =>
                            attributes.mediaId
                                ? { 'data-media-id': attributes.mediaId }
                                : {},
                    },
                },
            },
        ]
    },
})
