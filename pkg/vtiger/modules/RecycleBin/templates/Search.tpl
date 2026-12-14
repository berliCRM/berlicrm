{if $SOURCE_MODULE}
<form id="rb-search" class="rb-search well crm-filter-row" data-rb-filters="{$RB_FILTERS_JSON|escape:'html'}">
    <label class="rb-search-term crm-filter-field"><span>{vtranslate('LBL_RB_SEARCH','RecycleBin')}</span><input type="search" name="rb_query" maxlength="160" value="{$RB_FILTERS.rb_query|escape:'html'}" placeholder="{vtranslate('LBL_RB_SEARCH_HINT','RecycleBin')|escape:'html'}" /></label>
    {if $RB_DATE_ALLOWED}<label class="crm-filter-field"><span>{vtranslate('LBL_RB_FROM','RecycleBin')}</span><input type="date" name="rb_from" value="{$RB_FILTERS.rb_from|escape:'html'}" /></label><label class="crm-filter-field"><span>{vtranslate('LBL_RB_TO','RecycleBin')}</span><input type="date" name="rb_to" value="{$RB_FILTERS.rb_to|escape:'html'}" /></label>{/if}
    {if $RB_ACTOR_ALLOWED}<label class="crm-filter-field"><span>{vtranslate('LBL_DELETEDBY','RecycleBin')}</span><select name="rb_actor"><option value="">{vtranslate('LBL_RB_ALL_USERS','RecycleBin')}</option>{foreach from=$RB_ACTORS key=ID item=NAME}<option value="{$ID|escape:'html'}" {if $RB_FILTERS.rb_actor == $ID}selected="selected"{/if}>{$NAME|escape:'html'}</option>{/foreach}</select></label>{/if}
    <div class="rb-search-buttons crm-action-row"><button type="submit" class="btn btn-success">{vtranslate('LBL_RB_FIND','RecycleBin')}</button><button type="button" class="btn rb-search-reset">{vtranslate('LBL_RB_RESET','RecycleBin')}</button></div>
    <p class="rb-search-note help-block">{vtranslate('LBL_RB_SCOPE_NOTE','RecycleBin')}</p>
    <p class="rb-search-error alert alert-error" role="alert" hidden="hidden"></p>
</form>
{/if}
