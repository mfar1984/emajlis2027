import { calm } from './motion';

/** Kod setiap adegan 3D dimuat hanya oleh kad yang memakainya. */
const scenes = import.meta.glob('./adegan/*.js');

const licin = (t) => { t = Math.min(1, Math.max(0, t)); return t * t * (3 - 2 * t); };
const ulang = (n, each) => Array.from({ length: n }, (_, i) => each(i)).join('');
const bucu = (w, h, c, m) => `M${m + c} ${m}H${w - m - c}A${c} ${c} 0 0 0 ${w - m} ${m + c}V${h - m - c}A${c} ${c} 0 0 0 ${w - m - c} ${h - m}H${m + c}A${c} ${c} 0 0 0 ${m} ${h - m - c}V${m + c}A${c} ${c} 0 0 0 ${m + c} ${m}Z`;
const bintangN = (x, y, a, b, n) => `M${Array.from({ length: 2 * n }, (_, i) => { const q = i * Math.PI / n, s = i % 2 ? b : a; return `${(x + s * Math.cos(q)).toFixed(1)} ${(y + s * Math.sin(q)).toFixed(1)}`; }).join('L')}Z`;

/** Rawak yang sama setiap kali, supaya susunan hiasan tidak berubah. */
const rawak = () => {
    let seed = 7;
    return (a, b) => { seed = seed * 16807 % 2147483647; return a + (b - a) * seed / 2147483647; };
};

/**
 * Adegan 3D di belakang kad. Kamera masuk melalui pintu apabila kad dibuka, bergerak bersama isi yang digulung, dan keluar semula di hujungnya.
 * Setiap fail dalam resources/js/adegan memulangkan { panel, kamera, alas?, buang? }.
 */
