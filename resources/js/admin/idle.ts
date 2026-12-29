const CHECK_EVERY = 60_000;

/**
 * Halaman yang ditinggalkan terbuka turut dikeluarkan, bukan hanya apabila butang seterusnya ditekan.
 * Menaip dan mengklik dilaporkan sebagai penggunaan, supaya borang panjang tidak terputus. Pelayan yang memutuskan.
 * Dipakai oleh panel dan oleh Studio kad yang dibuka staf. Memulangkan fungsi untuk berhenti.
 */
export function watchIdle() {
    let used = false;
    let soon: number | undefined;
    const mark = () => {
        used = true;
    };
    const check = async () => {
        const report = used;
        used = false;

        const reply = await fetch(report ? '/active?used=1' : '/active', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => null);

        if (reply?.status === 401) window.location.assign('/login');
        if (!reply?.ok) {
            used ||= report;

            return;
        }

        const { left } = (await reply.json()) as { left: number };
        window.clearTimeout(soon);
        if (left * 1000 < CHECK_EVERY) soon = window.setTimeout(check, left * 1000 + 500);
    };
    const wake = () => {
        if (document.visibilityState === 'visible') void check();
    };
    const timer = window.setInterval(check, CHECK_EVERY);
    const signs = ['pointerdown', 'keydown', 'wheel', 'touchmove'];

    signs.forEach((sign) => window.addEventListener(sign, mark, { passive: true }));
    document.addEventListener('visibilitychange', wake);

    return () => {
        window.clearInterval(timer);
        window.clearTimeout(soon);
        signs.forEach((sign) => window.removeEventListener(sign, mark));
        document.removeEventListener('visibilitychange', wake);
    };
}
