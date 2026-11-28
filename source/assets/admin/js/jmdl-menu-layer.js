/* Canonical human-readable source corresponding to assets/admin/js/jmdl-menu-layer.js */
(function () {
    'use strict';
    function init() {
        var body = document.body;
        var jmdl = document.getElementById('toplevel_page_jmdl');
        if (!body || !jmdl || !body.classList.contains('wbam-jmdl-active-plugin')) {
            return;
        }
        var submenu = jmdl.querySelector(':scope > .wp-submenu');
        if (!submenu) {
            return;
        }
        function pageParamFromHref(href) {
            try {
                return new URL(href, window.location.href).searchParams.get('page') || '';
            }  catch (e) {
                return '';
            }
        }
        var currentPage = new URLSearchParams(window.location.search).get('page') || '';
        if (!currentPage) {
            return;
        }
        var isWbamPage = currentPage === 'wbam-dashboard' || currentPage.indexOf('wbam-') === 0;
        Array.prototype.forEach.call(submenu.querySelectorAll('li'), function (li) {
            var link = li.querySelector(':scope > a');
            if (!link) {
                return;
            }
            var linkPage = pageParamFromHref(link.href);
            var isWbamRoot = linkPage === 'wbam-dashboard';
            var isCurrent = isWbamPage ? isWbamRoot : linkPage === currentPage;
            li.classList.toggle('current', isCurrent);
            link.classList.toggle('current', isCurrent);
            if (isCurrent) {
                link.setAttribute('aria-current', 'page');
            }  else {
                link.removeAttribute('aria-current');
            }
        }
        );
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    }  else {
        init();
    }
}
());
