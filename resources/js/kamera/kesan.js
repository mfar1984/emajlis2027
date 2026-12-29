/** Kesan "Cantik": tahap, had kelajuan dan perlindungan supaya kamera sentiasa berfungsi walaupun enjinnya gagal. */

export const PARTS = ['smoothing', 'glow', 'cheeks', 'lips', 'eyes', 'blur'];
/** Peratus bagi setiap tahap. Blur latar dipilih berasingan, kerana ia turut mengaburkan orang yang jauh. */
export const LEVELS = {
    off: { smoothing: 0, glow: 0, cheeks: 0, lips: 0, eyes: 0 },
    natural: { smoothing: 45, glow: 20, cheeks: 12, lips: 10, eyes: 20 },
    cute: { smoothing: 75, glow: 40, cheeks: 55, lips: 50, eyes: 50 },
};
/** Masa paling lama untuk mencari wajah kecil dalam satu gambar, dalam milisaat. */
const BUDGET = 900;

export function createEffects(remember, changed) {
    let engine = null, loading = null, losses = 0, state = 'idle';
    const set = (next) => { state = next; changed(next); };
    // Jika telefon kehabisan ingatan, pelayar memuat semula halaman tanpa amaran. Tanda ini tinggal, jadi kesan tidak dihidupkan sendiri lagi.
    const guard = (on) => remember.set('kesan-berjalan', on);
    const crashed = remember.get('kesan-berjalan') === true;
    guard(false);
    addEventListener('pagehide', () => guard(false));

    const fail = (error) => {
        console.warn('Kesan kamera dimatikan:', error);
        try { engine?.close(); } catch { /* Sudah ditutup */ }
        engine = loading = null;
        guard(false);
        set('failed');
    };
    const lost = () => {
        // iPhone membuang WebGL apabila tetamu bertukar aplikasi. Bina semula, tetapi jangan berulang tanpa henti.
        engine = loading = null;
        losses++;
        set(losses > 3 ? 'failed' : 'idle');
    };
    const scale = (look) => Object.fromEntries(PARTS.map((part) => [part, (look[part] ?? 0) / 100]));
    const wants = (look) => ({ face: PARTS.some((part) => part !== 'blur' && look[part] > 0), blur: look.blur });
    const active = (look) => PARTS.some((part) => look[part] > 0);

    return {
        crashed, active,
        get state() { return state; },
        /** Muatkan enjin sekali sahaja. Kamera boleh dipakai sementara menunggu. */
        async prepare(look) {
            if (! active(look) || state === 'failed') return;
            try {
                if (! engine) {
                    guard(true);
                    set('loading');
                    const mine = loading ??= import('./enjin').then(({ createEngine }) => createEngine(lost));
                    const made = await mine;
                    if (mine !== loading) return;
                    engine = made;
                }
                await engine.ready(look);
                if (state !== 'ready') set('ready');
                guard(false);
            } catch (error) {
                fail(error);
            }
        },
        /** Cuba semula selepas gagal, hanya apabila tetamu memilih kesan sendiri. */
        retry() { if (state === 'failed') { losses = 0; set('idle'); } },

        /** Lukis pratonton pada `screen` sehingga `alive()` palsu. `shown(true)` apabila bingkai pertama siap. */
        watch(video, screen, { alive, look, shown, slow }) {
            const pen = screen.getContext('2d'), costs = [];
            let kept = null, frame = 0, began = 0, visible = false;
            const show = (next) => { if (next !== visible) shown(visible = next); };
            const step = () => {
                if (! alive()) return show(false);
                requestAnimationFrame(step);
                const now = look();
                // Gambar sedang diproses: biarkan bingkai terakhir di skrin.
                if (! now) return;
                if (! engine || state !== 'ready' || ! active(now) || document.hidden || ! video.videoWidth) return show(false);
                const start = performance.now();
                // Telefon berskrin 120 Hz tidak perlu melukis lebih kerap daripada kamera.
                if (start - began < 30) return;
                began = start;
                try {
                    const fit = Math.min(1, 960 / Math.max(video.videoWidth, video.videoHeight));
                    const width = Math.round(video.videoWidth * fit), height = Math.round(video.videoHeight * fit), need = wants(now);
                    const found = engine.watch(video, width, height, need, need.face && frame++ % 2 ? kept : null);
                    kept = need.face ? found : null;
                    if (screen.width !== width || screen.height !== height) Object.assign(screen, { width, height });
                    pen.drawImage(engine.draw(video, width, height, found, scale(now)), 0, 0);
                    show(true);
                } catch (error) {
                    fail(error);
                    return;
                }
                costs.push(performance.now() - start);
                // Beberapa bingkai pertama sentiasa lambat, jadi ia tidak dikira.
                if (costs.length === 20) {
                    const middle = costs.slice(6).sort((a, b) => a - b)[7];
                    costs.length = 6;
                    if (middle > 150) {
                        show(false);
                        slow();
                    }
                }
            };
            step();
        },

        /** Gambar penuh dengan kesan, atau null jika tiada apa-apa yang berubah atau enjin tidak bersedia. */
        async apply(photo, look) {
            if (! engine || state !== 'ready' || ! active(look)) return null;
            guard(true);
            try {
                const found = await engine.study(photo, photo.width, photo.height, wants(look), BUDGET);
                return engine && (found.faces || (found.person && found.sure > 0)) ? engine.draw(photo, photo.width, photo.height, found, scale(look)) : null;
            } catch (error) {
                fail(error);
                return null;
            } finally {
                guard(false);
            }
        },
    };
}
