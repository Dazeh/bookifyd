/**
 * Maps: the "Location & hours" section of shop websites, and the pin picker in the website builder.
 * OpenStreetMap, so there are no other businesses on the map. Leaflet is only downloaded on pages
 * that show a map.
 *
 *   siteMap(element, { pin: [lat, lng] | null, colour, picker, onPick(pin) })
 *
 * A picker lets the owner drag the pin or tap the map to move it; onPick gets "lat,lng".
 * Returns { setPin([lat, lng] | null) }.
 */
const IRELAND = [53.4, -7.9];

const pinIcon = (L, colour) => L.divIcon({
    className: '',
    iconSize: [32, 42],
    iconAnchor: [16, 41],
    html: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 42" width="32" height="42" style="filter: drop-shadow(0 2px 3px rgb(0 0 0 / .35))">
        <path d="M16 1C7.7 1 1 7.6 1 15.8 1 27 16 41 16 41s15-14 15-25.2C31 7.6 24.3 1 16 1Z" fill="${colour}" stroke="#fff" stroke-width="2"/>
        <circle cx="16" cy="15.5" r="5.5" fill="#fff"/>
    </svg>`,
});

window.siteMap = async (element, { pin = null, colour = '#7c3aed', picker = false, onPick = () => {} } = {}) => {
    const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);

    const map = L.map(element, { scrollWheelZoom: false }).setView(pin ?? IRELAND, pin ? 16 : 6);
    // Leaflet's credit without its flag; the OpenStreetMap credit (which their licence requires) stays.
    map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener">Leaflet</a>');
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);

    let marker = null;
    const pick = (latLng) => onPick(`${latLng.lat.toFixed(6)},${latLng.lng.toFixed(6)}`);

    const setPin = (next) => {
        if (!next) {
            marker?.remove();
            marker = null;
            return;
        }
        if (marker) {
            marker.setLatLng(next);
        } else {
            marker = L.marker(next, { icon: pinIcon(L, colour.trim() || '#7c3aed'), draggable: picker, keyboard: false }).addTo(map);
            marker.on('dragend', () => pick(marker.getLatLng()));
        }
        if (!map.getBounds().pad(-0.2).contains(next)) {
            map.setView(next, Math.max(map.getZoom(), 16));
        }
    };

    setPin(pin);

    if (picker) {
        map.on('click', (event) => {
            setPin(event.latlng);
            pick(event.latlng);
        });
    }

    // Sizes can settle after the map is drawn (panels opening, fonts loading).
    new ResizeObserver(() => map.invalidateSize()).observe(element);

    return { setPin };
};

/**
 * A QR code, drawn as SVG into an element: the two-factor login setup (settings → Two-factor login).
 * The library is only downloaded on pages that show one.
 */
window.drawQr = async (element, text) => {
    const { default: QRCode } = await import('qrcode');
    element.innerHTML = await QRCode.toString(text, { type: 'svg', margin: 1, errorCorrectionLevel: 'M' });
    element.querySelector('svg')?.setAttribute('class', 'size-full');
};

/**
 * A photo a client adds when booking, made smaller before it's sent: phone photos are often
 * 4–8 MB, and redrawing one also drops its hidden details, such as where it was taken.
 * Anything the browser can't open (some HEIC files, say) is sent as it is.
 */
window.shrinkPhoto = async (file, longest = 2000) => {
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, longest / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close?.();
        // PNGs (logos, say) can be see-through, which JPEG can't keep.
        const type = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, type, 0.85));
        if (! blob || blob.size >= file.size) {
            return file;   // no smaller: send the original
        }

        return new File([blob], file.name.replace(/\.[^.]+$/, '') + (type === 'image/png' ? '.png' : '.jpg'), { type });
    } catch {
        return file;
    }
};

/**
 * Every image upload in the app (website gallery, header photo, team photos, logo) is made
 * smaller in the browser before Livewire sends it, so a handful of phone photos doesn't hit the
 * server's upload limit. Small files and GIFs (which may move) go as they are; the server still
 * makes the final web-ready copy (App\Support\ImageUpload).
 */
const shrunkInputs = new WeakSet();
document.addEventListener('change', async (event) => {
    const input = event.target;
    if (! (input instanceof HTMLInputElement) || input.type !== 'file' || ! input.files?.length) return;
    if (! [...input.attributes].some((a) => a.name.startsWith('wire:model'))) return;
    if (shrunkInputs.has(input)) {
        shrunkInputs.delete(input);   // our own re-sent change: let Livewire have it

        return;
    }

    const files = [...input.files];
    const shrinkable = (f) => f.type.startsWith('image/') && f.type !== 'image/gif' && f.size > 1024 * 1024;
    if (! files.some(shrinkable) || typeof DataTransfer === 'undefined') return;

    event.stopImmediatePropagation();
    const smaller = await Promise.all(files.map((f) => (shrinkable(f) ? window.shrinkPhoto(f, 2400) : f)));
    const transfer = new DataTransfer();
    smaller.forEach((f) => transfer.items.add(f));
    input.files = transfer.files;
    shrunkInputs.add(input);
    input.dispatchEvent(new Event('change', { bubbles: true }));
}, true);
