/* berliCRM pipeline board. Native drag-and-drop; selects provide touch/keyboard alternatives. */
(function (window, $) {
    'use strict';
    function Board(root, config) {
        this.root = $(root);
        this.config = config;
        this.labels = config.labels;
        this.state = $.extend({}, config.state);
        this.version = 0;
        this.saving = false;
        this.dragged = null;
        this.build();
        this.bind();
        this.load();
        if (config.canRecurring && window.location.hash === '#recurring') { this.showPanel(true); }
    }
    Board.prototype.label = function (key) { return this.labels[key] || key; };
    Board.prototype.icon = function (name) { return $('<i aria-hidden="true">').addClass('bi bi-' + name); };
    Board.prototype.button = function (label, icon, css) {
        return $('<button type="button">').addClass('kb-button ' + (css || '')).append(this.icon(icon), $('<span>').text(label));
    };
    Board.prototype.select = function (name, label, options) {
        var select = $('<select>').attr('name', name);
        $.each(options, function (value, caption) { select.append($('<option>').val(value).text(caption)); });
        return $('<label class="kb-filter">').append($('<span>').text(label), select);
    };
    Board.prototype.input = function (name, label, type) {
        var input = $('<input>').attr({name: name, type: type || 'text'});
        if (type === 'number') { input.attr({min: 0, step: 'any'}); }
        return $('<label class="kb-filter">').append($('<span>').text(label), input);
    };
    Board.prototype.build = function () {
        var self = this, c = this.config;
        this.root.empty();
        var heading = $('<div class="kb-heading">').append($('<div>').append($('<h1>').text(this.label('title')), $('<p>').text(this.label('subtitle'))));
        var actions = $('<div class="kb-heading-actions">');
        this.listLink = $('<a class="kb-button">').append(this.icon('list-ul'), $('<span>').text(this.label('list')));
        actions.append(this.listLink);
        this.refresh = this.button(this.label('refresh'), 'arrow-clockwise', 'kb-refresh');
        actions.append(this.refresh);
        if (c.canCreate) { actions.append($('<a class="kb-button kb-primary" href="index.php?module=Potentials&view=Edit">').append(this.icon('plus-lg'), $('<span>').text(this.label('add')))); }
        heading.append(actions);
        this.root.append(heading);
        this.form = $('<form class="kb-filters">').attr('aria-label', this.label('filter'));
        var first = $('<div class="kb-filter-row">');
        first.append(this.input('q', this.label('search'), 'search').addClass('kb-search'));
        first.append(this.select('viewname', this.label('filter'), $.extend({'0': this.label('all')}, c.views)));
        first.append(this.select('scope', this.label('stage'), {open: this.label('open'), all: this.label('all'), won: this.label('won'), lost: this.label('lost')}));
        if (c.ownerVisible) {
            first.append(this.select('owner', this.label('owner'), $.extend({'': this.label('all')}, c.owners)));
            first.append(this.select('group', this.label('group'), {stage: this.label('stage'), owner: this.label('owner')}));
        }
        this.form.append(first);
        var second = $('<details class="kb-extra-filters">').append($('<summary>').append(this.icon('sliders'), $('<span>').text(this.label('filter'))));
        var row = $('<div class="kb-filter-row">');
        if (Object.keys(c.pipelineFields).length) {
            var pipelineOptions = {'': this.label('no_pipeline')};
            $.each(c.pipelineFields, function (key, field) { pipelineOptions[key] = field.label; });
            row.append(this.select('pipelineField', this.label('pipeline_field'), pipelineOptions));
            row.append(this.select('pipeline', this.label('pipeline'), {'': this.label('all')}));
        }
        if (c.dateVisible) { row.append(this.input('from', this.label('from'), 'date'), this.input('to', this.label('to'), 'date')); }
        if (c.amountVisible) { row.append(this.input('min', this.label('min') + ' (' + c.currency + ')', 'number'), this.input('max', this.label('max') + ' (' + c.currency + ')', 'number')); }
        var sorts = {closing: this.label('sort_closing')};
        if (c.amountVisible) { sorts.amount = this.label('sort_amount'); }
        sorts.recent = this.label('sort_recent');
        row.append(this.select('sort', this.label('sort'), sorts));
        row.append(this.button(this.label('reset'), 'x-circle', 'kb-reset'));
        second.append(row);
        this.form.append(second);
        this.root.append(this.form);
        this.stats = $('<div class="kb-stats">').attr('aria-label', this.label('total'));
        this.root.append(this.stats);
        this.notice = $('<div class="kb-notice" role="status" aria-live="polite">');
        this.root.append(this.notice);
        this.board = $('<div class="kb-board" tabindex="0">').attr('aria-label', this.label('title'));
        this.root.append(this.board);
        this.help = $('<p class="kb-help">');
        this.root.append(this.help);
        if (!c.trackingEnabled) { this.root.append($('<p class="kb-tracking-warning">').text(this.label('tracking_required'))); }
        this.targets = $('<div class="kb-close-targets">').attr('aria-label', this.label('move'));
        $.each({'Closed Won': 'won', 'Closed Lost': 'lost'}, function (value, key) {
            if (c.canMove && Object.prototype.hasOwnProperty.call(c.stages, value)) {
                self.targets.append($('<div class="kb-close-target" tabindex="-1">').addClass('kb-' + key).attr('data-stage', value).append(self.icon(key === 'won' ? 'check-circle' : 'x-circle'), $('<span>').text(self.label(key))));
            }
        });
        this.root.append(this.targets);
        this.pipelineOptions();
        $.each(this.state, function (key, value) { self.form.find('[name="' + key + '"]').val(value); });
        this.pipelineOptions();
        if (this.state.pipelineField || this.state.from || this.state.to || this.state.min || this.state.max) { second.prop('open', true); }
        if (c.canRecurring) { this.buildRecurring(heading); }
    };
    Board.prototype.pipelineOptions = function () {
        var field = this.form.find('[name=pipelineField]').val() || this.state.pipelineField;
        var select = this.form.find('[name=pipeline]').empty().append($('<option>').val('').text(this.label('all')));
        $.each((this.config.pipelineFields[field] || {}).values || {}, function (value, label) { select.append($('<option>').val(value).text(label)); });
        select.prop('disabled', !field || this.saving).val(this.state.pipeline);
        if (select.val() === null) { select.val(''); }
    };
    Board.prototype.readState = function () {
        var state = $.extend({}, this.state);
        this.form.find('[name]').each(function () { state[this.name] = $(this).val() || ''; });
        return state;
    };
    Board.prototype.request = function (mode, extra) {
        return window.AppConnector.request({type: 'POST', dataType: 'json', data: $.extend({}, this.state, {module: 'Potentials', action: 'Kanban', mode: mode}, extra || {})});
    };
    Board.prototype.message = function (text, error) {
        this.notice.empty().text(text || '').toggleClass('kb-error', !!error);
    };
    Board.prototype.errorMessage = function (response, fallback) {
        return response && response.error && response.error.message ? response.error.message : this.label(fallback);
    };
    Board.prototype.updateUrl = function () {
        var url = new URL(window.location.href), state = this.state;
        url.searchParams.set('module', 'Potentials');
        url.searchParams.set('view', 'Kanban');
        $.each(state, function (key, value) { if (value !== '') { url.searchParams.set(key, value); } else { url.searchParams.delete(key); } });
        try { window.history.replaceState(null, '', url.href); } catch (ignore) { /* File-based previews have no CRM origin. */ }
        this.listLink.attr('href', 'index.php?module=Potentials&view=List&viewname=' + encodeURIComponent(state.viewname));
    };
    Board.prototype.load = function () {
        var self = this, version = ++this.version, left = this.board.scrollLeft();
        this.updateUrl();
        this.board.attr('aria-busy', 'true');
        this.refresh.prop('disabled', true);
        this.message(this.label('loading'));
        this.request('board').then(function (response) {
            if (version !== self.version) { return; }
            if (!response || !response.success) { self.loadError(self.errorMessage(response, 'load_error')); return; }
            self.render(response.result);
            self.board.scrollLeft(left);
            self.message('');
            self.refresh.prop('disabled', false);
            self.board.attr('aria-busy', 'false');
        }, function () { if (version === self.version) { self.loadError(self.label('load_error')); } });
    };
    Board.prototype.loadError = function (message) {
        this.message(message, true);
        this.notice.append(this.button(this.label('retry'), 'arrow-clockwise', 'kb-retry'));
        this.refresh.prop('disabled', false);
        this.board.attr('aria-busy', 'false');
    };
    Board.prototype.render = function (data) {
        var self = this, config = this.config, grouped = this.state.group === 'owner';
        this.stats.empty();
        $.each({count: 'count', amount: 'total', weighted: 'weighted', overdue: 'overdue'}, function (key, label) {
            var value = data.summary[key];
            if (value !== null && typeof value !== 'undefined') {
                var metric = $('<div class="kb-stat">').append($('<span>').text(self.label(label)), $('<strong>').text(value));
                if (key === 'amount' || key === 'weighted') { metric.find('strong').append($('<small>').text(' ' + config.currency)); }
                self.stats.append(metric);
            }
        });
        this.board.empty();
        this.help.text(this.label(grouped ? 'owner_help' : 'move_help'));
        this.targets.toggle(!grouped && !!config.canMove);
        if (!data.lanes.length) { this.board.append($('<div class="kb-empty-board">').append(this.icon('kanban'), $('<p>').text(this.label('empty')))); }
        $.each(data.lanes, function (index, lane) {
            var column = $('<section class="kb-column">').attr('data-lane', lane.key);
            column[0].style.setProperty('--kb-accent', ['#4e79de', '#7364d6', '#1d9696', '#d59a38', '#c171b1', '#538c79'][index % 6]);
            if (!grouped && Object.prototype.hasOwnProperty.call(config.stages, lane.key)) { column.attr('data-stage', lane.key); }
            if (lane.key === 'Closed Won') { column.addClass('kb-column-won'); }
            if (lane.key === 'Closed Lost') { column.addClass('kb-column-lost'); }
            var header = $('<header class="kb-column-header">');
            header.append($('<div>').append($('<h2>').text(lane.label), $('<span class="kb-count">').text(lane.count)));
            if (lane.amount !== null) { header.append($('<span class="kb-column-total">').text(lane.amount + ' ' + config.currency)); }
            column.append(header);
            var cards = $('<div class="kb-cards">');
            $.each(lane.cards, function (_, card) { cards.append(self.card(card)); });
            if (!lane.cards.length) { cards.append($('<p class="kb-empty-lane">').text(self.label('empty'))); }
            column.append(cards);
            var more = self.button(self.label('more'), 'chevron-down', 'kb-more').data({lane: lane.key, count: lane.count, offset: lane.cards.length});
            more.toggle(lane.cards.length < lane.count);
            column.append(more);
            if (config.canCreate && !grouped && Object.prototype.hasOwnProperty.call(config.stages, lane.key)) {
                column.append($('<a class="kb-add-lane">').attr('href', 'index.php?module=Potentials&view=Edit&sales_stage=' + encodeURIComponent(lane.key)).append(self.icon('plus'), $('<span>').text(self.label('add'))));
            }
            self.board.append(column);
        });
    };
    Board.prototype.card = function (data) {
        var self = this, card = $('<article class="kb-card">').attr({'data-record-id': data.id, draggable: !!data.editable}).data('record', data);
        card.toggleClass('kb-card-overdue', !!data.overdue);
        var top = $('<div class="kb-card-top">').append($('<a class="kb-card-title">').attr('href', data.url).text(data.title));
        var menu = $('<details class="kb-card-menu">').append($('<summary>').attr('aria-label', this.label('actions')).append($('<span aria-hidden="true">').text('⋯')));
        var content = $('<div class="kb-menu-content">');
        content.append($('<a>').attr('href', data.url).text(this.label('detail')));
        if (this.config.trackingEnabled && (data.canEdit || data.editable)) { content.append($('<a>').attr('href', 'index.php?module=Potentials&view=Edit&record=' + data.id).text(this.label('edit'))); }
        if (this.config.canTask) { content.append($('<a>').attr('href', 'index.php?module=Calendar&view=Edit&mode=Calendar&parent_id=' + data.id).text(this.label('task'))); }
        if (this.config.canEvent) { content.append($('<a>').attr('href', 'index.php?module=Calendar&view=Edit&mode=Events&parent_id=' + data.id).text(this.label('event'))); }
        if (data.editable) {
            var stage = this.select('card-stage', this.label('move'), this.config.stages).addClass('kb-card-stage');
            stage.find('select').val(data.stage).attr('data-field', 'sales_stage');
            if (stage.find('select').val() === null) { stage.find('select').prepend($('<option disabled selected>').val(data.stage).text(data.stageLabel)); }
            content.append(stage);
        }
        var pipeline = this.config.pipelineFields[this.state.pipelineField];
        if (this.config.trackingEnabled && (data.canEdit || data.editable) && pipeline && pipeline.editable) {
            var change = this.select('card-pipeline', this.label('move_pipeline'), pipeline.values);
            change.find('select').val(data.pipeline).attr('data-field', this.state.pipelineField);
            if (change.find('select').val() === null) { change.find('select').prepend($('<option disabled selected>').val(data.pipeline || '').text(data.pipeline || '—')); }
            content.append(change);
        }
        menu.append(content);
        top.append(menu);
        card.append(top);
        if (data.related) { card.append($('<div class="kb-related">').append(this.icon('building'), $('<span>').text(data.related))); }
        var metrics = $('<div class="kb-card-metrics">');
        if (typeof data.amount !== 'undefined') { metrics.append($('<strong>').text(data.amount + ' ' + this.config.currency)); }
        if (data.closingdate) { metrics.append($('<span class="kb-date">').toggleClass('kb-is-overdue', !!data.overdue).append(this.icon(data.overdue ? 'exclamation-circle' : 'calendar3'), $('<span>').text(data.closingdate)).attr('title', data.overdue ? this.label('overdue') : this.label('sort_closing'))); }
        card.append(metrics);
        if (typeof data.probability !== 'undefined') {
            var probability = $('<div class="kb-probability">').attr({role: 'progressbar', 'aria-label': data.stageLabel, 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': data.probability});
            probability.append($('<span>').css('width', data.probability + '%'));
            card.append(probability);
        }
        var footer = $('<footer class="kb-card-footer">');
        footer.append($('<span class="kb-stage-label">').text(data.stageLabel));
        if (data.owner) {
            var initials = data.owner.trim().split(/\s+/).slice(0, 2).map(function (part) { return part.charAt(0); }).join('').toUpperCase();
            footer.append($('<span class="kb-avatar">').text(initials).attr({'title': data.owner, 'aria-label': data.owner}));
        }
        card.append(footer);
        return card;
    };
    Board.prototype.move = function (card, field, target) {
        if (this.saving || this.board.attr('aria-busy') === 'true') { return; }
        var self = this, data = card.data('record'), expected = field === 'sales_stage' ? data.stage : (data.pipeline || '');
        if (expected === target) { return; }
        if (field === 'sales_stage' && (target === 'Closed Won' || target === 'Closed Lost')) {
            if (!window.confirm(this.label(target === 'Closed Won' ? 'confirm_won' : 'confirm_lost'))) { return; }
        }
        this.saving = true;
        this.root.addClass('kb-saving');
        this.root.find('button,input,select').prop('disabled', true);
        card.addClass('kb-card-saving');
        this.message(this.label('loading'));
        this.request('move', {record: data.id, field: field, target: target, expected: expected}).then(function (response) {
            self.finishMove(card);
            if (!response || !response.success) { self.message(self.errorMessage(response, 'save_error'), true); return; }
            self.load();
        }, function () { self.finishMove(card); self.message(self.label('save_error'), true); });
    };
    Board.prototype.finishMove = function (card) {
        this.saving = false;
        this.root.removeClass('kb-saving');
        this.root.find('button,input,select').prop('disabled', false);
        this.pipelineOptions();
        card.removeClass('kb-card-saving');
    };
    Board.prototype.more = function (button) {
        var self = this, version = this.version, offset = button.data('offset');
        button.prop('disabled', true);
        this.request('cards', {lane: button.data('lane'), offset: offset}).then(function (response) {
            if (version !== self.version) { return; }
            button.prop('disabled', false);
            if (!response || !response.success) { self.message(self.errorMessage(response, 'load_error'), true); return; }
            var cards = response.result;
            $.each(cards, function (_, data) { button.siblings('.kb-cards').append(self.card(data)); });
            var next = offset + cards.length;
            button.data('offset', next).toggle(cards.length > 0 && next < button.data('count'));
        }, function () { if (version === self.version) { button.prop('disabled', false); self.message(self.label('load_error'), true); } });
    };
    Board.prototype.bind = function () {
        var self = this, timer;
        this.root[0].addEventListener('toggle', function (event) {
            var menu = $(event.target);
            if (!menu.hasClass('kb-card-menu') || !menu.prop('open')) { return; }
            self.root.find('.kb-card-menu').not(menu).prop('open', false);
            menu.removeClass('kb-menu-up');
            var box = menu.closest('.kb-cards')[0].getBoundingClientRect(), anchor = menu[0].getBoundingClientRect();
            var height = menu.find('.kb-menu-content')[0].getBoundingClientRect().height;
            if (box.bottom - anchor.bottom < height && anchor.top - box.top > box.bottom - anchor.bottom) { menu.addClass('kb-menu-up'); }
        }, true);
        this.form.on('submit', function (event) { event.preventDefault(); if (!self.saving && this.reportValidity()) { clearTimeout(timer); self.state = self.readState(); self.load(); } });
        this.form.on('change', '[name]', function () {
            clearTimeout(timer);
            if (self.saving) { return; }
            if (this.name === 'pipelineField') { self.state.pipelineField = this.value; self.state.pipeline = ''; self.pipelineOptions(); }
            if (self.form[0].reportValidity()) { self.state = self.readState(); self.load(); }
        });
        this.form.on('input', '[name=q]', function () { clearTimeout(timer); timer = setTimeout(function () { self.form.trigger('submit'); }, 300); });
        this.root.on('click', '.kb-refresh,.kb-retry', function () { if (!self.saving) { self.load(); } });
        this.root.on('click', '.kb-reset', function () {
            if (self.saving) { return; }
            self.state = {viewname: '0', owner: '', scope: 'open', group: 'stage', q: '', from: '', to: '', min: '', max: '', pipelineField: '', pipeline: '', sort: 'closing'};
            self.form.find('[name]').each(function () { $(this).val(self.state[this.name]); });
            self.pipelineOptions(); self.load();
        });
        this.root.on('click', '.kb-more', function () { self.more($(this)); });
        this.root.on('change', '.kb-card select[data-field]', function () {
            var card = $(this).closest('.kb-card'), data = card.data('record'), field = this.getAttribute('data-field'), target = this.value;
            this.value = field === 'sales_stage' ? data.stage : (data.pipeline || '');
            self.move(card, field, target);
        });
        this.root.on('dragstart', '.kb-card', function (event) {
            var card = $(this), data = card.data('record');
            if (self.saving || self.state.group === 'owner' || !data.editable || $(event.target).closest('a,button,select,summary').length) { event.preventDefault(); return; }
            self.dragged = card;
            var transfer = event.originalEvent.dataTransfer;
            transfer.setData('text/plain', String(data.id)); transfer.effectAllowed = 'move';
            card.addClass('kb-dragging'); self.root.addClass('kb-is-dragging');
        });
        this.root.on('dragover', '[data-stage]', function (event) {
            if (!self.dragged || self.saving) { return; }
            event.preventDefault(); event.originalEvent.dataTransfer.dropEffect = 'move'; $(this).addClass('kb-drop-over');
            var board = self.board[0], x = event.originalEvent.clientX, rect = board.getBoundingClientRect();
            if (x > rect.right - 60) { board.scrollLeft += 20; } else if (x < rect.left + 60) { board.scrollLeft -= 20; }
        });
        this.root.on('dragleave', '[data-stage]', function (event) { if (!this.contains(event.relatedTarget)) { $(this).removeClass('kb-drop-over'); } });
        this.root.on('drop', '[data-stage]', function (event) {
            event.preventDefault(); event.stopPropagation();
            if (!self.dragged || self.saving) { return; }
            var card = self.dragged, target = $(this).attr('data-stage');
            self.endDrag(); self.move(card, 'sales_stage', target);
        });
        this.root.on('dragend', '.kb-card', function () { self.endDrag(); });
        this.root.on('keydown', function (event) { if (event.key === 'Escape') { self.root.find('details.kb-card-menu').prop('open', false); self.endDrag(); } });
    };
    Board.prototype.endDrag = function () { this.dragged = null; this.root.removeClass('kb-is-dragging'); this.root.find('.kb-dragging,.kb-drop-over').removeClass('kb-dragging kb-drop-over'); };
    Board.prototype.buildRecurring = function (heading) {
        var self = this;
        this.dealsPanel = $('<div class="kb-deals-panel">');
        this.root.children().not(heading).appendTo(this.dealsPanel);
        this.root.append(this.dealsPanel);
        var tabs = $('<div class="kb-tabs" role="tablist">');
        this.dealsTab = this.button(this.label('deals'), 'kanban').attr({role: 'tab', 'aria-selected': 'true', 'aria-controls': 'kbDeals'}).addClass('kb-active');
        this.revenueTab = this.button(this.label('recurring'), 'calendar2-week').attr({role: 'tab', 'aria-selected': 'false', 'aria-controls': 'kbRecurring'});
        tabs.append(this.dealsTab, this.revenueTab);
        heading.after(tabs);
        this.dealsPanel.attr({id: 'kbDeals', role: 'tabpanel'});
        this.revenuePanel = $('<div id="kbRecurring" class="kb-revenue-panel" role="tabpanel" hidden>');
        this.revenueForm = $('<form class="kb-filters">');
        var controls = $('<div class="kb-filter-row">');
        controls.append(this.input('revenueFrom', this.label('revenue_from'), 'month'));
        controls.append(this.select('revenueMonths', this.label('revenue_months'), {'3': '3', '6': '6', '12': '12', '24': '24'}));
        controls.append(this.button(this.label('refresh'), 'arrow-clockwise', 'kb-revenue-refresh'));
        this.revenueForm.append(controls);
        this.revenueForm.find('[name=revenueFrom]').val((this.config.today || new Date().toISOString()).substring(0, 7)).attr('min', (this.config.today || new Date().toISOString()).substring(0, 7));
        this.revenueForm.find('[name=revenueMonths]').val('12');
        this.revenueStats = $('<div class="kb-stats">');
        this.revenueChart = $('<div class="kb-month-chart">').attr('aria-label', this.label('recurring'));
        this.revenueNotice = $('<div class="kb-notice" role="status" aria-live="polite">');
        this.revenueIssues = $('<div class="kb-revenue-issues">');
        this.revenueBoard = $('<div class="kb-board kb-revenue-board" tabindex="0">').attr('aria-label', this.label('recurring'));
        this.revenuePanel.append(this.revenueForm, $('<p class="kb-revenue-note">').text(this.label('revenue_note')), this.revenueStats, this.revenueNotice, this.revenueIssues, this.revenueChart, this.revenueBoard);
        this.root.append(this.revenuePanel);
        this.dealsTab.on('click', function () { self.showPanel(false); });
        this.revenueTab.on('click', function () { self.showPanel(true); });
        tabs.on('keydown', '[role=tab]', function (event) {
            if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                event.preventDefault(); var recurring = this === self.dealsTab[0]; self.showPanel(recurring); (recurring ? self.revenueTab : self.dealsTab).focus();
            }
        });
        this.revenueForm.on('submit', function (event) { event.preventDefault(); if (this.reportValidity()) { self.loadRecurring(); } });
        this.revenueForm.on('change', '[name]', function () { self.revenueForm.trigger('submit'); });
        this.revenueForm.on('click', '.kb-revenue-refresh', function () { self.revenueForm.trigger('submit'); });
    };
    Board.prototype.showPanel = function (recurring) {
        this.dealsPanel.prop('hidden', recurring);
        this.revenuePanel.prop('hidden', !recurring);
        this.dealsTab.toggleClass('kb-active', !recurring).attr('aria-selected', String(!recurring));
        this.revenueTab.toggleClass('kb-active', recurring).attr('aria-selected', String(recurring));
        if (recurring && !this.revenueLoaded) { this.loadRecurring(); }
    };
    Board.prototype.loadRecurring = function () {
        var self = this, version = this.revenueVersion = (this.revenueVersion || 0) + 1;
        this.revenueNotice.text(this.label('loading')).removeClass('kb-error');
        this.revenueBoard.attr('aria-busy', 'true');
        this.request('recurring', {revenueFrom: this.revenueForm.find('[name=revenueFrom]').val(), revenueMonths: this.revenueForm.find('[name=revenueMonths]').val()}).then(function (response) {
            if (version !== self.revenueVersion) { return; }
            self.revenueBoard.attr('aria-busy', 'false');
            if (!response || !response.success) { self.revenueNotice.text(self.errorMessage(response, 'load_error')).addClass('kb-error'); return; }
            self.revenueNotice.empty(); self.revenueLoaded = true; self.renderRecurring(response.result);
        }, function () { if (version === self.revenueVersion) { self.revenueBoard.attr('aria-busy', 'false'); self.revenueNotice.text(self.label('load_error')).addClass('kb-error'); } });
    };
    Board.prototype.monthLabel = function (key) {
        var date = new Date(Number(key.substring(0, 4)), Number(key.substring(5, 7)) - 1, 1);
        return new Intl.DateTimeFormat(this.config.locale || 'de-DE', {month: 'long', year: 'numeric'}).format(date);
    };
    Board.prototype.dateLabel = function (key) {
        var parts = key.split('-');
        return new Intl.DateTimeFormat(this.config.locale || 'de-DE').format(new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2])));
    };
    Board.prototype.renderRecurring = function (data) {
        var self = this, currency = this.config.currency;
        this.revenueStats.empty();
        $.each({amount: 'revenue_total', orders: 'revenue_orders', invoices: 'revenue_invoices'}, function (key, label) {
            self.revenueStats.append($('<div class="kb-stat">').append($('<span>').text(self.label(label)), $('<strong>').text(data.summary[key] + (key === 'amount' ? ' ' + currency : ''))));
        });
        this.revenueIssues.empty();
        if (data.issues.length) {
            this.revenueIssues.append($('<strong>').text(this.label('revenue_issues')));
            var issues = $('<ul>');
            $.each(data.issues, function (_, order) { issues.append($('<li>').append($('<a>').attr('href', order.url).text(order.title))); });
            this.revenueIssues.append(issues);
        }
        this.revenueChart.empty();
        this.revenueBoard.empty();
        // All chart amounts have the same base currency; labels use server user-currency formatting.
        var maximum = Math.max.apply(null, data.months.map(function (month) { return Math.abs(month.chartAmount); }).concat([1]));
        $.each(data.months, function (_, month) {
            var label = self.monthLabel(month.key), column = $('<section class="kb-column kb-revenue-month">').attr('data-month', month.key);
            column[0].style.setProperty('--kb-accent', '#1d9696');
            column.append($('<header class="kb-column-header">').append($('<div>').append($('<h2>').text(label), $('<span class="kb-count">').text(month.invoices)), $('<span class="kb-column-total">').text(month.amount + ' ' + currency)));
            var cards = $('<div class="kb-cards">');
            $.each(month.orders, function (_, order) { cards.append(self.recurringCard(order)); });
            if (!month.orders.length) { cards.append($('<p class="kb-empty-lane">').text(self.label('empty'))); }
            column.append(cards);
            self.revenueBoard.append(column);
            var bar = $('<button type="button" class="kb-month-bar">').toggleClass('kb-negative', month.chartAmount < 0).attr('title', label + ': ' + month.amount + ' ' + currency).append($('<span class="kb-month-bar-value">').text(month.amount), $('<span class="kb-month-bar-track">').append($('<span>').css('height', Math.max(3, Math.abs(month.chartAmount) / maximum * 100) + '%')), $('<span>').text(label));
            bar.on('click', function () {
                self.revenueBoard[0].scrollLeft += column[0].getBoundingClientRect().left - self.revenueBoard[0].getBoundingClientRect().left;
                column.attr('tabindex', '-1')[0].focus({preventScroll: true});
            });
            self.revenueChart.append(bar);
        });
    };
    Board.prototype.recurringCard = function (order) {
        var self = this, card = $('<article class="kb-card kb-recurring-card">');
        card.append($('<a class="kb-card-title">').attr('href', order.url).text(order.title));
        if (order.number) { card.append($('<div class="kb-related">').text(order.number)); }
        card.append($('<div class="kb-card-metrics">').append($('<strong>').text(order.amount + ' ' + this.config.currency), $('<span class="kb-frequency">').text(order.frequency)));
        card.append($('<p class="kb-recurring-each">').text(this.label('revenue_each') + ': ' + order.amountEach + ' ' + this.config.currency));
        var schedule = $('<dl class="kb-schedule">');
        schedule.append($('<dt>').text(this.label('revenue_period')), $('<dd>').text(this.dateLabel(order.start) + ' – ' + this.dateLabel(order.end)));
        schedule.append($('<dt>').text(this.label('revenue_next')), $('<dd>').text(this.dateLabel(order.next)));
        var dates = $('<details class="kb-invoice-dates">').append($('<summary>').text(order.dates.length + ' × ' + this.label('revenue_dates')));
        dates.append($('<p>').text(order.dates.map(function (date) { return self.dateLabel(date); }).join(' · ')));
        schedule.append($('<dd>').append(dates));
        card.append(schedule);
        if (order.owner || order.status) { card.append($('<footer class="kb-card-footer">').append($('<span>').text(order.owner || ''), $('<span>').text(order.status || ''))); }
        return card;
    };
    window.Potentials_Kanban_Board = Board;
    $(function () {
        var root = document.getElementById('potentialsKanban');
        if (!root || $(root).data('kanban')) { return; }
        try { $(root).data('kanban', new Board(root, JSON.parse(root.getAttribute('data-config')))); }
        catch (error) { $(root).text(error.message); }
    });
})(window, jQuery);
