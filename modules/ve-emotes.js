// modules/ve-emotes.js
/* global mw, ve */
(function () {
    var sources = mw.config.get('wgForumEmoteSources') || {};
    if (!Object.keys(sources).length) return;

    function renderNode(node) {
        // Convert `:foo:` text nodes into <span class="fe-emote" contenteditable="false"><img ...></span>
        // Keep original text in data-token for round-tripping
    }

    function unrenderNode(node) {
        // Replace emote spans back to their original `:foo:` text on VE data extraction
    }

    // When VE is ready:
    mw.hook('ve.activationComplete').add(function (target) {
        var $doc = target.getSurface().getView().$documentNode; // VE CE root
        // Initial render
        renderNode($doc[0]);

        // Re-render on document changes
        var mo = new MutationObserver(function () { renderNode($doc[0]); });
        mo.observe($doc[0], { childList: true, subtree: true, characterData: true });

        // Hook VE’s data pipeline so saves round-trip as text
        var origGetDoc = target.getSurface().getModel().getDocument;
        // If you need, intercept serialization hooks instead to unrender.
    });
})();
