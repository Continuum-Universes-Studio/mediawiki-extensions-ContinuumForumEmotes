
/* global ve, OO */
(function () {
    ve.dm.MWEmoteNode = function () { ve.dm.MWEmoteNode.super.apply(this, arguments); };
    OO.inheritClass(ve.dm.MWEmoteNode, ve.dm.MWInlineExtensionNode);


    ve.dm.MWEmoteNode.static.name = 'mwEmote';
    ve.dm.MWEmoteNode.static.tagName = 'span';
    ve.dm.MWEmoteNode.static.matchRdfaTypes = ['mw:Extension/emote'];
    ve.dm.MWEmoteNode.static.isContent = true;
    ve.dm.MWEmoteNode.static.handlesOwnChildren = true;
    ve.dm.MWEmoteNode.static.getExtensionAttributes = function (data) {
        return { name: data.attributes.name || '' };
    };


    ve.dm.MWEmoteNode.static.toDataElement = function (domElements) {
        var el = domElements[0];
        var dataMw = el.getAttribute('data-mw');
        var attrs = {};
        try { attrs = JSON.parse(dataMw).attrs || {}; } catch (e) { }
        return { type: this.name, attributes: { name: attrs.name || '' } };
    };


    ve.dm.MWEmoteNode.static.toDomElements = function (data, doc) {
        var name = data.attributes.name || '';
        var span = doc.createElement('span');
        span.setAttribute('typeof', 'mw:Extension/emote');
        span.setAttribute('class', 'fe-emote');
        span.setAttribute('data-mw', JSON.stringify({ name: 'emote', attrs: { name: name } }));


        var img = doc.createElement('img');
        img.className = 'fe-emote-img';
        img.setAttribute('alt', ':' + name + ':');
        img.setAttribute('data-token', name);
        span.appendChild(img);
        return [span];
    };


    ve.dm.modelRegistry.register(ve.dm.MWEmoteNode);
}());