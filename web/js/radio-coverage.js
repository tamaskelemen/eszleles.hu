/**
 * Where a radio meteor station can detect meteors (views/radio-meteor/_coverage.php): a Leaflet map with the relative
 * sensitivity of the forward scatter link between the transmitter and the station, at the height of the meteor
 * trails, computed in the browser. The element [data-radio-coverage] carries data-config JSON:
 * {station: {name, lat, lng, azimuth|null}, transmitter: {name, lat, lng, sector: [from, to]|null}, height}.
 *
 * The model (a sketch, not a measurement; the page explains it), for a point P at the height of the trails:
 * - both the transmitter and the station see P above the horizon (below 3° the signal is tapered off: hills,
 *   buildings);
 * - a trail reflects towards the station only when it is tangent to the ellipsoid whose foci are the transmitter and
 *   the station, i.e. perpendicular to its normal at P (the bisector of the directions to the two ends). With the
 *   sporadic radiants spread evenly over the sky (and their flux ∝ the sine of their elevation), the share of the
 *   meteors with such a trail is ∝ the sine of the normal's angle from the vertical: none right above the baseline;
 * - the received power of an underdense echo falls with 1 / (R_T · R_R · (R_T + R_R));
 * - the transmitter's beam (GRAVES: the southern half of the sky) and the station's antenna direction (a small
 *   Yagi-like lobe) weight it, when known.
 */