export default () => ({
    stop: null,
    async init() {
        const root = this.$root;
        const screen = root.closest('.kad-screen');
        const box = screen.closest('[data-bukaan]');
        const paper = screen.querySelector('.kad-paper');
        const over = new AbortController();
        this.stop = over;

        // Pintu adegan sudah terbuka di belakang bukaan lain yang dipilih oleh tuan rumah.
        const state = { open: root.dataset.buka === 'true', now: true };
        const sync = () => {
            const open = screen.dataset.open === 'true' || box.dataset.bukaan !== 'adegan';
            if (open === state.open) return;
            state.open = open;
            state.now = screen.classList.contains('kad-terus');
            root.dataset.buka = open;
        };
        const doors = new MutationObserver(sync);
        doors.observe(screen, { attributeFilter: ['data-open'] });
        doors.observe(box, { attributeFilter: ['data-bukaan'] });
        over.signal.addEventListener('abort', () => doors.disconnect());
        this.$nextTick(sync);

        const make = scenes[`./adegan/${root.dataset.adegan}.js`];
        if (! make) return;
        const { default: build } = await make();
        if (over.signal.aborted) return;

        const pentas = root.querySelector('.adegan-pentas');
        const still = calm();
        const scene = build({
            pentas, licin, ulang, bucu, bintangN, calm: still, r: rawak(),
            $: (id) => pentas.querySelector(`[data-id="${id}"]`),
            lapis: (name) => pentas.querySelector(`.${name}`),
            g: (name) => `${root.dataset.folder}/${name}.webp?v=${root.dataset.versi}`,
            /** Kemajuan bukaan 0 hingga 1. Ia menutup dengan cepat, dan melompat apabila kad tidak perlu dibuka semula. */
            keadaan: (at, gone, seconds) => (still || state.now ? Number(state.open) : Math.min(1, Math.max(0, at + (state.open ? gone / seconds : -gone / .7)))),
        });

        this.fit(paper, over.signal);
        this.frame(paper, scene, over.signal);
        this.film(root, paper, scene, state, still, over.signal);
    },
    destroy() {
        this.stop?.abort();
    },
    /** Nama yang panjang dikecilkan sehingga setiap perkataannya muat dalam pintu adegan, tanpa terpotong di tengah. */
    fit(paper, signal) {
        const fit = () => paper.querySelectorAll('.kad-words').forEach((words) => {
            const name = words.querySelector('h3');
            let size = 1;
            const over = () => {
                name.style.setProperty('--padan', size);
                const wide = [...name.children].some((line) => { line.style.width = 'min-content'; const width = line.offsetWidth; line.style.width = ''; return width > words.clientWidth; });
                return wide || [...words.children].reduce((sum, part) => sum + part.offsetHeight, 0) > words.clientHeight * .96;
            };
            while (over() && size > .5) size = Math.round((size - .05) * 100) / 100;
        });
        const size = new ResizeObserver(fit);
        size.observe(paper);
        const text = new MutationObserver(fit);
        paper.querySelectorAll('.kad-words h3').forEach((name) => text.observe(name, { childList: true, subtree: true, characterData: true }));
        document.fonts.ready.then(() => signal.aborted || fit());
        document.fonts.addEventListener('loadingdone', fit, { signal });
        signal.addEventListener('abort', () => [size, text].forEach((watcher) => watcher.disconnect()));
    },
    /** Bingkai di sekeliling setiap bahagian kad, dilukis semula apabila saiznya berubah. */
    frame(paper, scene, signal) {
        const size = new ResizeObserver((entries) => entries.forEach(({ target }) => { target.querySelector(':scope > .adegan-bingkai').innerHTML = scene.panel(target.offsetWidth, target.offsetHeight); }));
        const seen = new IntersectionObserver((entries) => entries.forEach((entry) => entry.isIntersecting && entry.target.classList.add('nampak')), { root: paper, rootMargin: '0px 0px -12% 0px' });
        const dress = () => paper.querySelectorAll('section, .adegan-tamat').forEach((part) => {
            if (part.matches('.adegan-tamat')) return void seen.observe(part);
            if (part.querySelector(':scope > .adegan-bingkai')) return;
            const frame = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            frame.setAttribute('class', 'adegan-bingkai');
            frame.setAttribute('aria-hidden', 'true');
            part.prepend(frame);
            if (scene.alas) part.prepend(Object.assign(document.createElement('div'), { className: 'adegan-alas' }));
            size.observe(part);
            seen.observe(part);
        });
        dress();
        paper.classList.add('berbingkai');
        // Studio mengganti bahagian kad semasa tuan rumah menaip.
        const fresh = new MutationObserver(dress);
        fresh.observe(paper, { childList: true, subtree: true });
        signal.addEventListener('abort', () => {
            [size, seen, fresh].forEach((watcher) => watcher.disconnect());
            paper.classList.remove('berbingkai');
            paper.querySelectorAll('.adegan-bingkai, .adegan-alas').forEach((part) => part.remove());
        });
    },
    /** Satu gelung bagi seluruh adegan. Ia berhenti apabila kad tidak kelihatan. */
    film(root, paper, scene, state, still, signal) {
        let at = paper.scrollTop, frame = 0;
        const draw = (now) => {
            const height = paper.clientHeight || 1;
            const end = Math.max(0, paper.scrollHeight - height);
            const wanted = paper.scrollTop;
            at += (wanted - at) * (still ? 1 : .14);
            if (Math.abs(wanted - at) < .1) at = wanted;
            scene.kamera({ masuk: licin(Math.min(at, end - at) / height / 1.05), jalan: end ? at / end : 0, skrin: at / height, skrol: wanted, akhir: end, buka: state.open, now });
            if (state.open === false) state.now = false;
            frame = requestAnimationFrame(draw);
        };
        const watch = new IntersectionObserver(([entry]) => {
            root.toggleAttribute('data-diam', ! entry.isIntersecting);
            cancelAnimationFrame(frame);
            if (entry.isIntersecting) frame = requestAnimationFrame(draw);
        });
        watch.observe(root);
        signal.addEventListener('abort', () => {
            watch.disconnect();
            cancelAnimationFrame(frame);
            scene.buang?.();
        });
    },
});
