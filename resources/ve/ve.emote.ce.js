/* global ve, mw, OO */
(function () {
    ve.ce.MWEmoteNode = function () { ve.ce.MWEmoteNode.super.apply(this, arguments); };
    OO.inheritClass(ve.ce.MWEmoteNode, ve.ce.MWInlineExtensionNode);
    ve.ce.MWEmoteNode.static.name = 'mwEmote';


    ve.ce.MWEmoteNode.prototype.onSetup = function () {
        ve.ce.MWEmoteNode.super.prototype.onSetup.apply(this, arguments);
        this.updateImage();
    };


    ve.ce.MWEmoteNode.prototype.updateImage = function () {
        var name = this.model.getAttribute('name') || '';
        var map = mw.config.get('wgForumEmoteSources') || {};
        var img = this.$element.find('img.fe-emote-img')[0];
        if (img) {
            img.src = map[name] || '';
            img.title = ':' + name + ':';
            this.$element.attr('contenteditable', 'false');
        }
    };


    ve.ce.nodeFactory.register(ve.ce.MWEmoteNode);
}());