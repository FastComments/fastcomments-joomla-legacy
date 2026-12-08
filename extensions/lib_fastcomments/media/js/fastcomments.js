/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * Mounts every FastComments widget container on the page. The CDN scripts load
 * with defer in any order, so each widget waits until its init functions exist.
 */
(function () {
    'use strict';

    function findContent(selector) {
        var selectors = (selector || 'main').split(',');
        for (var i = 0; i < selectors.length; i++) {
            var el = document.querySelector(selectors[i].trim());
            if (el) {
                return el;
            }
        }
        return null;
    }

    function freshImages(content) {
        return content ? content.querySelectorAll('img:not([data-fc-image-chat])') : [];
    }

    function isReady(widget, el, content) {
        for (var i = 0; i < widget.steps.length; i++) {
            var step = widget.steps[i];
            if (typeof window[step.fn] !== 'function') {
                return false;
            }
            if (step.mode === 'content' && !content) {
                return false;
            }
            if (step.mode === 'images' && freshImages(content).length === 0) {
                return false;
            }
        }
        return true;
    }

    function mountSteps(widget, el, content) {
        for (var i = 0; i < widget.steps.length; i++) {
            var step = widget.steps[i];
            if (step.mode === 'widget') {
                window[step.fn](el, widget.config);
            } else if (step.mode === 'content') {
                window[step.fn](content, widget.config);
            } else if (step.mode === 'images') {
                var images = freshImages(content);
                for (var j = 0; j < images.length; j++) {
                    images[j].setAttribute('data-fc-image-chat', 'true');
                    window[step.fn](images[j], widget.config);
                }
            }
        }
    }

    function mount(el) {
        var widget;
        try {
            widget = JSON.parse(el.getAttribute('data-fastcomments-widget'));
        } catch (e) {
            return;
        }
        el.removeAttribute('data-fastcomments-widget');

        var attempts = 0;
        (function tryMount() {
            attempts++;
            var content = findContent(widget.content);
            if (!isReady(widget, el, content)) {
                if (attempts < 200) {
                    setTimeout(tryMount, attempts > 50 ? 500 : 50);
                }
                return;
            }
            mountSteps(widget, el, content);
        })();
    }

    function start() {
        var badge = document.querySelector('.fast-comments-count[data-fastcomments-tenant]');
        if (badge && !window.FastCommentsBulkCountConfig) {
            window.FastCommentsBulkCountConfig = { tenantId: badge.getAttribute('data-fastcomments-tenant') };
        }

        var widgets = document.querySelectorAll('[data-fastcomments-widget]');
        for (var i = 0; i < widgets.length; i++) {
            mount(widgets[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
