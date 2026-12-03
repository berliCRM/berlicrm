{strip}
<div id="globalSearchDetails" class="global-search-details" data-page-loading="{vtranslate('LBL_GLOBAL_SEARCH_PAGE_LOADING','Search')|escape:'html'}" data-page-error="{vtranslate('LBL_GLOBAL_SEARCH_PAGE_ERROR','Search')|escape:'html'}">
    <div class="global-search-heading">
        <h3>{vtranslate('LBL_GLOBAL_SEARCH_DETAILED','Search')}</h3>
        <p class="muted">{vtranslate('LBL_GLOBAL_SEARCH_DETAILED_HELP','Search')}</p>
        <form method="get" action="index.php" class="global-search-form">
            <input type="hidden" name="module" value="Vtiger">
            <input type="hidden" name="view" value="GlobalSearch">
            <input type="hidden" name="searchModule" value="{$SEARCH_MODULE|escape:'html'}">
            <input type="hidden" name="recordOrder" value="{$SEARCH_RECORD_ORDER|default:''|escape:'html'}">
            <label for="detailedSearchValue">{vtranslate('LBL_GLOBAL_SEARCH','Vtiger')}</label>
            <span class="global-search-input">
                <input id="detailedSearchValue" class="global-search-clear-input" type="text" name="value" value="{$SEARCH_KEY|escape:'html'}" required>
                <button type="button" class="global-search-clear" aria-label="{vtranslate('LBL_GLOBAL_SEARCH_CLEAR','Search')|escape:'html'}" title="{vtranslate('LBL_GLOBAL_SEARCH_CLEAR','Search')|escape:'html'}">&times;</button>
            </span>
            <button type="submit" class="btn btn-primary"><i class="icon-search icon-white"></i> {vtranslate('LBL_SEARCH','Vtiger')}</button>
            <button type="submit" name="reverseRecordOrder" value="1" class="btn global-search-reverse-order" title="{vtranslate('LBL_GLOBAL_SEARCH_ORDER_HINT','Search')|escape:'html'}">
                {if !empty($SEARCH_RECORD_ORDER) && $SEARCH_RECORD_ORDER == 'DESC'}<i class="icon-arrow-up"></i> {vtranslate('LBL_GLOBAL_SEARCH_ORDER_LOW_FIRST','Search')}{else}<i class="icon-arrow-down"></i> {vtranslate('LBL_GLOBAL_SEARCH_ORDER_HIGH_FIRST','Search')}{/if}
            </button>
            <span class="muted global-search-order-label">{if !empty($SEARCH_RECORD_ORDER) && $SEARCH_RECORD_ORDER == 'DESC'}{vtranslate('LBL_GLOBAL_SEARCH_ORDER_DESC','Search')}{elseif !empty($SEARCH_RECORD_ORDER) && $SEARCH_RECORD_ORDER == 'ASC'}{vtranslate('LBL_GLOBAL_SEARCH_ORDER_ASC','Search')}{else}{vtranslate('LBL_GLOBAL_SEARCH_ORDER_DEFAULT','Search')}{/if}</span>
            {if $SEARCH_MODULE}<span class="label">{vtranslate($SEARCH_MODULE,$SEARCH_MODULE)|escape:'html'}</span>
                <a href="{Vtiger_GlobalSearch_Model::getUrl($SEARCH_KEY,false,$SEARCH_RECORD_ORDER|default:'')|escape:'html'}">{vtranslate('LBL_ALL_RECORDS','Vtiger')}</a>
            {/if}
        </form>
        <strong>{vtranslate('LBL_GLOBAL_SEARCH_DISPLAYED_RESULTS','Search')}: <span class="global-search-displayed-count">{$SEARCH_TOTAL}</span></strong>
        <span class="global-search-page-feedback hide" role="status" aria-live="polite"></span>
        {if $SEARCH_GROUPS}<nav class="global-search-jump" aria-label="{vtranslate('LBL_GLOBAL_SEARCH_MODULES','Search')|escape:'html'}">
            {foreach $SEARCH_GROUPS as $GROUP}<a class="btn btn-small" data-search-module="{$GROUP.module|escape:'html'}" href="#search-module-{$GROUP.module|escape:'html'}">{vtranslate($GROUP.module,$GROUP.module)|escape:'html'} <span class="muted">({if $GROUP.total !== null}{$GROUP.total}{else}?{/if})</span></a>{/foreach}
        </nav>{/if}
    </div>
    {include file='GlobalSearchResults.tpl'|vtemplate_path:'Vtiger'}
</div>
{literal}<style>
.global-search-details{padding:20px 24px;color:#333}.global-search-heading{margin-bottom:20px}.global-search-heading h3{margin:0 0 6px}.global-search-form{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:18px 0}.global-search-form label,.global-search-form input{margin:0}.global-search-form input[type=text]{width:320px;max-width:100%}.global-search-jump{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.global-search-group{border:1px solid #ddd;border-radius:4px;margin:0 0 24px;background:#fff;scroll-margin-top:100px}.global-search-group-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 14px;background:#f5f6f7;border-bottom:1px solid #ddd}.global-search-group-heading h4{margin:0;color:#245580}.global-search-group-heading .badge{margin-left:8px}.global-search-controls{display:flex;align-items:center;gap:14px}.global-search-range{color:#666;font-size:12px}.global-search-table-scroll{overflow-x:auto}.global-search-group table{margin:0;border:0;width:100%}.global-search-group th{white-space:nowrap;background:#fafafa}.global-search-group td,.global-search-group th{padding:9px 12px;vertical-align:top}.global-search-record{white-space:nowrap;width:90px}.global-search-cell{max-width:420px;min-width:100px;max-height:5.7em;overflow:auto;overflow-wrap:anywhere;white-space:pre-line}.global-search-pagination button:disabled{opacity:.4;cursor:default}@media(max-width:767px){.global-search-details{padding:12px}.global-search-controls{flex-wrap:wrap;gap:8px}}
</style>{/literal}
{/strip}
