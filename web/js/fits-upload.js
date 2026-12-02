/**
 * The FITS upload of Műhely / Változócsillagok (views/variable-star/upload.php, README-valtozocsillagok.md).
 *
 * Every chosen file's header is read here first (the first blocks of the file), so the uploader sees the time,
 * exposure, camera and scale before anything goes over the wire. Then the upload is created on the server (names and
 * sizes), and every file is sent in chunks of the size the server gives (raw bytes, a repeated chunk is harmless);
 * the last chunk of a file queues it for the worker. At the end the page of the upload opens.
 */
(function fitsUpload() {
    const form = document.getElementById('fits-upload');
    if (!form) {
        return;
    }

    const input = document.getElementById('fits-files');
    const drop = form.querySelector('.fits-drop');
    const list = document.getElementById('fits-list');
    const summary = document.getElementById('fits-summary');
    const privacy = document.getElementById('fits-privacy');
    const error = document.getElementById('fits-error');
    const submit = document.getElementById('fits-submit');
    const progress = document.getElementById('fits-progress');
    const bar = progress.querySelector('.progress-bar');
    const progressText = document.getElementById('fits-progress-text');

    const maxBytes = parseInt(form.dataset.maxBytes, 10);
    const maxFiles = parseInt(form.dataset.maxFiles, 10);
    const extensions = form.dataset.extensions.split(',');
    const csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const csrfParam = (document.querySelector('meta[name="csrf-param"]') || {}).content || '_csrf';

    // the chosen files: {file, header, problem}
    let entries = [];
    let busy = false;

    const BLOCK = 2880;
    const SHOWN = 30;

    function extensionOf(name) {
        const dot = name.lastIndexOf('.');
        return dot < 0 ? '' : name.slice(dot + 1).toLowerCase();
    }

    function formatBytes(bytes) {
        if (bytes >= 1024 * 1024 * 1024) {
            return (bytes / 1024 / 1024 / 1024).toFixed(2).replace('.', ',') + ' GB';
        }
        if (bytes >= 1024 * 1024) {
            return (bytes / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';
        }
        return Math.max(1, Math.round(bytes / 1024)) + ' kB';
    }

    function text(tag, className, content) {
        const el = document.createElement(tag);
        if (className) {
            el.className = className;
        }
        el.textContent = content;
        return el;
    }

    /** the cards of a FITS header (and of the next one when the first has no image: a compressed .fz) */
    async function readHeader(file) {
        const buffer = await file.slice(0, BLOCK * 40).arrayBuffer();
        const bytes = new Uint8Array(buffer);
        let raw = '';
        for (let i = 0; i < bytes.length; i++) {
            raw += String.fromCharCode(bytes[i]);
        }
        if (!raw.startsWith('SIMPLE  =')) {
            return null;
        }

        const header = {HISTORY: []};
        let position = 0;
        for (let hdu = 0; hdu < 2; hdu++) {
            let ended = false;
            while (position + 80 <= raw.length) {
                const card = raw.substr(position, 80);
                position += 80;
                const key = card.slice(0, 8).trim();
                if (key === 'END') {
                    ended = true;
                    break;
                }
                if (key === 'HISTORY') {
                    header.HISTORY.push(card.slice(8).trim());
                } else if (card[8] === '=' && !(key in header && hdu > 0 && key !== 'XTENSION')) {
                    header[key] = parseValue(card.slice(10));
                }
            }
            // the image is in the next unit (fpack): skip to the start of the next block
            if (!ended || hdu > 0 || !(header.NAXIS === 0 && header.EXTEND)) {
                break;
            }
            position = Math.ceil(position / BLOCK) * BLOCK;
        }
        return header;
    }

    function parseValue(value) {
        value = value.trim();
        if (value.startsWith("'")) {
            const end = value.indexOf("'", 1);
            return value.slice(1, end < 0 ? undefined : end).trim();
        }
        value = value.split('/')[0].trim();
        if (value === 'T' || value === 'F') {
            return value === 'T';
        }
        const number = Number(value);
        return Number.isFinite(number) ? number : value;
    }

    function describe(header) {
        const parts = [];
        const date = header['DATE-AVG'] || header['DATE-OBS'];
        if (date) {
            parts.push(String(date).replace('T', ' ').slice(0, 19) + ' UT');
        }
        const exposure = header.EXPTIME || header.EXPOSURE;
        const stack = header.STACKCNT || header.NCOMBINE;
        if (exposure) {
            parts.push((stack ? stack + ' × ' : '') + String(exposure).replace('.', ',') + ' s');
        }
        const camera = header.INSTRUME ? String(header.INSTRUME).replace(/[_ -]?[0-9a-f]{6,}$/i, '') : '';
        if (camera) {
            parts.push(camera);
        }
        const width = header.ZNAXIS1 || header.NAXIS1;
        const height = header.ZNAXIS2 || header.NAXIS2;
        const planes = header.ZNAXIS3 || header.NAXIS3;
        if (width && height) {
            parts.push(width + '×' + height + ' px');
        }
        const bayer = header.BAYERPAT || header.COLORTYP;
        if (planes === 3) {
            parts.push('színes (RGB)');
        } else if (bayer && /^(RGGB|BGGR|GRBG|GBRG)$/.test(String(bayer).trim())) {
            parts.push('nyers színes (' + String(bayer).trim() + ')');
        } else {
            parts.push('fekete-fehér' + (header.FILTER ? ', ' + header.FILTER + ' szűrő' : ''));
        }
        const pixel = header.XPIXSZ || header.PIXSIZE1;
        const focal = header.FOCALLEN;
        if (pixel > 0 && focal > 0) {
            parts.push((206.265 * pixel / focal).toFixed(2).replace('.', ',') + '″/px');
        }
        return parts.join(' · ');
    }

    function warnings(header) {
        const result = [];
        if (header.HISTORY.some(function (h) { return /Histogram Transf|Stretch|Asinh|GHT/i.test(h); })) {
            result.push('Nyújtott kép: a mérés előtt megpróbáljuk visszaalakítani lineárisra.');
        }
        if (!header['DATE-OBS'] && !header['DATE-AVG']) {
            result.push('Nincs benne az észlelés ideje (DATE-OBS): fénygörbéhez nem használható.');
        }
        return result;
    }

    async function choose(files) {
        if (busy) {
            return;
        }
        entries = [];
        for (const file of files) {
            const entry = {file: file, header: null, problem: null};
            if (extensions.indexOf(extensionOf(file.name)) < 0) {
                entry.problem = 'Nem FITS fájl (' + extensions.map(function (e) { return '.' + e; }).join(', ') + ').';
            } else {
                try {
                    entry.header = await readHeader(file);
                    if (entry.header === null) {
                        entry.problem = 'Nem FITS fájl (nem „SIMPLE =” sorral kezdődik).';
                    }
                } catch (e) {
                    entry.problem = 'Nem olvasható.';
                }
            }
            entries.push(entry);
        }
        render();
    }

    function render() {
        list.innerHTML = '';
        error.hidden = true;
        const usable = entries.filter(function (e) { return !e.problem; });
        const total = usable.reduce(function (sum, e) { return sum + e.file.size; }, 0);

        entries.slice(0, SHOWN).forEach(function (entry) {
            const item = document.createElement('li');
            item.className = 'fits-list__item' + (entry.problem ? ' fits-list__item--bad' : '');
            const head = document.createElement('div');
            head.appendChild(text('strong', null, entry.file.name));
            head.appendChild(text('span', 'text-muted ml-2', formatBytes(entry.file.size)));
            item.appendChild(head);
            if (entry.problem) {
                item.appendChild(text('div', 'text-danger small', entry.problem));
            } else {
                item.appendChild(text('div', 'small', describe(entry.header)));
                warnings(entry.header).forEach(function (w) {
                    item.appendChild(text('div', 'small text-warning', '! ' + w));
                });
            }
            entry.item = item;
            list.appendChild(item);
        });
        if (entries.length > SHOWN) {
            list.appendChild(text('li', 'small text-muted', '… és még ' + (entries.length - SHOWN) + ' fájl'));
        }

        summary.hidden = entries.length === 0;
        summary.textContent = usable.length + ' FITS fájl, ' + formatBytes(total)
            + (entries.length > usable.length ? ' (' + (entries.length - usable.length) + ' nem használható, kimarad)' : '');
        privacy.hidden = usable.length === 0;

        let problem = null;
        if (total > maxBytes) {
            problem = 'Egy feltöltés legfeljebb ' + formatBytes(maxBytes) + ' lehet, ez ' + formatBytes(total) + '.';
        } else if (usable.length > maxFiles) {
            problem = 'Egyszerre legfeljebb ' + maxFiles + ' fájl tölthető fel.';
        }
        if (problem) {
            showError(problem);
        }
        submit.disabled = usable.length === 0 || problem !== null;
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = false;
    }

    function post(url, body, contentType) {
        const headers = {'X-CSRF-Token': csrfToken, 'Accept': 'application/json'};
        if (contentType) {
            headers['Content-Type'] = contentType;
        }
        return fetch(url, {method: 'POST', body: body, headers: headers, credentials: 'same-origin'})
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (data) {
                    if (!response.ok) {
                        const e = new Error(data.error || data.message || ('HTTP ' + response.status));
                        e.data = data;
                        e.status = response.status;
                        throw e;
                    }
                    return data;
                });
            });
    }

    async function sendFile(entry, fileId, chunkBytes, done, total) {
        let offset = 0;
        while (offset < entry.file.size) {
            const end = Math.min(offset + chunkBytes, entry.file.size);
            // the server's URL with placeholder numbers (so it matches the route of the chunks)
            const url = form.dataset.chunkUrl.replace('900000001', fileId).replace('900000002', offset);
            let answer = null;
            for (let attempt = 1; answer === null; attempt++) {
                try {
                    answer = await post(url, entry.file.slice(offset, end), 'application/octet-stream');
                } catch (e) {
                    if (e.status === 409 && e.data && typeof e.data.received === 'number' && attempt < 4) {
                        // the server has a different part of it: carry on from there
                        offset = e.data.received;
                        answer = {received: offset, resync: true};
                    } else if (attempt >= 4 || (e.status && e.status < 500 && e.status !== 409)) {
                        throw e;
                    } else {
                        await new Promise(function (resolve) { setTimeout(resolve, 1500 * attempt); });
                    }
                }
            }
            offset = answer.resync ? answer.received : end;
            showProgress(done + offset, total, entry.file.name);
            if (answer.status === 'failed' && answer.message) {
                entry.item && entry.item.appendChild(text('div', 'text-danger small', answer.message));
            }
        }
    }

    function showProgress(sent, total, name) {
        const percent = total ? Math.min(100, sent / total * 100) : 100;
        bar.style.width = percent.toFixed(1) + '%';
        progressText.textContent = formatBytes(sent) + ' / ' + formatBytes(total) + (name ? ' · ' + name : '');
    }

    async function upload() {
        const usable = entries.filter(function (e) { return !e.problem; });
        const total = usable.reduce(function (sum, e) { return sum + e.file.size; }, 0);
        const data = new FormData();
        data.append(csrfParam, csrfToken);
        data.append('target', document.getElementById('fits-target').value);
        data.append('note', document.getElementById('fits-note').value);
        usable.forEach(function (entry, i) {
            data.append('files[' + i + '][name]', entry.file.name);
            data.append('files[' + i + '][size]', entry.file.size);
        });

        busy = true;
        submit.disabled = true;
        input.disabled = true;
        error.hidden = true;
        progress.hidden = false;
        showProgress(0, total, '');

        try {
            const created = await post(form.dataset.createUrl, data);
            let done = 0;
            for (const file of created.files) {
                const entry = usable[file.index];
                await sendFile(entry, file.id, created.chunkBytes, done, total);
                done += entry.file.size;
            }
            progressText.textContent = 'Kész, a feldolgozó már dolgozik rajta…';
            busy = false;
            window.location.href = created.url;
        } catch (e) {
            busy = false;
            input.disabled = false;
            submit.disabled = false;
            showError('A feltöltés nem sikerült: ' + e.message);
        }
    }

    input.addEventListener('change', function () {
        choose(Array.from(input.files));
    });

    ['dragenter', 'dragover'].forEach(function (type) {
        drop.addEventListener(type, function (e) {
            e.preventDefault();
            drop.classList.add('fits-drop--over');
        });
    });
    ['dragleave', 'drop'].forEach(function (type) {
        drop.addEventListener(type, function (e) {
            e.preventDefault();
            drop.classList.remove('fits-drop--over');
        });
    });
    drop.addEventListener('drop', function (e) {
        if (!busy && e.dataTransfer && e.dataTransfer.files.length) {
            choose(Array.from(e.dataTransfer.files));
        }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!busy && !submit.disabled) {
            upload();
        }
    });

    window.addEventListener('beforeunload', function (e) {
        if (busy) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
})();
