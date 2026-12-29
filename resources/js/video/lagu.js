/** Lagu video: dibuka, dipotong mengikut panjang video, dan rentaknya dicari. */
const RATE = 48000;
const FADE_OUT = 2.6;

export async function open(url) {
    const reply = await fetch(url);
    if (! reply.ok) throw new Error(`lagu ${reply.status}`);
    const song = await new OfflineAudioContext(2, 1, RATE).decodeAudioData(await reply.arrayBuffer());
    return { song, start: silence(song), beat: null };
}

/** Kesunyian di permulaan fail dilangkau, paling banyak lima saat. */
function silence(song) {
    const wave = song.getChannelData(0), most = Math.min(wave.length, song.sampleRate * 5);
    let at = 0;
    while (at < most && Math.abs(wave[at]) < .01) at++;
    return at < most ? Math.max(0, at / song.sampleRate - .05) : 0;
}

/**
 * Tempoh dan mula rentak, atau null jika lagu itu tiada rentak yang jelas. Masa dikira dari saat pertama video.
 */
export function beat({ song, start }) {
    const wave = song.getChannelData(0), hop = Math.round(song.sampleRate / 100), first = Math.round(start * song.sampleRate);
    const count = Math.min(9000, Math.floor((wave.length - first) / hop));
    if (count < 1000) return null;
    const power = Float32Array.from({ length: count }, (_, i) => {
        let sum = 0;
        for (let j = first + i * hop, end = j + hop; j < end; j += 4) sum += wave[j] * wave[j];
        return Math.log(1e-4 + sum);
    });
    const hits = power.map((each, i) => (i ? Math.max(0, each - power[i - 1]) : 0));
    const mean = hits.reduce((a, b) => a + b, 0) / count;
    const flat = hits.map((each) => each - mean);
    const match = (lag) => { let sum = 0; for (let i = lag; i < count; i++) sum += flat[i] * flat[i - lag]; return sum / (count - lag); };
    const self = match(0);
    let lag = 0, top = 0;
    for (let each = 40; each <= 100; each++) {
        const value = match(each) + match(each * 2) / 2;
        if (value > top) [lag, top] = [each, value];
    }
    if (! self || top / self < .12) return null;
    // Perhalusi dengan rentak yang jauh, supaya pertukaran tidak lari pada hujung video.
    let period = lag, best = -Infinity;
    for (let fine = lag - .6; fine <= lag + .6; fine += .02) {
        const value = [8, 16, 32].reduce((sum, times) => sum + match(Math.round(fine * times)), 0);
        if (value > best) [period, best] = [fine, value];
    }
    let phase = 0, most = -1;
    for (let from = 0; from < Math.floor(period); from++) {
        let sum = 0;
        for (let at = from; at < count; at += period) sum += hits[Math.round(at)] ?? 0;
        if (sum > most) [phase, most] = [from, sum];
    }
    return { period: period / 100, phase: phase / 100 };
}

/** Lagu sepanjang video, diulang jika terlalu pendek, dan perlahan-lahan hilang pada penghujungnya. */
export function mix({ song, start }, length) {
    const room = new OfflineAudioContext(2, Math.ceil(length * RATE), RATE), source = room.createBufferSource(), volume = room.createGain();
    source.buffer = song;
    source.loop = song.duration - start < length;
    source.loopStart = start;
    volume.gain.setValueAtTime(0, 0);
    volume.gain.linearRampToValueAtTime(.95, .12);
    volume.gain.setValueAtTime(.95, Math.max(.12, length - FADE_OUT));
    volume.gain.linearRampToValueAtTime(0, length);
    source.connect(volume).connect(room.destination);
    source.start(0, start);
    return room.startRendering();
}
