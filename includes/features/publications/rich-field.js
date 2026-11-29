(function (wp) {
    'use strict';
    const { createElement: h, useEffect, useRef, useState } = wp.element;
    const libraries = new WeakMap();
    let sequence = 0;

    function library(doc) {
        const win = doc.defaultView;
        if (win.tinymce) return Promise.resolve(win.tinymce);
        if (!libraries.has(doc)) {
            libraries.set(doc, new Promise((resolve, reject) => {
                const script = doc.createElement('script');
                script.src = window.tccmPublications.tinymce;
                script.onload = () => resolve(win.tinymce);
                script.onerror = () => { libraries.delete(doc); reject(new Error('TinyMCE')); };
                doc.head.appendChild(script);
            }));
        }
        return libraries.get(doc);
    }

    window.tccmRichField = function RichField({ label, value, onChange }) {
        const target = useRef(null);
        const active = useRef(null);
        const latest = useRef(null);
        const toolbar = useRef(null);
        const last = useRef(null);
        const normalized = useRef('');
        const [error, setError] = useState(false);
        const [attempt, retry] = useState(0);
        latest.current = { value, onChange };

        useEffect(() => {
            const node = target.current;
            const doc = node.ownerDocument;
            let disposed = false;
            let editor;
            const id = 'tccm-rich-' + (++sequence);
            node.id = id;
            toolbar.current.id = id + '-tools';
            setError(false);
            library(doc).then(tiny => {
                if (disposed) return;
                const { mceLocale, mceStrings } = window.tccmPublications;
                tiny.addI18n(mceLocale, mceStrings);
                tiny.ScriptLoader.markDone(tiny.baseURL + '/langs/' + mceLocale + '.js');
                return tiny.init({
                    target: node, inline: true, fixed_toolbar_container: '#' + id + '-tools',
                    language: mceLocale, theme: 'modern', skin: 'lightgray', plugins: 'lists link paste',
                    toolbar: 'bold italic | bullist numlist | link unlink', menubar: false, statusbar: false,
                    branding: false, convert_urls: false, relative_urls: false, link_target_list: false,
                    link_title: false, forced_root_block: 'p', valid_elements: 'p,br,strong/b,em/i,a[href],ul,ol,li',
                    setup(instance) {
                        editor = instance;
                        instance.on('init', () => {
                            if (disposed) { instance.remove(); return; }
                            instance.setContent(latest.current.value || '');
                            normalized.current = instance.getContent();
                            last.current = latest.current.value;
                            active.current = instance;
                        });
                        instance.on('input change undo redo', () => {
                            if (disposed || active.current !== instance) return;
                            const html = instance.getContent();
                            if (html === normalized.current) return;
                            normalized.current = html;
                            last.current = html;
                            latest.current.onChange(html);
                        });
                    }
                });
            }).catch(() => { if (!disposed) setError(true); });
            return () => {
                disposed = true;
                active.current = null;
                if (editor) editor.remove();
            };
        }, [attempt]);

        useEffect(() => {
            if (active.current && value !== last.current) {
                active.current.setContent(value || '');
                normalized.current = active.current.getContent();
                last.current = value;
            }
        }, [value]);

        return h('div', { className: 'tccm-rich-field' },
            h('div', { ref: toolbar }),
            h('div', { ref: target, className: 'tccm-pub-prose', role: 'textbox', 'aria-label': label,
                'aria-multiline': true, 'data-placeholder': 'Rédigez votre texte…' }),
            error && h('button', { type: 'button', onClick: () => retry(attempt + 1) }, 'Recharger l’éditeur de texte'));
    };
})(window.wp);
