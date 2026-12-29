import { esc } from './gaya';

/* Bar kawalan dan panel tetapan. Fail ini melukis sahaja; skrin.js menyimpan nilai dan bertindak. */
const ICONS = {
    prev: '<path d="M18 5v14L8 12zM6 5v14"/>', next: '<path d="M6 5v14l10-7zM18 5v14"/>', pause: '<path d="M9 5v14M15 5v14"/>', play: '<path d="M8 5v14l11-7z"/>',
    sound: '<path d="M4 9v6h4l5 4V5L8 9zM17 9l5 6M22 9l-5 6"/>', mute: '<path d="M4 9v6h4l5 4V5L8 9zM17 9a4 4 0 010 6M19.5 6.5a8 8 0 010 11"/>',
    full: '<path d="M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5"/>', exit: '<path d="M4 9h5V4M20 9h-5V4M4 15h5v5M20 15h-5v5"/>', set: '<path d="M4 7h9M19 7h1M4 17h1M11 17h9"/><circle cx="16" cy="7" r="2.6"/><circle cx="8" cy="17" r="2.6"/>',
};
const icon = (name) => `<svg viewBox="0 0 24 24" aria-hidden="true">${ICONS[name]}</svg>`;

/** Ikon bunyi menunjukkan keadaan sekarang; perkataannya menunjukkan apa yang berlaku apabila ditekan. */
export const bar = (t, { empty, playing, loud, full, canFull }) => {
    const button = (act, key, word = true) => `<button type="button" data-do="${act}" aria-label="${esc(t(key))}">${icon(key)}${word && ! empty ? `<span>${esc(t(key))}</span>` : ''}</button>`;
    return (empty ? '' : button('prev', 'prev', false)
        + `<button type="button" class="sk-main" data-do="play" aria-label="${esc(t(playing ? 'pause' : 'play'))}">${icon(playing ? 'pause' : 'play')}</button>`
        + button('next', 'next', false))
        + (canFull ? `<button type="button" data-do="full" aria-keyshortcuts="F" aria-label="${esc(t(full ? 'exit' : 'full'))}">${icon(full ? 'exit' : 'full')}<span>${esc(t(full ? 'exit' : 'full'))}</span></button>` : '')
        + button('mute', loud ? 'mute' : 'sound') + button('set', 'set');
};

export const TABS = [['gaya', 'g.style'], ['papar', 'g.show'], ['muzik', 'g.music'], ['kod', 'g.qr'], ['bahasa', 'g.lang']];

export const panel = (t, { S, setup, style, bg, tab, song, own, empty, sample }) => {
    const flip = (key, title, about) => `<label class="sk-baris"><span>${esc(t(title))}<small>${esc(t(about))}</small></span><input class="sk-suis" type="checkbox" role="switch" id="s-${key}" data-key="${key}" ${S[key] ? 'checked' : ''}></label>`;
    const choice = (attr, value, on, label) => `<button type="button" data-${attr}="${value}" aria-pressed="${on}">${esc(label)}</button>`;
    const parts = {
        gaya: () => ['lampu', 'songket', 'album'].map((key) => `<button type="button" class="sk-gaya" data-style="${key}" aria-pressed="${key === style}">${document.getElementById(`mini-${key}`).innerHTML}<span>${esc(t(key))}<small>${esc(t(`${key}.about`))}</small></span></button>`).join('')
            + (empty || sample ? `<button type="button" data-do="sample">${esc(t(sample ? 'sample.off' : 'sample.on'))}</button>` : ''),
        papar: () => `<div class="sk-baris"><span>${esc(t('bg'))}</span><div class="sk-bahagi">${['cerah', 'gelap', ...setup.design ? ['kad'] : []].map((key) => choice('bg', key, key === bg, t(`bg.${key}`))).join('')}</div></div>
            <label><span class="sk-baris"><span>${esc(t('secs'))}<small>${esc(t('secs.about'))}</small></span><output id="o-secs">${esc(t('seconds').replace(':n', S.secs))}</output></span><input type="range" id="s-secs" data-key="secs" min="3" max="20" value="${S.secs}"></label>
            ${flip('cap', 'cap', 'cap.about')}${flip('wish', 'wishes', 'wishes.about')}${flip('move', 'move', 'move.about')}`,
        muzik: () => `<label>${esc(t('song'))}<select id="s-song" data-key="song"><option value="">${esc(t('song.none'))}</option>${own ? `<option value="own" ${song === 'own' ? 'selected' : ''}>${esc(own)}</option>` : ''}${setup.songs.map((each) => `<option value="${each.id}" ${String(each.id) === song ? 'selected' : ''}>${esc(each.title)}</option>`).join('')}</select></label>
            <label class="sk-fail">${esc(t('song.own'))}<input type="file" id="s-own" data-file="own" accept="audio/*"></label><small>${esc(t('song.own.about'))}</small>
            <label>${esc(t('volume'))}<input type="range" id="s-vol" data-key="vol" min="0" max="100" value="${S.vol}"></label>`,
        kod: () => `${flip('qr', 'qr', 'qr.about')}<div class="sk-baris"><span>${esc(t('size'))}</span><div class="sk-baris"><button type="button" data-size="-1" aria-label="${esc(t('smaller'))}">−</button><output>${S.size}</output><button type="button" data-size="1" aria-label="${esc(t('bigger'))}">+</button></div></div>
            <label>${esc(t('line'))}<input type="text" id="s-line" data-key="line" maxlength="60" value="${esc(S.line)}" placeholder="${esc(t('scan'))}"></label><button type="button" data-do="back">${esc(t('back'))}</button>`,
        bahasa: () => `<div class="sk-bahagi">${Object.entries(setup.langs).map(([key, name]) => choice('lang', key, key === S.lang, name)).join('')}</div>
            ${S.logo ? `<button type="button" data-do="nologo">${esc(t('logo.off'))}</button>` : `<label class="sk-fail">${esc(t('logo'))}<input type="file" id="s-logo" data-file="logo" accept="image/png,image/jpeg,image/webp"></label>`}<small>${esc(t('logo.about'))}</small>`,
    };
    return `<header><div><h2>${esc(t('set'))}</h2><p>${esc(t('set.about'))}</p></div><button type="button" data-do="set">${esc(t('close'))}</button></header>
        <div class="sk-tab">${TABS.map(([key, title]) => choice('tab', key, key === tab, t(title))).join('')}</div>
        <div class="sk-isi">${TABS.map(([key, title]) => `<section class="${key === tab ? 'sk-buka' : ''}"><h3>${esc(t(title))}</h3>${parts[key]()}</section>`).join('')}</div>
        <footer><button type="button" data-do="reset">${esc(t('reset'))}</button></footer>`;
};
