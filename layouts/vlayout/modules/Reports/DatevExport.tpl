{strip}
<div class="container-fluid" id="datevExportPreview">
    <div class="widget_header row-fluid">
        <div class="span9"><h3>{vtranslate('LBL_DATEV_EXPORT', $MODULE)}: {$REPORT_MODEL->getName()|escape:'html'}</h3></div>
        <div class="span3"><a class="btn pull-right" href="index.php?module=Reports&view=Detail&record={$RECORD_ID}">{vtranslate('LBL_BACK', $MODULE)}</a></div>
    </div>
    <hr>
    <div class="alert alert-warning">
        <strong>{vtranslate('LBL_DATEV_BETA_HEADING', $MODULE)}</strong><br>
        {vtranslate('LBL_DATEV_BETA_DISCLAIMER', $MODULE)}
    </div>
    <form method="get" action="index.php" class="form-inline">
        <input type="hidden" name="module" value="Reports">
        <input type="hidden" name="view" value="DatevExport">
        <input type="hidden" name="record" value="{$RECORD_ID}">
        <label>{vtranslate('LBL_DATEV_PERIOD_FROM', $MODULE)} <input type="date" name="period_from" value="{$PERIOD_FROM|escape:'html'}" required></label>
        <label>{vtranslate('LBL_DATEV_PERIOD_TO', $MODULE)} <input type="date" name="period_to" value="{$PERIOD_TO|escape:'html'}" required></label>
        <button class="btn btn-info" type="submit">{vtranslate('LBL_DATEV_VALIDATE', $MODULE)}</button>
    </form>
    <br>
    <table class="table table-bordered table-condensed">
        <tr><th>{vtranslate('LBL_DATEV_INVOICES', $MODULE)}</th><td>{$PREVIEW.invoice_count}</td></tr>
        <tr><th>{vtranslate('LBL_DATEV_BOOKINGS', $MODULE)}</th><td>{$PREVIEW.booking_count}</td></tr>
        <tr><th>{vtranslate('LBL_DATEV_DEBTORS', $MODULE)}</th><td>{$PREVIEW.debtor_count}</td></tr>
        <tr><th>{vtranslate('LBL_DATEV_PREVIOUSLY_EXPORTED', $MODULE)}</th><td>{count($PREVIEW.previously_exported)}</td></tr>
    </table>
    {foreach from=$PREVIEW.warnings item=WARNING}<div class="alert alert-warning">{$WARNING|escape:'html'}</div>{/foreach}
    {foreach from=$PREVIEW.errors item=ERROR}<div class="alert alert-error">{$ERROR|escape:'html'}</div>{/foreach}
    {if count($PREVIEW.errors) eq 0 && $PREVIEW.invoice_count gt 0}
        <form method="post" action="index.php">
            <input type="hidden" name="module" value="Reports">
            <input type="hidden" name="action" value="DatevExport">
            <input type="hidden" name="record" value="{$RECORD_ID}">
            <input type="hidden" name="period_from" value="{$PERIOD_FROM|escape:'html'}">
            <input type="hidden" name="period_to" value="{$PERIOD_TO|escape:'html'}">
            {if count($PREVIEW.previously_exported) gt 0}
                <label class="checkbox"><input type="checkbox" name="allow_reexport" value="1" required> {vtranslate('LBL_DATEV_CONFIRM_REEXPORT', $MODULE)}</label><br>
            {/if}
            <label class="checkbox"><input type="checkbox" name="accept_beta" value="1" required> {vtranslate('LBL_DATEV_CONFIRM_BETA', $MODULE)}</label><br>
            <button class="btn btn-success" type="submit"><strong>{vtranslate('LBL_DATEV_DOWNLOAD', $MODULE)}</strong></button>
        </form>
    {/if}
    <a href="{$DATEV_SETTINGS_URL}">{vtranslate('LBL_DATEV_OPEN_SETTINGS', $MODULE)}</a>
    <div class="alert alert-info" style="margin-top:20px">{vtranslate('LBL_DATEV_PDF_NOTE', $MODULE)}</div>
</div>
{/strip}
