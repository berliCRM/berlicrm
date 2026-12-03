/** Apply conservative SKR03/SKR04 defaults without saving the settings automatically. */
jQuery(function () {
    var container = jQuery('#datevSettings');
    if (!container.length) return;

    function normalizeRate(value) {
        var number = Number(value);
        return isNaN(number) ? String(value) : String(number);
    }

    function mappingField(field, jurisdiction, rate) {
        return container.find('[data-datev-field="' + field + '"]').filter(function () {
            return jQuery(this).attr('data-jurisdiction') === jurisdiction &&
                normalizeRate(jQuery(this).attr('data-tax-rate')) === normalizeRate(rate);
        }).first();
    }

    container.on('click.datevPreset', '.datev-apply-preset', function () {
        var presetName = jQuery(this).attr('data-preset');
        var preset = container.find('.datev-preset-data > [data-preset="' + presetName + '"]').first();
        if (!preset.length) return;

        var changesExistingMapping = false;
        preset.children('[data-jurisdiction]').each(function () {
            var mapping = jQuery(this);
            var jurisdiction = mapping.attr('data-jurisdiction');
            var rate = mapping.attr('data-tax-rate');
            jQuery.each(['revenue_account', 'bu_key'], function (_, fieldName) {
                var field = mappingField(fieldName, jurisdiction, rate);
                var targetValue = mapping.attr('data-' + fieldName.replace('_', '-')) || '';
                if (field.length && field.val() !== '' && field.val() !== targetValue) {
                    changesExistingMapping = true;
                }
            });
        });

        if (changesExistingMapping && !window.confirm(container.find('.datev-presets').attr('data-confirm'))) return;

        container.find('select[name="chart"]').val(preset.attr('data-chart')).trigger('change');
        preset.children('[data-jurisdiction]').each(function () {
            var mapping = jQuery(this);
            var jurisdiction = mapping.attr('data-jurisdiction');
            var rate = mapping.attr('data-tax-rate');
            mappingField('revenue_account', jurisdiction, rate).val(mapping.attr('data-revenue-account') || '');
            mappingField('bu_key', jurisdiction, rate).val(mapping.attr('data-bu-key') || '');
        });
        container.find('.datev-preset-applied').removeClass('hide').focus();
    });
});
