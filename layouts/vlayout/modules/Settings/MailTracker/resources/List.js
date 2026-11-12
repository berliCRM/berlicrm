/** Administrator mail history: open the existing permission-checked CRM email preview. */
jQuery(function () {
    jQuery('#mailTrackerSettings').on('click', '.mt-email', function () {
        var emailId = String(jQuery(this).attr('data-email-id'));
        var recordId = String(jQuery(this).attr('data-record-id'));
        if (/^[1-9][0-9]*$/.test(emailId) && /^[0-9]+$/.test(recordId)) {
            Vtiger_Index_Js.showEmailPreview(emailId, recordId);
        }
    });
});
