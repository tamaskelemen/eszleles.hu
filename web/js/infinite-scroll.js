/**
 * Endless lists rendered by the InfiniteList widget: the next batch is loaded as the end of the list comes near.
 *
 * Without IntersectionObserver, or after a failed load, a "Továbbiak betöltése" button loads the next one.
 *
 * A list with data-remember keeps its loaded batches and the scroll position in sessionStorage when the page is left,
 * and gets them back when the visitor returns with Back / Forward.
 */
(function infiniteScroll() {
    'use strict';

    // an older saved state is not restored
    var REMEMBER_FOR = 30 * 60 * 1000;

    function isBackForward() {
        try {
            var entries = performance.getEntriesByType('navigation');
            if (entries.length) {
                return entries[0].type === 'back_forward';
            }
            return performance.navigation && performance.navigation.type === 2;
        } catch (e) {
            return false;
        }
    }

    function init(root) {
        var items = root.querySelector('[data-infinite-items]');
        var sentinel = root.querySelector('[data-infinite-sentinel]');
        var status = root.querySelector('[data-infinite-status]');
        var moreButton = root.querySelector('[data-infinite-more]');
        var allButton = root.querySelector('[data-infinite-all]');

        var cursor = root.dataset.cursor || null;
        var loadsLeft = root.dataset.loadsLeft === '' ? Infinity : parseInt(root.dataset.loadsLeft, 10);
        // starts loading this far before the end of the list is in view
        var preload = parseInt(root.dataset.preload, 10) || 0;
        var loading = false;
        // "load all" pressed while a batch was loading
        var allPending = false;
        var observer = null;
        var storageKey = root.dataset.remember ? 'infinite:' + location.pathname + location.search + '#' + root.id : null;

        function save() {
            try {
                sessionStorage.setItem(storageKey, JSON.stringify({
                    html: items.innerHTML,
                    cursor: cursor,
                    loadsLeft: loadsLeft === Infinity ? null : loadsLeft,
                    scrollY: window.scrollY,
                    savedAt: Date.now()
                }));
            } catch (e) {
                // storage is full or blocked, Back simply starts from the top
            }
        }

        function restore() {
            var saved = null;
            try {
                saved = JSON.parse(sessionStorage.getItem(storageKey));
            } catch (e) {
                return;
            }
            if (!saved || typeof saved.html !== 'string' || Date.now() - saved.savedAt > REMEMBER_FOR) {
                return;
            }

            items.innerHTML = saved.html;
            // without a sentinel the page has nothing more to load
            cursor = sentinel ? saved.cursor || null : null;
            loadsLeft = saved.loadsLeft === null ? Infinity : saved.loadsLeft;

            var empty = root.querySelector('.infinite__empty');
            if (empty && items.children.length) {
                empty.parentNode.removeChild(empty);
            }

            if ('scrollRestoration' in history) {
                history.scrollRestoration = 'manual';
            }
            window.scrollTo(0, saved.scrollY);
            // images above may change the height until they are loaded
            window.addEventListener('load', function scrollAgain() {
                window.scrollTo(0, saved.scrollY);
            });
        }

        if (storageKey) {
            if (isBackForward()) {
                restore();
            }
            window.addEventListener('pagehide', save);
        }

        function hasMore() {
            return cursor !== null && loadsLeft > 0;
        }

        function finish() {
            if (observer) {
                observer.disconnect();
                observer = null;
            }
            [sentinel, moreButton, allButton].forEach(function remove(element) {
                if (element && element.parentNode) {
                    element.parentNode.removeChild(element);
                }
            });
        }

        // observing again checks at once whether the end is still in view, e.g. on a tall screen
        function watch() {
            if (!observer) {
                return;
            }
            observer.unobserve(sentinel);
            observer.observe(sentinel);
        }

        function load(all) {
            if (loading) {
                allPending = allPending || all;
                return;
            }
            if (!hasMore()) {
                return;
            }
            loading = true;
            root.classList.add('is-loading');
            items.setAttribute('aria-busy', 'true');
            status.textContent = 'Betöltés…';
            if (moreButton) {
                moreButton.hidden = true;
            }

            var url = new URL(root.dataset.url, window.location.href);
            url.searchParams.set('utana', cursor);
            if (all) {
                url.searchParams.set('osszes', '1');
            }

            fetch(url.toString(), {
                credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
            })
                .then(function checkResponse(response) {
                    if (!response.ok) {
                        throw new Error(response.status);
                    }
                    return response.json();
                })
                .then(function append(response) {
                    items.insertAdjacentHTML('beforeend', response.html);
                    cursor = response.next || null;
                    if (!all) {
                        loadsLeft--;
                    }
                    status.textContent = '';

                    if (hasMore()) {
                        if (!observer && moreButton) {
                            moreButton.hidden = false;
                        }
                        watch();
                    } else {
                        finish();
                    }
                })
                .catch(function showError() {
                    status.textContent = 'Nem sikerült betölteni a továbbiakat.';
                    if (moreButton) {
                        moreButton.hidden = false;
                    }
                })
                .finally(function done() {
                    loading = false;
                    root.classList.remove('is-loading');
                    items.removeAttribute('aria-busy');
                    if (allPending) {
                        allPending = false;
                        load(true);
                    }
                });
        }

        if (!hasMore()) {
            finish();
            return;
        }

        if ('IntersectionObserver' in window && !root.dataset.manual) {
            observer = new IntersectionObserver(function onIntersect(entries) {
                if (entries.some(function isVisible(entry) { return entry.isIntersecting; })) {
                    load(false);
                }
            }, {rootMargin: '0px 0px ' + preload + 'px 0px'});
            observer.observe(sentinel);
        } else if (moreButton) {
            moreButton.hidden = false;
        }

        if (moreButton) {
            moreButton.addEventListener('click', function onMore() {
                load(false);
            });
        }
        if (allButton) {
            allButton.addEventListener('click', function onAll() {
                load(true);
            });
        }
    }

    document.querySelectorAll('[data-infinite]').forEach(init);
})();
