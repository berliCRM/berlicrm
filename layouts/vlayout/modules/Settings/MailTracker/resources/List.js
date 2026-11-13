/** Administrator mail history: browse filtered rows in a modal and retain CRM email previews. */
jQuery(function () {
    var container = jQuery('#mailTrackerSettings');
    app.registerEventForDatePickerFields(container);
    var filterForm = container.find('.mt-filter-form');
    var dateFields = filterForm.find('.dateField');

    /** Validate complete calendar dates in the user's CRM format, including leap days. */
    function validateDates(showMessage) {
        var invalid = null;
        dateFields.each(function () {
            var field = jQuery(this);
            var value = jQuery.trim(field.val());
            var valid = true;
            if (value !== '') {
                try {
                    var format = app.convertTojQueryDatePickerFormat(field.attr('data-date-format'));
                    var parsed = jQuery.datepicker.parseDate(format, value);
                    valid = jQuery.datepicker.formatDate(format, parsed) === value;
                } catch (error) { valid = false; }
            }
            this.setCustomValidity(valid ? '' : filterForm.attr('data-date-error'));
            field.attr('aria-invalid', valid ? 'false' : 'true');
            if (!valid && !invalid) invalid = this;
        });
        if (showMessage) filterForm.find('.mt-date-validation-message').toggleClass('hide', !invalid);
        return invalid;
    }

    dateFields.on('input.mailTrackerDate change.mailTrackerDate blur.mailTrackerDate', function () { validateDates(true); });
    filterForm.on('submit.mailTrackerDate', function (event) {
        var invalid = validateDates(true);
        if (!invalid) return;
        event.preventDefault();
        invalid.focus();
        if (invalid.reportValidity) invalid.reportValidity();
    });
    validateDates(false);
    var links = jQuery();
    var modal = null;
    var currentIndex = 0;
    var requestVersion = 0;

    /** Explain the PDF limit before navigation; CSV still exports every filtered match. */
    container.off('click.mailTrackerExport', '.mt-export-pdf').on('click.mailTrackerExport', '.mt-export-pdf', function (event) {
        var button = jQuery(this);
        if (Number(button.attr('data-count')) > Number(button.attr('data-limit'))) {
            event.preventDefault();
            container.find('#mailTrackerPdfWarning').removeClass('hide').focus();
        }
    });

    /** Show a localized error without rendering an unexpected server response. */
    function showError(currentModal) {
        currentModal.find('.modal-body').empty().append(
            jQuery('<p>').addClass('alert alert-error').text(currentModal.attr('data-error'))
        ).attr('aria-busy', 'false');
        currentModal.find('.mt-detail-retry').show();
    }

    /** Load a row from the visible filtered page, ignoring stale or closed-modal responses. */
    function loadDetails(index) {
        if (!modal || index < 0 || index >= links.length) return;
        currentIndex = index;
        var currentModal = modal;
        var version = ++requestVersion;
        var link = links.eq(index);
        var kind = link.attr('data-kind');
        var id = link.attr('data-id');
        currentModal.find('.mt-detail-position').text((index + 1) + ' / ' + links.length);
        currentModal.find('.mt-detail-previous').prop('disabled', index === 0);
        currentModal.find('.mt-detail-next').prop('disabled', index === links.length - 1);
        currentModal.find('.mt-detail-retry').hide();
        currentModal.find('.modal-body').empty().append(
            jQuery('<p>').addClass('mt-detail-loading').text(currentModal.attr('data-loading'))
        ).scrollTop(0).attr('aria-busy', 'true');
        if (!/^[1-9][0-9]*$/.test(id || '') || (kind !== 'context' && kind !== 'existing')) {
            showError(currentModal);
            return;
        }
        AppConnector.request({
            dataType: 'html',
            data: {module: 'MailTracker', parent: 'Settings', view: 'DetailAjax', kind: kind, id: id}
        }).then(function (html) {
            if (version !== requestVersion || modal !== currentModal) return;
            var parsed = document.implementation.createHTMLDocument('');
            parsed.body.innerHTML = typeof html === 'string' ? html : '';
            var fragment = jQuery(parsed.body).children('.mt-detail-content');
            fragment.find('script').remove();
            if (fragment.length !== 1) {
                showError(currentModal);
                return;
            }
            currentModal.find('.modal-body').empty().append(fragment).attr('aria-busy', 'false');
            if (fragment.attr('data-load-error') === '1') currentModal.find('.mt-detail-retry').show();
        }, function () {
            if (version === requestVersion && modal === currentModal) showError(currentModal);
        });
    }

    container.off('click.mailTrackerDetails', '.mt-details').on('click.mailTrackerDetails', '.mt-details', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || (event.which && event.which !== 1)) return;
        event.preventDefault();
        links = container.find('.mt-details');
        var index = links.index(this);
        if (modal) {
            loadDetails(index);
            return;
        }
        var trigger = this;
        modal = container.find('#mailTrackerDetailTemplate .mt-detail-shell').clone().attr('id', 'mailTrackerDetailModal');
        modal.find('.mt-detail-title').attr('id', 'mailTrackerDetailTitle');
        modal.css({display: 'flex', 'flex-direction': 'column', 'max-height': '94vh'});
        modal.find('.modal-header, .modal-footer').css('flex-shrink', '0');
        modal.find('.modal-body').css('min-height', '0');
        modal.find('.mt-detail-previous').on('click', function () { loadDetails(currentIndex - 1); });
        modal.find('.mt-detail-next').on('click', function () { loadDetails(currentIndex + 1); });
        modal.find('.mt-detail-retry').on('click', function () { loadDetails(currentIndex); });
        var openedModal = modal;
        app.showModalWindow({
            data: modal,
            css: {width: '92vw', 'max-width': '1400px'},
            cb: function (wrapper) {
                wrapper.closest('.blockMsg').addClass('mt-detail-frame').css({'top': '3vh', left: '50%', transform: 'translateX(-50%)', 'max-height': '94vh', overflow: 'hidden'});
                loadDetails(index);
                openedModal.find('.close').focus();
            },
            unblockcb: function () {
                if (modal !== openedModal) return;
                requestVersion++;
                modal = null;
                try { trigger.focus({preventScroll: true}); }
                catch (error) { trigger.focus(); }
            }
        });
    });

    var previewSelector = '#mailTrackerSettings .mt-email, #mailTrackerDetailModal .mt-email';
    jQuery(document).off('click.mailTrackerEmail', previewSelector).on('click.mailTrackerEmail', previewSelector, function () {
        var emailId = String(jQuery(this).attr('data-email-id'));
        var recordId = String(jQuery(this).attr('data-record-id'));
        if (/^[1-9][0-9]*$/.test(emailId) && /^[0-9]+$/.test(recordId)) {
            Vtiger_Index_Js.showEmailPreview(emailId, recordId);
        }
    });
});
