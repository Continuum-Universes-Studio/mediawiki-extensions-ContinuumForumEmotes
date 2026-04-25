/* global ve, OO, mw */
(function () {
    function EmoteDialog(config) { EmoteDialog.super.call(this, config); }
    OO.inheritClass(EmoteDialog, ve.ui.FragmentDialog);
    EmoteDialog.static.name = 'emoteDialog';
    EmoteDialog.static.title = 'Emote';
    EmoteDialog.static.size = 'small';




    EmoteDialog.prototype.initialize = function () {
        EmoteDialog.super.prototype.initialize.call(this);
        var map = mw.config.get('wgForumEmoteSources') || {};
        this.tokens = Object.keys(map).sort();
        this.input = new OO.ui.ComboBoxInputWidget({
            options: this.tokens.map(function (t) { return { data: t, label: ':' + t + ':' }; }),
            placeholder: 'token',
            required: true
        });
        this.preview = $('<div class="fe-emote-preview"></div>');
        this.input.on('change', this.updatePreview.bind(this));
        this.$body.append(new OO.ui.FieldLayout(this.input, { label: 'Name' }).$element, this.preview);
    };




    EmoteDialog.prototype.updatePreview = function () {
        var map = mw.config.get('wgForumEmoteSources') || {};
        var name = this.input.getValue();
        var src = map[name] || '';
        this.preview.empty().append(src ? $('<img class="fe-emote-img"/>').attr('src', src) : '');
    };




    EmoteDialog.prototype.getActionProcess = function (action) {
        var dialog = this;
        if (action === 'apply') {
            return new OO.ui.Process(function () {
                var name = dialog.input.getValue();
                dialog.close({ action: 'apply', name: name });
            });
        }
        return EmoteDialog.super.prototype.getActionProcess.call(this, action);
    };




    EmoteDialog.prototype.getBodyHeight = function () { return 140; };




    ve.ui.windowFactory.register(EmoteDialog);
}());