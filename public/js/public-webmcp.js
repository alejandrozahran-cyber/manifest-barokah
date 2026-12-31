(() => {
    'use strict';
    const context = navigator.modelContext;
    // Unsupported browsers retain the visible contact and navigation links.
    if (!context || typeof context.registerTool !== 'function') return;
    const element = document.getElementById('public-site-info');
    if (!element) return;
    try {
        const info = JSON.parse(element.textContent);
        const registered = context.registerTool({
            name: 'public_site_info',
            description: 'Mengembalikan kontak dan tautan halaman publik Barokah Manifest. Hanya baca; tanpa data admin atau peserta.',
            inputSchema: { type: 'object', properties: {}, additionalProperties: false },
            annotations: { readOnlyHint: true },
            execute: async (input = {}) => {
                if (!input || typeof input !== 'object' || Array.isArray(input) || Object.keys(input).length) {
                    throw new Error('Alat ini tidak menerima parameter.');
                }
                return { content: [{ type: 'text', text: JSON.stringify(info) }] };
            }
        });
        if (registered && typeof registered.catch === 'function') registered.catch(() => {});
    } catch (_) {
        // An unavailable/experimental API must not interfere with login.
    }
})();
