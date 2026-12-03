/**
 * Műhely / Változócsillagok, the star list (views/variable-star/index.php): an opened row loads its details and
 * light curve once (data-url); #csillag-<id> in the address opens that row; the selects of the filters submit at once;
 * a shift-click on a sortable column head adds it as one more sort condition (data-add-href).
 */
(function () {
    function load(item) {
        if (item.dataset.loaded) {
            return;
        }
        item.dataset.loaded = '1';
        var panel = item.querySelector('.vs-item__panel');
        fetch(item.dataset.url, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) {
                if (!r.ok) {
                    throw new Error(r.status);
                }
                return r.text();
            })
            .then(function (html) { panel.innerHTML = html; })
            .catch(function () {
                delete item.dataset.loaded;
                panel.innerHTML = '<div class="alert alert-warning mb-0">Nem sikerült betölteni, próbáld újra.</div>';
            });
    }

    // an info tip in a row explains, it does not open the row
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('.vs-item__summary .info-tip')) {
            e.preventDefault();
        }
    }, true);

    document.addEventListener('click', function (e) {
        var head = e.target.closest && e.target.closest('.vs-sort-head[data-add-href]');
        if (head && e.shiftKey) {
            e.preventDefault();
            location.href = head.dataset.addHref;
        }
    });

    // toggle does not bubble
    document.addEventListener('toggle', function (e) {
        var item = e.target;
        if (item.classList && item.classList.contains('vs-item')) {
            if (item.open) {
                load(item);
                if (history.replaceState) {
                    history.replaceState(null, '', '#' + item.id);
                }
            } else if (location.hash === '#' + item.id && history.replaceState) {
                history.replaceState(null, '', location.pathname + location.search);
            }
        }
    }, true);

    function openFromHash() {
        var item = location.hash.indexOf('#csillag-') === 0 ? document.getElementById(location.hash.substring(1)) : null;
        if (item && item.classList.contains('vs-item')) {
            item.open = true;
            item.scrollIntoView({block: 'start'});
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        openFromHash();
        document.querySelectorAll('.vs-filters select').forEach(function (select) {
            select.addEventListener('change', function () { select.form.submit(); });
        });
    });
    window.addEventListener('hashchange', openFromHash);
})();
