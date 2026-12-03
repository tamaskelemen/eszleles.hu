/**
 * Műhely / Változócsillagok, the star page: our measurements on the AAVSO light curve
 * (views/variable-star/_star-compare.php), a zoomable chart drawn with uPlot (web/uplot). uPlot gives the axes, the
 * time ticks and the drag-to-zoom; the points (error bars, upper limits, four layers: ZTF g, AAVSO, the site, mine)
 * are drawn by the draw hook, the hover tip is ours. Made on demand: the button (.lc-compare__start) shows the chart
 * with our points and asks for the AAVSO observations and the stored ZTF g light curve from data-config.aavsoUrl
 * (JSON of VariableStarController::actionStarAavso()), a spinner over the chart until they come. The status line
 * says which reference is shown and why one is missing.
 */
(function () {
    var UNIX_EPOCH_JD = 2440587.5;
    var LAYERS = [
        {key: 'ztf', label: 'ZTF g'},
        {key: 'aavso', label: 'AAVSO'},
        {key: 'site', label: 'eszleles.hu (mások)'},
        {key: 'mine', label: 'Saját méréseim'}
    ];
    // drawn in this order, ours on top
    var ORDER = ['ztf', 'aavso', 'site', 'mine'];

    /** the layers of the reference light curves: small dots, no styles of ours */
    function isReference(layer) {
        return layer === 'aavso' || layer === 'ztf';
    }

    function toUnix(jd) {
        return (jd - UNIX_EPOCH_JD) * 86400;
    }

    function decimal(value, digits) {
        return value.toFixed(digits).replace('.', ',');
    }

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    function formatTime(unix, withSeconds) {
        var d = new Date(unix * 1000);
        return d.getUTCFullYear() + '.' + pad(d.getUTCMonth() + 1) + '.' + pad(d.getUTCDate()) + '. ' +
            pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()) + (withSeconds ? ':' + pad(d.getUTCSeconds()) : '');
    }

    /** the labels of the time axis in UT, like LightCurve::timeTicks(): the date only where it changes */
    function timeValues(u, splits, axisIdx, space, incr) {
        var lastDay = null;
        return splits.map(function (t) {
            var d = new Date(t * 1000);
            var day = d.getUTCFullYear() + '.' + pad(d.getUTCMonth() + 1) + '.' + pad(d.getUTCDate()) + '.';
            var label;
            if (incr < 86400) {
                var time = pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes());
                label = day === lastDay ? time : day.substring(5) + ' ' + time;
            } else if (incr >= 28 * 86400) {
                label = day.substring(0, 8);
            } else {
                label = day;
            }
            lastDay = day;
            return label;
        });
    }

    function byX(a, b) {
        return a.x - b.x;
    }

    /** the first index of a sorted list with x ≥ value */
    function lowerBound(points, value) {
        var lo = 0, hi = points.length;
        while (lo < hi) {
            var mid = (lo + hi) >> 1;
            if (points[mid].x < value) {
                lo = mid + 1;
            } else {
                hi = mid;
            }
        }
        return lo;
    }

    function Chart(box) {
        var config = JSON.parse(box.dataset.config);
        this.box = box;
        this.config = config;
        this.status = box.querySelector('.lc-compare__status');
        this.chartEl = box.querySelector('.lc-compare__chart');
        this.layers = {ztf: [], aavso: [], site: [], mine: []};
        this.show = {ztf: true, aavso: true, site: true, mine: true, limits: true, doubtful: true};
        this.texts = {aavso: '', ztf: ''};
        this.hiddenBands = {};
        this.history = [];
        this.hover = null;

        var self = this;
        config.ours.forEach(function (m) {
            var p = Object.assign({x: toUnix(m.jd)}, m);
            self.layers[m.mine ? 'mine' : 'site'].push(p);
        });
        // the lookups (lowerBound) need them by time
        this.layers.site.sort(byX);
        this.layers.mine.sort(byX);
        this.ourExtent = this.extent(this.layers.site.concat(this.layers.mine));
        this.window = this.ourExtent.slice();

        this.build();
        this.renderControls();
        this.loadReferences();
    }

    Chart.prototype.color = function (band, layer) {
        return layer === 'ztf' ? this.config.ztfColor : this.config.colors[band] || this.config.defaultColor;
    };

    Chart.prototype.extent = function (points) {
        var min = Infinity, max = -Infinity;
        points.forEach(function (p) {
            min = Math.min(min, p.x);
            max = Math.max(max, p.x);
        });
        // a single night gets at least an hour on both sides
        var margin = Math.max((max - min) * 0.04, 1800);
        return [min - margin, max + margin];
    };

    Chart.prototype.visible = function (p, layer) {
        return this.show[layer] && !this.hiddenBands[p.band] && (this.show.limits || !p.limit) &&
            (this.show.doubtful || !p.doubtful);
    };

    /** the magnitude range of the points shown in the x range, with a margin; bright is up (the scale runs down) */
    Chart.prototype.yRange = function (u) {
        var x = u.scales.x.min != null ? u.scales.x : {min: this.window[0], max: this.window[1]};
        var min = Infinity, max = -Infinity, self = this;
        ORDER.forEach(function (layer) {
            var points = self.layers[layer];
            for (var i = lowerBound(points, x.min); i < points.length && points[i].x <= x.max; i++) {
                var p = points[i];
                if (self.visible(p, layer)) {
                    min = Math.min(min, p.mag - (p.err || 0));
                    max = Math.max(max, p.mag + (p.err || 0));
                }
            }
        });
        if (min === Infinity) {
            return [10, 12];
        }
        // at least 0.3 mag high, around the middle
        var span = Math.max(max - min, 0.3), middle = (min + max) / 2;
        return [middle - span / 2 - span * 0.08, middle + span / 2 + span * 0.12];
    };

    Chart.prototype.yScale = function (u) {
        var range = this.yRange(u);
        return {min: range[0], max: range[1]};
    };

    Chart.prototype.size = function () {
        var width = this.chartEl.clientWidth || 800;
        return {width: width, height: Math.max(260, Math.min(460, Math.round(width * 0.45)))};
    };

    Chart.prototype.build = function () {
        var self = this;
        var axis = {
            stroke: '#9aa9ac',
            grid: {stroke: 'rgba(74, 91, 97, .45)', width: 1},
            ticks: {stroke: 'rgba(74, 91, 97, .6)', width: 1},
            font: '12px Inter, Helvetica, Arial, sans-serif',
            labelFont: '12px Inter, Helvetica, Arial, sans-serif'
        };
        var opts = Object.assign(this.size(), {
            tzDate: function (ts) { return uPlot.tzDate(new Date(ts * 1000), 'Etc/UTC'); },
            legend: {show: false},
            cursor: {
                drag: {x: true, y: false, setScale: true},
                points: {show: false},
                y: false,
                // ours shows the whole time span, uPlot's would fit only the data
                bind: {dblclick: function () { return null; }}
            },
            scales: {
                x: {time: true, range: function (u, min, max) { return [min, max]; }},
                y: {dir: -1, auto: false}
            },
            axes: [
                Object.assign({}, axis, {values: timeValues, space: 70}),
                Object.assign({}, axis, {
                    label: 'magnitúdó',
                    size: 56,
                    values: function (u, splits, axisIdx, space, incr) {
                        var digits = incr < 0.01 ? 3 : incr < 0.1 ? 2 : 1;
                        return splits.map(function (v) { return decimal(v, digits); });
                    }
                })
            ],
            series: [{}, {paths: function () { return null; }, points: {show: false}}],
            hooks: {
                draw: [function (u) { self.draw(u); }],
                setCursor: [function (u) { self.onCursor(u); }],
                setScale: [function (u, key) { self.onScale(u, key); }]
            }
        });
        this.u = new uPlot(opts, this.data(), this.chartEl);
        this.setX({min: this.window[0], max: this.window[1]});
        this.history = [];

        this.tip = document.createElement('div');
        this.tip.className = 'lc-compare__tip';
        this.tip.hidden = true;
        this.u.over.appendChild(this.tip);

        // a click (not a drag) on our point opens its upload
        var down = null;
        this.u.over.addEventListener('mousedown', function (e) { down = [e.clientX, e.clientY]; });
        this.u.over.addEventListener('click', function (e) {
            var moved = down && Math.abs(e.clientX - down[0]) + Math.abs(e.clientY - down[1]) > 3;
            if (!moved && self.hover && self.hover.url) {
                location.href = self.hover.url;
            }
        });
        this.u.over.addEventListener('dblclick', function () { self.zoom('all'); });

        if (window.ResizeObserver) {
            new ResizeObserver(function () { self.u.setSize(self.size()); }).observe(this.chartEl);
        }
    };

    /**
     * uPlot needs aligned data: the times of every point plus the window edges; the one series is never drawn (the
     * y scale is set by onScale() from yRange())
     */
    Chart.prototype.data = function () {
        var xs = [this.window[0], this.window[1]];
        var self = this;
        ORDER.forEach(function (layer) {
            self.layers[layer].forEach(function (p) { xs.push(p.x); });
        });
        xs.sort(function (a, b) { return a - b; });
        return [xs, xs.map(function () { return 11; })];
    };

    Chart.prototype.onScale = function (u, key) {
        if (key !== 'x') {
            return;
        }
        var scale = {min: u.scales.x.min, max: u.scales.x.max};
        if (!this.restoring && this.lastScale &&
            (this.lastScale.min !== scale.min || this.lastScale.max !== scale.max)) {
            this.history.push(this.lastScale);
        }
        this.lastScale = scale;
        this.box.querySelector('[data-zoom="back"]').disabled = !this.history.length;
        // the y scale is ours (auto: false): the magnitudes follow the points in the new time range; uPlot drops a
        // setScale called inside its own setScale hook, so right after it
        var self = this;
        Promise.resolve().then(function () { u.setScale('y', self.yScale(u)); });
    };

    Chart.prototype.zoom = function (what) {
        var range;
        if (what === 'back') {
            if (!this.history.length) {
                return;
            }
            range = this.history.pop();
        } else if (what === 'ours') {
            range = {min: this.ourExtent[0], max: this.ourExtent[1]};
        } else {
            range = {min: this.window[0], max: this.window[1]};
        }
        this.setX(range, what === 'back');
    };

    /** sets the time range; a restoring one is not added to the history */
    Chart.prototype.setX = function (range, restoring) {
        this.restoring = !!restoring;
        this.u.setScale('x', range);
        this.restoring = false;
    };

    /** after a change of the shown points: the y range follows them */
    Chart.prototype.refresh = function () {
        this.u.setScale('y', this.yScale(this.u));
        this.u.redraw();
    };

    Chart.prototype.draw = function (u) {
        var ctx = u.ctx, dpr = devicePixelRatio || 1, self = this;
        var b = u.bbox;
        ctx.save();
        ctx.beginPath();
        ctx.rect(b.left, b.top, b.width, b.height);
        ctx.clip();

        // the range of VSX
        if (this.config.range) {
            var top = u.valToPos(this.config.range[0], 'y', true);
            var bottom = u.valToPos(this.config.range[1], 'y', true);
            ctx.fillStyle = 'rgba(255, 255, 255, .04)';
            ctx.fillRect(b.left, top, b.width, bottom - top);
            ctx.setLineDash([4 * dpr, 4 * dpr]);
            ctx.strokeStyle = 'rgba(154, 169, 172, .5)';
            ctx.lineWidth = dpr;
            ctx.beginPath();
            ctx.moveTo(b.left, top);
            ctx.lineTo(b.left + b.width, top);
            ctx.moveTo(b.left, bottom);
            ctx.lineTo(b.left + b.width, bottom);
            ctx.stroke();
            ctx.setLineDash([]);
        }

        var x = u.scales.x;
        ORDER.forEach(function (layer) {
            var points = self.layers[layer];
            var from = lowerBound(points, x.min);
            var count = 0;
            for (var i = from; i < points.length && points[i].x <= x.max; i++) {
                count++;
            }
            // the error bars of a reference only when they can be seen
            var bars = !isReference(layer) || count < 1500;
            for (i = from; i < from + count; i++) {
                var p = points[i];
                if (self.visible(p, layer)) {
                    self.drawPoint(ctx, u, p, layer, bars, dpr);
                }
            }
        });
        if (this.hover) {
            this.drawPoint(ctx, u, this.hover, this.hover.layer, true, dpr, true);
        }
        ctx.restore();
    };

    Chart.prototype.drawPoint = function (ctx, u, p, layer, bars, dpr, highlighted) {
        var cx = u.valToPos(p.x, 'x', true);
        var cy = u.valToPos(p.mag, 'y', true);
        var color = this.color(p.band, layer);
        var aavso = isReference(layer);
        ctx.globalAlpha = highlighted ? 1 : (aavso ? (layer === 'ztf' ? 0.6 : 0.5) : (p.doubtful ? 0.4 : 1)) * (p.limit ? 0.75 : 1);
        ctx.strokeStyle = color;
        ctx.fillStyle = color;
        ctx.lineWidth = (aavso ? 1 : 1.5) * dpr;

        if (bars && p.err && !p.limit) {
            ctx.beginPath();
            ctx.moveTo(cx, u.valToPos(p.mag - p.err, 'y', true));
            ctx.lineTo(cx, u.valToPos(p.mag + p.err, 'y', true));
            ctx.stroke();
        }

        var r = (aavso ? 2.2 : layer === 'mine' ? 6 : 4.5) * dpr;
        if (highlighted) {
            r += 2 * dpr;
        }
        ctx.beginPath();
        if (p.limit) {
            // ▽: fainter than this
            ctx.moveTo(cx - r, cy - r * 0.8);
            ctx.lineTo(cx + r, cy - r * 0.8);
            ctx.lineTo(cx, cy + r * 0.8);
            ctx.closePath();
        } else if (layer === 'mine') {
            // ◆
            ctx.moveTo(cx, cy - r);
            ctx.lineTo(cx + r, cy);
            ctx.lineTo(cx, cy + r);
            ctx.lineTo(cx - r, cy);
            ctx.closePath();
        } else {
            ctx.arc(cx, cy, r, 0, 2 * Math.PI);
        }

        if (aavso) {
            ctx.fill();
        } else {
            ctx.fillStyle = p.estimated || p.limit ? '#080c0d' : color;
            ctx.fill();
            ctx.strokeStyle = layer === 'mine' ? '#ffffff' : (p.estimated || p.limit ? color : '#080c0d');
            ctx.lineWidth = (layer === 'mine' ? 2 : 1.5) * dpr;
            ctx.stroke();
        }
        if (highlighted) {
            ctx.strokeStyle = '#ffffff';
            ctx.lineWidth = 2 * dpr;
            ctx.stroke();
        }
        ctx.globalAlpha = 1;
    };

    /** the point nearest the cursor within 10 px, ours before the references' */
    Chart.prototype.onCursor = function (u) {
        if (!this.tip) {
            // uPlot calls it while it is being built
            return;
        }
        var left = u.cursor.left, top = u.cursor.top, best = null, bestDist = 100, self = this;
        if (left != null && left >= 0) {
            var x0 = u.posToVal(left - 10, 'x'), x1 = u.posToVal(left + 10, 'x');
            ['mine', 'site', 'aavso', 'ztf'].forEach(function (layer) {
                var points = self.layers[layer];
                for (var i = lowerBound(points, x0); i < points.length && points[i].x <= x1; i++) {
                    var p = points[i];
                    if (!self.visible(p, layer)) {
                        continue;
                    }
                    var dx = u.valToPos(p.x, 'x') - left, dy = u.valToPos(p.mag, 'y') - top;
                    // ours win over the references' at the same distance
                    var dist = dx * dx + dy * dy - (isReference(layer) ? 0 : 20);
                    if (dist < bestDist) {
                        bestDist = dist;
                        best = Object.assign({layer: layer}, p);
                    }
                }
            });
        }
        var changed = (best && best.x + best.mag) !== (this.hover && this.hover.x + this.hover.mag);
        this.hover = best;
        this.showTip(u, best);
        u.over.style.cursor = best && best.url ? 'pointer' : '';
        if (changed) {
            u.redraw(false);
        }
    };

    Chart.prototype.showTip = function (u, p) {
        if (!p) {
            this.tip.hidden = true;
            return;
        }
        var source = p.layer === 'ztf' ? 'ZTF g · ' + p.oid
            : p.layer === 'aavso' ? 'AAVSO' + (p.obscode ? ' · ' + p.obscode : '')
            : p.layer === 'mine' ? 'Saját mérés' : 'eszleles.hu' + (p.observer ? ' · ' + p.observer : '');
        var value = (p.limit ? '> ' : '') + decimal(p.mag, p.layer === 'aavso' && !p.err ? 1 : 2) +
            (p.err && !p.limit ? ' ± ' + decimal(p.err, 2) : '') + ' ' + p.band +
            (p.estimated ? ' (becsült)' : '');
        var lines = [source, formatTime(p.x, !isReference(p.layer)) + ' UT', value];
        if (p.flags && p.flags.length) {
            lines.push(p.flags.join(', '));
        }
        this.tip.textContent = '';
        lines.forEach(function (line, i) {
            var div = document.createElement('div');
            div.textContent = line;
            if (i === 0) {
                div.className = 'lc-compare__tip-source';
            }
            this.tip.appendChild(div);
        }, this);
        this.tip.hidden = false;
        var px = u.valToPos(p.x, 'x'), py = u.valToPos(p.mag, 'y');
        var width = u.over.clientWidth;
        this.tip.style.left = (px > width - 220 ? px - this.tip.offsetWidth - 12 : px + 12) + 'px';
        this.tip.style.top = Math.max(0, py - 12) + 'px';
    };

    Chart.prototype.renderControls = function () {
        var self = this;
        var layers = this.box.querySelector('.lc-compare__layers');
        var bands = this.box.querySelector('.lc-compare__bands');
        layers.textContent = '';
        bands.textContent = '';

        function checkbox(parent, label, checked, onChange, color) {
            var el = document.createElement('label');
            el.className = 'lc-compare__toggle';
            var input = document.createElement('input');
            input.type = 'checkbox';
            input.checked = checked;
            input.addEventListener('change', function () {
                onChange(input.checked);
                self.refresh();
            });
            el.appendChild(input);
            if (color) {
                var dot = document.createElement('span');
                dot.className = 'lc-compare__dot';
                dot.style.background = color;
                el.appendChild(dot);
            }
            el.appendChild(document.createTextNode(' ' + label));
            parent.appendChild(el);
        }

        LAYERS.forEach(function (layer) {
            var n = self.layers[layer.key].length;
            if (n) {
                checkbox(layers, layer.label + ' (' + n + ')', self.show[layer.key], function (on) { self.show[layer.key] = on; },
                    layer.key === 'ztf' ? self.config.ztfColor : null);
            }
        });
        var all = this.layers.aavso.concat(this.layers.site, this.layers.mine);
        // ZTF g has its own color and checkbox, it is not among the bands
        if (all.some(function (p) { return p.limit; })) {
            checkbox(layers, 'Felső határok', this.show.limits, function (on) { self.show.limits = on; });
        }
        if (all.some(function (p) { return p.doubtful; })) {
            checkbox(layers, 'Kétes', this.show.doubtful, function (on) { self.show.doubtful = on; });
        }

        var counts = {};
        all.forEach(function (p) { counts[p.band] = (counts[p.band] || 0) + 1; });
        Object.keys(counts).sort(function (a, b) { return counts[b] - counts[a]; }).forEach(function (band) {
            checkbox(bands, band, !self.hiddenBands[band], function (on) {
                if (on) {
                    delete self.hiddenBands[band];
                } else {
                    self.hiddenBands[band] = true;
                }
            }, self.color(band));
        });
    };

    Chart.prototype.loadReferences = function () {
        var self = this;
        var loading = this.box.querySelector('.lc-compare__loading');
        loading.hidden = false;
        this.setStatus('aavso', '');
        fetch(this.config.aavsoUrl, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) {
                if (!r.ok) {
                    throw new Error(r.status);
                }
                return r.json();
            })
            .then(function (data) {
                loading.hidden = true;
                self.setReferences(data);
            })
            .catch(function () {
                loading.hidden = true;
                self.setStatus('aavso', 'Nem sikerült betölteni az AAVSO és a ZTF adatait.');
            });
    };

    /** one line per reference in the status: what is shown of it, or why nothing */
    Chart.prototype.setStatus = function (key, text) {
        this.texts[key] = text;
        var status = this.status, texts = this.texts;
        status.textContent = '';
        ['aavso', 'ztf'].forEach(function (k) {
            if (texts[k]) {
                var line = document.createElement('div');
                line.textContent = texts[k];
                status.appendChild(line);
            }
        });
    };

    function day(jd) {
        return formatTime(toUnix(jd)).substring(0, 11);
    }

    Chart.prototype.aavsoText = function (data) {
        if (data.status === 'no_token') {
            return 'AAVSO: nincs token, ezért nem látszik.';
        }
        if (data.status !== 'ok') {
            return 'AAVSO: ' + (data.error || 'most nem válaszolt.');
        }
        var count = data.observations.length;
        var text = count
            ? 'AAVSO: ' + count + ' észlelés, ' + day(data.from) + ' – ' + day(data.to) +
                (data.truncated ? ' (még nem mind: a többit a következő megnyitások töltik be)' : '')
            : 'AAVSO: ' + (data.truncated || data.error ? 'ebből az időszakból még nincs adatunk.'
                : 'nincs észlelése erről a csillagról ebben az időszakban.');
        // stored data shows even when AAVSO can not be asked now
        return data.error ? text + ' ' + data.error : text;
    };

    Chart.prototype.ztfText = function (ztf) {
        var count = ztf.observations.length;
        var shown = count ? 'ZTF g: ' + count + ' pont, ' + day(ztf.observations[0].jd) + ' – ' +
            day(ztf.observations[count - 1].jd) + (ztf.fetched ? ' (lekérve ' + ztf.fetched + ')' : '') : '';
        if (ztf.status === 'waiting') {
            return (shown ? shown + '; ' : 'ZTF g: ') + 'a lekérése sorban áll, a háttérben töltődik be (csillagonként ' +
                'kb. egy perc), nézz vissza később.';
        }
        if (ztf.status === 'failed') {
            return 'ZTF g: a lekérése többször sem sikerült (' + ztf.error + ').';
        }
        if (ztf.status === 'none') {
            return 'ZTF g: ennek a csillagnak még nem kértük le (a következő feltöltése után lesz).';
        }
        if (!count) {
            return 'ZTF g: ' + (ztf.southern ? 'a ZTF nem látja ezt az égrészt.'
                : 'nincs jó mérése erről a csillagról (a 12,5 magnál fényesebbeken telítődik).');
        }
        return shown;
    };

    Chart.prototype.setReferences = function (data) {
        this.setStatus('aavso', this.aavsoText(data));
        if (data.ztf) {
            this.setStatus('ztf', this.ztfText(data.ztf));
            // its own color, the band only for the tip
            this.layers.ztf = data.ztf.observations.map(function (o) {
                return Object.assign({x: toUnix(o.jd), band: 'g'}, o);
            });
        }
        if (data.status === 'ok' && data.observations.length) {
            this.layers.aavso = data.observations.map(function (o) { return Object.assign({x: toUnix(o.jd)}, o); }).sort(byX);
        }
        if (!this.layers.aavso.length && !this.layers.ztf.length) {
            return;
        }

        // "Teljes" shows everything, the first view the time around ours that AAVSO was asked for
        var all = this.extent(ORDER.reduce(function (list, layer) { return list.concat(this.layers[layer]); }.bind(this), []));
        var focus = this.ourExtent.slice();
        if (data.from != null && data.to != null) {
            focus = [Math.min(focus[0], toUnix(data.from)), Math.max(focus[1], toUnix(data.to))];
        }
        this.window = [Math.min(all[0], focus[0]), Math.max(all[1], focus[1])];
        // no reference point near ours (ZTF's public data end some months ago): the whole span, not an empty view
        var near = ['aavso', 'ztf'].some(function (layer) {
            var points = this.layers[layer], i = lowerBound(points, focus[0]);
            return i < points.length && points[i].x <= focus[1];
        }, this);
        if (!near) {
            focus = this.window;
        }
        this.u.setData(this.data(), false);
        this.renderControls();
        this.setX({min: focus[0], max: focus[1]});
        this.history = [];
        this.box.querySelector('[data-zoom="back"]').disabled = true;
    };

    document.addEventListener('DOMContentLoaded', function () {
        if (!window.uPlot) {
            return;
        }
        document.querySelectorAll('.lc-compare[data-config]').forEach(function (box) {
            var start = box.querySelector('.lc-compare__start');
            start.addEventListener('click', function () {
                start.hidden = true;
                // shown first: uPlot takes the width of the box
                box.querySelector('.lc-compare__body').hidden = false;
                var chart = box.lcCompare = new Chart(box);
                box.querySelectorAll('[data-zoom]').forEach(function (button) {
                    button.addEventListener('click', function () { chart.zoom(button.dataset.zoom); });
                });
            });
        });
    });
})();
