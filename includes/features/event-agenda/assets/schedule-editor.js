(() => {
    wp.apiFetch.use((options, next) => {
        if (!/\/wp\/v2\/posts\/\d+\/?(?:[?&]|$)/.test(options.path || options.url || '')
            || !['POST', 'PUT', 'PATCH'].includes(String(options.method || '').toUpperCase())
            || !options.data || typeof options.data !== 'object') return next(options);
        const box = document.getElementById('bellevue-event-enabled');
        if (!box) return next(options);
        const start = document.getElementById('bellevue-event-start');
        const end = document.getElementById('bellevue-event-end');
        if (!start || !end) return next(options);
        return next({
            ...options,
            data: {
                ...options.data,
                tccm_event_schedule: {
                    enabled: box.checked,
                    start: start.value,
                    end: end.value,
                    show_start: document.getElementById('bellevue-event-show-start-time')?.checked ?? true,
                    show_end: document.getElementById('bellevue-event-show-end-time')?.checked ?? true,
                },
            },
        });
    });
})();
