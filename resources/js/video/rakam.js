/**
 * Bina fail MP4 dalam pelayar dengan WebCodecs, tanpa pelayan. Fail ini dimuat hanya apabila tuan rumah menekan simpan.
 * Pengekod suara tambahan (WASM) hanya dipakai oleh pelayar yang tiada AAC sendiri, contohnya Safari sebelum 26 dan Firefox.
 */
import { AudioBufferSource, BufferTarget, canEncodeAudio, canEncodeVideo, CanvasSource, Mp4OutputFormat, Output } from 'mediabunny';
import { SIZES } from './lukis';

const FPS = 30;
/** Kira-kira 40 MB seminit: masih boleh dihantar melalui WhatsApp. */
const SHARP = [[1, 5_500_000], [2 / 3, 3_000_000]];
const SOUND = { codec: 'aac', bitrate: 160_000 };

/** Seperti setTimeout(0), tetapi tidak diperlahankan apabila tab ini berada di belakang. */
const rest = () => new Promise((go) => {
    const { port1, port2 } = new MessageChannel();
    port1.onmessage = () => { port1.close(); go(); };
    port2.postMessage(0);
});

/** Skala paling besar yang mampu dibina oleh peranti ini, atau null jika ia langsung tidak boleh. */
export async function able(shape) {
    if (typeof VideoEncoder === 'undefined') return null;
    const [w, h] = SIZES[shape];
    for (const [scale, bitrate] of SHARP) {
        if (await canEncodeVideo('avc', { width: w * scale, height: h * scale, bitrate, frameRate: FPS })) return { scale, bitrate };
    }
    return null;
}

/**
 * @param {{ film: { length: number, shape: string }, painter: object, sound: AudioBuffer|null, ready: (time: number) => Promise<void>, progress: (part: number) => void, stopped: () => boolean }} job
 * @returns {Promise<Blob|null>} null apabila dihentikan
 */
export async function record({ film, painter, sound, ready, progress, stopped }) {
    const can = await able(film.shape);
    if (! can) throw new Error('unsupported');
    const [w, h] = SIZES[film.shape];
    const canvas = Object.assign(document.createElement('canvas'), { width: w * can.scale, height: h * can.scale });
    const ctx = canvas.getContext('2d', { alpha: false });
    ctx.scale(can.scale, can.scale);

    const output = new Output({ format: new Mp4OutputFormat({ fastStart: 'in-memory' }), target: new BufferTarget() });
    const picture = new CanvasSource(canvas, { codec: 'avc', bitrate: can.bitrate, keyFrameInterval: 2 });
    output.addVideoTrack(picture, { frameRate: FPS });
    let voice = null;
    if (sound) {
        if (! await canEncodeAudio('aac', { numberOfChannels: 2, sampleRate: sound.sampleRate, bitrate: SOUND.bitrate })) (await import('@mediabunny/aac-encoder')).registerAacEncoder();
        voice = new AudioBufferSource(SOUND);
        output.addAudioTrack(voice);
    }

    try {
        await output.start();
        const singing = voice?.add(sound).then(() => voice.close());
        singing?.catch(() => {}); // Kegagalannya dibaca di bawah, selepas gambar siap.
        const frames = Math.round(film.length * FPS);
        for (let frame = 0; frame < frames; frame++) {
            if (stopped()) {
                await output.cancel();
                return null;
            }
            const time = frame / FPS;
            if (frame % 6 === 0) await ready(time);
            painter.draw(ctx, time);
            await picture.add(time, 1 / FPS);
            if (frame % 6 === 0) {
                progress(frame / frames);
                // Beri peluang kepada butang Berhenti dan bar kemajuan.
                await rest();
            }
        }
        picture.close();
        await singing;
        await output.finalize();
    } catch (error) {
        if (output.state === 'started') await output.cancel().catch(() => {});
        throw error;
    }
    progress(1);
    return new Blob([output.target.buffer], { type: 'video/mp4' });
}
