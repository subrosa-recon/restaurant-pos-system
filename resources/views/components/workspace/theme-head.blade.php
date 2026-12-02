<meta name="theme-color" content="#f5f7f6">
<script>
    (() => {
        const root = document.documentElement;
        if (root.hasAttribute('data-theme')) return;

        const key = 'restaurant.appearance';
        const query = window.matchMedia('(prefers-color-scheme: dark)');
        const normalize = value => value === 'light' || value === 'dark' ? value : 'system';
        let storage;
        let preference = 'system';
        try {
            storage = window.localStorage;
            preference = normalize(storage.getItem(key));
        } catch {}

        const currentTheme = () => preference === 'dark' || (preference === 'system' && query.matches) ? 'dark' : 'light';
        const applyTheme = () => {
            const theme = currentTheme();
            if (root.dataset.theme !== theme) root.dataset.theme = theme;
            document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#111111' : '#f5f7f6');

            document.querySelectorAll('select[data-appearance]').forEach(select => {
                select.value = preference;
                select.closest('label').hidden = false;
            });
        };

        applyTheme();
        // Livewire replaces HTML attributes during navigation. Restore the palette before paint.
        new MutationObserver(() => {
            if (root.dataset.theme !== currentTheme()) applyTheme();
        }).observe(root, { attributeFilter: ['data-theme'] });
        document.addEventListener('DOMContentLoaded', applyTheme, { once: true });
        document.addEventListener('livewire:navigated', applyTheme);
        document.addEventListener('change', event => {
            if (!(event.target instanceof HTMLSelectElement) || !event.target.hasAttribute('data-appearance')) return;
            preference = normalize(event.target.value);
            try { storage?.setItem(key, preference); } catch {}
            applyTheme();
        });
        window.addEventListener('storage', event => {
            if (event.storageArea !== storage || (event.key !== key && event.key !== null)) return;
            preference = normalize(event.newValue);
            applyTheme();
        });
        query.addEventListener('change', applyTheme);
    })();
</script>
