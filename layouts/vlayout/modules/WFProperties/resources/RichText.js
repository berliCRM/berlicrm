/**
 * Connects the native CKEditor to formatted WFPotsdam description fields.
 * @file RichText.js
 */
(function ($) {
    'use strict';
    $(function () {
        if (!window.CKEDITOR) { return; }
        $('textarea.wf-richtext').each(function () {
            if (CKEDITOR.instances[this.id]) { return; }
            var editor = CKEDITOR.replace(this.id, {
                toolbar: [
                    { name: 'basicstyles', items: ['Bold', 'Italic', 'Underline'] },
                    { name: 'paragraph', items: ['NumberedList', 'BulletedList'] },
                    { name: 'styles', items: ['Format'] },
                    { name: 'insert', items: ['Table'] },
                    { name: 'document', items: ['Source'] }
                ],
                allowedContent: 'p br strong b em i u ul ol li h1 h2 h3 table thead tbody tr td th',
                height: 260
            });
            editor.on('change', function () { editor.updateElement(); });
            $(this.form).on('submit', function () { editor.updateElement(); });
        });
    });
})(jQuery);
