// The cookie banner: Google Analytics is loaded only after "Elfogadom" (window.loadAnalytics, views/layouts/main.php).
// The choice is kept in localStorage; "Süti beállítások" in the footer shows the banner again.
(function cookieConsent() {
    let banner = document.getElementById('cookie-consent');

    if (!banner) {
        return;
    }

    function stored() {
        try {
            return localStorage.getItem('cookie-consent');
        } catch (e) {
            return null;
        }
    }

    // removes the _ga cookies, set on the domain and its parents
    function removeAnalyticsCookies() {
        let parts = location.hostname.split('.');
        let domains = [''];
        for (let i = 0; i < parts.length - 1; i++) {
            domains.push('; domain=.' + parts.slice(i).join('.'));
        }

        document.cookie.split(';').forEach(function (cookie) {
            let name = cookie.split('=')[0].trim();
            if (name === '_ga' || name.indexOf('_ga_') === 0 || name === '_gid' || name === '_gat') {
                domains.forEach(function (domain) {
                    document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + domain;
                });
            }
        });
    }

    function choose(value) {
        try {
            localStorage.setItem('cookie-consent', value);
        } catch (e) {
            // the choice simply does not outlive the page
        }

        if (value === 'granted') {
            if (window.loadAnalytics) {
                window.loadAnalytics();
            }
        } else {
            if (window.GA_ID) {
                window['ga-disable-' + window.GA_ID] = true;
            }
            removeAnalyticsCookies();
        }

        banner.hidden = true;
    }

    banner.querySelectorAll('[data-consent]').forEach(function (button) {
        button.addEventListener('click', function () {
            choose(button.getAttribute('data-consent'));
        });
    });

    let settings = document.getElementById('cookie-settings');
    if (settings) {
        settings.addEventListener('click', function () {
            banner.hidden = false;
            banner.querySelector('[data-consent="granted"]').focus();
        });
    }

    let choice = stored();
    if (choice !== 'granted' && choice !== 'denied') {
        banner.hidden = false;
    }
})();
