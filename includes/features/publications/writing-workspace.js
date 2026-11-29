(() => {
    'use strict';
    function mount() {
        const host = document.querySelector('.tccm-writing-palette');
        if (!host) return;
        const cards = [...host.querySelectorAll('[data-section]')];
        if (!cards.length) return;
        const mime = 'application/x-tccm-section';
        const documents = new WeakSet();
        const status = host.querySelector('[data-writing-status]');
        let indicator;
        const clear = () => { indicator?.remove(); indicator = null; };
        const editor = () => window.tccmWriting;
        function add(key, index) {
            const name = editor()?.insert(key, index);
            if (name) status.textContent = name + ' ajouté à l’article.';
        }
        for (const card of cards) {
            card.addEventListener('click', () => add(card.dataset.section));
            card.addEventListener('dragstart', event => {
                event.dataTransfer.setData(mime, JSON.stringify({ key: card.dataset.section }));
                event.dataTransfer.effectAllowed = 'copy';
            });
            card.addEventListener('dragend', clear);
        }
        function listen(doc) {
            if (!doc || documents.has(doc)) return;
            documents.add(doc);
            doc.addEventListener('dragstart', event => {
                const grip = event.target.closest?.('.tccm-grip');
                const clientId = grip?.closest('[data-block]')?.dataset.block;
                if (!clientId) return;
                event.dataTransfer.setData(mime, JSON.stringify({ clientId }));
                event.dataTransfer.effectAllowed = 'move';
                event.stopPropagation();
            }, true);
            function nested() {
                for (const child of doc.querySelectorAll('iframe[name="editor-canvas"]')) listen(child.contentDocument);
            }
            nested();
            doc.addEventListener('load', event => {
                if (event.target.matches?.('iframe[name="editor-canvas"]')) listen(event.target.contentDocument);
            }, true);
            function destination(event) {
                const rows = [...doc.querySelectorAll('[data-block][data-type="tccm/section"]')];
                let index = rows.findIndex(row => event.clientY < row.getBoundingClientRect().top + row.offsetHeight / 2);
                if (index === -1) index = rows.length;
                return { index, row: rows[index] || rows.at(-1), end: index === rows.length };
            }
            function handle(event) {
                if (!event.dataTransfer.types.includes(mime) ||
                    !event.target.closest?.('.block-editor-block-list__layout, .editor-styles-wrapper')) return;
                event.preventDefault();
                event.stopPropagation();
                const { index, row, end } = destination(event);
                if (event.type === 'drop') {
                    clear();
                    let item;
                    try { item = JSON.parse(event.dataTransfer.getData(mime)); } catch { return; }
                    if (item.key) add(item.key, index);
                    else if (item.clientId) editor()?.move(item.clientId, index);
                    return;
                }
                if (!row) return;
                if (!indicator || indicator.ownerDocument !== doc) {
                    clear();
                    indicator = doc.createElement('div');
                    indicator.className = 'tccm-drop-indicator';
                    doc.body.append(indicator);
                }
                const rect = row.getBoundingClientRect();
                Object.assign(indicator.style, { left: rect.left + 'px', top: (end ? rect.bottom : rect.top) + 'px', width: rect.width + 'px' });
            }
            doc.addEventListener('dragover', handle, true);
            doc.addEventListener('drop', handle, true);
            doc.addEventListener('dragend', clear, true);
            doc.addEventListener('dragleave', e => { if (!e.relatedTarget) clear(); }, true);
        }
        function ready() {
            if (!editor() || !wp.data.select('core/editor')?.getCurrentPostId()) return;
            host.hidden = false;
            document.body.classList.add('tccm-with-palette');
            listen(document);
            for (const card of cards) card.disabled = false;
            return true;
        }
        if (!ready()) {
            const unsubscribe = wp.data.subscribe(() => { if (ready()) unsubscribe(); });
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount, {once:true});
    else mount();
})();