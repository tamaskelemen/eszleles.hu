/**
 * The heatmap of the hourly radio meteor counts (views/radio-meteor/_heatmap.php): a column per day, a row per hour
 * (UT), with the daily totals as bars above it on the same time axis.
 * Zoom with the wheel, the buttons or a pinch, pan by dragging. The days are loaded from the data action in chunks
 * as they come into view, the latest ones are fetched again every few minutes.
 */
(function radioHeatmap() {
    let root = document.querySelector('.radio-heatmap');

    if (!root) {
        return;
    }

    const DAY = 86400000;
    const CHUNK = 365;          // days per request (the server allows 400)
    const REFRESH = 10 * 60000; // the latest days are fetched again this often
    const MIN_CELL = 1;
    const MAX_CELL = 80;
    const ROW = 16;             // height of an hour
    const LEFT = 44;
    const TOP = 8;
    const BARS = 110;           // height of the daily totals above the heatmap
    const HEAT = TOP + BARS + 16; // top of the heatmap
    const BAR = '#2f5f98';      // a full day; a day with missing hours is lighter, its total is too low
    const BAR_PARTIAL = 'rgba(47, 95, 152, 0.35)';
    const BOTTOM = 40;
    const MONTHS = ['jan.', 'febr.', 'márc.', 'ápr.', 'máj.', 'jún.', 'júl.', 'aug.', 'szept.', 'okt.', 'nov.', 'dec.'];
    // rainbow, blue (few) to red (many)
    const RAMP = ['#0000c8', '#0050ff', '#00b4ff', '#00e0c0', '#40e040', '#c8f000', '#ffd000', '#ff8000', '#e00000'];
    const MISSING = '#ffffff';
    const ZERO = '#000000';     // an hour with data but no meteor

    let url = root.dataset.url;
    let firstDay = toDay(root.dataset.first);
    let lastDay = toDay(root.dataset.last);
    let canvas = root.querySelector('canvas');
    let ctx = canvas.getContext('2d');
    let plot = root.querySelector('.radio-heatmap__plot');
    let tip = root.querySelector('.radio-heatmap__tip');
    let status = root.querySelector('.radio-heatmap__status');
    let scaleVisible = root.querySelector('[data-scale-visible]');

    let days = new Map();   // day number → 24 counts (null: no data)
    let loadedFrom = null;  // the loaded days are [loadedFrom, loadedTo]
    let loadedTo = null;
    let loading = false;

    let width = 0;          // css px of the canvas
    let start = 0;          // the day at the left edge of the plot (fractional)
    let cell = 8;           // px per day
    let hover = null;       // {day, hour}
    let frame = null;

    const lut = buildLut(RAMP);
    let scale = {min: 0, max: 1};

    function toDay(iso) {
        return Math.round(Date.parse(iso + 'T00:00:00Z') / DAY);
    }

    function toIso(day) {
        return new Date(day * DAY).toISOString().slice(0, 10);
    }

    function plotWidth() {
        return Math.max(1, width - LEFT - 4);
    }

    function visibleDays() {
        return plotWidth() / cell;
    }

    // ---- data ----

    function fetchDays(from, to) {
        return fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + 'tol=' + toIso(from) + '&ig=' + toIso(to), {
            headers: {'Accept': 'application/json'},
        }).then(function (response) {
            if (!response.ok) {
                throw new Error(response.status);
            }
            return response.json();
        }).then(function (data) {
            let base = toDay(data.from);
            for (let d = 0; d < data.days; d++) {
                days.set(base + d, data.counts.slice(d * 24, d * 24 + 24));
            }
            loadedFrom = loadedFrom === null ? base : Math.min(loadedFrom, base);
            loadedTo = loadedTo === null ? base + data.days - 1 : Math.max(loadedTo, base + data.days - 1);
            updateScale();
            draw();
        });
    }

    // loads the next chunk before the loaded days when they come into view
    function ensureLoaded() {
        if (loading || loadedFrom === null || loadedFrom <= firstDay || start > loadedFrom - 1) {
            return;
        }
        loading = true;
        status.textContent = 'Betöltés…';
        let to = loadedFrom - 1;
        fetchDays(Math.max(firstDay, to - CHUNK + 1), to).then(function () {
            status.textContent = '';
        }, function () {
            status.textContent = 'Nem sikerült betölteni az adatokat.';
        }).then(function () {
            loading = false;
            ensureLoaded();
        });
    }

    // the latest days again, with the ones arrived since
    function refresh() {
        let today = Math.floor(Date.now() / DAY);
        let atEnd = start + visibleDays() >= lastDay + 1 - 0.5;
        fetchDays(Math.max(firstDay, Math.min(lastDay, today) - 1), today).then(function () {
            let newLast = lastDay;
            days.forEach(function (counts, day) {
                if (day > newLast && counts.some(function (c) { return c !== null; })) {
                    newLast = day;
                }
            });
            if (newLast > lastDay) {
                // follow the new days when the end was in view
                if (atEnd) {
                    start += newLast - lastDay;
                }
                lastDay = newLast;
                clampView();
                draw();
            }
        }, function () {
            // the next refresh tries again
        });
    }

    // ---- view ----

    function clampView() {
        cell = Math.min(MAX_CELL, Math.max(MIN_CELL, cell));
        let total = lastDay - firstDay + 1;
        let shown = visibleDays();
        if (shown >= total) {
            // everything fits: keep it to the right, so the latest days are at the same place
            start = lastDay + 1 - shown;
        } else {
            start = Math.min(lastDay + 1 - shown, Math.max(firstDay, start));
        }
    }

    function showRange(count) {
        let total = lastDay - firstDay + 1;
        count = count === 'all' ? total : Math.min(total, count);
        cell = plotWidth() / count;
        start = lastDay + 1 - count;
        clampView();
        afterViewChange();
    }

    // zoom by a factor around a point (css px from the left of the canvas)
    function zoom(factor, x) {
        let day = start + (x - LEFT) / cell;
        cell *= factor;
        cell = Math.min(MAX_CELL, Math.max(MIN_CELL, cell));
        start = day - (x - LEFT) / cell;
        clampView();
        afterViewChange();
    }

    function afterViewChange() {
        if (scaleVisible.checked) {
            updateScale();
        }
        draw();
        ensureLoaded();
    }

    // the colours go from the 2nd to the 98th percentile, so a few outliers do not wash out the rest
    function updateScale() {
        let from = scaleVisible.checked ? Math.floor(start) : -Infinity;
        let to = scaleVisible.checked ? Math.ceil(start + visibleDays()) : Infinity;
        let values = [];
        days.forEach(function (counts, day) {
            if (day >= from && day <= to) {
                counts.forEach(function (c) {
                    if (c !== null) {
                        values.push(c);
                    }
                });
            }
        });
        if (values.length === 0) {
            return;
        }
        values.sort(function (a, b) { return a - b; });
        let min = values[Math.floor((values.length - 1) * 0.02)];
        let max = values[Math.ceil((values.length - 1) * 0.98)];
        scale = {min: min, max: Math.max(max, min + 1)};
        root.querySelector('[data-legend-min]').textContent = String(min);
        root.querySelector('[data-legend-max]').textContent = String(scale.max) + '+';
    }

    function colour(count) {
        let t = (count - scale.min) / (scale.max - scale.min);
        return lut[Math.round(Math.min(1, Math.max(0, t)) * 255)];
    }

    // ---- drawing ----

    function draw() {
        if (frame === null) {
            frame = requestAnimationFrame(function () {
                frame = null;
                render();
            });
        }
    }

    function resize() {
        width = plot.clientWidth;
        let height = HEAT + 24 * ROW + BOTTOM;
        let ratio = window.devicePixelRatio || 1;
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    }

    function render() {
        let height = HEAT + 24 * ROW + BOTTOM;
        let text = getComputedStyle(root).color;
        ctx.clearRect(0, 0, width, height);

        let pw = plotWidth();
        let first = Math.floor(start);
        let last = Math.min(lastDay, Math.ceil(start + pw / cell));
        let gap = cell >= 6 ? 1 : 0;

        ctx.save();
        ctx.beginPath();
        ctx.rect(LEFT, HEAT, pw, 24 * ROW);
        ctx.clip();

        for (let day = Math.max(first, firstDay); day <= last; day++) {
            let x = LEFT + (day - start) * cell;
            let counts = days.get(day);
            for (let h = 0; h < 24; h++) {
                let c = counts ? counts[h] : null;
                ctx.fillStyle = c === null ? MISSING : (c === 0 ? ZERO : colour(c));
                // a little wider when there is no gap, so no hairlines show between the columns
                ctx.fillRect(x, HEAT + h * ROW, cell - gap + (gap ? 0 : 0.5), ROW - (ROW >= 8 ? 1 : 0));
            }
        }

        // the first day of each month
        ctx.strokeStyle = 'rgba(0, 0, 0, 0.35)';
        ctx.lineWidth = 1;
        for (let day = Math.max(first, firstDay); day <= last; day++) {
            if (new Date(day * DAY).getUTCDate() === 1) {
                let x = Math.round(LEFT + (day - start) * cell) - 0.5;
                ctx.beginPath();
                ctx.moveTo(x, HEAT);
                ctx.lineTo(x, HEAT + 24 * ROW);
                ctx.stroke();
            }
        }

        if (hover && hover.hour !== null) {
            ctx.strokeStyle = '#212529';
            ctx.lineWidth = 2;
            ctx.strokeRect(LEFT + (hover.day - start) * cell, HEAT + hover.hour * ROW, Math.max(cell - gap, 2), ROW - 1);
        }
        ctx.restore();

        // hours
        ctx.fillStyle = text;
        ctx.font = '11px system-ui, sans-serif';
        ctx.textAlign = 'right';
        ctx.textBaseline = 'middle';
        for (let h = 0; h < 24; h += 3) {
            ctx.fillText(String(h).padStart(2, '0') + 'h', LEFT - 6, HEAT + h * ROW + ROW / 2);
        }
        ctx.save();
        ctx.translate(10, HEAT + 12 * ROW);
        ctx.rotate(-Math.PI / 2);
        ctx.textAlign = 'center';
        ctx.fillText('UT', 0, 0);
        ctx.restore();

        drawTotals(first, last, gap, text);
        drawDays(first, last, text);
    }

    // the total of a day and the number of hours it has data for
    function dayTotal(day) {
        let counts = days.get(day);
        let total = 0;
        let hours = 0;
        if (counts) {
            counts.forEach(function (c) {
                if (c !== null) {
                    total += c;
                    hours++;
                }
            });
        }
        return {total: total, hours: hours};
    }

    // a round number at least as large as the value, for the top of the bars
    function niceCeiling(value) {
        let power = Math.pow(10, Math.floor(Math.log10(Math.max(1, value))));
        return [1, 2, 2.5, 5, 10].map(function (k) { return k * power; }).find(function (n) { return n >= value; });
    }

    function drawTotals(first, last, gap, text) {
        let pw = plotWidth();
        let bottom = TOP + BARS;
        let max = 0;
        for (let day = Math.max(first, firstDay); day <= last; day++) {
            max = Math.max(max, dayTotal(day).total);
        }
        let top = niceCeiling(max);

        // grid at the half and the top, recessive
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.12)';
        ctx.lineWidth = 1;
        ctx.fillStyle = text;
        ctx.font = '11px system-ui, sans-serif';
        ctx.textAlign = 'right';
        ctx.textBaseline = 'middle';
        [0, 0.5, 1].forEach(function (f) {
            let y = Math.round(bottom - f * BARS) + 0.5;
            ctx.beginPath();
            ctx.moveTo(LEFT, y);
            ctx.lineTo(LEFT + pw, y);
            ctx.stroke();
            ctx.fillText(formatNumber(top * f), LEFT - 6, y);
        });
        ctx.save();
        ctx.translate(10, TOP + BARS / 2);
        ctx.rotate(-Math.PI / 2);
        ctx.textAlign = 'center';
        ctx.fillText('napi', 0, 0);
        ctx.restore();

        ctx.save();
        ctx.beginPath();
        ctx.rect(LEFT, TOP, pw, BARS);
        ctx.clip();
        for (let day = Math.max(first, firstDay); day <= last; day++) {
            let t = dayTotal(day);
            if (t.hours === 0) {
                continue;
            }
            let h = t.total / top * BARS;
            ctx.fillStyle = hover && hover.day === day ? '#ffffff' : (t.hours === 24 ? BAR : BAR_PARTIAL);
            ctx.fillRect(LEFT + (day - start) * cell, bottom - h, Math.max(cell - gap, 0.75), h);
        }
        ctx.restore();
    }

    function formatNumber(value) {
        return Math.round(value).toLocaleString('hu-HU');
    }

    // days of the month on the first line, months (and years) on the second, as dense as they fit
    function drawDays(first, last, text) {
        let y = HEAT + 24 * ROW + 6;
        let step = [1, 2, 5, 10, 15].find(function (s) { return s * cell >= 22; });
        let monthEvery = [1, 2, 3, 6, 12].find(function (s) { return s * 30 * cell >= 64; }) || 12;

        ctx.textBaseline = 'top';
        ctx.textAlign = 'center';
        ctx.fillStyle = text;

        let labelledMonth = false;
        for (let day = Math.max(first, firstDay); day <= last; day++) {
            let date = new Date(day * DAY);
            let d = date.getUTCDate();
            let x = LEFT + (day - start + 0.5) * cell;
            if (x < LEFT || x > LEFT + plotWidth()) {
                continue;
            }
            if (step && (d === 1 || ((d - 1) % step === 0 && d <= 31 - step / 2))) {
                ctx.font = '11px system-ui, sans-serif';
                ctx.fillText(String(d), x, y);
            }
            let month = date.getUTCMonth();
            let isMonthStart = d === 1 && month % monthEvery === 0;
            if (isMonthStart || (!labelledMonth && day === Math.max(Math.ceil(start), firstDay))) {
                let label = (month === 0 || !labelledMonth ? date.getUTCFullYear() + '. ' : '') + MONTHS[month];
                ctx.font = '600 11px system-ui, sans-serif';
                ctx.textAlign = 'left';
                ctx.fillText(label, Math.max(LEFT, LEFT + (day - start) * cell), y + 16);
                ctx.textAlign = 'center';
                labelledMonth = true;
            }
        }
    }

    function buildLut(stops) {
        let rgb = stops.map(function (hex) {
            return [1, 3, 5].map(function (i) { return parseInt(hex.substr(i, 2), 16); });
        });
        let out = [];
        for (let i = 0; i < 256; i++) {
            let t = i / 255 * (rgb.length - 1);
            let k = Math.min(rgb.length - 2, Math.floor(t));
            let f = t - k;
            out.push('rgb(' + [0, 1, 2].map(function (j) {
                return Math.round(rgb[k][j] + (rgb[k + 1][j] - rgb[k][j]) * f);
            }).join(',') + ')');
        }
        return out;
    }

    // ---- interaction ----

    // {day, hour} of a square, or {day, hour: null} of a daily bar
    function cellAt(x, y) {
        let inBars = y >= TOP && y < TOP + BARS;
        if (x < LEFT || (!inBars && (y < HEAT || y >= HEAT + 24 * ROW))) {
            return null;
        }
        let day = Math.floor(start + (x - LEFT) / cell);
        if (day < firstDay || day > lastDay) {
            return null;
        }
        return {day: day, hour: inBars ? null : Math.floor((y - HEAT) / ROW)};
    }

    function showTip(target, x, y) {
        let changed = !hover || !target || hover.day !== target.day || hover.hour !== target.hour;
        hover = target;
        if (!target) {
            tip.hidden = true;
        } else {
            let date = toIso(target.day).replace(/-/g, '. ') + '.';
            if (target.hour === null) {
                let t = dayTotal(target.day);
                tip.innerHTML = '<strong>' + (t.hours === 0 ? 'nincs adat' : formatNumber(t.total) + ' meteor') + '</strong><br>'
                    + date + (t.hours > 0 && t.hours < 24 ? '<br>csak ' + t.hours + ' óra adata' : '');
            } else {
                let counts = days.get(target.day);
                let c = counts ? counts[target.hour] : null;
                let hours = String(target.hour).padStart(2, '0') + '–' + String(target.hour + 1).padStart(2, '0') + ' UT';
                tip.innerHTML = '<strong>' + (c === null ? 'nincs adat' : c + ' meteor') + '</strong><br>' + date + ' ' + hours;
            }
            tip.hidden = false;
            let left = Math.min(x + 14, width - tip.offsetWidth - 4);
            tip.style.left = Math.max(0, left) + 'px';
            tip.style.top = (y + 14) + 'px';
        }
        if (changed) {
            draw();
        }
    }

    let pointers = new Map();
    let pinch = null;

    function localX(event) {
        return event.clientX - canvas.getBoundingClientRect().left;
    }

    function localY(event) {
        return event.clientY - canvas.getBoundingClientRect().top;
    }

    canvas.addEventListener('wheel', function (event) {
        event.preventDefault();
        if (Math.abs(event.deltaX) > Math.abs(event.deltaY)) {
            start += event.deltaX / cell;
            clampView();
            afterViewChange();
        } else {
            zoom(Math.exp(-event.deltaY * (event.deltaMode === 1 ? 0.05 : 0.002)), localX(event));
        }
    }, {passive: false});

    canvas.addEventListener('pointerdown', function (event) {
        canvas.setPointerCapture(event.pointerId);
        pointers.set(event.pointerId, localX(event));
        if (pointers.size === 2) {
            let xs = Array.from(pointers.values());
            pinch = {distance: Math.abs(xs[0] - xs[1]) || 1, cell: cell};
        }
        canvas.classList.add('is-dragging');
    });

    canvas.addEventListener('pointermove', function (event) {
        let x = localX(event);
        if (!pointers.has(event.pointerId)) {
            showTip(cellAt(x, localY(event)), x, localY(event));
            return;
        }
        let previous = pointers.get(event.pointerId);
        pointers.set(event.pointerId, x);
        if (pointers.size === 2 && pinch) {
            let xs = Array.from(pointers.values());
            let middle = (xs[0] + xs[1]) / 2;
            zoom(pinch.cell * (Math.abs(xs[0] - xs[1]) || 1) / pinch.distance / cell, middle);
        } else if (pointers.size === 1) {
            start -= (x - previous) / cell;
            clampView();
            afterViewChange();
            showTip(null);
        }
    });

    function release(event) {
        pointers.delete(event.pointerId);
        if (pointers.size < 2) {
            pinch = null;
        }
        if (pointers.size === 0) {
            canvas.classList.remove('is-dragging');
        }
    }

    canvas.addEventListener('pointerup', release);
    canvas.addEventListener('pointercancel', release);
    canvas.addEventListener('pointerleave', function () {
        showTip(null);
    });

    root.querySelectorAll('[data-zoom]').forEach(function (button) {
        button.addEventListener('click', function () {
            zoom(button.dataset.zoom === 'in' ? 1.5 : 1 / 1.5, LEFT + plotWidth() / 2);
        });
    });

    root.querySelectorAll('[data-range]').forEach(function (button) {
        button.addEventListener('click', function () {
            showRange(button.dataset.range === 'all' ? 'all' : parseInt(button.dataset.range, 10));
        });
    });

    scaleVisible.addEventListener('change', function () {
        updateScale();
        draw();
    });

    let shown = null;
    new ResizeObserver(function () {
        let keep = shown === null ? null : visibleDays();
        resize();
        if (keep !== null) {
            // keep the same days in view, the latest at the right
            let end = start + keep;
            cell = plotWidth() / keep;
            start = end - keep;
            clampView();
        }
        shown = true;
        draw();
    }).observe(plot);

    // ---- start ----

    resize();
    shown = true;
    showRange(30);
    status.textContent = 'Betöltés…';
    loading = true;
    fetchDays(Math.max(firstDay, lastDay - CHUNK + 1), lastDay).then(function () {
        status.textContent = '';
    }, function () {
        status.textContent = 'Nem sikerült betölteni az adatokat.';
    }).then(function () {
        loading = false;
        afterViewChange();
    });
    setInterval(refresh, REFRESH);
})();
