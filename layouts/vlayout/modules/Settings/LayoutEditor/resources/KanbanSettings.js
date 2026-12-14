/* One editor for every adapter using the shared Kanban model. */
(function ($) {
    'use strict';
    function Editor(root, data) {
        this.root = root; this.data = data; this.config = $.extend(true, {}, data.config); this.saving = false;
        this.render();
    }
    Editor.prototype.label = function (key) { return this.data.labels[key] || key; };
    Editor.prototype.message = function (text, error) {
        this.status.text(text).toggleClass('alert-error', !!error).toggleClass('alert-success', !error).show();
    };
    Editor.prototype.button = function (label, action) { return $('<button type="button" class="btn">').text(label).attr('data-action', action); };
    Editor.prototype.select = function (name, label, values, value) {
        var select = $('<select>').attr('name', name);
        $.each(values, function (key, text) { select.append($('<option>').val(key).text(text)); });
        select.val(value);
        return $('<label class="kb-settings-control">').append($('<span>').text(label), select);
    };
    Editor.prototype.render = function () {
        var self = this, data = this.data, config = this.config, options = data.options;
        this.root.empty();
        this.root.append($('<h3>').text(this.label('title')), $('<p>').text(this.label('config_help')));
        this.status = $('<p class="alert" role="status">').hide().appendTo(this.root);
        if (!data.installed) { this.message(this.label('schema_required'), true); return; }
        var columns = $('<div class="kb-settings-columns">').appendTo(this.root), edit = $('<div>').appendTo(columns);
        this.list = $('<ol class="kb-settings-fields">').appendTo(edit);
        var fixed = options.required;
        $.each(fixed, function (_, name) {
            self.list.append($('<li class="kb-settings-fixed">').text((options.fields[name] || {}).label || name));
        });
        $.each(config.fields, function (_, name) { if (fixed.indexOf(name) < 0 && options.fields[name]) { self.addRow(name); } });
        edit.append($('<p class="muted">').text(this.label('required_fields')));
        this.available = $('<select class="kb-settings-available">').attr('aria-label', this.label('available_fields'));
        edit.append($('<div class="kb-settings-add crm-action-row">').append(this.available, this.button(this.label('add_field'), 'add')));
        this.counter = $('<p>').appendTo(edit);
        this.preview = $('<aside class="kb-settings-preview">').appendTo(columns);
        this.root.append(this.select('group', this.label('default_group'), options.groups, config.group),
            this.select('scope', this.label('default_scope'), options.scopes, config.scope),
            this.select('sort_field', this.label('default_sort'), options.sortFields, config.sort_field),
            this.select('sort_direction', this.label('default_direction'), {ASC: this.label('asc'), DESC: this.label('desc')}, config.sort_direction));
        this.root.append($('<div class="kb-settings-actions crm-action-row">').append(this.button(this.label('save'), 'save').addClass('btn-success'),
            this.button(this.label('reset_defaults'), 'reset')));
        this.root.off('.kanbanSettings').on('click.kanbanSettings', '[data-action]', function () {
            if (self.saving) { return; }
            var button = $(this), action = button.attr('data-action'), row = button.closest('[data-field]');
            if (action === 'add') {
                if (self.selected().length >= options.maxFields) { self.message(self.label('field_limit'), true); return; }
                if (self.available.val()) { self.addRow(self.available.val()); self.update(); }
            } else if (action === 'remove') { row.remove(); self.update(); }
            else if (action === 'up' && row.prev().is('.kb-settings-choice')) { row.insertBefore(row.prev()); self.update(); }
            else if (action === 'down' && row.next().is('.kb-settings-choice')) { row.insertAfter(row.next()); self.update(); }
            else if (action === 'save' || action === 'reset') { self.save(action); }
        }).on('change.kanbanSettings', '[name=sort_field]', function () {
            self.root.find('[name=sort_direction]').prop('disabled', this.value === '@module');
        });
        this.root.find('[name=sort_field]').trigger('change');
        if ($.fn.sortable) {
            this.list.sortable({items: '.kb-settings-choice', handle: '.kb-settings-handle', update: function () {
                self.list.find('.kb-settings-fixed').detach().prependTo(self.list); self.update();
            }});
        }
        this.update();
    };
    Editor.prototype.addRow = function (name) {
        var field = this.data.options.fields[name];
        var row = $('<li class="kb-settings-choice">').attr('data-field', name);
        row.append($('<span class="kb-settings-handle" aria-hidden="true">').text('↕'), $('<span class="kb-settings-name">').text(field.label),
            this.button('↑', 'up').attr('aria-label', this.label('move_up')),
            this.button('↓', 'down').attr('aria-label', this.label('move_down')),
            this.button('×', 'remove').attr('aria-label', this.label('remove_field')));
        this.list.append(row);
    };
    Editor.prototype.selected = function () {
        return this.data.options.required.concat(this.list.find('.kb-settings-choice').map(function () { return $(this).attr('data-field'); }).get());
    };
    Editor.prototype.update = function () {
        var self = this, options = this.data.options, selected = this.selected();
        this.available.empty();
        $.each(options.fields, function (name, field) { if (selected.indexOf(name) < 0) { self.available.append($('<option>').val(name).text(field.label)); } });
        this.root.find('[data-action=add]').prop('disabled', selected.length >= options.maxFields || !this.available.children().length);
        this.counter.text(selected.length + ' / ' + options.maxFields + ' · ' + this.label('fields'));
        this.preview.empty().append($('<h4>').text(this.label('preview')));
        var card = $('<div class="kb-settings-preview-card well">').appendTo(this.preview);
        card.append($('<strong>').text((options.fields[options.required[0]] || {}).label));
        $.each(selected, function (_, name) {
            if (options.required.indexOf(name) >= 0) { return; }
            card.append($('<p>').append($('<span>').text(options.fields[name].label + ': '), $('<b>').text(self.label('example'))));
        });
        card.append($('<footer>').text((options.fields.assigned_user_id || {}).label));
    };
    Editor.prototype.save = function (mode) {
        var self = this, config = {fields: this.selected()};
        this.root.find('select[name]').each(function () { config[this.name] = $(this).val(); });
        this.config = $.extend(true, {}, config);
        this.saving = true; this.root.find('button,select').prop('disabled', true);
        if ($.fn.sortable) { this.list.sortable('disable'); }
        AppConnector.request({module: 'LayoutEditor', parent: 'Settings', action: 'Kanban', sourceModule: this.data.module, mode: mode, config: config}).then(function (response) {
            self.saving = false;
            if (!response || !response.success) {
                self.render(); self.message(response && response.error ? response.error.message : self.label('save_error'), true); return;
            }
            self.config = response.result.config; self.render(); self.message(self.label('saved_config'), false);
        }, function () { self.saving = false; self.render(); self.message(self.label('save_error'), true); });
    };
    $(document).off('click.kanbanSettings', '.kanbanSettingsTab a').on('click.kanbanSettings', '.kanbanSettingsTab a', function () {
        var container = $('#layoutEditorContainer'), target = container.find('#kanbanSettings');
        if (target.data('loaded') || target.data('loading')) { return; }
        target.data('loading', true);
        AppConnector.request({module: 'LayoutEditor', parent: 'Settings', view: 'Kanban', sourceModule: container.find('#selectedModuleName').val()}).then(function (html) {
            target.data('loading', false).html(html);
            var root = target.find('.kanban-settings');
            try {
                var data = JSON.parse(root.attr('data-config')); root.data('editor', new Editor(root, data)); target.data('loaded', true);
            } catch (error) { target.text(app.vtranslate('JS_ERROR')); }
        }, function () { target.data('loading', false).text(app.vtranslate('JS_ERROR')); });
    });
    // Export for isolated browser verification and other editors that embed this component.
    window.BerliCRM_KanbanSettings = Editor;
}(jQuery));
