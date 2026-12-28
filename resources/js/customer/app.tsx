import { createInertiaApp, router } from '@inertiajs/react';
import { showToast } from '../admin/ui';

/* Halaman susun meja pelanggan. Bahagian lain dashboard ialah Blade; pelannya dikongsi dengan panel admin. */
createInertiaApp({
    pages: { path: './pages', extension: '.tsx' },
    progress: { color: '#b0522f' },
    strictMode: true,
});

router.on('flash', ({ detail }) => {
    if (detail.flash.done) showToast(`toast.${detail.flash.done}`);
});

router.on('networkError', () => {
    showToast('errors.network');
});
