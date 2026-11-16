{strip}
<div class="global-search-results" data-displayed-count="{$SEARCH_TOTAL}" data-page-url="{$SEARCH_PAGE_URL|default:''|escape:'html'}" data-search-module="{$SEARCH_MODULE|escape:'html'}" data-search-key="{$SEARCH_KEY|escape:'html'}">
    {if $SEARCH_LIMIT_REACHED}<div class="alert alert-block" role="status">{if $SEARCH_MODULE}{vtranslate('LBL_GLOBAL_SEARCH_MODULE_LIMIT','Search')|sprintf:$ROWS_LIMIT}{else}{vtranslate('LBL_GLOBAL_SEARCH_TABLE_LIMIT','Search')|sprintf:$ROWS_LIMIT}{/if}</div>{/if}
    {if $SEARCH_SKIPPED_MODULES}<div class="alert alert-warning" role="status">
        {vtranslate('LBL_GLOBAL_SEARCH_MODULES_UNAVAILABLE','Vtiger')}
        {foreach $SEARCH_SKIPPED_MODULES as $SKIPPED name=skipped}{if !$smarty.foreach.skipped.first}, {/if}{vtranslate($SKIPPED,$SKIPPED)|escape:'html'}{/foreach}
    </div>{/if}
    {if !empty($SEARCH_COUNT_FAILED_MODULES)}<div class="alert alert-warning" role="status">
        {vtranslate('LBL_GLOBAL_SEARCH_COUNTS_UNAVAILABLE','Search')}
        {foreach $SEARCH_COUNT_FAILED_MODULES as $FAILED name=countFailed}{if !$smarty.foreach.countFailed.first}, {/if}{vtranslate($FAILED,$FAILED)|escape:'html'}{/foreach}
    </div>{/if}
    {foreach $SEARCH_GROUPS as $GROUP}
        <section class="global-search-group" id="search-module-{$GROUP.module|escape:'html'}" data-search-module="{$GROUP.module|escape:'html'}" data-page-size="10" data-total-count="{$GROUP.total|escape:'html'}"{if !empty($GROUP.server_paged)} data-server-paged="1"{/if}>
            <div class="global-search-group-heading">
                <h4>{vtranslate($GROUP.module,$GROUP.module)|escape:'html'} <span class="badge">{if $GROUP.total !== null}{$GROUP.total}{else}?{/if}</span></h4>
                <div class="global-search-controls">
                    {if !$SEARCH_MODULE}<a class="global-search-only-module" href="{$GROUP.url|escape:'html'}">{vtranslate('LBL_GLOBAL_SEARCH_ONLY_MODULE','Search')}</a>{/if}
                    <span class="global-search-range" aria-live="polite" data-format="{vtranslate('LBL_GLOBAL_SEARCH_PAGE_RANGE','Search')|escape:'html'}" data-unknown-format="{vtranslate('LBL_GLOBAL_SEARCH_PAGE_RANGE_UNKNOWN','Search')|escape:'html'}">{if !empty($GROUP.server_paged)}{$GROUP.page_range|escape:'html'}{else}{count($GROUP.rows)}{/if}</span>
                    <span class="global-search-pagination{if empty($GROUP.server_paged)} hide{/if}">
                        {if !empty($GROUP.server_paged)}
                            {if $GROUP.has_previous}<a class="btn btn-small global-search-previous" href="{$GROUP.previous_url|escape:'html'}" title="{vtranslate('LBL_GLOBAL_SEARCH_PREVIOUS','Search')|escape:'html'}" aria-label="{vtranslate('LBL_GLOBAL_SEARCH_PREVIOUS','Search')|escape:'html'}"><i class="icon-chevron-left"></i></a>{else}<button type="button" class="btn btn-small global-search-previous" disabled aria-label="{vtranslate('LBL_GLOBAL_SEARCH_PREVIOUS','Search')|escape:'html'}"><i class="icon-chevron-left"></i></button>{/if}
                            {if $GROUP.has_next}<a class="btn btn-small global-search-next" href="{$GROUP.next_url|escape:'html'}" title="{vtranslate('LBL_GLOBAL_SEARCH_NEXT','Search')|escape:'html'}" aria-label="{vtranslate('LBL_GLOBAL_SEARCH_NEXT','Search')|escape:'html'}"><i class="icon-chevron-right"></i></a>{else}<button type="button" class="btn btn-small global-search-next" disabled aria-label="{vtranslate('LBL_GLOBAL_SEARCH_NEXT','Search')|escape:'html'}"><i class="icon-chevron-right"></i></button>{/if}
                        {else}
                        <button type="button" class="btn btn-small global-search-previous" title="{vtranslate('LBL_GLOBAL_SEARCH_PREVIOUS','Search')|escape:'html'}" aria-label="{vtranslate('LBL_GLOBAL_SEARCH_PREVIOUS','Search')|escape:'html'}"><i class="icon-chevron-left"></i></button>
                        <button type="button" class="btn btn-small global-search-next" title="{vtranslate('LBL_GLOBAL_SEARCH_NEXT','Search')|escape:'html'}" aria-label="{vtranslate('LBL_GLOBAL_SEARCH_NEXT','Search')|escape:'html'}"><i class="icon-chevron-right"></i></button>
                        {/if}
                    </span>
                </div>
            </div>
            <div class="global-search-table-scroll">
                <table class="table table-bordered table-striped table-hover">
                    <thead><tr><th scope="col">{vtranslate('LBL_ACTIONS','Vtiger')}</th>{foreach $GROUP.headers as $HEADER}<th scope="col">{$HEADER|escape:'html'}</th>{/foreach}</tr></thead>
                    <tbody>{foreach $GROUP.rows as $ROW}<tr>
                        <td class="global-search-record"><a href="{$ROW.url|escape:'html'}" {if $ROW.onclick}onclick="{$ROW.onclick|escape:'html'};return false;"{else}target="{$GLOBAL_SEARCH_RESULT_LINK_TARGET}"{if $GLOBAL_SEARCH_RESULT_LINK_TARGET == '_blank'} rel="noopener noreferrer"{/if}{/if} title="{vtranslate('LBL_VIEW_DETAILS','Vtiger')|escape:'html'}"><i class="icon-eye-open"></i> #{$ROW.id}</a></td>
                        {foreach $ROW.cells as $CELL name=cells}<td><div class="global-search-cell" title="{$CELL|escape:'html'}">{if $smarty.foreach.cells.first}<a href="{$ROW.url|escape:'html'}" {if $ROW.onclick}onclick="{$ROW.onclick|escape:'html'};return false;"{else}target="{$GLOBAL_SEARCH_RESULT_LINK_TARGET}"{if $GLOBAL_SEARCH_RESULT_LINK_TARGET == '_blank'} rel="noopener noreferrer"{/if}{/if}>{$CELL|escape:'html'}</a>{else}{$CELL|escape:'html'}{/if}</div></td>{/foreach}
                    </tr>{/foreach}</tbody>
                </table>
            </div>
        </section>
    {foreachelse}<div class="alert alert-info">{vtranslate('LBL_NO_RECORDS_FOUND','Vtiger')}</div>{/foreach}
</div>
{/strip}
