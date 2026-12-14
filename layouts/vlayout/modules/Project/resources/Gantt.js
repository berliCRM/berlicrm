/* DHTMLX Community adapter. Dependency scheduling and capacity calculations remain in berliCRM. */
(function (window, $) {
    'use strict';
    function escape(value) { return $('<span>').text(value == null ? '' : String(value)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    function localDate(key) { var p = key.split('-'); return new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2])); }
    function iso(date) { function pad(n) { return ('0' + n).slice(-2); } return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()); }
    function offset(key, days) { var date = localDate(key); date.setDate(date.getDate() + days); return iso(date); }
    function Planner(root, config) {
        this.root = $(root); this.config = config; this.labels = config.labels; this.project = config.record; this.busy = false; this.version = 0;
        this.nodes = {}; this.owners = {}; this.chart = null; this.build(); this.bind();
        if (!config.installed) { this.message(this.label('schema_required'), true); return; }
        if (!window.gantt) { this.message(this.label('library_missing'), true); return; }
        this.initChart(); if (this.project) { this.load(); } else { this.message(this.label('no_projects')); }
    }
    Planner.prototype.label = function (key) { return this.labels[key] || key; };
    // Reuse the CRM formatter and the user's preference, independently of browser language.
    Planner.prototype.displayDate = function (value) { return value ? app.getDateInVtigerFormat(this.config.dateFormat || 'dd-mm-yyyy', localDate(value)) : ''; };
    Planner.prototype.isWorkingDate = function (key) {
        return this.data.settings.weekdays.indexOf(localDate(key).getDay() || 7) >= 0 && this.data.settings.holidays.indexOf(key) < 0;
    };
    Planner.prototype.workingDays = function (start, end) {
        var days = 0, count = 0, last = iso(end);
        for (var key = iso(start); key < last; key = offset(key, 1)) { if (++count > 3661) { return null; } if (this.isWorkingDate(key)) { ++days; } }
        return days;
    };
    Planner.prototype.progressChoice = function (progress) {
        var field = this.data.metadata.fields.ProjectTask.projecttaskprogress, best = null, distance = Infinity;
        $.each(field ? field.values : {}, function (key) { var percent = parseFloat(key), gap = Math.abs(percent / 100 - progress);
            if (isFinite(percent) && percent >= 0 && percent <= 100 && gap < distance) { best = {value: key, percent: percent}; distance = gap; }
        }); return best;
    };
    /** Summarize only the already permitted daily calendar/load data in this visible time cell. */
    Planner.prototype.calendarCell = function (task, date, oneDay) {
        if (!this.data || !this.calendarToggle.prop('checked')) { return {classes: '', title: ''}; }
        var scale = oneDay ? {unit: 'day', step: 1} : this.chart.getScale(), first = iso(date), cacheKey = task.id + '/' + first + '/' + scale.unit + '/' + scale.step;
        if (this.calendarCache[cacheKey]) { return this.calendarCache[cacheKey]; }
        var end = iso(this.chart.date.add(date, scale.step || 1, scale.unit || 'day')), last = offset(end, -1), node = this.nodes[task.id], self = this;
        var classes = [], lines = [this.displayDate(first) + (first === last ? '' : ' – ' + this.displayDate(last))], count = 0, nonwork = 0, holiday = false, missing = false, overloaded = false, details = [];
        for (var key = first; key < end && count < 32; key = offset(key, 1)) {
            ++count; var working = this.isWorkingDate(key); if (!working) { ++nonwork; }
            if (this.data.settings.holidays.indexOf(key) >= 0) { holiday = true; details.push(this.displayDate(key) + ': ' + this.label('calendar_project_free')); }
            if (!node || node.kind !== 'task' || node.closed || !node.start || key < node.start || key > node.end || !working) { continue; }
            $.each(node.assignments, function (id, hours) {
                var resource = self.calendarResources[id], day = resource && resource.days[key]; if (!(hours > 0) || !day) { return; }
                if (day.capacity === 0) { missing = true; } if (day.overload > 0) { overloaded = true; }
                details.push(self.displayDate(key) + ' · ' + resource.label + ': ' + self.label('load') + ' ' + day.load + ' / ' + self.label('capacity') + ' ' + day.capacity);
            });
        }
        if (count && nonwork === count) { classes.push('pg-nonwork'); lines.push(this.label('calendar_project_free')); }
        if (holiday) { classes.push('pg-project-holiday'); }
        if (missing) { classes.push('pg-calendar-unavailable'); } if (overloaded) { classes.push('pg-calendar-overloaded'); }
        lines = lines.concat(details.slice(0, 16)); if (details.length > 16) { lines.push(this.label('calendar_details_days')); }
        if (node && node.assignmentRestricted) { lines.push(this.label('partial_assignment')); }
        var result = {classes: classes.join(' '), title: lines.join('\n')}; this.calendarCache[cacheKey] = result; return result;
    };
    Planner.prototype.button = function (label, action) { var button = $('<button type="button" class="btn">').text(label); if (action) { button.attr('data-action', action); } return button; };
    Planner.prototype.input = function (name, label, type, value) { return $('<label class="crm-filter-field pg-field">').append($('<span>').text(label), $('<input>').attr({name: name, type: type || 'text'}).val(value == null ? '' : value)); };
    Planner.prototype.select = function (name, label, values, value) {
        var select = $('<select>').attr('name', name); $.each(values, function (key, text) { select.append($('<option>').val(key).text(text)); });
        if (value != null) { select.val(String(value)); } return $('<label class="crm-filter-field pg-field">').append($('<span>').text(label), select);
    };
    /**
     * Move an editable end date with its start, retaining the current calendar-day span.
     * UTC day numbers avoid daylight-saving shifts; an empty/invalid end starts on the same day.
     * @param {jQuery} start Native ISO start-date input.
     * @param {jQuery} end Native ISO end-date input; missing or protected fields stay unchanged.
     * @return {void}
     */
    Planner.prototype.bindDateRange = function (start, end) {
        if (!start || !end || !start.length || !end.length) { return; }
        function day(value) {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) { return null; }
            var parts = value.split('-').map(Number), date = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
            return isFinite(+date) && date.toISOString().slice(0, 10) === value ? +date / 86400000 : null;
        }
        var previous = day(start.val());
        start.on('change.project-gantt-range', function () {
            var next = day(start.val()), last = day(end.val()), before = previous;
            if (next === null) { return; } previous = next;
            if (start.prop('disabled') || start.prop('readOnly') || end.prop('disabled') || end.prop('readOnly')) { return; }
            var span = before !== null && last !== null && last >= before ? last - before : 0;
            var value = new Date((next + span) * 86400000).toISOString().slice(0, 10);
            if (value < '1970-01-01' || value > '2099-12-31' || (end.attr('min') && value < end.attr('min')) || (end.attr('max') && value > end.attr('max'))) { return; }
            if (end.val() !== value) { end.val(value).trigger('input').trigger('change'); }
        });
    };
    Planner.prototype.message = function (text, error) { this.notice.text(text || '').toggleClass('alert-error', !!error).toggleClass('alert-info', !error && !!text).prop('hidden', !text); };
    Planner.prototype.request = function (mode, extra) {
        return AppConnector.request({type: 'POST', url: 'index.php', data: $.extend({module: 'Project', action: 'Gantt', mode: mode, project: this.project,
            from: this.from.find('input').val(), to: this.to.find('input').val()}, extra || {})});
    };
    Planner.prototype.build = function () {
        var self = this, heading = $('<div class="pg-heading">'), copy = $('<div>');
        copy.append($('<h2>').text(this.label('title')), $('<p>').text(this.label('subtitle'))); heading.append(copy);
        this.actions = $('<div class="pg-actions crm-filter-row">').append(this.button(this.label('add_task'), 'task'), this.button(this.label('add_milestone'), 'milestone'),
            this.button(this.label('add_link'), 'link'), this.button(this.label('schedule'), 'schedule'), this.button(this.label('project_calendar'), 'calendar'), this.button(this.label('capacity_edit'), 'capacity'));
        heading.append(this.actions); this.root.append(heading);
        var controls = $('<form class="pg-controls well crm-filter-row">'); this.search = this.input('project-search', this.label('project_search'), 'search');
        var projects = {}; $.each(this.config.projects, function (_, project) { projects[project.id] = project.label; });
        if (this.project && !Object.prototype.hasOwnProperty.call(projects, this.project)) { projects[this.project] = this.label('project') + ' #' + this.project; }
        if (!this.project && this.config.projects.length) { this.project = this.config.projects[0].id; }
        this.projectSelect = this.select('project', this.label('project'), projects, this.project);
        this.zoom = this.select('zoom', this.label('zoom'), {day: this.label('day'), week: this.label('week'), month: this.label('month')}, 'week');
        this.printGanttButton = this.button(this.label('print_gantt'), 'print-gantt').prop('disabled', true);
        controls.append(this.search, this.projectSelect, this.zoom, this.button(this.label('refresh'), 'refresh'), this.button(this.label('fit'), 'fit'), this.printGanttButton);
        this.notice = $('<p class="alert pg-notice" role="status" aria-live="polite" hidden>'); this.root.append(controls, this.notice);
        this.projectLink = $('<a class="pg-detail-link">').text(this.label('detail')); this.projectDates = $('<span class="pg-project-dates">'); this.summary = $('<p class="pg-record-summary" aria-live="polite">'); this.root.append(this.projectLink, this.projectDates, this.summary);
        this.timelineScroll = $('<div class="pg-timeline-navigation" hidden>');
        this.topScroll = $('<div class="pg-timeline-scroll crm-horizontal-scroll" tabindex="0" role="region">').attr('aria-label', this.label('scroll_timeline'));
        this.scrollSpace = $('<div class="crm-scroll-spacer">').appendTo(this.topScroll);
        this.timelineScroll.append(this.topScroll);
        this.canvas = $('<div class="pg-chart">').attr('aria-label', this.label('title')); this.root.append(this.timelineScroll, this.canvas);
        this.networkPanel = $('<section class="pg-network well">').append($('<h3>').text(this.label('network')), $('<p>').text(this.label('network_hint')));
        this.printNetworkButton = this.button(this.label('print_network'), 'print-network').prop('disabled', true).appendTo(this.networkPanel);
        this.networkNoLinks = $('<p class="pg-help">').text(this.label('network_no_links')); this.networkError = $('<p class="alert alert-error" role="alert" hidden>').text(this.label('network_error')); this.networkRoot = $('<div>'); this.networkPanel.append(this.networkNoLinks, this.networkError, this.networkRoot); this.root.append(this.networkPanel);
        if (window.BerliCRM_DependencyGraph) {
            this.network = new window.BerliCRM_DependencyGraph(this.networkRoot[0], {labels: {title: this.label('network'), links: this.label('dependencies'), empty: this.label('empty'), zoomIn: this.label('network_zoom_in'), zoomOut: this.label('network_zoom_out'), fit: this.label('network_fit')},
                onNodeSelect: function (id) { if (self.nodes[id]) { self.editNode(self.nodes[id]); } }, onEdgeSelect: function (id) { var link = self.data.links.filter(function (edge) { return edge.id === id; })[0]; if (link) { self.editLink(link); } }});
            this.networkEdgeSelect = this.network.options.onEdgeSelect;
        } else { this.networkError.prop('hidden', false); }
        this.warningPanel = $('<details class="well pg-panel">').append($('<summary>').text(this.label('warnings'))); this.warningBody = $('<div>').appendTo(this.warningPanel);
        this.unscheduled = $('<details class="well pg-panel">').append($('<summary>').text(this.label('unscheduled')), $('<p>').text(this.label('unscheduled_hint'))); this.unscheduledBody = $('<div>').appendTo(this.unscheduled);
        this.linkPanel = $('<details class="well pg-panel">').append($('<summary>').text(this.label('dependencies'))); this.linkBody = $('<div>').appendTo(this.linkPanel);
        this.linkPanel.append(this.button(this.label('add_link'), 'link'));
        var resourcePanel = $('<section class="pg-resources">').append($('<h3>').text(this.label('resources')), $('<p>').text(this.label('resource_scope')));
        this.printResourcesButton = this.button(this.label('print_resources'), 'print-resources').prop('disabled', true).appendTo(resourcePanel);
        this.resourceRange = $('<p class="pg-help">').appendTo(resourcePanel);
        this.resourceNavigation = $('<div class="pg-timeline-navigation" hidden>');
        this.resourceScroll = $('<div class="pg-timeline-scroll crm-horizontal-scroll" tabindex="0" role="region">').attr('aria-label', this.label('resource_scroll'));
        this.resourceScrollSpace = $('<div class="crm-scroll-spacer">').appendTo(this.resourceScroll);
        this.resourceNavigation.append(this.resourceScroll).appendTo(resourcePanel);
        var resourceControls = $('<form class="pg-controls well crm-filter-row">'), today = iso(new Date());
        this.from = this.input('from', this.label('from'), 'date', today); this.to = this.input('to', this.label('to'), 'date', offset(today, 13));
        this.from.find('input').prop('required', true); this.to.find('input').prop('required', true);
        this.bindDateRange(this.from.find('input'), this.to.find('input'));
        resourceControls.append(this.from, this.to, this.button(this.label('refresh'), 'refresh')); resourcePanel.append(resourceControls);
        this.calendarPanel = $('<section class="pg-calendar-panel well">');
        this.calendarToggle = $('<input type="checkbox" checked>'); this.calendarSummary = $('<span>'); this.calendarRange = $('<p class="pg-help">');
        var legend = $('<div class="pg-calendar-legend">');
        $.each({nonwork: 'calendar_project_free', holiday: 'calendar_project_holiday', unavailable: 'calendar_resource_unavailable', overloaded: 'calendar_resource_overloaded'}, function (css, label) {
            legend.append($('<span>').append($('<i aria-hidden="true">').addClass('pg-calendar-swatch pg-swatch-' + css), document.createTextNode(self.label(label))));
        });
        this.calendarPanel.append($('<label class="pg-calendar-toggle">').append(this.calendarToggle, document.createTextNode(this.label('calendar_show'))), this.calendarSummary, legend,
            $('<p class="pg-help">').text(this.label('calendar_hint')), $('<strong>').text(this.label('calendar_resource_period')), resourceControls, this.calendarRange);
        this.timelineScroll.before(this.calendarPanel);
        this.analysisToggle = $('<input type="checkbox" checked>'); this.analysisSummary = $('<p role="status" aria-live="polite">');
        this.analysisControls = $('<div class="pg-analysis-controls">').append($('<label class="pg-calendar-toggle">').append(this.analysisToggle, document.createTextNode(this.label('analysis_highlight'))), this.analysisSummary);
        this.timelineScroll.before(this.analysisControls);
        this.analysisPanel = $('<details class="well pg-panel pg-analysis">').append($('<summary>').text(this.label('analysis_title')), $('<p class="pg-help">').text(this.label('analysis_hint')));
        this.analysisBody = $('<div>').appendTo(this.analysisPanel); this.networkPanel.before(this.analysisPanel);
        this.resourceBody = $('<div>').appendTo(resourcePanel);
        this.history = $('<details class="well pg-panel">').append($('<summary>').text(this.label('history'))); this.historyBody = $('<div>').appendTo(this.history);
        this.root.append(this.warningPanel, this.unscheduled, this.linkPanel, resourcePanel, this.history,
            $('<p class="pg-help">').text(this.label('help')), $('<p class="pg-license">').text(this.label('license')));
        this.calendarPanel.before(this.unscheduled);
        this.dragHint = $('<div class="pg-drag-hint" role="status" aria-live="polite" hidden>').appendTo(this.root);
        this.root.find('form').on('submit', function (event) { event.preventDefault(); if (this.reportValidity()) { self.load(); } });
        this.setCapabilities(null);
    };
    Planner.prototype.setCapabilities = function (data) {
        var m = data ? data.metadata : {};
        this.actions.find('[data-action=task]').prop('disabled', !m.canCreateTask && !m.createTaskUrl);
        this.actions.find('[data-action=milestone]').prop('disabled', !m.canCreateMilestone && !m.createMilestoneUrl);
        this.actions.find('[data-action=schedule],[data-action=calendar]').prop('disabled', !m.canEdit);
        this.actions.find('[data-action=capacity]').prop('disabled', !m.canEdit || !m.canManageCapacity);
        this.root.find('[data-action=link]').prop('disabled', !m.canEdit);
        this.updatePrintButtons();
    };
    Planner.prototype.updatePrintButtons = function () {
        var ready = !!(this.data && String(this.data.project.id) === String(this.project) && !this.busy && !this.loading && !this.printing);
        this.printGanttButton.prop('disabled', !ready || !this.chart);
        this.printNetworkButton.prop('disabled', !ready || !this.network || !this.data.nodes.length || this.networkRoot.prop('hidden'));
        this.printResourcesButton.prop('disabled', !ready);
    };
    Planner.prototype.bind = function () {
        var self = this, timer;
        this.projectSelect.find('select').on('change', function () { self.project = Number(this.value); self.load(); });
        this.zoom.find('select').on('change', function () { self.setZoom(); });
        this.topScroll.on('scroll', function () {
            if (self.chart && Math.abs(self.chart.getScrollState().x - this.scrollLeft) > 1) { self.chart.scrollTo(this.scrollLeft, null); }
        });
        this.topScroll.on('keydown', function (event) {
            if (!self.chart || event.altKey || event.ctrlKey || event.metaKey) { return; }
            var state = self.timelineScrollState(), keys = {ArrowLeft: state.x - 45, ArrowRight: state.x + 45, PageUp: state.x - state.width * 0.8,
                PageDown: state.x + state.width * 0.8, Home: 0, End: state.maximum};
            if (Object.prototype.hasOwnProperty.call(keys, event.key)) { event.preventDefault(); self.chart.scrollTo(Math.max(0, Math.min(state.maximum, keys[event.key])), null); }
        });
        this.calendarToggle.on('change', function () { self.calendarCache = {}; if (self.chart) { self.chart.render(); } });
        this.analysisToggle.on('change', function () { if (self.chart && self.data) { self.chart.render(); self.renderNetwork(); } });
        this.resourceScroll.on('scroll', function () { if (self.resourceTableWrap && Math.abs(self.resourceTableWrap[0].scrollLeft - this.scrollLeft) > 1) { self.resourceTableWrap[0].scrollLeft = this.scrollLeft; self.updateResourceScroll(); } });
        this.resourceScroll.on('keydown', function (event) {
            if (!self.resourceTableWrap || event.altKey || event.ctrlKey || event.metaKey) { return; }
            var table = self.resourceTableWrap[0], x = table.scrollLeft, width = table.clientWidth;
            var keys = {ArrowLeft: x - 80, ArrowRight: x + 80, PageUp: x - width * 0.8, PageDown: x + width * 0.8, Home: 0, End: table.scrollWidth - width};
            if (Object.prototype.hasOwnProperty.call(keys, event.key)) { event.preventDefault(); table.scrollLeft = keys[event.key]; self.updateResourceScroll(); }
        });
        $(window).on('resize.project-gantt', function () { if (self.chart) { self.layout(); self.chart.setSizes(); } if (self.network) { self.network.resize(); } self.updateResourceScroll(); });
        $(document).off('.project-gantt-preview').on('mouseup.project-gantt-preview touchend.project-gantt-preview touchcancel.project-gantt-preview', function () { self.hideDragHint(); });
        $(window).off('blur.project-gantt-preview').on('blur.project-gantt-preview', function () { self.hideDragHint(); });
        this.search.find('input').on('input', function () { clearTimeout(timer); timer = setTimeout(function () {
            var term = self.search.find('input').val(); self.request('projects', {q: term}).then(function (response) {
                if (!response || !response.success || term !== self.search.find('input').val()) { return; }
                var select = self.projectSelect.find('select'); select.empty();
                $.each(response.result, function (_, project) { select.append($('<option>').val(project.id).text(project.label)); });
                if (self.data && !select.find('option[value="' + self.project + '"]').length) { select.append($('<option>').val(self.project).text(self.data.project.text)); }
                select.val(String(self.project));
            });
        }, 300); });
        this.root.on('click', '[data-action]', function () {
            if (self.busy || this.disabled) { return; } var action = $(this).attr('data-action');
            if (action === 'refresh') { self.load(); } else if (action === 'fit') { self.fit(); }
            else if (action === 'print-gantt' || action === 'print-network') { self.printDiagram(action === 'print-gantt' ? 'gantt' : 'network'); }
            else if (action === 'print-resources') { self.printDiagram('resources'); }
            else if (action === 'task' || action === 'milestone') { self.editNode(null, action); }
            else if (action === 'calendar') { self.editCalendar(); } else if (action === 'capacity') { self.editCapacity(); }
            else if (action === 'link') { self.editLink(); } else if (action === 'schedule') { self.schedule(); }
        });
    };
    Planner.prototype.initChart = function () {
        var self = this, chart = this.chart = window.gantt;
        chart.i18n.setLocale(String(this.config.locale).indexOf('de') === 0 ? 'de' : 'en');
        chart.config.date_format = '%Y-%m-%d'; chart.config.duration_unit = 'day'; chart.config.time_step = 1440;
        chart.config.work_time = false; chart.config.correct_work_time = false; chart.config.round_dnd_dates = false;
        chart.config.order_branch = false; chart.config.open_tree_initially = true; chart.config.smart_rendering = true;
        chart.config.wai_aria_attributes = true; chart.config.show_progress = true; chart.config.readonly = false;
        chart.config.columns = [
            {name: 'text', label: this.label('name'), tree: true, width: 240, resize: true, template: function (task) { return escape(task.text); }},
            {name: 'start_date', label: this.label('start'), align: 'center', width: 100, template: function (task) { return task.start_date ? escape(self.displayDate(iso(task.start_date))) : ''; }},
            {name: 'ownerLabel', label: this.label('owner'), width: 135, template: function (task) { return escape(task.ownerLabel || ''); }}
        ];
        chart.templates.task_text = function (_, __, task) { return '<span class="pg-bar-label">' + escape(task.text) + '</span>'; };
        chart.templates.task_class = function (_, __, task) { return (task.kind === 'milestone' ? 'pg-milestone ' : (task.$readonly ? 'pg-task-readonly ' : '')) + (self.isCritical(task.id) ? 'pg-critical-task' : ''); };
        chart.templates.link_class = function (link) { return self.isCriticalLink(link.id) ? 'pg-critical-link' : ''; };
        chart.templates.timeline_cell_class = function (task, date) { return self.calendarCell(task, date).classes; };
        chart.templates.timeline_cell_content = function (task, date) {
            var cell = self.calendarCell(task, date); return cell.title ? '<span class="pg-calendar-cell" title="' + escape(cell.title) + '"></span>' : '';
        };
        chart.attachEvent('onMouseMove', function (id, event) {
            var node = self.nodes[id], element = node && chart.getTaskNode(id); if (!element || node.kind !== 'task') { return; }
            var task = chart.getTask(id), date = chart.dateFromPos(chart.posFromDate(task.start_date) + event.clientX - element.getBoundingClientRect().left);
            if (date) { element.title = node.text + '\n' + self.analysisTitle(id) + '\n' + self.calendarCell(task, chart.date.day_start(date), true).title; }
        });
        chart.attachEvent('onBeforeLightbox', function (id) { if (self.nodes[id]) { self.editNode(self.nodes[id]); } return false; });
        chart.attachEvent('onBeforeTaskDrag', function (id, mode, event) {
            var node = self.nodes[id]; if (!node || self.busy || !self.data.metadata.canEdit) { return false; }
            var allowed = mode === 'progress' ? !!node.permissions.projecttaskprogress && !!self.progressChoice(chart.getTask(id).progress) : !!node.dateEditable;
            if (allowed) { self.showDragPreview(id, mode, chart.getTask(id), event); } return allowed;
        });
        chart.attachEvent('onTaskDrag', function (id, mode, task, original, event) {
            if (!self.nodes[id]) { return; }
            if (mode === 'progress') {
                var choice = self.progressChoice(task.progress); if (choice) { task.progress = choice.percent / 100; self.showDragPreview(id, mode, task, event); } return;
            }
            // Snap the transient chart object to whole days before painting it, at every zoom level.
            task.start_date = chart.roundDate({date: task.start_date, unit: 'minute', step: chart.config.time_step});
            if (self.nodes[id].kind === 'milestone') { task.end_date = new Date(task.start_date); task.duration = 0; }
            else if (mode === 'move') { task.end_date = chart.calculateEndDate(task); }
            else {
                task.end_date = chart.roundDate({date: task.end_date, unit: 'minute', step: chart.config.time_step});
                if (task.end_date <= task.start_date) {
                    if (original && +task.start_date !== +original.start_date) { task.start_date = chart.date.add(task.end_date, -1, 'day'); }
                    else { task.end_date = chart.date.add(task.start_date, 1, 'day'); }
                }
                task.duration = chart.calculateDuration(task);
            }
            self.showDragPreview(id, mode, task, event); self.queueLabelFit();
        });
        $.each(['onAfterTaskDrag', 'onTaskDragCancel'], function (_, event) { chart.attachEvent(event, function () { self.hideDragHint(); self.queueLabelFit(); }); });
        $.each(['onGanttRender', 'onDataRender', 'onGanttScroll', 'onGanttResize'], function (_, event) { chart.attachEvent(event, function () { self.fitBarLabels(); self.updateTimelineScroll(); }); });
        chart.attachEvent('onBeforeTaskChanged', function (id, mode) {
            self.hideDragHint();
            if (self.rendering) { return true; } var task = chart.getTask(id), node = self.nodes[id], fields = {};
            if (!node || self.busy) { return false; }
            if (mode === 'progress') {
                var best = self.progressChoice(task.progress);
                if (!best) { return false; } fields.projecttaskprogress = best.value;
            } else if (node.kind === 'milestone') { fields.projectmilestonedate = iso(task.start_date); }
            else { fields.startdate = iso(task.start_date); fields.enddate = offset(iso(task.end_date), -1); }
            // Return false to keep the current snapshot until the audited server transaction succeeds.
            self.save(node.kind === 'task' ? 'saveTask' : 'saveMilestone', {record: node.record, fields: fields}); return false;
        });
        chart.attachEvent('onBeforeLinkAdd', function (_, link) {
            if (self.rendering) { return true; }
            self.save('saveLink', {source: String(link.source), target: String(link.target), type: String(link.type), lag: 0}); return false;
        });
        chart.attachEvent('onLinkDblClick', function (id) { var link = chart.getLink(id); self.editLink(link); return false; });
        chart.attachEvent('onBeforeLinkDelete', function (id) {
            if (self.rendering) { return true; } if (window.confirm(self.label('delete_link_confirm'))) { self.save('deleteLink', {id: String(id)}); } return false;
        });
        chart.attachEvent('onBeforeTaskDelete', function () { return !!self.rendering; });
        chart.attachEvent('onBeforeTaskAdd', function () { if (self.rendering) { return true; } self.editNode(null, 'task'); return false; });
        this.layout(); chart.init(this.canvas[0]); this.setZoom();
    };
    Planner.prototype.hideDragHint = function () { this.dragHint.prop('hidden', true); };
    Planner.prototype.showDragPreview = function (id, mode, task, event) {
        var node = this.nodes[id]; if (!node) { return; }
        this.dragHint.empty().append($('<strong>').text(node.text), $('<span class="pg-drag-operation">').text(this.label(mode === 'progress' ? 'drag_progress' : (mode === 'resize' ? 'drag_resize' : 'drag_move')))).prop('hidden', false);
        if (mode === 'progress') {
            var choice = this.progressChoice(task.progress), planned = Number(node.planned_hours) || 0;
            if (choice) {
                this.dragHint.append($('<span>').text(this.label('progress') + ': ' + choice.percent + ' %'));
                var numbers = new Intl.NumberFormat(String(this.config.locale).replace('_', '-'), {maximumFractionDigits: 2});
                this.dragHint.append($('<span>').text(planned > 0 ? this.label('drag_plan_hours').replace('%done%', numbers.format(planned * choice.percent / 100)).replace('%total%', numbers.format(planned)) : this.label('drag_no_effort')));
            }
        } else {
            var dates = node.kind === 'milestone' ? this.label('date') + ': ' + this.displayDate(iso(task.start_date)) :
                this.label('start') + ': ' + this.displayDate(iso(task.start_date)) + ' · ' + this.label('end') + ': ' + this.displayDate(offset(iso(task.end_date), -1));
            this.dragHint.append($('<span>').text(dates));
            var days = node.kind === 'task' ? this.workingDays(task.start_date, task.end_date) : null;
            if (days !== null) { this.dragHint.append($('<span>').text(this.label('drag_workdays').replace('%days%', days))); }
        }
        var point = event && event.touches && event.touches.length ? event.touches[0] : event;
        if (point && typeof point.clientX === 'number') { this.dragPoint = {x: point.clientX, y: point.clientY}; }
        var p = this.dragPoint || {x: this.canvas[0].getBoundingClientRect().left + this.chart.config.grid_width, y: this.canvas[0].getBoundingClientRect().top + 40};
        var box = this.dragHint[0].getBoundingClientRect(), left = Math.max(8, Math.min(p.x + 16, window.innerWidth - box.width - 8));
        var top = p.y + 22; if (top + box.height > window.innerHeight - 8) { top = p.y - box.height - 16; }
        this.dragHint.css({left: left, top: Math.max(8, top)});
    };
    Planner.prototype.fitBarLabels = function () {
        var self = this;
        this.canvas.find('.pg-bar-label').each(function () {
            this.style.visibility = this.scrollWidth <= this.parentNode.clientWidth - 8 ? 'visible' : 'hidden';
            this.parentNode.title = this.textContent + '\n' + self.analysisTitle($(this).closest('[task_id]').attr('task_id'));
        });
    };
    Planner.prototype.queueLabelFit = function () {
        if (this.labelFitQueued) { return; } var self = this; this.labelFitQueued = true;
        window.requestAnimationFrame(function () { self.labelFitQueued = false; self.fitBarLabels(); });
    };
    Planner.prototype.layout = function () {
        if (!this.chart) { return; } var narrow = this.canvas.width() < 700;
        this.chart.config.grid_width = narrow ? Math.max(170, Math.round(this.canvas.width() * 0.5)) : 470;
        this.chart.config.columns[0].width = '*'; this.chart.config.columns[2].hide = narrow;
        this.chart.config.grid_elastic_columns = true;
    };
    /** Read actual scrollbar width; SDK 10.1.1 reports its height as getScrollState().inner_width. */
    Planner.prototype.timelineScrollState = function () {
        var state = this.chart.getScrollState(), bar = this.chart.getLayoutView('scrollHor'), size = bar ? bar.getSize() : null;
        return {x: state.x, width: size ? size.width : state.inner_width, maximum: Math.max(0, state.width - (size ? size.width : state.inner_width))};
    };
    /** Synchronize the extra scrollbar through the SDK API, without altering vendor files. */
    Planner.prototype.updateTimelineScroll = function () {
        if (!this.chart) { return; }
        var state = this.timelineScrollState(), maximum = state.maximum;
        this.timelineScroll.prop('hidden', !this.data || !isFinite(maximum) || maximum <= 1);
        if (this.timelineScroll.prop('hidden')) { return; }
        this.scrollSpace.width(this.topScroll[0].clientWidth + maximum);
        if (Math.abs(this.topScroll[0].scrollLeft - state.x) > 1) { this.topScroll[0].scrollLeft = state.x; }
    };
    Planner.prototype.setZoom = function () {
        if (!this.chart) { return; } var zoom = this.zoom.find('select').val();
        this.calendarCache = {};
        this.chart.config.scales = zoom === 'day' ? [{unit: 'month', step: 1, format: '%F %Y'}, {unit: 'day', step: 1, format: '%d %D'}] :
            (zoom === 'month' ? [{unit: 'year', step: 1, format: '%Y'}, {unit: 'month', step: 1, format: '%F'}] : [{unit: 'month', step: 1, format: '%F %Y'}, {unit: 'week', step: 1, format: '%d %M'}]);
        this.chart.config.min_column_width = zoom === 'day' ? 45 : 85; this.chart.render();
    };
    Planner.prototype.fit = function () { if (this.data && this.chart) { var dates = this.data.nodes.filter(function (node) { return node.start; }).map(function (node) { return node.start; }).sort(); if (dates.length) { this.chart.showDate(localDate(dates[0])); } } };
    /** Capture all rows and time columns locally, then restore the interactive chart even on failure. */
    Planner.prototype.printSnapshot = function (kind) {
        if (kind === 'resources') { return {resources: $.extend(true, {}, this.data.resources)}; }
        if (kind === 'network') {
            var stage = this.network.stage.cloneNode(true); stage.style.transform = 'none';
            var network = $('<div class="crm-dependency-graph">').append(stage)[0];
            return {node: network, width: this.network.size.width, height: this.network.size.height};
        }
        var chart = this.chart, canvas = this.canvas[0], savedStyle = canvas.getAttribute('style'), scroll = chart.getScrollState(), opened = [], saved = {};
        ['autosize', 'smart_rendering', 'smart_scales', 'grid_width'].forEach(function (key) { saved[key] = chart.config[key]; });
        var hiddenColumns = chart.config.columns.map(function (column) { return column.hide; });
        try {
            chart.eachTask(function (task) { opened.push({task: task, open: task.$open}); task.$open = true; });
            chart.config.autosize = 'xy'; chart.config.smart_rendering = false; chart.config.smart_scales = false; chart.config.grid_width = 470;
            chart.config.columns.forEach(function (column) { column.hide = false; });
            this.canvas.css({width: '1100px', height: '640px', maxHeight: 'none', minHeight: 0});
            chart.scrollTo(0, 0); chart.render();
            var bounds = canvas.getBoundingClientRect(), grid = this.canvas.find('.gantt_grid')[0], body = this.canvas.find('.gantt_data_area')[0];
            var node = canvas.cloneNode(true); node.classList.add('pg-print-chart');
            node.style.setProperty('width', bounds.width + 'px', 'important'); node.style.setProperty('height', bounds.height + 'px', 'important');
            var scale = chart.getScale();
            return {node: node, width: bounds.width, height: bounds.height, grid: grid.getBoundingClientRect().right - bounds.left,
                header: body.getBoundingClientRect().top - bounds.top, row: chart.config.row_height, column: scale.width[0]};
        } finally {
            Object.keys(saved).forEach(function (key) { chart.config[key] = saved[key]; });
            chart.config.columns.forEach(function (column, index) { column.hide = hiddenColumns[index]; });
            opened.forEach(function (item) { item.task.$open = item.open; });
            if (savedStyle === null) { canvas.removeAttribute('style'); } else { canvas.setAttribute('style', savedStyle); }
            chart.resetLayout(); chart.render(); chart.scrollTo(scroll.x, scroll.y);
        }
    };
    /** Build an isolated, paginated A4 landscape document; no export service receives CRM data. */
    Planner.prototype.printDocument = function (kind, snapshot) {
        if (this.printFrame) { this.printFrame.remove(); }
        var frame = this.printFrame = $('<iframe class="pg-print-frame" title="">').attr({title: this.label('print_' + kind), 'aria-hidden': 'true', tabindex: '-1'})
            .css({position: 'fixed', left: '-20000px', top: 0, width: '1123px', height: '794px', border: 0}).appendTo(document.body);
        var doc = frame[0].contentDocument, self = this, pending = [], title = this.data.project.text + ' · ' + this.label(kind === 'gantt' ? 'title' : kind);
        doc.open(); doc.write('<!doctype html><html><head><meta charset="utf-8"></head><body class="project-gantt pg-print-document"></body></html>'); doc.close();
        doc.title = title; doc.documentElement.lang = String(this.config.locale).split('_')[0];
        var base = doc.createElement('base'); base.href = document.baseURI; doc.head.appendChild(base);
        document.querySelectorAll('style,link[rel="stylesheet"]').forEach(function (source) {
            var copy = doc.importNode(source, true); copy.removeAttribute('media');
            if (source.tagName === 'LINK') {
                copy.href = source.href;
                pending.push(new Promise(function (resolve, reject) { copy.onload = resolve; copy.onerror = reject; }));
            }
            doc.head.appendChild(copy);
        });
        var style = doc.createElement('style'); style.textContent = '@page{size:A4 landscape;margin:10mm}html,body.project-gantt.pg-print-document{margin:0!important;padding:0!important;background:white!important;color:#263650;font:13px Arial,sans-serif;min-width:0!important;width:277mm}' +
            '*{-webkit-print-color-adjust:exact;print-color-adjust:exact}.pg-print-page{height:180mm;overflow:hidden;break-inside:avoid;break-after:page;page-break-after:always;padding:0!important;margin:0!important}.pg-print-page:last-child{break-after:auto;page-break-after:auto}' +
            '.pg-print-page h1{font:600 17px/1.3 Arial,sans-serif;margin:0 0 5px}.pg-print-meta{margin:0 0 8px;font:12px/1.4 Arial,sans-serif}.pg-print-page .pg-license{margin:6px 0 0;font:10px/1.3 Arial,sans-serif;color:inherit}' +
            '.pg-print-viewport{position:relative;overflow:hidden;contain:strict;width:1040px}.pg-print-crop{position:absolute;overflow:hidden;contain:strict}.pg-print-source{position:absolute!important;margin:0!important;padding:0!important}' +
            '.project-gantt .pg-print-chart{max-height:none!important;min-height:0!important;margin:0!important;border-radius:0!important}.pg-print-source .depgraph-stage{transform:none!important;transform-origin:top left}' +
            '.pg-print-source .gantt_hor_scroll,.pg-print-source .gantt_ver_scroll,.pg-print-source .gantt_task_drag,.pg-print-source .gantt_task_progress_drag{visibility:hidden!important}' +
            '.pg-print-source .depgraph-node{box-shadow:none!important}.pg-print-source .depgraph-node-title{color:white!important}' +
            'body.pg-print-document .pg-print-resource-table{table-layout:fixed;width:1040px;border-collapse:collapse;margin:8px 0}' +
            'body.pg-print-document .pg-print-resource-table th,body.pg-print-document .pg-print-resource-table td{box-sizing:border-box;font:12px/1.35 Arial,sans-serif!important;padding:6px!important;border:1px solid #c9d5e5;vertical-align:top;white-space:normal!important;overflow-wrap:anywhere;text-align:right}' +
            'body.pg-print-document .pg-print-resource-table th:first-child{text-align:left}body.pg-print-document .pg-print-resource-table thead th{background:#edf2f8;font-weight:600!important}' +
            '.pg-print-resource-note{margin:6px 0;font:12px/1.35 Arial,sans-serif}.pg-print-resource-page .pg-print-meta{line-height:1.5}';
        doc.head.appendChild(style);
        var width = 1040, grid = snapshot.grid || 0, header = snapshot.header || 0, bodyHeight = snapshot.row ? Math.floor((580 - header) / snapshot.row) * snapshot.row : 560;
        var stepX = kind === 'gantt' ? width - grid : width - 30, stepY = kind === 'gantt' ? bodyHeight : bodyHeight - 30;
        if (snapshot.column) { stepX = Math.max(snapshot.column, Math.floor(stepX / snapshot.column) * snapshot.column); }
        var columns = kind === 'resources' ? 0 : Math.max(1, Math.ceil((snapshot.width - grid - (kind === 'network' ? 30 : 0)) / stepX));
        var rows = kind === 'resources' ? 0 : Math.max(1, Math.ceil((snapshot.height - header - (kind === 'network' ? 30 : 0)) / stepY));
        function crop(viewport, x, y, w, h, left, top, part) {
            var clip = doc.createElement('div'); clip.className = 'pg-print-crop';
            Object.assign(clip.style, {left: left + 'px', top: top + 'px', width: w + 'px', height: h + 'px'});
            var content = doc.importNode(snapshot.node, true); content.classList.add('pg-print-source'); content.style.left = -x + 'px'; content.style.top = -y + 'px';
            // Repeat task names and time headings on every Gantt sheet without duplicating unrelated subtrees.
            if (part) {
                content.querySelectorAll(part.indexOf('grid') === 0 ? '.gantt_task' : '.gantt_grid').forEach(function (node) { node.remove(); });
                if (part.indexOf('header') >= 0) { content.querySelectorAll('.gantt_data_area,.gantt_grid_data').forEach(function (node) { node.remove(); }); }
                else { content.querySelectorAll('.gantt_task_scale,.gantt_grid_scale').forEach(function (node) { node.style.visibility = 'hidden'; }); }
            }
            clip.appendChild(content); viewport.appendChild(clip);
        }
        for (var row = 0; row < rows; row++) {
            for (var column = 0; column < columns; column++) {
                var page = doc.createElement('section'); page.className = 'pg-print-page';
                var heading = doc.createElement('h1'); heading.textContent = title;
                var meta = doc.createElement('p'); meta.className = 'pg-print-meta';
                meta.textContent = this.label('print_page') + ' ' + (row * columns + column + 1) + ' / ' + (rows * columns) + ' · ' + this.label('print_row') + ' ' + (row + 1) + ' / ' + rows + ' · ' + this.label('print_column') + ' ' + (column + 1) + ' / ' + columns;
                var viewport = doc.createElement('div'); viewport.className = 'pg-print-viewport'; viewport.style.height = (bodyHeight + header) + 'px';
                if (kind === 'gantt') {
                    crop(viewport, 0, 0, grid, header, 0, 0, 'grid-header');
                    crop(viewport, grid + column * stepX, 0, stepX, header, grid, 0, 'timeline-header');
                    crop(viewport, 0, header + row * stepY, grid, bodyHeight, 0, header, 'grid-body');
                    crop(viewport, grid + column * stepX, header + row * stepY, stepX, bodyHeight, grid, header, 'timeline-body');
                } else { crop(viewport, column * stepX, row * stepY, width, bodyHeight, 0, 0); }
                var license = doc.createElement('p'); license.className = 'pg-license'; license.textContent = this.label('license');
                page.append(heading, meta, viewport, license); doc.body.appendChild(page);
            }
        }
        frame[0].contentWindow.addEventListener('afterprint', function () { window.setTimeout(function () { frame.remove(); }, 0); }, {once: true});
        return Promise.all(pending).then(function () { return doc.fonts ? doc.fonts.ready : null; }).then(function () {
            if (kind === 'resources') { self.appendResourcePrintPages(doc, snapshot.resources, title); }
            return new Promise(function (resolve) { frame[0].contentWindow.requestAnimationFrame(resolve); });
        }).then(function () { frame[0].contentWindow.focus(); frame[0].contentWindow.print(); }).catch(function () {
            frame.remove(); self.message(self.label('print_error'), true);
        });
    };
    /** Print loaded daily values in weekly blocks, repeating summaries and headings without cutting rows. */
    Planner.prototype.appendResourcePrintPages = function (doc, resources, title) {
        var self = this, dates = resources.dates, pages = [], current, table, body, license;
        var period = this.label('calendar_resource_period') + ': ' + this.displayDate(dates[0]) + ' – ' + this.displayDate(dates[dates.length - 1]);
        function element(tag, text, css) { var node = doc.createElement(tag); if (text != null) { node.textContent = text; } if (css) { node.className = css; } return node; }
        function startPage(days) {
            current = element('section', null, 'pg-print-page pg-print-resource-page');
            current.appendChild(element('h1', title));
            var meta = element('p', null, 'pg-print-meta'); meta.appendChild(element('span', '', 'pg-print-resource-page-number'));
            meta.appendChild(doc.createTextNode(' · ' + period));
            if (days.length) { meta.appendChild(element('br')); meta.appendChild(doc.createTextNode(self.label('day') + ': ' + self.displayDate(days[0]) + ' – ' + self.displayDate(days[days.length - 1]) + ' · ' + self.label('print_resource_totals'))); }
            current.appendChild(meta);
            if (!pages.length) {
                current.appendChild(element('p', self.label('resource_scope'), 'pg-print-resource-note'));
                if (resources.unscheduled) { current.appendChild(element('p', self.label('unplanned_load') + ': ' + resources.unscheduled, 'pg-print-resource-note')); }
            }
            table = element('table', null, 'pg-print-resource-table'); var columns = element('colgroup');
            [170, 75, 95, 75, 85].concat(days.map(function () { return 540 / days.length; })).forEach(function (width) { var col = element('col'); col.style.width = width + 'px'; columns.appendChild(col); });
            var head = element('thead'), headings = element('tr');
            ['resource', 'project_hours', 'other_hours', 'capacity', 'overload'].map(function (key) { return self.label(key); }).concat(days.map(function (date) { return self.displayDate(date); })).forEach(function (label) { var cell = element('th', label); cell.scope = 'col'; headings.appendChild(cell); });
            head.appendChild(headings); body = element('tbody'); table.append(columns, head, body);
            if (resources.rows.length) { current.appendChild(table); } else { current.appendChild(element('p', self.label('no_resources'), 'pg-print-resource-note')); }
            license = element('p', self.label('license'), 'pg-license'); current.appendChild(license); doc.body.appendChild(current); pages.push(current);
        }
        if (!resources.rows.length) { startPage([]); }
        for (var index = 0; resources.rows.length && index < dates.length; index += 7) {
            var days = dates.slice(index, index + 7); startPage(days);
            resources.rows.forEach(function (resource) {
                var row = element('tr'), name = element('th', resource.label); name.scope = 'row'; row.appendChild(name);
                ['project', 'other', 'capacity', 'overload'].forEach(function (key) { row.appendChild(element('td', resource[key], key === 'overload' && resource.overload > 0 ? 'pg-overload' : '')); });
                days.forEach(function (date) { var day = resource.days[date]; row.appendChild(element('td', day.load + ' / ' + day.capacity, day.overload > 0 ? 'pg-overload' : '')); });
                body.appendChild(row);
                if (body.children.length > 1 && license.getBoundingClientRect().bottom > current.getBoundingClientRect().bottom - 2) { row.remove(); startPage(days); body.appendChild(row); }
            });
        }
        pages.forEach(function (page, index) { page.querySelector('.pg-print-resource-page-number').textContent = self.label('print_page') + ' ' + (index + 1) + ' / ' + pages.length; });
    };
    Planner.prototype.printDiagram = function (kind) {
        if (!this.data || this.loading || this.busy || this.printing || String(this.data.project.id) !== String(this.project)) { return; }
        if ((kind === 'gantt' && !this.chart) || (kind === 'network' && (!this.network || !this.data.nodes.length || this.networkRoot.prop('hidden')))) { return; }
        var self = this; this.printing = true; this.updatePrintButtons();
        try {
            return this.printDocument(kind, this.printSnapshot(kind)).finally(function () { self.printing = false; self.updatePrintButtons(); });
        } catch (error) { if (this.printFrame) { this.printFrame.remove(); } this.printing = false; this.updatePrintButtons(); this.message(this.label('print_error'), true); }
    };
    Planner.prototype.load = function () {
        if (this.busy || !this.project || !this.config.installed || !this.chart) { return; }
        if (!this.from.find('input')[0].reportValidity() || !this.to.find('input')[0].reportValidity()) { return; }
        var self = this, version = ++this.version; this.loading = true; this.updatePrintButtons(); this.message(this.label('loading'));
        this.request('load').then(function (response) { if (version !== self.version) { return; } self.loading = false; self.updatePrintButtons(); if (!response || !response.success) { self.message(response && response.error ? response.error.message : self.label('save_error'), true); return; } self.render(response.result); }, function () { if (version === self.version) { self.loading = false; self.updatePrintButtons(); self.message(self.label('save_error'), true); } });
    };
    Planner.prototype.setBusy = function (busy) {
        this.busy = busy; this.root.toggleClass('pg-saving', busy); this.canvas.attr('aria-busy', String(busy));
        if (busy) { this.disabled = []; this.root.find('button,input,select,textarea').each(function () { this._pgDisabled = this.disabled; this.disabled = true; }); }
        else { this.root.find('button,input,select,textarea').each(function () { if (typeof this._pgDisabled !== 'undefined') { this.disabled = this._pgDisabled; delete this._pgDisabled; } }); if (this.data) { this.setCapabilities(this.data); } }
    };
    Planner.prototype.save = function (mode, payload, dialog) {
        if (this.busy || !this.data || !this.data.metadata.canEdit) { return; }
        var self = this; payload = $.extend({version: this.data.version}, payload); this.setBusy(true); this.message(this.label('loading'));
        this.request(mode, {payload: JSON.stringify(payload)}).then(function (response) {
            self.setBusy(false); if (!response || !response.success) { self.message(response && response.error ? response.error.message : self.label('save_error'), true); if (dialog) { dialog.find('.pg-dialog-message').text(self.notice.text()); } return; }
            if (dialog) { dialog[0].close(); } self.render(response.result); self.message(self.label('saved'));
        }, function () { self.setBusy(false); self.message(self.label('save_error'), true); if (dialog) { dialog.find('.pg-dialog-message').text(self.label('save_error')); } });
    };
    Planner.prototype.render = function (data) {
        var self = this; this.data = data; this.nodes = {}; this.owners = {}; var ownerLabels = {}, scheduled = [], dates = [];
        this.calendarCache = {}; this.calendarResources = {};
        $.each(data.resources.rows, function (_, resource) { self.calendarResources[resource.id] = resource; });
        var weekdays = data.settings.weekdays.map(function (day) { return new Intl.DateTimeFormat(self.config.locale.replace('_', '-'), {weekday: 'short'}).format(localDate(offset('2026-12-07', day - 1))); });
        this.calendarSummary.text(this.label('weekdays') + ': ' + weekdays.join(', ') + ' · ' + this.label('calendar_project_holiday') + ': ' + data.settings.holidays.length);
        this.calendarRange.text(this.label('calendar_resource_period') + ': ' + this.displayDate(data.resources.dates[0]) + ' – ' + this.displayDate(data.resources.dates[data.resources.dates.length - 1]) + '. ' + this.label('calendar_resource_hint'));
        $.each(data.metadata.owners, function (_, owner) { self.owners[owner.id] = owner; ownerLabels[owner.ownerId] = owner.label; });
        $.each(data.nodes, function (_, node) {
            self.nodes[node.id] = node; if (!node.start || !node.end) { return; }
            dates.push(node.start, node.end); var progress = parseFloat(node.progress);
            scheduled.push({id: node.id, text: node.text, kind: node.kind, type: node.kind === 'milestone' ? 'milestone' : 'task',
                start_date: localDate(node.start), end_date: localDate(node.kind === 'milestone' ? node.start : offset(node.end, 1)),
                progress: isNaN(progress) ? 0 : progress / 100, parent: 'project:' + data.project.id, ownerLabel: node.ownerLabel || ownerLabels[node.owner] || '',
                readonly: !node.dateEditable && !node.permissions.projecttaskprogress, $readonly: !data.metadata.canEdit || !node.editable});
        });
        dates.sort(); var start = dates[0] || this.from.find('input').val(), end = dates[dates.length - 1] || offset(start, 14);
        var project = {id: 'project:' + data.project.id, text: data.project.text, type: 'project', start_date: localDate(start), end_date: localDate(offset(end, 1)), open: true, readonly: true, $readonly: true};
        var scheduledIds = {}; $.each(scheduled, function (_, task) { scheduledIds[task.id] = true; });
        var links = data.links.filter(function (link) { return scheduledIds[link.source] && scheduledIds[link.target]; });
        this.rendering = true; try { this.chart.clearAll(); this.chart.parse({data: [project].concat(scheduled), links: links}); } finally { this.rendering = false; }
        this.projectSelect.find('option[value="' + data.project.id + '"]').text(data.project.text); this.projectLink.attr('href', 'index.php?module=Project&view=Detail&record=' + data.project.id);
        this.projectDates.text(data.project.targetenddate ? this.label('target_end') + ': ' + this.displayDate(data.project.targetenddate) : '');
        this.setCapabilities(data); this.message(data.restricted ? this.label('restricted') : (!data.metadata.canEdit ? this.label('readonly') : '')); this.renderLists(); this.renderResources(); this.renderAnalysis(); this.renderNetwork(); this.chart.render();
    };
    Planner.prototype.analysisNode = function (id) { var a = this.data && this.data.analysis; return a && a.status === 'ready' ? a.nodes[id] : null; };
    Planner.prototype.isCritical = function (id) { var item = this.analysisNode(id); return !!(this.analysisToggle.prop('checked') && item && item.critical); };
    Planner.prototype.isCriticalLink = function (id) { var a = this.data && this.data.analysis; return !!(this.analysisToggle.prop('checked') && a && a.status === 'ready' && a.critical_links.indexOf(id) >= 0); };
    Planner.prototype.analysisTitle = function (id) {
        var item = this.analysisNode(id); if (!item) { return ''; }
        return (item.critical ? this.label('analysis_critical') + ' · ' : '') + this.label('analysis_total') + ': ' + item.total_float + ' · ' + this.label('analysis_free') + ': ' + item.free_float;
    };
    Planner.prototype.renderAnalysis = function () {
        var self = this, a = this.data.analysis || {status: 'unavailable'}; this.analysisToggle.prop('disabled', a.status !== 'ready'); this.analysisBody.empty();
        if (a.status !== 'ready') { var reasons = {empty: 'empty', incomplete: 'analysis_incomplete', restricted: 'analysis_restricted', orphans: 'orphaned_links', no_work: 'analysis_no_work', range: 'analysis_range'}; this.analysisSummary.text(this.label(reasons[a.status] || 'analysis_unavailable')).removeClass('pg-analysis-deficit'); this.analysisPanel.prop('hidden', true); return; }
        var summary = this.label('analysis_minimum') + ': ' + this.displayDate(a.finish) + ' · ' + this.label('analysis_duration') + ': ' + a.duration;
        if (a.target) { summary += ' · ' + this.label('target_end') + ': ' + this.displayDate(a.target) + ' · ' + this.label('analysis_target_reserve') + ': ' + a.target_reserve; }
        this.analysisSummary.text(summary).toggleClass('pg-analysis-deficit', a.target_reserve !== null && a.target_reserve < 0); this.analysisPanel.prop('hidden', false);
        var table = this.table([this.label('name'), this.label('analysis_duration'), this.label('analysis_early_start'), this.label('analysis_early_end'), this.label('analysis_late_start'), this.label('analysis_late_end'), this.label('analysis_free'), this.label('analysis_total'), this.label('analysis_critical')]);
        this.data.nodes.forEach(function (node) { var item = a.nodes[node.id]; if (!item) { return; }
            var row = $('<tr>').toggleClass('pg-analysis-critical-row', item.critical).append($('<td>').append(self.button(node.text).on('click', function () { self.editNode(node); })), $('<td>').text(item.duration));
            ['early_start','early_end','late_start','late_end'].forEach(function (key) { row.append($('<td>').text(self.displayDate(item[key]))); });
            row.append($('<td>').text(item.free_float), $('<td>').text(item.total_float), $('<td>').text(item.critical ? self.label('analysis_critical') : '—')); table.body.append(row);
        }); this.analysisBody.append(table.wrap);
    };
    Planner.prototype.renderNetwork = function () {
        if (!this.network) { return; } var self = this, kinds = {'0': 'FS', '1': 'SS', '2': 'FF', '3': 'SF'};
        var nodes = this.data.nodes.map(function (node) {
            var lines = [], add = function (label, value) { if (value != null && value !== '') { lines.push({label: label, value: String(value)}); } };
            add(self.label(node.kind === 'milestone' ? 'date' : 'start'), self.displayDate(node.start));
            if (node.kind === 'task') { add(self.label('end'), self.displayDate(node.end)); if (node.start && node.end) { add(self.label('day'), self.workingDays(localDate(node.start), localDate(offset(node.end, 1)))); } var progressField = (self.data.metadata.fields.ProjectTask || {}).projecttaskprogress; add(self.label('progress'), progressField && Object.prototype.hasOwnProperty.call(progressField.values, node.progress) ? progressField.values[node.progress] : node.progress); }
            add(self.label('owner'), node.ownerLabel); if (!node.start || !node.end) { add('', self.label('unscheduled')); }
            var analysis = self.analysisNode(node.id); if (analysis) { if (analysis.critical) { add('', self.label('analysis_critical')); } add(self.label('analysis_total'), analysis.total_float); add(self.label('analysis_free'), analysis.free_float); }
            return {id: node.id, title: node.text, kind: node.kind, emphasis: self.isCritical(node.id), lines: lines};
        });
        var links = this.data.links.map(function (link) { return {id: link.id, source: link.source, target: link.target, emphasis: self.isCriticalLink(link.id), label: kinds[link.type] + (link.lag ? ' · ' + (link.lag > 0 ? '+' : '') + link.lag : ''), title: self.linkTypes()[link.type] + ' · ' + self.label('lag') + ': ' + link.lag}; });
        this.networkNoLinks.prop('hidden', !!links.length || !nodes.length);
        try { this.network.options.onEdgeSelect = this.data.metadata.canEdit ? this.networkEdgeSelect : null; this.networkRoot.prop('hidden', false); this.network.render(nodes, links); this.networkError.prop('hidden', true); }
        catch (error) { this.networkRoot.prop('hidden', true); this.networkError.prop('hidden', false); }
        this.updatePrintButtons();
    };
    Planner.prototype.table = function (headings) {
        var table = $('<table class="table table-bordered">'), head = $('<tr>'); $.each(headings, function (_, heading) { head.append($('<th scope="col">').text(heading)); });
        table.append($('<thead>').append(head)); var body = $('<tbody>').appendTo(table), wrap = $('<div class="pg-table-wrap" tabindex="0">').append(table); return {wrap: wrap, body: body};
    };
    Planner.prototype.renderLists = function () {
        var self = this, unscheduled = this.table([this.label('name'), this.label('start'), this.label('end'), this.label('edit')]);
        this.unscheduledBody.empty(); $.each(this.data.nodes, function (_, node) { if (node.start && node.end) { return; } var row = $('<tr>').append($('<th scope="row">').text(node.text), $('<td>').text(self.displayDate(node.start)), $('<td>').text(self.displayDate(node.end))); row.append($('<td>').append(self.button(self.label('edit')).on('click', function () { self.editNode(node); }))); unscheduled.body.append(row); });
        var unplanned = unscheduled.body.children().length, tasks = this.data.nodes.filter(function (node) { return node.kind === 'task'; }).length;
        this.unscheduled.prop('hidden', !unplanned).prop('open', !!unplanned); this.unscheduledBody.append(unscheduled.wrap);
        this.summary.text(this.label('records_summary').replace('%tasks%', tasks).replace('%milestones%', this.data.nodes.length - tasks).replace('%unscheduled%', unplanned) + ' · ' + this.label('dependencies') + ': ' + this.data.links.length);
        var links = this.table([this.label('source'), this.label('target'), this.label('link_type'), this.label('lag'), this.label('edit')]);
        $.each(this.data.links, function (_, link) { var row = $('<tr>').append($('<td>').text(self.nodes[link.source].text), $('<td>').text(self.nodes[link.target].text), $('<td>').text(self.linkTypes()[link.type]), $('<td>').text(link.lag)); row.append($('<td>').append(self.button(self.label('edit')).on('click', function () { self.editLink(link); }))); links.body.append(row); }); this.linkBody.empty().append(links.wrap); this.linkPanel.prop('open', !!this.data.links.length);
        this.warningBody.empty(); $.each(this.data.warnings, function (_, warning) { self.warningBody.append($('<p>').text(self.nodes[warning.source].text + ' → ' + self.nodes[warning.target].text + ': ' + (warning.unscheduled ? self.label('unscheduled') : self.label(warning.boundary) + ' ≥ ' + self.displayDate(warning.required)))); });
        $.each(this.data.nodes, function (_, node) {
            if (node.kind !== 'task' || node.closed) { return; }
            if (!node.assignmentRestricted && node.planned_hours > 0) { var assigned = 0; $.each(node.assignments, function (_, hours) { assigned += hours; }); if (node.planned_hours - assigned > 0.005) { self.warningBody.append($('<p>').text(node.text + ': ' + self.label('unallocated') + ' ' + Math.round((node.planned_hours - assigned) * 100) / 100)); } }
            if (self.data.project.targetenddate && node.end > self.data.project.targetenddate) { self.warningBody.append($('<p>').text(node.text + ': ' + self.label('after_target'))); }
        });
        if (this.data.orphanedLinks) { this.warningBody.append($('<p>').text(this.label('orphaned_links'))); }
        this.warningPanel.prop('hidden', !this.warningBody.children().length); this.warningPanel.prop('open', !!this.warningBody.children().length);
        var history = this.table([this.label('date'), this.label('user'), this.label('history')]), operations = {saveTask: 'op_save_task', saveMilestone: 'op_save_milestone', saveLink: 'op_save_link', deleteLink: 'op_delete_link', saveSettings: 'op_save_settings', saveCapacity: 'op_save_capacity', reschedule: 'op_reschedule'};
        $.each(this.data.history, function (_, item) { history.body.append($('<tr>').append($('<td>').text(self.displayDate(item.createdtime.slice(0, 10)) + item.createdtime.slice(10)), $('<td>').text(item.user), $('<td>').text(self.label(operations[item.operation] || 'history')))); }); this.historyBody.empty().append(history.wrap);
    };
    Planner.prototype.renderResources = function () {
        var self = this, resources = this.data.resources, table = this.table([this.label('resource'), this.label('project_hours'), this.label('other_hours'), this.label('capacity'), this.label('overload')].concat(resources.dates.map(function (date) { return self.displayDate(date); })));
        this.resourceRange.text(this.label('calendar_resource_period') + ': ' + this.displayDate(resources.dates[0]) + ' – ' + this.displayDate(resources.dates[resources.dates.length - 1]));
        this.resourceBody.empty(); this.resourceTableWrap = null; this.resourceNavigation.prop('hidden', !resources.rows.length);
        if (resources.unscheduled) { this.resourceBody.append($('<p class="alert alert-info">').text(this.label('unplanned_load') + ': ' + resources.unscheduled)); }
        if (!resources.rows.length) { this.resourceBody.append($('<p>').text(this.label('no_resources'))); return; }
        $.each(resources.rows, function (_, resource) {
            var row = $('<tr>').append($('<th scope="row">').text(resource.label), $('<td>').text(resource.project), $('<td>').text(resource.other), $('<td>').text(resource.capacity), $('<td>').text(resource.overload).toggleClass('pg-overload', resource.overload > 0));
            $.each(resources.dates, function (_, date) { var day = resource.days[date]; row.append($('<td>').text(day.load + ' / ' + day.capacity).toggleClass('pg-overload', day.overload > 0).attr('title', self.label('load') + ' / ' + self.label('capacity'))); }); table.body.append(row);
        }); this.resourceBody.append(table.wrap); this.resourceTableWrap = table.wrap;
        table.wrap.on('scroll', function () { self.updateResourceScroll(); }); this.updateResourceScroll();
    };
    Planner.prototype.updateResourceScroll = function () {
        if (!this.resourceTableWrap) { return; }
        var table = this.resourceTableWrap[0], maximum = Math.max(0, table.scrollWidth - table.clientWidth), x = table.scrollLeft;
        this.resourceScrollSpace.width(this.resourceScroll[0].clientWidth + maximum);
        if (Math.abs(this.resourceScroll[0].scrollLeft - x) > 1) { this.resourceScroll[0].scrollLeft = x; }
    };
    Planner.prototype.dialog = function (title) {
        var self = this, dialog = $('<dialog class="pg-dialog">'), form = $('<form>'), body = $('<div class="pg-dialog-fields">'), message = $('<p class="pg-dialog-message" role="alert">');
        form.append($('<h3>').text(title), message, body); var controls = $('<div class="pg-actions crm-filter-row">').append($('<button type="submit" class="btn btn-primary">').text(this.label('save')), this.button(this.label('cancel')).on('click', function () { if (!self.busy) { dialog[0].close(); } }));
        form.append(controls); dialog.append(form).on('close', function () { dialog.remove(); }); this.root.append(dialog); dialog[0].showModal(); return {dialog: dialog, form: form, body: body, controls: controls};
    };
    Planner.prototype.editNode = function (node, kind) {
        if (!this.data || this.busy) { return; } kind = node ? node.kind : kind; var self = this, task = kind === 'task', module = task ? 'ProjectTask' : 'ProjectMilestone';
        if (!node && !(task ? this.data.metadata.canCreateTask : this.data.metadata.canCreateMilestone)) { var fullForm = task ? this.data.metadata.createTaskUrl : this.data.metadata.createMilestoneUrl; if (fullForm) { window.location.href = fullForm; } return; }
        var model = this.data.metadata.fields[module] || {}, editor = this.dialog(this.label(task ? 'task' : 'milestone')), fields = {};
        function add(name, value, type, values) {
            if (!model[name]) { return; } var control = values ? self.select(name, model[name].label, values, value) : self.input(name, model[name].label, type, value);
            var input = control.find('input,select'); input.prop('required', !!model[name].mandatory); input.prop('disabled', !self.data.metadata.canEdit || !(node ? node.permissions[name] : model[name].editable));
            if (node && node.fixed && (name === 'startdate' || name === 'enddate' || name === 'projectmilestonedate')) { input.prop('disabled', true); }
            fields[name] = input; editor.body.append(control); return input;
        }
        add(task ? 'projecttaskname' : 'projectmilestonename', node ? node.text : '', 'text').prop('required', true).attr('maxlength', 255);
        add(task ? 'startdate' : 'projectmilestonedate', node ? node.start : this.from.find('input').val(), 'date'); if (task) { add('enddate', node ? node.end : this.from.find('input').val(), 'date'); }
        if (task) { this.bindDateRange(fields.startdate, fields.enddate); }
        var owners = {}; $.each(this.data.metadata.ownersByModule[module], function (_, owner) { owners[owner.ownerId] = owner.label; });
        add('assigned_user_id', node ? node.owner : Object.keys(owners)[0], null, owners);
        if (task) { add('projecttaskstatus', node ? node.status : Object.keys((model.projecttaskstatus || {}).values || {})[0], null, (model.projecttaskstatus || {}).values); add('projecttaskprogress', node ? node.progress : Object.keys((model.projecttaskprogress || {}).values || {})[0], null, (model.projecttaskprogress || {}).values); }
        var effort, allocationRows = $('<div class="pg-allocation-rows">'), resourceControls = [], canAllocate = task && this.data.metadata.canEdit && (node ? node.canAssign : !!(model.assigned_user_id || {}).editable);
        if (task) {
            effort = this.input('planned_hours', this.label('planned_hours'), 'number', node ? node.planned_hours : 0); effort.find('input').attr({min: 0, max: 1000000, step: 0.01}).prop('disabled', !canAllocate); editor.body.append(effort, $('<p class="pg-wide">').text(this.label('effort_hint')), allocationRows);
            function resourceRow(key, hours) {
                var choices = {}; $.each(self.data.metadata.owners, function (_, owner) { choices[owner.id] = owner.label; }); var row = $('<div class="pg-allocation">'), select = self.select('resource', self.label('resource'), choices, key), amount = self.input('hours', self.label('hours'), 'number', hours);
                amount.find('input').attr({min: 0, max: 1000000, step: 0.01}); row.append(select, amount, self.button(self.label('remove')).on('click', function () { row.remove(); })); row.find('input,select,button').prop('disabled', !canAllocate); allocationRows.append(row); resourceControls.push(row);
            }
            $.each(node ? node.assignments : {}, function (key, hours) { resourceRow(key, hours); });
            editor.body.append(this.button(this.label('add_resource')).prop('disabled', !canAllocate).on('click', function () { resourceRow(null, 0); }));
            if (node && node.assignmentRestricted) { editor.body.append($('<p>').text(this.label('partial_assignment'))); }
        }
        if (node) { editor.controls.prepend($('<a class="btn">').attr('href', node.url).text(this.label('detail'))); }
        editor.form.on('submit', function (event) {
            event.preventDefault(); if (self.busy || !this.reportValidity()) { return; } var values = {};
            $.each(fields, function (name, input) { if (!input.prop('disabled') && input.val() !== null) { values[name] = String(input.val()); } });
            var payload = {fields: values}; if (node) { payload.record = node.record; }
            if (canAllocate) { payload.planned_hours = Number(effort.find('input').val()); payload.assignments = {}; var duplicate = false; allocationRows.children().each(function () { var key = $(this).find('select').val(); if (Object.prototype.hasOwnProperty.call(payload.assignments, key)) { duplicate = true; } payload.assignments[key] = Number($(this).find('input').val()); }); if (duplicate) { editor.dialog.find('.pg-dialog-message').text(self.label('effort_hint')); return; } }
            self.save(task ? 'saveTask' : 'saveMilestone', payload, editor.dialog);
        });
        var canSave = canAllocate; $.each(fields, function (_, input) { if (!input.prop('disabled')) { canSave = true; } });
        editor.controls.find('[type=submit]').prop('disabled', !canSave);
    };
    Planner.prototype.weekdayControls = function (body, selected) {
        var container = $('<fieldset class="pg-weekdays"><legend></legend></fieldset>'); container.find('legend').text(this.label('weekdays'));
        for (var day = 1; day <= 7; day++) { var date = new Date(2026, 11, 6 + day), title = new Intl.DateTimeFormat(String(this.config.locale).replace('_', '-'), {weekday: 'short'}).format(date);
            container.append($('<label>').append($('<input type="checkbox">').val(day).prop('checked', selected.indexOf(day) >= 0), $('<span>').text(title))); }
        body.append(container); return container;
    };
    Planner.prototype.editCalendar = function () {
        if (!this.data.metadata.canEdit) { return; } var self = this, editor = this.dialog(this.label('project_calendar')), settings = this.data.settings;
        var weekdays = this.weekdayControls(editor.body, settings.weekdays), holidays = $('<label class="crm-filter-field pg-field pg-wide">').append($('<span>').text(this.label('holidays')), $('<textarea rows="5">').val(settings.holidays.join('\n')));
        var automatic = $('<label class="pg-wide">').append($('<input type="checkbox">').prop('checked', settings.auto_schedule), $('<span>').text(this.label('auto_schedule')));
        editor.body.append(holidays, $('<p class="pg-wide">').text(this.label('holidays_hint')), automatic);
        editor.form.on('submit', function (event) { event.preventDefault(); var days = []; weekdays.find('input:checked').each(function () { days.push(Number(this.value)); }); self.save('saveSettings', {weekdays: days, holidays: holidays.find('textarea').val().split(/\s+/).filter(Boolean), auto_schedule: automatic.find('input').prop('checked')}, editor.dialog); });
    };
    Planner.prototype.linkTypes = function () { return {'0': 'FS · ' + this.label('end') + ' → ' + this.label('start'), '1': 'SS · ' + this.label('start') + ' → ' + this.label('start'), '2': 'FF · ' + this.label('end') + ' → ' + this.label('end'), '3': 'SF · ' + this.label('start') + ' → ' + this.label('end')}; };
    Planner.prototype.editLink = function (link) {
        if (!this.data || !this.data.metadata.canEdit || this.busy) { return; } var self = this, editor = this.dialog(this.label('link_edit')), choices = {};
        $.each(this.data.nodes, function (_, node) { choices[node.id] = node.text; });
        var source = this.select('source', this.label('source'), choices, link ? link.source : null), target = this.select('target', this.label('target'), choices, link ? link.target : null);
        if (!link) { var next = Object.keys(choices).filter(function (id) { return id !== source.find('select').val(); }); if (next.length) { target.find('select').val(next[0]); } }
        var type = this.select('type', this.label('link_type'), this.linkTypes(), link ? String(link.type) : '0'), lag = this.input('lag', this.label('lag'), 'number', link ? link.lag : 0); lag.find('input').attr({min: -365, max: 365, step: 1});
        editor.body.append(source, target, type, lag, $('<p class="pg-wide">').text(this.label('lag_hint')));
        if (link) { editor.controls.prepend(this.button(this.label('delete_link')).on('click', function () { if (window.confirm(self.label('delete_link_confirm'))) { self.save('deleteLink', {id: String(link.id)}, editor.dialog); } })); }
        editor.form.on('submit', function (event) { event.preventDefault(); if (!this.reportValidity()) { return; } var payload = {source: source.find('select').val(), target: target.find('select').val(), type: type.find('select').val(), lag: Number(lag.find('input').val())}; if (link) { payload.id = String(link.id); } self.save('saveLink', payload, editor.dialog); });
    };
    Planner.prototype.schedule = function () {
        if (!this.data.metadata.canEdit || this.busy) { return; } var self = this; this.message(this.label('loading'));
        this.request('preview').then(function (response) {
            if (!response || !response.success) { self.message(response && response.error ? response.error.message : self.label('save_error'), true); return; }
            self.message(''); if (!response.result.changes.length) { self.message(self.label('no_changes')); return; }
            var editor = self.dialog(self.label('preview')), table = self.table([self.label('name'), self.label('start'), self.label('end')]);
            $.each(response.result.changes, function (_, change) { table.body.append($('<tr>').append($('<th scope="row">').text(change.text), $('<td>').text(self.displayDate(change.before_start) + ' → ' + self.displayDate(change.start)), $('<td>').text(self.displayDate(change.before_end) + ' → ' + self.displayDate(change.end)))); });
            editor.body.append(table.wrap); editor.controls.find('[type=submit]').text(self.label('apply')); editor.form.on('submit', function (event) { event.preventDefault(); self.save('reschedule', {version: response.result.version}, editor.dialog); });
        }, function () { self.message(self.label('save_error'), true); });
    };
    Planner.prototype.editCapacity = function () {
        if (!this.data.metadata.canManageCapacity || !this.data.metadata.canEdit) { return; } var self = this, editor = this.dialog(this.label('capacity_edit')), choices = {};
        $.each(this.data.metadata.owners, function (_, owner) { choices[owner.id] = owner.label; }); var resource = this.select('resource', this.label('resource'), choices), area = $('<div class="pg-wide">'), current = null, daily, weekdays, exceptions;
        editor.body.append(resource, $('<p class="pg-wide">').text(this.label('group_capacity_hint')), area);
        function load() { var key = resource.find('select').val(); current = null; editor.controls.find('[type=submit]').prop('disabled', true); self.request('capacity', {resource: key}).then(function (response) {
            if (!response || !response.success || key !== resource.find('select').val()) { editor.dialog.find('.pg-dialog-message').text(response && response.error ? response.error.message : self.label('save_error')); return; }
            current = response.result; area.empty(); daily = self.input('daily_hours', self.label('daily_hours'), 'number', current.daily_hours); daily.find('input').attr({min: 0, max: key.indexOf('user:') === 0 ? 24 : 10000, step: 0.01}); area.append(daily); weekdays = self.weekdayControls(area, current.weekdays);
            var lines = []; $.each(current.exceptions, function (date, hours) { lines.push(date + '=' + hours); }); exceptions = $('<label class="crm-filter-field pg-field pg-wide">').append($('<span>').text(self.label('exceptions')), $('<textarea rows="7">').val(lines.join('\n'))); area.append(exceptions, $('<p>').text(self.label('exceptions_hint'))); editor.controls.find('[type=submit]').prop('disabled', false);
        }, function () { editor.dialog.find('.pg-dialog-message').text(self.label('save_error')); }); }
        resource.find('select').on('change', load); load();
        editor.form.on('submit', function (event) { event.preventDefault(); if (!current || !this.reportValidity()) { return; } var days = [], overrides = {}, valid = true;
            weekdays.find('input:checked').each(function () { days.push(Number(this.value)); }); exceptions.find('textarea').val().split(/\n/).forEach(function (line) { if (!line.trim()) { return; } var match = line.trim().match(/^(\d{4}-\d{2}-\d{2})\s*=\s*(\d+(?:\.\d{1,2})?)$/); if (!match) { valid = false; return; } overrides[match[1]] = Number(match[2]); });
            if (!valid) { editor.dialog.find('.pg-dialog-message').text(self.label('exceptions_hint')); return; }
            self.save('saveCapacity', {resource: resource.find('select').val(), capacity_version: current.version, daily_hours: Number(daily.find('input').val()), weekdays: days, exceptions: overrides}, editor.dialog);
        });
    };
    window.BerliCRM_ProjectGantt = Planner;
    $(function () { $('.project-gantt[data-config]').each(function () { if (!$(this).data('project-gantt')) { $(this).data('project-gantt', new Planner(this, JSON.parse($(this).attr('data-config')))); } }); });
})(window, jQuery);