(function radioCoverage(L) {
    if (!L) {
        return;
    }

    const EARTH_RADIUS = 6371;
    const DEG = Math.PI / 180;
    // below this elevation (degrees) the signal is tapered off
    const LOW_ELEVATION = 3;
    // the canvas resolution: columns
    const COLUMNS = 320;
    // cells below this share of the maximum are left transparent
    const CUTOFF = 0.03;

    document.querySelectorAll('[data-radio-coverage]').forEach(function (element) {
        let config = JSON.parse(element.dataset.config);
        draw(element, config);
    });

    function draw(element, config) {
        let height = config.height || 100;
        let transmitter = site(config.transmitter.lat, config.transmitter.lng);
        let station = site(config.station.lat, config.station.lng);

        let bounds = searchBounds(config.transmitter, config.station, height);
        let map = L.map(element, {scrollWheelZoom: false});
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 12,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>-közreműködők',
        }).addTo(map);
        map.on('click', function () {
            map.scrollWheelZoom.enable();
        });
        map.on('mouseout', function () {
            map.scrollWheelZoom.disable();
        });

        let grid = bounds ? compute(bounds, transmitter, station, config, height) : null;
        if (grid) {
            L.imageOverlay(render(grid), [[bounds.south, bounds.west], [bounds.north, bounds.east]], {
                opacity: 0.8,
                interactive: false,
            }).addTo(map);
        }

        L.polyline(greatCircle(config.transmitter, config.station, 48), {
            color: '#333',
            weight: 2,
            dashArray: '6 6',
            interactive: false,
        }).addTo(map);
        L.circleMarker([config.transmitter.lat, config.transmitter.lng], {
            radius: 7, color: '#fff', weight: 2, fillColor: '#c0392b', fillOpacity: 1,
        }).bindTooltip(config.transmitter.name + ' (adó)').addTo(map);
        L.circleMarker([config.station.lat, config.station.lng], {
            radius: 7, color: '#fff', weight: 2, fillColor: '#1f5fa8', fillOpacity: 1,
        }).bindTooltip(config.station.name + ' (vevő)').addTo(map);

        if (grid && grid.area) {
            map.fitBounds([[grid.area.south, grid.area.west], [grid.area.north, grid.area.east]].concat([
                [config.transmitter.lat, config.transmitter.lng], [config.station.lat, config.station.lng],
            ]), {padding: [10, 10]});
        } else {
            map.fitBounds([[config.transmitter.lat, config.transmitter.lng], [config.station.lat, config.station.lng]],
                {padding: [40, 40]});
        }

        let info = infoControl(map);
        map.on('mousemove', function (event) {
            let point = evaluate(event.latlng.lat, event.latlng.lng, transmitter, station, config, height);
            info.show(point, grid ? grid.max : 0);
        });
        map.on('mouseout', function () {
            info.show(null, 0);
        });
    }

    /**
     * The lat/lng box that holds every point both ends see above the horizon at the height (null: none).
     */
    function searchBounds(a, b, height) {
        // the central angle to the horizon of a point at the height
        let reach = Math.acos(EARTH_RADIUS / (EARTH_RADIUS + height)) / DEG + 0.2;
        let south = Math.max(a.lat, b.lat) - reach;
        let north = Math.min(a.lat, b.lat) + reach;
        if (south >= north) {
            return null;
        }
        south = Math.max(south, -80);
        north = Math.min(north, 80);
        let widest = Math.cos(Math.max(Math.abs(south), Math.abs(north)) * DEG);
        let spread = Math.min(180, reach / Math.max(widest, 0.05));
        let aLng = a.lng, bLng = b.lng;
        if (bLng - aLng > 180) {
            bLng -= 360;
        } else if (aLng - bLng > 180) {
            bLng += 360;
        }
        let west = Math.max(aLng, bLng) - spread;
        let east = Math.min(aLng, bLng) + spread;

        return west < east ? {south: south, north: north, west: west, east: east} : null;
    }

    /**
     * The sensitivity on a grid even in Mercator (so the image lies flat on the map), and the box of its useful part.
     */
    function compute(bounds, transmitter, station, config, height) {
        let top = mercator(bounds.north);
        let bottom = mercator(bounds.south);
        let columns = COLUMNS;
        let rows = Math.max(1, Math.round(columns * (top - bottom) / ((bounds.east - bounds.west) * DEG)));
        let values = new Float32Array(columns * rows);
        let max = 0;
        for (let row = 0; row < rows; row++) {
            let lat = Math.atan(Math.sinh(top - (row + 0.5) / rows * (top - bottom))) / DEG;
            for (let column = 0; column < columns; column++) {
                let lng = bounds.west + (column + 0.5) / columns * (bounds.east - bounds.west);
                let value = evaluate(lat, lng, transmitter, station, config, height).value;
                values[row * columns + column] = value;
                if (value > max) {
                    max = value;
                }
            }
        }
        if (max <= 0) {
            return null;
        }

        let area = null;
        for (let row = 0; row < rows; row++) {
            let lat = Math.atan(Math.sinh(top - (row + 0.5) / rows * (top - bottom))) / DEG;
            for (let column = 0; column < columns; column++) {
                if (values[row * columns + column] < max * 0.1) {
                    continue;
                }
                let lng = bounds.west + (column + 0.5) / columns * (bounds.east - bounds.west);
                if (area === null) {
                    area = {south: lat, north: lat, west: lng, east: lng};
                }
                area.south = Math.min(area.south, lat);
                area.north = Math.max(area.north, lat);
                area.west = Math.min(area.west, lng);
                area.east = Math.max(area.east, lng);
            }
        }

        return {columns: columns, rows: rows, values: values, max: max, area: area};
    }

    /**
     * @return {{value: number, transmitterElevation: number, stationElevation: number}} the relative sensitivity
     * (arbitrary unit) of the point at the height, and the elevations it is seen at from the two ends
     */
    function evaluate(lat, lng, transmitter, station, config, height) {
        let point = ecef(lat, lng, height);
        let toTransmitter = look(transmitter, point);
        let toStation = look(station, point);
        let result = {value: 0, transmitterElevation: toTransmitter.elevation, stationElevation: toStation.elevation};
        if (toTransmitter.elevation <= 0 || toStation.elevation <= 0) {
            return result;
        }

        // the normal of the ellipsoid at the point: the bisector of the directions from the point to the two ends
        let normal = unit(add(unit(sub(transmitter.position, point)), unit(sub(station.position, point))));
        let vertical = dot(normal, unit(point));
        let radiants = Math.sqrt(Math.max(0, 1 - vertical * vertical));

        let distances = toTransmitter.range * toStation.range * (toTransmitter.range + toStation.range);
        result.value = 1e9 * radiants / distances
            * taper(toTransmitter.elevation) * taper(toStation.elevation)
            * sectorGain(config.transmitter.sector, toTransmitter.azimuth)
            * antennaGain(config.station.azimuth, toStation.azimuth);

        return result;
    }

    function taper(elevation) {
        let share = Math.min(1, elevation / LOW_ELEVATION);
        return share * share;
    }

    /**
     * 1 inside the sector the transmitter beams to; outside it a phased array's beam falls off steeply: 1 dB per
     * degree, down to -20 dB (side lobes)
     */
    function sectorGain(sector, azimuth) {
        if (!sector) {
            return 1;
        }
        let width = (sector[1] - sector[0] + 360) % 360;
        let offset = (azimuth - sector[0] + 360) % 360;
        if (offset <= width) {
            return 1;
        }
        let outside = Math.min(offset - width, 360 - offset);
        return Math.max(0.01, Math.pow(10, -outside / 10));
    }

    /** a broad lobe towards the antenna's azimuth (about ±60° to half power), 1 when the direction is unknown */
    function antennaGain(direction, azimuth) {
        if (direction === null || direction === undefined) {
            return 1;
        }
        let lobe = (1 + Math.cos((azimuth - direction) * DEG)) / 2;
        return Math.max(0.1, lobe * lobe);
    }

    function render(grid) {
        let canvas = document.createElement('canvas');
        canvas.width = grid.columns;
        canvas.height = grid.rows;
        let context = canvas.getContext('2d');
        let image = context.createImageData(grid.columns, grid.rows);
        for (let i = 0; i < grid.values.length; i++) {
            let share = grid.values[i] / grid.max;
            if (share < CUTOFF) {
                continue;
            }
            // a square root scale, so the weaker parts of the area show too
            let level = Math.sqrt(share);
            let colour = ramp(level);
            image.data[i * 4] = colour[0];
            image.data[i * 4 + 1] = colour[1];
            image.data[i * 4 + 2] = colour[2];
            image.data[i * 4 + 3] = Math.round(255 * Math.min(1, 0.25 + level));
        }
        context.putImageData(image, 0, 0);

        return canvas.toDataURL();
    }

    /** pale yellow → orange → deep red (the legend in site.css: .radio-coverage__ramp) */
    function ramp(level) {
        const STOPS = [[255, 237, 160], [254, 178, 76], [240, 59, 32], [128, 0, 38]];
        let position = level * (STOPS.length - 1);
        let index = Math.min(STOPS.length - 2, Math.floor(position));
        let t = position - index;
        return STOPS[index].map(function (value, k) {
            return Math.round(value + (STOPS[index + 1][k] - value) * t);
        });
    }

    function infoControl(map) {
        let control = L.control({position: 'bottomleft'});
        let box;
        control.onAdd = function () {
            box = L.DomUtil.create('div', 'radio-coverage__info');
            box.hidden = true;
            return box;
        };
        control.addTo(map);
        control.show = function (point, max) {
            if (!point) {
                box.hidden = true;
                return;
            }
            box.hidden = false;
            let lines = [];
            if (point.value > 0 && max > 0) {
                lines.push('Relatív érzékenység: ' + Math.max(1, Math.round(100 * point.value / max)) + '%');
            } else {
                lines.push(point.transmitterElevation <= 0 || point.stationElevation <= 0
                    ? 'Innen nem jöhet visszaverődés (a horizont alatt van)' : 'Itt nem észlel az állomás');
            }
            lines.push('Magasság az adó felől: ' + elevationText(point.transmitterElevation)
                + ', a vevő felől: ' + elevationText(point.stationElevation));
            box.textContent = '';
            lines.forEach(function (line, i) {
                if (i > 0) {
                    box.appendChild(document.createElement('br'));
                }
                box.appendChild(document.createTextNode(line));
            });
        };

        return control;
    }

    function elevationText(elevation) {
        return elevation <= 0 ? 'horizont alatt' : elevation.toFixed(1).replace('.', ',') + '°';
    }

    function greatCircle(a, b, steps) {
        let p = unit(ecef(a.lat, a.lng, 0));
        let q = unit(ecef(b.lat, b.lng, 0));
        let angle = Math.acos(Math.max(-1, Math.min(1, dot(p, q))));
        let points = [];
        for (let i = 0; i <= steps; i++) {
            let t = i / steps;
            let s = Math.sin(angle);
            let v = s < 1e-9 ? p : add(scale(p, Math.sin((1 - t) * angle) / s), scale(q, Math.sin(t * angle) / s));
            points.push([Math.asin(v[2]) / DEG, Math.atan2(v[1], v[0]) / DEG]);
        }
        return points;
    }

    function site(lat, lng) {
        let phi = lat * DEG, lambda = lng * DEG;
        return {
            position: ecef(lat, lng, 0),
            up: [Math.cos(phi) * Math.cos(lambda), Math.cos(phi) * Math.sin(lambda), Math.sin(phi)],
            east: [-Math.sin(lambda), Math.cos(lambda), 0],
            north: [-Math.sin(phi) * Math.cos(lambda), -Math.sin(phi) * Math.sin(lambda), Math.cos(phi)],
        };
    }

    /** range (km), elevation and azimuth (degrees) of the point seen from the site */
    function look(from, point) {
        let direction = sub(point, from.position);
        let range = Math.sqrt(dot(direction, direction));
        let u = scale(direction, 1 / range);
        return {
            range: range,
            elevation: Math.asin(dot(u, from.up)) / DEG,
            azimuth: (Math.atan2(dot(u, from.east), dot(u, from.north)) / DEG + 360) % 360,
        };
    }

    function ecef(lat, lng, height) {
        let phi = lat * DEG, lambda = lng * DEG, r = EARTH_RADIUS + height;
        return [r * Math.cos(phi) * Math.cos(lambda), r * Math.cos(phi) * Math.sin(lambda), r * Math.sin(phi)];
    }

    function mercator(lat) {
        return Math.log(Math.tan(Math.PI / 4 + lat * DEG / 2));
    }

    function add(a, b) {
        return [a[0] + b[0], a[1] + b[1], a[2] + b[2]];
    }

    function sub(a, b) {
        return [a[0] - b[0], a[1] - b[1], a[2] - b[2]];
    }

    function scale(a, k) {
        return [a[0] * k, a[1] * k, a[2] * k];
    }

    function dot(a, b) {
        return a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
    }

    function unit(a) {
        return scale(a, 1 / Math.sqrt(dot(a, a)));
    }
})(window.L);
