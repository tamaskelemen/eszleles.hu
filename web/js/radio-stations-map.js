/**
 * The maps of the radio meteor stations (views/radio-meteor, views/admin/radio-station-form.php). An element
 * [data-radio-map] gets a Leaflet map with a marker per station of its data-stations JSON
 * ([{name, lat, lng, url}]). With data-latitude-input / data-longitude-input (ids of inputs) it picks a place instead:
 * a click or dragging the marker fills the inputs, typing in them moves the marker.
 */
(function radioStationsMap(L) {
    if (!L) {
        return;
    }

    const HUNGARY = [47.16, 19.5];

    document.querySelectorAll('[data-radio-map]').forEach(function (element) {
        let map = L.map(element, {scrollWheelZoom: false});

        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 18,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>-közreműködők',
        }).addTo(map);

        // scroll zoom only after a click, so the page can be scrolled over the map
        map.on('click', function () {
            map.scrollWheelZoom.enable();
        });
        map.on('mouseout', function () {
            map.scrollWheelZoom.disable();
        });

        let latitudeInput = element.dataset.latitudeInput ? document.getElementById(element.dataset.latitudeInput) : null;
        let longitudeInput = element.dataset.longitudeInput ? document.getElementById(element.dataset.longitudeInput) : null;

        if (latitudeInput && longitudeInput) {
            picker(map, latitudeInput, longitudeInput);
            return;
        }

        let stations = JSON.parse(element.dataset.stations || '[]');
        let points = [];
        stations.forEach(function (station) {
            let marker = L.marker([station.lat, station.lng], {title: station.name, keyboard: true}).addTo(map);
            if (station.url) {
                let link = document.createElement('a');
                link.href = station.url;
                link.textContent = station.name;
                marker.bindPopup(link);
            } else {
                marker.bindTooltip(station.name);
            }
            points.push([station.lat, station.lng]);
        });

        if (points.length === 0) {
            map.setView(HUNGARY, 6);
        } else if (points.length === 1) {
            map.setView(points[0], Number(element.dataset.zoom || 9));
        } else {
            map.fitBounds(points, {padding: [30, 30], maxZoom: 9});
        }
    });

    function picker(map, latitudeInput, longitudeInput) {
        let marker = null;

        function read() {
            let lat = parseFloat(String(latitudeInput.value).replace(',', '.'));
            let lng = parseFloat(String(longitudeInput.value).replace(',', '.'));
            return isFinite(lat) && isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? [lat, lng] : null;
        }

        function place(position) {
            if (marker === null) {
                marker = L.marker(position, {draggable: true, keyboard: true, title: 'Az állomás helye'}).addTo(map);
                marker.on('dragend', function () {
                    write(marker.getLatLng());
                });
            } else {
                marker.setLatLng(position);
            }
        }

        function write(position) {
            let lng = ((position.lng + 540) % 360) - 180;
            latitudeInput.value = position.lat.toFixed(5);
            longitudeInput.value = lng.toFixed(5);
            place([position.lat, lng]);
        }

        let position = read();
        if (position) {
            place(position);
            map.setView(position, 9);
        } else {
            map.setView(HUNGARY, 6);
        }

        map.on('click', function (event) {
            write(event.latlng);
        });

        [latitudeInput, longitudeInput].forEach(function (input) {
            input.addEventListener('change', function () {
                let position = read();
                if (position) {
                    place(position);
                    map.panTo(position);
                }
            });
        });
    }
})(window.L);
