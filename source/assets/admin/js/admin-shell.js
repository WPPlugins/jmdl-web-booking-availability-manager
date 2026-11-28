/* Canonical human-readable source corresponding to assets/admin/js/admin-shell.js */
(function () {
    'use strict';
    function reveal() {
        if (!document.body) return;
        document.body.classList.remove('wbam-shell-pending');
        document.body.classList.add('wbam-shell-ready');
    }
    function init() {
        try {
            var wrap = document.querySelector('.wbam-wrap');
            var template = document.getElementById('wbam-app-sidebar-template');
            function moveNoticesOutsideWrap() {
                var currentWrap = document.querySelector('.wbam-wrap');
                if (!currentWrap) return;
                var host = currentWrap.parentNode || document.getElementById('wpbody-content') || document.body;
                var noticeHost = document.querySelector('.wbam-pre-header-notices');
                if (!noticeHost) {
                    noticeHost = document.createElement('div');
                    noticeHost.className = 'wrap wbam-pre-header-notices';
                    host.insertBefore(noticeHost, currentWrap);
                }  else if (noticeHost.parentNode !== host || noticeHost.nextElementSibling !== currentWrap) {
                    host.insertBefore(noticeHost, currentWrap);
                }
                currentWrap.querySelectorAll('.notice, .updated, .error, .update-nag').forEach(function (notice) {
                    if (!notice.closest('.wbam-inline-notice') && notice.parentNode !== noticeHost) {
                        noticeHost.appendChild(notice);
                    }
                }
                );
            }
            moveNoticesOutsideWrap();
            // Keep WBAM/WordPress notices physically outside the branded hero.
            // Some settings flows render their result notice during the page callback,
            // while the shared admin shell subsequently restructures the page. Move the
            // notice block before the complete WBAM wrapper so it can never become part
            // of the JMDL header or main application layout.
            var preHeaderNotices = document.querySelector('.wbam-pre-header-notices');
            if (wrap && preHeaderNotices) {
                var host = wrap.parentNode || document.getElementById('wpbody-content') || document.body;
                if (host && preHeaderNotices.parentNode !== host) {
                    host.insertBefore(preHeaderNotices, wrap);
                }  else if (host && preHeaderNotices.nextElementSibling !== wrap) {
                    host.insertBefore(preHeaderNotices, wrap);
                }
            }
            if (!wrap) {
                reveal();
                return;
            }
            if (wrap.querySelector('.wbam-app-layout')) {
                reveal();
                return;
            }
            if (!template || !template.content || !template.content.firstElementChild) {
                reveal();
                return;
            }
            var header = null;
            for (var i = 0;
            i < wrap.children.length;
            i++) {
                if (wrap.children[i].classList && wrap.children[i].classList.contains('wbam-page-header')) {
                    header = wrap.children[i];
                    break;
                }
            }
            var layout = document.createElement('div');
            layout.className = 'wbam-app-layout';
            var sidebar = template.content.firstElementChild.cloneNode(true);
            var main = document.createElement('main');
            main.className = 'wbam-app-main';
            var children = Array.prototype.slice.call(wrap.children);
            children.forEach(function (child) {
                if (child !== header && child !== layout) {
                    main.appendChild(child);
                }
            }
            );
            layout.appendChild(sidebar);
            layout.appendChild(main);
            wrap.appendChild(layout);
            moveNoticesOutsideWrap();
            if (window.MutationObserver) {
                var noticeObserver = new MutationObserver(function () {
                    moveNoticesOutsideWrap();
                }
                );
                noticeObserver.observe(document.getElementById('wpbody-content') || document.body, {
                    childList: true, subtree: true
                }
                );
                window.setTimeout(function(){
                    noticeObserver.disconnect();
                }
                , 4000);
            }
            reveal();
        }  catch (err) {
            reveal();
            if (window.console && console.error) {
                console.error('WBAM admin shell could not initialize.', err);
            }
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, {
            once: true
        }
        );
    }  else {
        init();
    }
    // Fail-safe: never leave the admin screen hidden if another plugin/theme
    // interferes with the shell script.
    window.setTimeout(reveal, 1500);
}
());
