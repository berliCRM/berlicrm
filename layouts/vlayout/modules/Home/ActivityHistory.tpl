<div class="activity-history ah-page" data-state="{$HISTORY_STATE}" data-labels="{$HISTORY_LABELS}">
    <div class="ah-page-head"><div><h2>{vtranslate('LBL_HISTORY_TITLE','Home')}</h2><p>{vtranslate('LBL_HISTORY_INTRO','Home')}</p></div><a class="btn btn-success" href="index.php?module=Home&amp;view=DashBoard">{vtranslate('LBL_HISTORY_BACK','Home')}</a></div>
    <form class="ah-filters well">
        <div class="ah-filter-grid">
            <label class="ah-search crm-filter-field"><span>{vtranslate('LBL_HISTORY_SEARCH','Home')}</span><input name="search" type="search" maxlength="100" placeholder="{vtranslate('LBL_HISTORY_SEARCH_PLACEHOLDER','Home')|escape:'html'}"></label>
            <label class="crm-filter-field"><span>{vtranslate('LBL_HISTORY_PERIOD','Home')}</span><select name="range"><option value="1">{vtranslate('LBL_HISTORY_DAY','Home')}</option><option value="7">{vtranslate('LBL_HISTORY_WEEK','Home')}</option><option value="30">{vtranslate('LBL_HISTORY_MONTH','Home')}</option><option value="90">{vtranslate('LBL_HISTORY_QUARTER','Home')}</option><option value="custom">{vtranslate('LBL_HISTORY_CUSTOM','Home')}</option></select></label>
            <label class="crm-filter-field"><span>{vtranslate('LBL_HISTORY_MODULE','Home')}</span><select name="module"><option value="all">{vtranslate('LBL_HISTORY_ALL_MODULES','Home')}</option>{foreach from=$HISTORY_MODULES key=NAME item=TITLE}<option value="{$NAME|escape:'html'}">{$TITLE|escape:'html'}</option>{/foreach}</select></label>
            <label class="crm-filter-field"><span>{vtranslate('LBL_HISTORY_PERSON','Home')}</span><select name="actor"><option value="all">{vtranslate('LBL_HISTORY_ALL_PERSONS','Home')}</option><option value="{$HISTORY_USER_ID}">{vtranslate('LBL_HISTORY_MYSELF','Home')}</option></select></label>
        </div>
        <div class="ah-filter-bottom crm-filter-row">
            <label class="crm-filter-field"><span>{vtranslate('LBL_HISTORY_KIND','Home')}</span><select name="kind"><option value="all">{vtranslate('LBL_HISTORY_ALL_KINDS','Home')}</option><option value="update">{vtranslate('LBL_HISTORY_UPDATE','Home')}</option><option value="comment">{vtranslate('LBL_HISTORY_COMMENT','Home')}</option><option value="create">{vtranslate('LBL_HISTORY_CREATE','Home')}</option><option value="restore">{vtranslate('LBL_HISTORY_RESTORE','Home')}</option><option value="relation">{vtranslate('LBL_HISTORY_RELATION','Home')}</option></select></label>
            <label class="crm-filter-field"><span>{vtranslate('LBL_HISTORY_SCOPE','Home')}</span><select name="scope"><option value="all">{vtranslate('LBL_HISTORY_ALL','Home')}</option><option value="actor">{vtranslate('LBL_HISTORY_ACTOR','Home')}</option><option value="owner">{vtranslate('LBL_HISTORY_OWNER','Home')}</option></select></label>
            <label class="ah-custom-date crm-filter-field" hidden><span>{vtranslate('LBL_HISTORY_FROM','Home')}</span><input name="from" type="date"></label>
            <label class="ah-custom-date crm-filter-field" hidden><span>{vtranslate('LBL_HISTORY_TO','Home')}</span><input name="to" type="date"></label>
            <button type="submit" class="btn">{vtranslate('LBL_HISTORY_APPLY','Home')}</button><button type="button" class="btn ah-reset">{vtranslate('LBL_HISTORY_RESET','Home')}</button>
        </div>
    </form>
    <div class="ah-status" role="status" aria-live="polite"></div>
    <div class="ah-feed" aria-busy="false"></div>
    <div class="ah-pagination"><span class="ah-page-number"></span><div><button type="button" class="btn ah-previous">{vtranslate('LBL_HISTORY_PREVIOUS','Home')}</button><button type="button" class="btn ah-next">{vtranslate('LBL_HISTORY_NEXT','Home')}</button></div></div>
    <p class="ah-scope-note">{vtranslate('LBL_HISTORY_SCOPENOTE','Home')}</p>
</div>
