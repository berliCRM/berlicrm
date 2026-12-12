/* Saved graphical reports on Home. Requests and chart state are scoped to one widget. */
Vtiger_Widget_Js('Vtiger_Dashreports_Widget_Js', {}, {
    plot: null,
    serial: 0,
    state: null,
    loading: false,
    postLoadWidget: function () {
        var self = this, container = this.getContainer();
        this.root = container.find('.report-widget');
        this.labels = this.root.find('.report-widget-labels');
        this.selector = this.root.find('.report-widget-select');
        this.placeholder = this.selector.find('option[value="0"]').text();
        this.message = this.root.find('.report-widget-message');
        this.chart = this.root.find('.report-widget-chart');
        this.openLink = this.root.find('.report-widget-open');
        this.state = JSON.parse(this.root.attr('data-state'));
        this.chart.attr('id', 'home-report-chart-' + this.state.widgetid);
        container.off('.reportWidget').on('change.reportWidget', '.report-widget-select', function () { self.request('select', this.value); });
        // The dashboard's common refresh handler calls our refreshWidget method.
        this.render(this.state);
    },
    label: function (name) { return this.labels.attr('data-' + name) || name; },
    refreshWidget: function () { this.request('load'); },
    request: function (mode, reportid) {
        if (this.loading) { return; }
        this.loading = true;
        var self = this, serial = ++this.serial, previous = this.state.reportid;
        var params = {module: 'Reports', action: 'DashboardReport', mode: mode, widgetid: this.state.widgetid};
        if (mode === 'select') { params.reportid = reportid; }
        this.selector.prop('disabled', true); this.message.text(this.label('loading'));
        AppConnector.request(params).then(function (response) {
            if (serial !== self.serial) { return; }
            self.loading = false; self.selector.prop('disabled', false);
            if (!response || !response.success) {
                self.selector.val(String(previous));
                self.message.text(response && response.error ? response.error.message : self.label('error')); return;
            }
            self.render(response.result);
        }, function () {
            if (serial !== self.serial) { return; }
            self.loading = false; self.selector.prop('disabled', false).val(String(previous)); self.message.text(self.label('error'));
        });
    },
    render: function (state) {
        var self = this;
        if (state.reports) {
            var choices = [];
            jQuery.each(state.reports, function (id, name) { choices.push({id: id, name: String(name)}); });
            choices.sort(function (a, b) { return a.name.localeCompare(b.name); });
            this.selector.empty().append(jQuery('<option>').val('0').text(this.placeholder));
            jQuery.each(choices, function (_, report) { self.selector.append(jQuery('<option>').val(report.id).text(report.name)); });
        }
        this.state = state; this.selector.val(String(state.reportid));
        if (this.plot) { this.plot.destroy(); this.plot = null; }
        this.chart.empty(); this.openLink.hide().removeAttr('href');
        if (state.status !== 'ready' || !state.chart) {
            this.chart.hide(); this.message.text(this.label(state.status === 'error' ? 'error' : (state.status === 'unavailable' ? 'unavailable' : (this.selector.children().length > 1 ? 'empty' : 'none')))); return;
        }
        var chart = state.chart, data = chart.data || {}, labels = data.labels || [], values = data.values || [];
        this.openLink.attr('href', state.url).show();
        if (!labels.length || !values.length) { this.chart.hide(); this.message.text(this.label('no-data')); return; }
        this.message.text(''); this.chart.show();
        this.chart.height(Math.max(100, this.getContainer().height() - this.root.find('.dashboardWidgetHeader').outerHeight(true) - 48));
        var series = [], options = {title: '', seriesDefaults: {rendererOptions: {}}, axes: {}, axesDefaults: {tickOptions: {escapeHTML: true}}, legend: {show: false},
            grid: {background: '#fff', borderWidth: 0, shadow: false}, highlighter: {show: false}};
        if (chart.type === 'pieChart') {
            series = [jQuery.map(values, function (value, i) { return [[String(labels[i]), Number(value) || 0]]; })];
            options.seriesDefaults = {renderer: jQuery.jqplot.PieRenderer, rendererOptions: {showDataLabels: true, sliceMargin: 2}};
            options.legend = {show: true, location: 'e', escapeHtml: true};
        } else {
            jQuery.each(values, function (i, row) {
                row = jQuery.isArray(row) ? row : [row];
                jQuery.each(row, function (index, value) { if (!series[index]) { series[index] = []; } series[index].push(Number(value) || 0); });
            });
            options.series = jQuery.map(data.data_labels || [], function (label) { return {label: String(label)}; });
            options.legend = {show: series.length > 1, location: 's', placement: 'outsideGrid', escapeHtml: true};
            if (chart.type === 'horizontalbarChart') {
                jQuery.each(series, function (_, row) { jQuery.each(row, function (i, value) { row[i] = [value, i + 1]; }); });
                options.seriesDefaults.renderer = jQuery.jqplot.BarRenderer;
                options.seriesDefaults.rendererOptions.barDirection = 'horizontal';
                options.axes.yaxis = {renderer: jQuery.jqplot.CategoryAxisRenderer, ticks: labels};
                options.axes.xaxis = {padMin: 0};
            } else {
                options.axes.xaxis = {renderer: jQuery.jqplot.CategoryAxisRenderer, ticks: labels};
                options.axes.yaxis = {padMin: 0};
                if (chart.type === 'verticalbarChart') { options.seriesDefaults.renderer = jQuery.jqplot.BarRenderer; }
                else { options.seriesDefaults.showMarker = true; }
            }
        }
        try { this.plot = jQuery.jqplot(this.chart.attr('id'), series, options); }
        catch (error) { this.chart.hide(); this.message.text(this.label('error')); }
    },
    registerSectionClick: function () {},
    registerFilterChangeEvent: function () {}
});
