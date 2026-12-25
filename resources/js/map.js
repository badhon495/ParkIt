import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const icon = L.divIcon({ className: 'map-pin', iconSize: [0, 0] });

for (const box of document.querySelectorAll('[data-map]')) {
    const { lat, lng, pick } = JSON.parse(box.dataset.map);
    const start = lat && lng ? [Number(lat), Number(lng)] : null;
    // Without a pin, show Dhaka and Chittagong together.
    const map = L.map(box, { scrollWheelZoom: false }).setView(start ?? [23.1, 91], start ? 16 : 7);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(map);
    const pin = L.marker(start ?? [0, 0], { icon, keyboard: false });
    if (start) pin.addTo(map);
    if (!pick) continue;

    const form = box.closest('form');
    const fields = [form.elements.latitude, form.elements.longitude];
    const put = (point) => {
        pin.setLatLng(point).addTo(map);
        fields[0].value = point.lat.toFixed(6);
        fields[1].value = point.lng.toFixed(6);
    };
    map.on('click', (event) => put(event.latlng.wrap()));

    // The map replaces typing the numbers, unless the server refused them and the message must show.
    const typed = form.querySelector('[data-pin]');
    typed.hidden = !typed.querySelector('.error');
    const buttons = document.createElement('div');
    buttons.className = 'map-buttons';
    const add = (text, action) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button is-plain';
        button.textContent = text;
        button.addEventListener('click', () => action(button));
        buttons.append(button);
    };
    // Browsers share the location only with https sites and localhost.
    if (window.isSecureContext && navigator.geolocation) {
        add('Use where I am now', (button) => navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                put(L.latLng(coords.latitude, coords.longitude));
                map.setView(pin.getLatLng(), 17);
            },
            () => { button.textContent = 'Location not available. Tap the map'; },
        ));
    }
    add('Remove pin', () => {
        pin.remove();
        for (const field of fields) field.value = '';
    });
    box.after(buttons);
}
