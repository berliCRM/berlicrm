/* Each results table loads further server pages without replacing the surrounding page. */
(function ($) {
    'use strict';
    $(function () {
        $('#globalSearchDetails .global-search-group').each(function () {
            var group = $(this), rows = group.find('tbody > tr');
            if (group.attr('data-server-paged') === '1') { return; }
            var size = parseInt(group.attr('data-page-size'), 10) || 10;
            var page = 0, lastPage = Math.max(0, Math.ceil(rows.length / size) - 1);
            var total = parseInt(group.attr('data-total-count'), 10);
            var hasTotal = !isNaN(total);
            if (hasTotal) { total = Math.max(total, rows.length); }
            var previous = group.find('.global-search-previous'), next = group.find('.global-search-next');
            function render() {
                var start = page * size, end = Math.min(start + size, rows.length);
                rows.hide().slice(start, end).show();
                var format = group.find('.global-search-range').attr(hasTotal ? 'data-format' : 'data-unknown-format');
                group.find('.global-search-range').text(format.replace('{from}', start + 1).replace('{to}', end).replace('{total}', total));
                previous.prop('disabled', page === 0);
                next.prop('disabled', page === lastPage);
            }
            previous.on('click', function () { if (page > 0) { page--; render(); } });
            next.on('click', function () { if (page < lastPage) { page++; render(); } });
            if (lastPage > 0) { group.find('.global-search-pagination').removeClass('hide'); }
            render();
        });

        var root = $('#globalSearchDetails');
        if (root.length !== 1 || typeof window.URL !== 'function') { return; }
        var version = 0, pending = false, lastPageUrl = null;
        var feedback = root.find('.global-search-page-feedback');

        /** Center the spinner over its heading without affecting the header's flex layout. */
        function showLoading(status, heading) {
            if (heading && heading.length) { status.appendTo(heading); }
            status.removeClass('hide is-error').addClass('is-loading').empty()
                .append($('<span class="global-search-spinner" aria-hidden="true"></span>'))
                .append($('<span class="global-search-loading-label"></span>').text(root.attr('data-page-loading')));
        }

        /** Read decoded query values without letting AppConnector double-encode URL parameters. */
        function pageRequest(href) {
            try {
                var url = new window.URL(href, document.baseURI);
                if (url.origin !== window.location.origin || url.protocol !== window.location.protocol
                    || url.searchParams.get('module') !== 'Vtiger' || url.searchParams.get('view') !== 'GlobalSearch'
                    || !url.searchParams.get('searchModule')) { return null; }
                var request = {url:url.href, data:{module:'Vtiger',view:'GlobalSearch',pagingOnly:1,
                    searchModule:url.searchParams.get('searchModule'),value:url.searchParams.get('value') || '',
                    recordOrder:url.searchParams.get('recordOrder') || '',page:url.searchParams.get('page') || '1'}};
                if (url.searchParams.get('overviewPaging') === '1') {
                    request.data.overviewPaging = 1;
                    request.data.firstPageSize = url.searchParams.get('firstPageSize') || '10';
                }
                return request;
            } catch (error) { return null; }
        }

        /** Accept only the expected module, search term and paging scope from a partial response. */
        function parseFragment(html, request) {
            var parsed = document.implementation.createHTMLDocument('');
            parsed.body.innerHTML = typeof html === 'string' ? html : '';
            var fragment = $(parsed.body).children('.global-search-results');
            var canonical = fragment.length === 1 ? pageRequest(fragment.attr('data-page-url')) : null;
            if (!canonical || fragment.attr('data-search-module') !== request.data.searchModule
                || fragment.attr('data-search-key') !== request.data.value
                || canonical.data.searchModule !== request.data.searchModule
                || canonical.data.value !== request.data.value
                || canonical.data.overviewPaging !== request.data.overviewPaging
                || canonical.data.firstPageSize !== request.data.firstPageSize
                || !/^\d+$/.test(fragment.attr('data-displayed-count') || '')) { return null; }
            fragment.find('script').remove();
            return fragment;
        }

        /** Page one overview table independently, retaining the other tables and the overview URL. */
        function loadOverviewPage(request, group) {
            if (group.data('page-pending')) { return; }
            group.data('page-pending',true).attr('aria-busy','true');
            group.find('.global-search-pagination a').attr('aria-disabled','true');
            var status = group.find('.global-search-page-feedback');
            if (!status.length) {
                status = $('<span class="global-search-page-feedback" role="status" aria-live="polite"></span>')
                    .appendTo(group.find('.global-search-group-heading'));
            }
            showLoading(status);
            function fail() {
                group.data('page-pending',false).attr('aria-busy','false');
                group.find('.global-search-pagination a').removeAttr('aria-disabled');
                status.removeClass('is-loading').addClass('is-error').text(root.attr('data-page-error'));
            }
            AppConnector.request({url:'index.php',type:'GET',dataType:'html',data:request.data}).then(function (html) {
                if (!$.contains(root[0],group[0])) { return; }
                var fragment = parseFragment(html,request);
                if (!fragment) { fail(); return; }
                var replacement = fragment.children('.global-search-group');
                if (replacement.length > 1 || (replacement.length === 1
                    && replacement.attr('data-search-module') !== request.data.searchModule)) { fail(); return; }
                if (!replacement.length) {
                    replacement = group.clone().empty().attr('data-total-count','0').append(fragment.children());
                } else {
                    // Keep the explicit module-search link on subsequent overview pages.
                    var moduleLink = group.find('.global-search-only-module').first();
                    if (moduleLink.length) { replacement.find('.global-search-controls').prepend(moduleLink.clone()); }
                    replacement.append(fragment.children('.alert'));
                }
                group.replaceWith(replacement.attr('aria-busy','false'));
                var count = root.find('.global-search-group tbody > tr').length;
                root.children('.global-search-results').attr('data-displayed-count',count);
                root.find('.global-search-displayed-count').text(count);
                root.find('.global-search-jump a').filter(function () {
                    return $(this).attr('data-search-module') === request.data.searchModule;
                }).find('.muted').text('('+(replacement.attr('data-total-count') || '?')+')');
            },fail);
        }

        function saveHistory(url, mode) {
            if (!window.history || !window.history.pushState) { return; }
            try {
                var state = $.extend({},window.history.state || {},{globalSearchPage:true,url:url});
                window.history[mode === 'push' ? 'pushState' : 'replaceState'](state,'',url);
            } catch (error) { /* Paging remains available if the browser cannot update its address. */ }
        }

        function failRequest(historyMode) {
            pending = false;
            root.children('.global-search-results').attr('aria-busy','false')
                .find('.global-search-pagination a').removeAttr('aria-disabled');
            feedback.removeClass('hide is-loading').addClass('is-error').text(root.attr('data-page-error'));
            if (historyMode === 'pop' && lastPageUrl) { saveHistory(lastPageUrl,'replace'); }
        }

        function loadPage(request, historyMode, trigger) {
            var currentVersion = ++version;
            pending = true;
            var heading = root.children('.global-search-results').find('.global-search-group-heading').first();
            showLoading(feedback,heading.length ? heading : root.children('.global-search-heading'));
            root.children('.global-search-results').attr('aria-busy','true')
                .find('.global-search-pagination a').attr('aria-disabled','true');
            AppConnector.request({url:'index.php',type:'GET',dataType:'html',data:request.data}).then(function (html) {
                if (currentVersion !== version || !$.contains(document.documentElement,root[0])) { return; }
                var fragment = parseFragment(html,request);
                if (!fragment) {
                    failRequest(historyMode);
                    return;
                }
                var canonical = pageRequest(fragment.attr('data-page-url'));
                var restoreFocus = trigger && document.activeElement === trigger;
                var direction = trigger && $(trigger).hasClass('global-search-next') ? 'next' : 'previous';
                root.children('.global-search-results').replaceWith(fragment.attr('aria-busy','false'));
                root.find('.global-search-displayed-count').text(fragment.attr('data-displayed-count'));
                root.find('.global-search-jump a').each(function () {
                    var jump = $(this), module = jump.attr('data-search-module');
                    var group = fragment.find('.global-search-group').filter(function () { return $(this).attr('data-search-module') === module; });
                    jump.toggle(group.length > 0);
                    if (group.length) { jump.find('.muted').text('('+(group.attr('data-total-count') || '?')+')'); }
                });
                pending = false;
                feedback.addClass('hide').removeClass('is-error is-loading').text('')
                    .appendTo(root.children('.global-search-heading'));
                lastPageUrl = canonical.url;
                saveHistory(canonical.url,historyMode === 'push' ? 'push' : 'replace');
                if (restoreFocus) {
                    var focus = fragment.find('.global-search-'+direction).not(':disabled').first();
                    if (!focus.length) { focus = fragment.find('.global-search-pagination a').first(); }
                    if (focus.length) {
                        try { focus[0].focus({preventScroll:true}); } catch (error) { focus[0].focus(); }
                    }
                }
            },function () {
                if (currentVersion === version) { failRequest(historyMode); }
            });
        }

        root.on('click.globalSearchPages','.global-search-group[data-server-paged="1"] .global-search-pagination a',function (event) {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || (event.which && event.which !== 1)
                || typeof AppConnector === 'undefined') { return; }
            var request = pageRequest(this.href);
            if (!request) { return; }
            event.preventDefault();
            if (!root.children('.global-search-results').attr('data-search-module')) {
                loadOverviewPage(request,$(this).closest('.global-search-group'));
                return;
            }
            if (!pending) { loadPage(request,'push',this); }
        });

        var initial = pageRequest(root.children('.global-search-results').attr('data-page-url'));
        if (initial) {
            lastPageUrl = initial.url;
            saveHistory(initial.url,'replace');
        }
        $(window).on('popstate.globalSearchPages',function (event) {
            var state = event.originalEvent && event.originalEvent.state;
            if (!state || !state.globalSearchPage || typeof AppConnector === 'undefined') { return; }
            var request = pageRequest(state.url);
            if (request) { loadPage(request,'pop'); }
        });
    });
}(jQuery));
