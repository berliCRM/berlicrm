{strip}
<div class="container-fluid" id="datevSettings">
    <div class="widget_header row-fluid">
        <div class="span10">
            <h3>{vtranslate('LBL_DATEV_EXPORT', $QUALIFIED_MODULE)}</h3>
            <p>{vtranslate('LBL_DATEV_EXPORT_DESCRIPTION', $QUALIFIED_MODULE)}</p>
        </div>
    </div>
    <hr>
    <div class="alert alert-warning">
        <strong>{vtranslate('LBL_DATEV_BETA_HEADING', $QUALIFIED_MODULE)}</strong><br>
        {vtranslate('LBL_DATEV_BETA_DISCLAIMER', $QUALIFIED_MODULE)}
    </div>
    {if $SAVED}<div class="alert alert-success">{vtranslate('LBL_DATEV_SAVED', $QUALIFIED_MODULE)}</div>{/if}
    <form method="post" action="index.php">
        <input type="hidden" name="module" value="Datev">
        <input type="hidden" name="parent" value="Settings">
        <input type="hidden" name="action" value="Save">
        <table class="table table-bordered table-condensed themeTableColor">
            <thead><tr class="blockHeader"><th colspan="4">{vtranslate('LBL_DATEV_MASTER_DATA', $QUALIFIED_MODULE)}</th></tr></thead>
            <tbody>
                <tr>
                    <td>{vtranslate('LBL_DATEV_ADVISOR_NUMBER', $QUALIFIED_MODULE)}</td>
                    <td><input name="advisor_number" maxlength="7" value="{$SETTINGS.advisor_number|escape:'html'}"></td>
                    <td>{vtranslate('LBL_DATEV_CLIENT_NUMBER', $QUALIFIED_MODULE)}</td>
                    <td><input name="client_number" maxlength="10" value="{$SETTINGS.client_number|escape:'html'}"></td>
                </tr>
                <tr>
                    <td>{vtranslate('LBL_DATEV_FISCAL_START', $QUALIFIED_MODULE)}</td>
                    <td><input name="fiscal_year_start" maxlength="4" value="{$SETTINGS.fiscal_year_start|escape:'html'}" placeholder="0101"></td>
                    <td>{vtranslate('LBL_DATEV_LEDGER_LENGTH', $QUALIFIED_MODULE)}</td>
                    <td><select name="ledger_length"><option value="4" {if $SETTINGS.ledger_length eq 4}selected{/if}>4</option><option value="5" {if $SETTINGS.ledger_length eq 5}selected{/if}>5</option><option value="6" {if $SETTINGS.ledger_length eq 6}selected{/if}>6</option><option value="7" {if $SETTINGS.ledger_length eq 7}selected{/if}>7</option><option value="8" {if $SETTINGS.ledger_length eq 8}selected{/if}>8</option></select></td>
                </tr>
                <tr>
                    <td>{vtranslate('LBL_DATEV_BASE_CURRENCY', $QUALIFIED_MODULE)}</td>
                    <td><input name="base_currency" maxlength="3" value="{$SETTINGS.base_currency|escape:'html'}"></td>
                    <td>{vtranslate('LBL_DATEV_CHART', $QUALIFIED_MODULE)}</td>
                    <td><select name="chart"><option value="SKR03" {if $SETTINGS.chart eq 'SKR03'}selected{/if}>SKR03</option><option value="SKR04" {if $SETTINGS.chart eq 'SKR04'}selected{/if}>SKR04</option></select></td>
                </tr>
                <tr>
                    <td>{vtranslate('LBL_DATEV_ORIGIN', $QUALIFIED_MODULE)}</td>
                    <td><input name="origin_code" maxlength="2" value="{$SETTINGS.origin_code|escape:'html'}"></td>
                    <td>{vtranslate('LBL_DATEV_VAT_FIELD', $QUALIFIED_MODULE)}</td>
                    <td><input name="vat_id_field" maxlength="64" value="{$SETTINGS.vat_id_field|escape:'html'}"></td>
                </tr>
                <tr>
                    <td>{vtranslate('LBL_DATEV_COLLECTIVE_DEBTOR', $QUALIFIED_MODULE)}</td>
                    <td><input name="collective_debtor" maxlength="9" value="{$SETTINGS.collective_debtor|escape:'html'}"></td>
                    <td>{vtranslate('LBL_DATEV_SHIPPING_ACCOUNT', $QUALIFIED_MODULE)}</td>
                    <td><input name="shipping_account" maxlength="9" value="{$SETTINGS.shipping_account|escape:'html'}"></td>
                </tr>
                <tr>
                    <td>{vtranslate('LBL_DATEV_DERIVE_DEBTOR', $QUALIFIED_MODULE)}</td>
                    <td colspan="3">
                        <input type="hidden" name="derive_debtor_from_account_no" value="0">
                        <label class="checkbox">
                            <input type="checkbox" name="derive_debtor_from_account_no" value="1" {if $SETTINGS.derive_debtor_from_account_no eq 1}checked{/if}>
                            {vtranslate('LBL_DATEV_DERIVE_DEBTOR_ENABLE', $QUALIFIED_MODULE)}
                        </label>
                        <span class="help-block">{vtranslate('LBL_DATEV_DERIVE_DEBTOR_HINT', $QUALIFIED_MODULE)}</span>
                    </td>
                </tr>
                <tr>
                    <td>{vtranslate('LBL_DATEV_ADJUSTMENT_ACCOUNT', $QUALIFIED_MODULE)}</td>
                    <td><input name="adjustment_account" maxlength="9" value="{$SETTINGS.adjustment_account|escape:'html'}"></td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>
        <div class="well well-small datev-presets" data-confirm="{vtranslate('LBL_DATEV_PRESET_CONFIRM', $QUALIFIED_MODULE)|escape:'html'}">
            <strong>{vtranslate('LBL_DATEV_PRESETS', $QUALIFIED_MODULE)}</strong>
            <button type="button" class="btn datev-apply-preset" data-preset="SKR03">{vtranslate('LBL_DATEV_APPLY_SKR03', $QUALIFIED_MODULE)}</button>
            <button type="button" class="btn datev-apply-preset" data-preset="SKR04">{vtranslate('LBL_DATEV_APPLY_SKR04', $QUALIFIED_MODULE)}</button>
            <span class="help-inline">{vtranslate('LBL_DATEV_PRESET_HINT', $QUALIFIED_MODULE)}</span>
        </div>
        <div class="alert alert-info hide datev-preset-applied" tabindex="-1">{vtranslate('LBL_DATEV_PRESET_APPLIED', $QUALIFIED_MODULE)}</div>
        <div class="hide datev-preset-data" aria-hidden="true">
            {foreach from=$DATEV_PRESETS item=PRESET key=PRESET_NAME}
                <div data-preset="{$PRESET_NAME|escape:'html'}" data-chart="{$PRESET.chart|escape:'html'}">
                    {foreach from=$PRESET.mappings item=PRESET_MAPPING}
                        <span data-jurisdiction="{$PRESET_MAPPING.jurisdiction|escape:'html'}" data-tax-rate="{$PRESET_MAPPING.tax_rate|escape:'html'}" data-revenue-account="{$PRESET_MAPPING.revenue_account|escape:'html'}" data-bu-key="{$PRESET_MAPPING.bu_key|escape:'html'}"></span>
                    {/foreach}
                </div>
            {/foreach}
        </div>
        <table class="table table-bordered table-condensed themeTableColor">
            <thead><tr class="blockHeader"><th>{vtranslate('LBL_DATEV_JURISDICTION', $QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_DATEV_TAX_RATE', $QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_DATEV_REVENUE_ACCOUNT', $QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_DATEV_BU_KEY', $QUALIFIED_MODULE)}</th></tr></thead>
            <tbody>
                {foreach from=$TAX_MAPPINGS item=MAPPING key=INDEX}
                <tr>
                    <td>{if $MAPPING.jurisdiction eq 'domestic'}{vtranslate('LBL_DATEV_DOMESTIC', $QUALIFIED_MODULE)}{else}{vtranslate('LBL_DATEV_EU', $QUALIFIED_MODULE)}{/if}<input type="hidden" name="tax_mappings[{$INDEX}][jurisdiction]" value="{$MAPPING.jurisdiction|escape:'html'}"></td>
                    <td>{$MAPPING.tax_rate|escape:'html'} %<input type="hidden" name="tax_mappings[{$INDEX}][tax_rate]" value="{$MAPPING.tax_rate|escape:'html'}"></td>
                    <td><input name="tax_mappings[{$INDEX}][revenue_account]" maxlength="9" value="{$MAPPING.revenue_account|escape:'html'}" data-datev-field="revenue_account" data-jurisdiction="{$MAPPING.jurisdiction|escape:'html'}" data-tax-rate="{$MAPPING.tax_rate|escape:'html'}"></td>
                    <td><input name="tax_mappings[{$INDEX}][bu_key]" maxlength="4" value="{$MAPPING.bu_key|escape:'html'}" data-datev-field="bu_key" data-jurisdiction="{$MAPPING.jurisdiction|escape:'html'}" data-tax-rate="{$MAPPING.tax_rate|escape:'html'}"></td>
                </tr>
                {/foreach}
            </tbody>
        </table>
        <div class="alert alert-info">{vtranslate('LBL_DATEV_MAPPING_HINT', $QUALIFIED_MODULE)}</div>
        <button type="submit" class="btn btn-success pull-right"><strong>{vtranslate('LBL_SAVE')}</strong></button>
    </form>
</div>
{/strip}
