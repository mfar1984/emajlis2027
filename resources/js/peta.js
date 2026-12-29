import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const START = [[0.8, 99.6], [7.4, 119.3]]; // Malaysia
const CLOSE = 17;

/** Peta dengan satu pin. Dimuatkan berasingan, supaya halaman lain tidak membawa Leaflet. */
export const peta = (box, { tiles, title, pin, moved }) => {
    const map = L.map(box, { scrollWheelZoom: false, zoomSnap: .5 });
    const icon = L.divIcon({ className: 'd-pin-tanda', iconSize: [34, 44], iconAnchor: [17, 42], html: '<svg viewBox="0 0 34 44" aria-hidden="true"><path d="M17 42S32 27.5 32 16.5a15 15 0 0 0-30 0C2 27.5 17 42 17 42z"/><circle cx="17" cy="16.5" r="5.5"/></svg>' });
    const parse = (at) => at.split(',').map(Number);
    let mark = null;

    map.attributionControl.setPrefix(false);
    // Halaman ini menyembunyikan Referer daripada laman lain, tetapi OpenStreetMap memerlukannya untuk mengenal pengguna petanya.
    L.tileLayer(tiles, { maxZoom: 19, referrerPolicy: 'strict-origin', attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>' }).addTo(map);

    const place = (at, draft = false) => {
        if (! mark) {
            mark = L.marker(at, { icon, draggable: true, autoPan: true, title, alt: title }).addTo(map);
            mark.on('dragend', () => { place(mark.getLatLng()); send(mark.getLatLng()); });
        }
        mark.setLatLng(at);
        mark.getElement().classList.toggle('d-draf', draft);
    };
    const send = (at) => {
        const { lat, lng } = at.wrap();
        moved(`${lat.toFixed(6)},${lng.toFixed(6)}`);
    };
    const show = (at, draft = false) => {
        if (! at) {
            mark?.remove();
            mark = null;
            return;
        }
        place(parse(at), draft);
        map.setView(parse(at), CLOSE);
    };

    // Roda tetikus menatal halaman sehingga peta ini benar-benar digunakan.
    map.on('focus', () => map.scrollWheelZoom.enable());
    map.on('blur', () => map.scrollWheelZoom.disable());
    map.on('click', ({ latlng }) => {
        place(latlng);
        send(latlng);
        // Ketikan pada peta yang jauh tidak tepat, jadi dekatkan supaya pin boleh dibetulkan.
        if (map.getZoom() < CLOSE - 2) map.setView(latlng, Math.min(CLOSE, map.getZoom() + 4));
    });
    new ResizeObserver(() => map.invalidateSize()).observe(box);
    if (pin) show(pin);
    else map.fitBounds(START);

    return { show, look: (at) => map.setView(parse(at), CLOSE - 1) };
};
