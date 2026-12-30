/** Zoom kamera tetamu: had dan langkahnya. Zoom telefon sendiri diutamakan, kerana zoom digital hanya memotong gambar. */

/** Lebih daripada ini, zoom telefon pun kabur, kerana pelayar hanya memberi satu lensa. */
const HIGHEST = 5;
/** Zoom digital berhenti apabila sisi panjang gambar tinggal sebanyak ini, dalam piksel. */
const LEAST = 1000;
const STEPS = [.5, 1, 1.5, 2, 3, 4, 5];

/** Zoom telefon, atau null. `unit` ialah nilai kamera pada 1×, kerana ada kamera yang mengira dari 100 dan bukan 1. */
export function lens(track) {
    const { min, max } = track?.getCapabilities?.().zoom ?? {};
    if (! (min > 0 && max > min)) return null;
    const unit = min <= 1 && max >= 1 ? 1 : min;
    return max / unit >= 1.5 ? { unit, low: min / unit, top: Math.min(HIGHEST, max / unit) } : null;
}

/** Zoom digital: antara 1.5× dan 2×, mengikut saiz bingkai kamera. */
export const crop = ({ videoWidth, videoHeight }) => ({ low: 1, top: Math.min(2, Math.max(1.5, Math.max(videoWidth, videoHeight) / LEAST)) });

/** Slider: setiap gandaan mengambil jarak yang sama, jadi 1× ke 2× terasa sama seperti 2× ke 4×. Ia melekat sedikit pada 1×. */
export const place = (zoom, low, top) => Math.log(zoom / low) / Math.log(top / low) || 0;
export const level = (at, low, top) => {
    const zoom = low * (top / low) ** Math.min(1, Math.max(0, at));
    return Math.abs(zoom - 1) < .04 ? 1 : zoom;
};

/** Langkah seterusnya untuk kekunci anak panah: dekat (1) dan jauh (-1). */
export const step = (now, way) => (way > 0 ? STEPS.find((each) => each > now + .05) : [...STEPS].reverse().find((each) => each < now - .05)) ?? now;

export const gap = ([a, b]) => Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
