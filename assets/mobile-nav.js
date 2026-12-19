/* Off-canvas navigation for the admin and teacher panels on phones.
 *
 * The menu icon already exists in the navbar; on small screens it opens the
 * sidebar as a drawer with a tap-anywhere backdrop instead of shrinking it to
 * a 60px icon rail. Desktop behaviour is untouched. */
(function () {
    var MOBILE_MAX = 900;
    var body = document.body;
    var backdrop = null;

    function isMobile() {
        return window.innerWidth <= MOBILE_MAX;
    }

    function ensureBackdrop() {
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'b44-nav-backdrop';
            backdrop.addEventListener('click', closeNav);
            document.body.appendChild(backdrop);
        }
        return backdrop;
    }

    function openNav() {
        ensureBackdrop();
        body.classList.add('b44-nav-open');
    }

    function closeNav() {
        body.classList.remove('b44-nav-open');
    }

    // Capture phase so the desktop rail toggle does not also run on phones.
    document.addEventListener('click', function (event) {
        if (!isMobile()) {
            return;
        }
        var opener = event.target.closest ? event.target.closest('.SidebarOpener') : null;
        if (!opener) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        if (body.classList.contains('b44-nav-open')) {
            closeNav();
        } else {
            openNav();
        }
    }, true);

    // Close the drawer once a destination is chosen.
    document.addEventListener('click', function (event) {
        if (!isMobile()) {
            return;
        }
        var link = event.target.closest ? event.target.closest('.sidebar a[href]') : null;
        if (!link) {
            return;
        }
        var href = link.getAttribute('href') || '';
        if (href !== '' && href.charAt(0) !== '#' && href.indexOf('javascript') !== 0) {
            closeNav();
        }
    }, true);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeNav();
        }
    });

    window.addEventListener('resize', function () {
        if (!isMobile()) {
            closeNav();
        }
    });
})();
