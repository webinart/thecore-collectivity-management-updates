(function (wp) {
    'use strict';
    const { createElement: h, useEffect, useRef, useState } = wp.element;
    const { Button, TextControl, TextareaControl } = wp.components;
    const { MediaUpload, MediaUploadCheck } = wp.blockEditor;

    function ComponentImage({ field, value, onChange, first }) {
        const image = wp.data.useSelect(select => value ? select('core').getMedia(value) : null, [value]);
        const src = image?.media_details?.sizes?.medium?.source_url || image?.source_url;
        return h(MediaUploadCheck, null, h(MediaUpload, {
            allowedTypes: ['image'], value, onSelect: media => onChange(media.id),
            render: ({ open }) => h('button', { type: 'button', className: 'tccm-pick-image', autoFocus: first,
                onClick: open, 'aria-label': (value ? 'Remplacer la photo · ' : 'Choisir une photo · ') + field.label },
                src ? h('img', { src, alt: image.alt_text || '' }) : h('span', null, field.label))
        }));
    }

    window.tccmComponentView = function ComponentView({ design, values, change, part, onEdit }) {
        const config = window.tccmPublications;
        const fields = config.fields[design.component] || {};
        const keys = Object.keys(fields);
        const [content, setContent] = useState('');
        const [error, setError] = useState('');
        const [editing, setEditing] = useState([]);
        const [attempt, retry] = useState(0);
        const frame = useRef(null);
        const observer = useRef(null);
        const signature = JSON.stringify(values || {});
        useEffect(() => {
            const controller = new AbortController();
            const timer = setTimeout(async () => {
                try {
                    const body = new URLSearchParams({ action: 'tccm_publication_preview', article: config.article,
                        component: design.component || 0, part: part || '', nonce: config.nonce, values: signature });
                    const response = await fetch(config.ajax, { method: 'POST', body, signal: controller.signal });
                    if (!response.ok) throw new Error();
                    const json = await response.json();
                    if (!json.success) throw new Error();
                    const policy = "script-src 'none'; frame-src 'none'; object-src 'none'; form-action 'none'; base-uri 'none'";
                    const style = 'html,body{margin:0;padding:0;background:transparent}main{display:flow-root}img{max-width:100%}[data-editable]{cursor:pointer}[data-editable]:hover,[data-editable]:focus-visible{outline:2px solid #167370;outline-offset:-2px}';
                    setContent('<!doctype html><html lang="fr"><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="'+policy+'">'+json.data.styles+'<style>'+style+'</style><body><main>'+json.data.html+'</main></body></html>');
                    setError('');
                } catch (e) {
                    if (!controller.signal.aborted) setError('L’aperçu de cette section est indisponible.');
                }
            }, 180);
            return () => { clearTimeout(timer); controller.abort(); };
        }, [signature, design.component, part, attempt]);
        useEffect(() => () => observer.current?.disconnect(), []);

        function connect() {
            const node = frame.current;
            const doc = node?.contentDocument;
            const main = doc?.querySelector('main');
            if (!main) return;
            observer.current?.disconnect();
            const fit = () => { node.style.height = Math.ceil(Math.max(48, main.getBoundingClientRect().height)) + 'px'; };
            fit();
            observer.current = new ResizeObserver(fit);
            observer.current.observe(main);
            for (const key of keys) {
                const id = CSS.escape(fields[key].element || '');
                if (!id) continue;
                for (const el of main.querySelectorAll('[data-interaction-id="'+id+'"],[data-id="'+id+'"],.elementor-element-'+id+',.e-'+id+', [data-tccm-element="'+id+'"]')) {
                    el.dataset.editable = [el.dataset.editable, key].filter(Boolean).join(' ');
                    el.tabIndex = 0;
                    el.setAttribute('aria-label','Modifier '+el.dataset.editable.split(' ').map(k => fields[k].label).join(', '));
                }
            }
            function activate(e) {
                const el = e.target.closest('[data-editable]');
                if (e.type === 'keydown' && (!el || !['Enter',' '].includes(e.key))) return;
                e.preventDefault();
                if (onEdit) onEdit();
                else if (el) setEditing(el.dataset.editable.split(' '));
                else if (keys.length) setEditing(keys);
            }
            doc.addEventListener('click', activate);
            doc.addEventListener('keydown', activate);
        }

        return h('div', { className: 'tccm-live-component' },
            content && h('iframe', { ref: frame, sandbox: 'allow-same-origin', title: design.name, srcDoc: content, onLoad: connect }),
            !content && !error && h('p', { role: 'status' }, 'Chargement de la section…'),
            error && h('p', { role: 'alert' }, error, ' ', h(Button, { onClick: () => retry(attempt + 1) }, 'Réessayer')),
            onEdit && h(Button, { className: 'tccm-edit-fields', onClick: onEdit }, 'Modifier ' + ({gallery:'les photos',file:'le document',video:'la vidéo'})[part]),
            keys.length > 0 && !editing.length && h(Button, { className: 'tccm-edit-fields', onClick: () => setEditing(keys) }, 'Modifier les contenus'),
            editing.length > 0 && h('div', { className: 'tccm-property-panel' },
                editing.map((key, i) => {
                    const field = fields[key];
                    if (!field) return null;
                    if (field.type === 'image') return h(ComponentImage, { key, field, first: i === 0,
                        value: values?.[key] ?? field.imageId, onChange: id => change(key, id) });
                    if (field.rich) return h(window.tccmRichField, { key, label: field.label,
                        value: values?.[key] ?? field.default, onChange: html => change(key, html) });
                    return h(field.single ? TextControl : TextareaControl, { key, label: field.label,
                        ...(field.type === 'url' ? { type: 'url' } : {}),
                        autoFocus: i === 0, value: values?.[key] ?? field.default, onChange: v => change(key, v) });
                }),
                h(Button, { variant: 'secondary', onClick: () => setEditing([]) }, 'Terminé')));
    };
})(window.wp);