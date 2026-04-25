/* global mw */
(function () {
    var sources = mw.config.get('wgForumEmoteSources') || {};
    var tokens = Object.keys(sources);
    if (!tokens.length) return;

    // Targets to scan for tokens (now includes BreadCrumbs2)
    var targets = [
        '#breadcrumbs2',                 // BreadCrumbs2 output container
        '.vector-breadcrumbs',
        '.vector-breadcrumbs-container',
        '#breadcrumbs',
        '.breadcrumbs',
        '.page-title'
    ];

    // Build regex for literal tokens, e.g. :smile:
    var alts = tokens.map(function (t) { return t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); });
    var rx = new RegExp('(^|[^\\p{L}\\p{N}_])(' + alts.join('|') + ')(?=$|[^\\p{L}\\p{N}_])', 'gu');

    function makeImg(token, hrefs) {
        var img = document.createElement('img');
        img.className = 'mw-emote';
        img.alt = token;
        img.loading = 'lazy';
        img.decoding = 'async';
        img.style.cssText = 'vertical-align:-0.2em;width:1.1em;height:1.1em';

        var x1 = hrefs.x1 || hrefs.svg || hrefs;
        img.src = x1;

        var srcset = [];
        if (hrefs.x1) srcset.push(hrefs.x1 + ' 1x');
        if (hrefs.x2) srcset.push(hrefs.x2 + ' 2x');
        if (hrefs.x3) srcset.push(hrefs.x3 + ' 3x');
        if (srcset.length) img.setAttribute('srcset', srcset.join(', '));

        return img;
    }

    function replaceIn(root) {
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
            acceptNode: function (n) {
                if (!n.nodeValue) return NodeFilter.FILTER_REJECT;
                // Skip code-like containers
                var p = n.parentNode;
                while (p) {
                    var tn = p.nodeName.toLowerCase();
                    if (tn === 'code' || tn === 'pre' || tn === 'script' || tn === 'style' || tn === 'textarea') {
                        return NodeFilter.FILTER_REJECT;
                    }
                    p = p.parentNode;
                }
                return rx.test(n.nodeValue) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
            }
        });

        var nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);

        nodes.forEach(function (text) {
            var value = text.nodeValue;
            var outFrag = document.createDocumentFragment();
            var lastIndex = 0;
            rx.lastIndex = 0;

            var m;
            while ((m = rx.exec(value))) {
                var pre = value.slice(lastIndex, m.index + m[1].length); // keep the separator from group 1
                if (pre) outFrag.appendChild(document.createTextNode(pre));

                var token = m[2];
                var hrefs = sources[token];
                if (hrefs) {
                    outFrag.appendChild(makeImg(token, hrefs));
                } else {
                    outFrag.appendChild(document.createTextNode(token));
                }
                lastIndex = rx.lastIndex;
            }

            var tail = value.slice(lastIndex);
            if (tail) outFrag.appendChild(document.createTextNode(tail));

            text.parentNode.replaceChild(outFrag, text);
        });
    }

    function run() {
        targets.forEach(function (sel) {
            document.querySelectorAll(sel).forEach(replaceIn);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }

    var mo = new MutationObserver(function () {
        clearTimeout(mo._t);
        mo._t = setTimeout(run, 50);
    });
    mo.observe(document.body, { childList: true, subtree: true });
})();
