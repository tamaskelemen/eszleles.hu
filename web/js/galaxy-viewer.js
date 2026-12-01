/**
 * The image viewer of Felfedezések / Galaxismorfológia (views/galaxy-morphology/_viewer.php): the image with the
 * layers of the measurement drawn as SVG from the overlays of the worker (science/worker/galaxy.py). Coordinates are
 * the pixels of the original image, its top left corner is 0, 0. Wheel zooms, dragging moves.
 */
(function () {
    var NS = 'http://www.w3.org/2000/svg';
    var STORAGE_KEY = 'galaxy-viewer-layers';

    function el(name, attrs, parent) {
        var node = document.createElementNS(NS, name);
        Object.keys(attrs || {}).forEach(function (key) {
            node.setAttribute(key, attrs[key]);
        });
        if (parent) {
            parent.appendChild(node);
        }
        return node;
    }

    function pathOf(paths) {
        return paths.map(function (points) {
            return 'M' + points.map(function (p) { return p[0] + ' ' + p[1]; }).join('L') + 'Z';
        }).join('');
    }

    function loadLayers() {
        try {
            return JSON.parse(localStorage.getItem(STORAGE_KEY)) || {};
        } catch (e) {
            return {};
        }
    }

    function saveLayers(state) {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
        } catch (e) {
        }
    }

    function init(root) {
        var config = JSON.parse(root.getAttribute('data-config'));
        var o = config.overlays || {};
        var size = o.size || [1000, 1000];
        var svg = root.querySelector('svg');
        var layers = {};

        el('image', {href: config.image, x: 0, y: 0, width: size[0], height: size[1], class: 'gm-layer-image',
            preserveAspectRatio: 'none'}, svg);
        layers.image = svg.lastChild;

        function group(key) {
            layers[key] = el('g', {class: 'gm-layer gm-layer--' + key}, svg);
            return layers[key];
        }

        // the reference isophote, filled
        var mask = group('mask');
        (o.contours || []).forEach(function (c) {
            if (c.reference) {
                el('path', {d: pathOf(c.paths), 'fill-rule': 'evenodd'}, mask);
            }
        });

        var contours = group('contours');
        (o.contours || []).forEach(function (c) {
            if (!c.reference) {
                var path = el('path', {d: pathOf(c.paths)}, contours);
                el('title', {}, path).textContent = c.level + 'σ';
            }
        });

        var e = o.ellipse;
        var ellipse = group('ellipse');
        if (e) {
            var g = el('g', {transform: 'translate(' + e.x + ' ' + e.y + ') rotate(' + e.angle + ')'}, ellipse);
            el('ellipse', {cx: 0, cy: 0, rx: e.a, ry: e.b}, g);
            el('line', {x1: -e.a, y1: 0, x2: e.a, y2: 0, class: 'gm-axis-major'}, g);
            el('line', {x1: 0, y1: -e.b, x2: 0, y2: e.b, class: 'gm-axis-minor'}, g);
        }

        var center = group('center');
        if (e) {
            var r = Math.max(e.a * 0.08, 4);
            el('line', {x1: e.x - r, y1: e.y, x2: e.x + r, y2: e.y}, center);
            el('line', {x1: e.x, y1: e.y - r, x2: e.x, y2: e.y + r}, center);
        }

        var catalog = group('catalog');
        if (o.catalog) {
            el('path', {d: pathOf([o.catalog.outline])}, catalog);
            el('circle', {cx: o.catalog.x, cy: o.catalog.y, r: 3}, catalog);
        }

        var stars = group('stars');
        (o.stars || []).forEach(function (s) {
            var circle = el('circle', {cx: s[0], cy: s[1], r: Math.max(s[2], 2)}, stars);
            el('title', {}, circle).textContent = 'FWHM ' + s[2].toFixed(1) + ' px';
        });

        var sources = group('sources');
        (o.sources || []).forEach(function (s) {
            el('circle', {cx: s[0], cy: s[1], r: 1.5}, sources);
        });

        var neighbors = group('neighbors');
        (o.neighbors || []).forEach(function (n) {
            el('circle', {cx: n.x, cy: n.y, r: 4}, neighbors);
            el('text', {x: n.x + 8, y: n.y - 8}, neighbors).textContent = n.name;
        });

        // the layers on and off, remembered
        var saved = loadLayers();
        root.querySelectorAll('input[data-layer]').forEach(function (input) {
            var key = input.getAttribute('data-layer');
            if (saved.hasOwnProperty(key)) {
                input.checked = saved[key];
            }
            var apply = function () {
                if (layers[key]) {
                    layers[key].style.display = input.checked ? '' : 'none';
                }
            };
            apply();
            input.addEventListener('change', function () {
                apply();
                saved[key] = input.checked;
                saveLayers(saved);
            });
        });

        // the view: x, y, width, height in image pixels
        var view;

        function setView(x, y, w, h) {
            view = {x: x, y: y, w: w, h: h};
            svg.setAttribute('viewBox', [x, y, w, h].join(' '));
            // the text of the labels stays readable
            var scale = w / svg.clientWidth || 1;
            neighbors.setAttribute('font-size', 14 * scale);
        }

        function fit(cx, cy, w, h) {
            var ratio = svg.clientWidth / svg.clientHeight || 1.5;
            if (w / h < ratio) {
                w = h * ratio;
            } else {
                h = w / ratio;
            }
            setView(cx - w / 2, cy - h / 2, w, h);
        }

        var views = {
            galaxy: function () {
                var a = e ? e.a * 1.5 : size[0] / 4;
                fit(e ? e.x : size[0] / 2, e ? e.y : size[1] / 2, 2 * a, 2 * a);
            },
            region: function () {
                var r = config.region || [0, 0, size[0], size[1]];
                fit((r[0] + r[2]) / 2, (r[1] + r[3]) / 2, r[2] - r[0], r[3] - r[1]);
            },
            full: function () {
                fit(size[0] / 2, size[1] / 2, size[0], size[1]);
            }
        };

        root.querySelectorAll('[data-view]').forEach(function (button) {
            button.addEventListener('click', function () {
                views[button.getAttribute('data-view')]();
            });
        });
        views.galaxy();
        window.addEventListener('resize', function () {
            fit(view.x + view.w / 2, view.y + view.h / 2, view.w, view.h);
        });

        function toImage(event) {
            var rect = svg.getBoundingClientRect();
            return {
                x: view.x + (event.clientX - rect.left) / rect.width * view.w,
                y: view.y + (event.clientY - rect.top) / rect.height * view.h
            };
        }

        svg.addEventListener('wheel', function (event) {
            event.preventDefault();
            var p = toImage(event);
            var k = event.deltaY > 0 ? 1.2 : 1 / 1.2;
            setView(p.x - (p.x - view.x) * k, p.y - (p.y - view.y) * k, view.w * k, view.h * k);
        }, {passive: false});

        var drag = null;
        svg.addEventListener('pointerdown', function (event) {
            drag = {x: event.clientX, y: event.clientY, view: view};
            svg.setPointerCapture(event.pointerId);
            svg.classList.add('is-dragging');
        });
        svg.addEventListener('pointermove', function (event) {
            if (!drag) {
                return;
            }
            var rect = svg.getBoundingClientRect();
            var dx = (event.clientX - drag.x) / rect.width * drag.view.w;
            var dy = (event.clientY - drag.y) / rect.height * drag.view.h;
            setView(drag.view.x - dx, drag.view.y - dy, drag.view.w, drag.view.h);
        });
        ['pointerup', 'pointercancel'].forEach(function (type) {
            svg.addEventListener(type, function () {
                drag = null;
                svg.classList.remove('is-dragging');
            });
        });
    }

    document.querySelectorAll('.gm-viewer').forEach(init);

    // the rows of the comparison open their image
    document.querySelectorAll('.gm-compare tr[data-href]').forEach(function (row) {
        row.addEventListener('click', function (event) {
            if (!event.target.closest('a')) {
                window.location = row.getAttribute('data-href');
            }
        });
    });
})();
