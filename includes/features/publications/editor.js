(function (wp, config) {
    'use strict';
    if (!config) return;
    const h = wp.element.createElement;
    const { Button, TextControl, SelectControl, Notice } = wp.components;
    const { RichText, MediaUpload, MediaUploadCheck, useBlockProps } = wp.blockEditor;
    const designs = Object.entries(config.designs);
    const imageValue = media => ({
        id: media.id, alt: media.alt || '',
        caption: typeof media.caption === 'string' ? media.caption : media.caption?.raw || '',
        thumbnail: media.sizes?.thumbnail?.url || media.url || '',
        preview: media.sizes?.large?.url || media.sizes?.medium_large?.url || media.url || ''
    });

    function picker(label, props, preview) {
        return h(MediaUploadCheck, null, h(MediaUpload, {
            ...props, render: ({ open }) => preview ? h('button', { type: 'button', className: 'tccm-pick-image', onClick: open, 'aria-label': label }, preview) : h(Button, { variant: 'secondary', onClick: open }, label)
        }));
    }

    function bodyWithList(value) {
        const items = (value.list || '').split(/\r\n|[\r\n\u2028\u2029]/).filter(Boolean);
        const body = value.body || '';
        const html = body && !/<(?:p|ul|ol)\b/i.test(body) ? wp.autop.autop(body) : body;
        if (!items.length) return html;
        return html + '<ul>' +
            items.map(item => '<li>' + wp.escapeHtml.escapeHTML(item) + '</li>').join('') + '</ul>';
    }

    function Field({ type, value, change }) {
        const [editingMedia, setEditingMedia] = wp.element.useState(false);
        const filled = (type === 'gallery' && value.images?.length) || (type === 'video' && value.url) || (type === 'file' && value.id);
        if (filled && !editingMedia) return h(window.tccmComponentView, { design: { name: config.labels[type] },
            values: value, part: type, onEdit: () => setEditingMedia(true) });
        const finish = filled && h(Button, { variant: 'secondary', onClick: () => setEditingMedia(false) }, 'Terminé');
        const update = field => val => { setEditingMedia(true); change({ ...value, [field]: val }); };
        if (type === 'text') return h('div', null,
            h(RichText, { tagName: 'h2', placeholder: 'Intertitre', 'aria-label': 'Intertitre', allowedFormats: [], value: wp.escapeHtml.escapeHTML(value.heading || ''), onChange: html => update('heading')(wp.richText.getTextContent(wp.richText.create({ html }))) }),
            h(window.tccmRichField, { label: 'Texte de la section', value: bodyWithList(value),
                onChange: body => {
                    const next = { ...value, body };
                    delete next.list;
                    change(next);
                } }));
        if (type === 'video') return h('div', null, h(TextControl, { label: 'Lien YouTube', type: 'url',
            placeholder: 'https://www.youtube.com/watch?v=…', value: value.url || '', onChange: update('url') }),
            value.poster?.thumbnail ? h('img', { className: 'tccm-pub-thumb', src: value.poster.thumbnail, alt: '' }) : null,
            picker(value.poster?.id ? 'Changer l’image d’aperçu' : 'Ajouter une image d’aperçu', { allowedTypes: ['image'],
                value: value.poster?.id, onSelect: media => update('poster')(imageValue(media)) }),
            value.poster?.id ? h(Button, { onClick: () => update('poster')(null) }, 'Retirer l’image') : null, finish);
        if (type === 'file') return h('div', null,
            picker(value.id ? 'Remplacer le document' : 'Choisir un document', { value: value.id,
                onSelect: media => change({ id: media.id, label: value.label || media.title || media.filename }) }),
            value.id ? h(TextControl, { label: 'Texte du lien', value: value.label || '', onChange: update('label') }) : null, finish);
        if (type === 'image') return h('div', null,
            picker(value.id ? 'Remplacer la photo' : 'Choisir une photo', { allowedTypes: ['image'], value: value.id,
                onSelect: media => change(imageValue(media)) }, value.id ? h('img', { src: value.preview || value.thumbnail, alt: value.alt || '' }) : h('span', null, 'Choisir une photo')),
            value.caption ? h('figcaption', null, value.caption) : null,
            value.id ? h('details', null, h('summary', null, 'Légende et texte alternatif'),
                h(TextControl, { label: 'Texte alternatif', value: value.alt || '', onChange: update('alt') }),
                h(TextControl, { label: 'Légende', value: value.caption || '', onChange: update('caption') })) : null);
        if (type === 'gallery') {
            const images = value.images || [];
            const changeImage = (index, field, text) => update('images')(images.map((img, i) => i === index ? { ...img, [field]: text } : img));
            return h('div', null, picker(images.length ? 'Organiser les photos' : 'Choisir les photos', {
                allowedTypes: ['image'], multiple: true, gallery: true, value: images.map(img => img.id),
                onSelect: selection => update('images')(selection.map(media => images.find(img => img.id === media.id) || imageValue(media)))
            }), images.map((img, i) => h('div', { key: img.id, className: 'tccm-pub-gallery-item' },
                h('img', { src: img.thumbnail, alt: '', className: 'tccm-pub-thumb' }),
                h(TextControl, { label: 'Texte alternatif', value: img.alt || '', onChange: text => changeImage(i, 'alt', text) }),
                h(TextControl, { label: 'Légende', value: img.caption || '', onChange: text => changeImage(i, 'caption', text) }))), finish);
        }
        return null;
    }

    wp.blocks.registerBlockType('tccm/section', {
        apiVersion: 3, title: 'Section de publication', icon: 'layout', category: 'text',
        attributes: { design: { type: 'object' }, values: { type: ['object', 'array'], default: {} } },
        supports: { html: false, reusable: false, lock: false, customClassName: false },
        variations: designs.map(([key, design]) => ({
            name: key, title: design.name, attributes: { design }, scope: ['inserter'],
            isActive: attrs => JSON.stringify(attrs.design) === JSON.stringify(design)
        })),
        edit: ({ attributes, setAttributes, clientId }) => {
            const props = useBlockProps({ className: 'tccm-pub-edit' });
            const design = attributes.design;
            if (!design) return h('div', props, config.assemble ? h(SelectControl, {
                label: 'Choisir une section', value: '', options: [{ label: 'Sélectionner…', value: '' },
                    ...designs.map(([value, d]) => ({ value, label: d.name }))],
                onChange: key => key && setAttributes({ design: config.designs[key] })
            }) : h(Notice, { status: 'warning', isDismissible: false }, 'Section indisponible.'));
            const change = (key, value) => setAttributes({ values: { ...attributes.values, [key]: value } });
            const grip = config.embedded && config.assemble && h('button', { type: 'button', draggable: true, className: 'tccm-grip',
                'aria-label': 'Déplacer la section ' + design.name, 'aria-keyshortcuts': 'ArrowUp ArrowDown',
                title: 'Glisser ou utiliser les flèches haut et bas', onKeyDown: e => {
                    if (!['ArrowUp', 'ArrowDown'].includes(e.key)) return;
                    e.preventDefault();
                    e.stopPropagation();
                    const store = wp.data.select('core/block-editor');
                    const target = store.getBlockIndex(clientId) + (e.key === 'ArrowUp' ? -1 : 1);
                    if (target < 0 || target >= store.getBlockCount()) return;
                    const doc = e.currentTarget.ownerDocument;
                    wp.data.dispatch('core/block-editor').moveBlocksToPosition([clientId], '', '', target);
                    wp.a11y.speak(design.name + ', position ' + (target + 1));
                    requestAnimationFrame(() => doc.querySelector('[data-block="' + clientId + '"] .tccm-grip')?.focus());
                } }, '⠿');
            return h('section', props, h('div', { className: 'tccm-section-label' }, grip, design.name),
                design.component ? h(window.tccmComponentView, { design, values: attributes.values, change }) :
                    h('div', { className: 'tccm-live-parts ' + (design.layout === 'columns' ? 'tccm-live-columns' : '') },
                        design.parts.map((type, index) => h(Field, { key: index, type, value: attributes.values?.[index] || {},
                            change: value => change(index, value) }))));
        },
        save: () => null
    });

    if (config.embedded && config.assemble && window.parent !== window) {
        const blocks = () => wp.data.select('core/block-editor');
        const actions = () => wp.data.dispatch('core/block-editor');
        window.tccmWriting = {
            insert(key, index) {
                const design = config.designs[key];
                if (!design || !blocks().canInsertBlockType('tccm/section', undefined)) return;
                const selected = blocks().getSelectedBlockClientId();
                const position = index ?? (selected ? blocks().getBlockIndex(selected) + 1 : blocks().getBlockCount());
                actions().insertBlocks(wp.blocks.createBlock('tccm/section', { design }), position);
                return design.name;
            },
            move(clientId, index) {
                const old = blocks().getBlockIndex(clientId);
                if (old < 0) return;
                const to = old < index ? index - 1 : index;
                if (to !== old) actions().moveBlocksToPosition([clientId], '', '', to);
            }
        };

    }
})(window.wp, window.tccmPublications);
