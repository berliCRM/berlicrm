/** Selection and confirmed reassignment of the current page's inactive-user records. */
jQuery.Class('Settings_Vtiger_inactiveUserData_Js', {}, {
    pending: false,

    /** Update selection counts and disable controls while a transfer is pending. */
    updateSelection: function() {
        var root = jQuery('#inactiveUserData');
        var count = root.find('.iu-record:checked').length;
        root.find('.iu-selected').text(app.vtranslate('JS_IU_SELECTED').replace('%s', count));
        root.find('.iu-submit').prop('disabled', this.pending || !count || !root.find('.iu-target').val());
        root.find('.iu-record,.iu-select-all,.iu-target').prop('disabled', this.pending);
        root.find('table').each(function() {
            var table = jQuery(this), boxes = table.find('.iu-record'), selected = boxes.filter(':checked').length;
            table.find('.iu-select-all').prop('checked', boxes.length > 0 && selected === boxes.length)
                .prop('indeterminate', selected > 0 && selected < boxes.length);
        });
    },

    /** Submit only record checkboxes from this page after an explicit confirmation. */
    transfer: function() {
        var instance = this, root = jQuery('#inactiveUserData');
        var target = root.find('.iu-target'), ids = root.find('.iu-record:checked').map(function() { return this.value; }).get();
        if (this.pending || !ids.length || !target.val()) return;
        var params = {module:'Vtiger', parent:'Settings', action:'transferDataToActiveUsers', target_user:target.val(), record_ids:ids};
        var name = jQuery('<div>').text(target.find('option:selected').text()).html();
        var message = app.vtranslate('JS_IU_CONFIRM').replace('%1$s', ids.length).replace('%2$s', name);
        this.pending = true;
        this.updateSelection();
        Vtiger_Helper_Js.showConfirmationBox({message:message}).then(function() {
            var progress = jQuery.progressIndicator({blockInfo:{enabled:true}});
            var failed = function(text) {
                Vtiger_Helper_Js.showPnotify({type:'error', text:text || app.vtranslate('JS_IU_ERROR')});
            };
            AppConnector.request(params).then(function(data) {
                if (!data || data.success !== true || !data.result || !jQuery.isArray(data.result.completed) || !jQuery.isArray(data.result.failed)) {
                    failed(data && data.error ? data.error.message : '');
                    return;
                }
                var result = data.result;
                var key = result.failed.length ? 'JS_IU_PARTIAL' : 'JS_IU_SUCCESS';
                var summary = app.vtranslate(key).replace('%1$s', result.completed.length).replace('%2$s', result.failed.length);
                bootbox.alert(summary, function() { window.location.reload(); });
            }, function() { failed(); }).always(function() {
                progress.progressIndicator({mode:'hide'});
                instance.pending = false;
                instance.updateSelection();
            });
        }, function() {
            instance.pending = false;
            instance.updateSelection();
        });
    },

    /** Bind table selection, per-owner selection and transfer controls exactly once. */
    registerEvents: function() {
        var instance = this, root = jQuery('#inactiveUserData');
        root.off('.inactiveUserData');
        root.on('change.inactiveUserData', '.iu-select-all', function() {
            jQuery(this).closest('table').find('.iu-record').prop('checked', this.checked);
            instance.updateSelection();
        });
        root.on('change.inactiveUserData', '.iu-record,.iu-target', function() { instance.updateSelection(); });
        root.on('click.inactiveUserData', '.iu-owner', function(event) {
            event.preventDefault();
            if (instance.pending) return;
            var link = jQuery(this), owner = String(link.data('owner'));
            link.closest('table').find('.iu-record').each(function() {
                if (String(jQuery(this).data('owner')) === owner) this.checked = true;
            });
            instance.updateSelection();
        });
        root.on('click.inactiveUserData', '.iu-submit', function() { instance.transfer(); });
        this.updateSelection();
    }
});
