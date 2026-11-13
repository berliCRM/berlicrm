{* Administrator-only outgoing mail history. Every stored/request value is escaped; message HTML is never rendered. *}
<div class="container-fluid" id="mailTrackerSettings" style="padding-bottom:32px">
    <h3>{vtranslate('LBL_MAIL_TRACKER',$QUALIFIED_MODULE)}</h3>
    <p class="alert alert-info">{vtranslate('LBL_MT_NOTICE',$QUALIFIED_MODULE)}</p>
    {if $MT_ERROR && !$MT_DATE_ERRORS}<p class="alert alert-error">{$MT_ERROR|escape:'html'}</p>{/if}
    {if $MT_DETAIL}
        <p><a class="btn" href="{$MT_BACK|escape:'html'}">{vtranslate('LBL_MT_BACK',$QUALIFIED_MODULE)}</a></p>
        {include file="modules/Settings/MailTracker/Detail.tpl"}
    {else}
        <form method="get" action="index.php" class="well mt-filter-form" data-date-error="{$MT_DATE_ERROR_MESSAGE|escape:'html'}">
            <input type="hidden" name="module" value="MailTracker"><input type="hidden" name="parent" value="Settings"><input type="hidden" name="view" value="List">
            <input type="hidden" name="run" value="{$MT_FILTERS.run|escape:'html'}">
            <input type="hidden" name="dates" value="user">
            <p class="alert alert-error mt-date-validation-message{if !$MT_DATE_ERRORS} hide{/if}" role="alert">{$MT_DATE_ERROR_MESSAGE|escape:'html'}</p>
            <div class="mt-filter-grid">
                <label class="mt-filter-field" for="mailTrackerStatus"><span class="mt-filter-label">{vtranslate('LBL_MT_STATUS',$QUALIFIED_MODULE)}</span><select name="status" id="mailTrackerStatus">
                    <option value="">{vtranslate('LBL_MT_ALL',$QUALIFIED_MODULE)}</option>
                    {foreach array('waiting','preparing','sending','accepted','failed','partial','unknown') as $S}<option value="{$S|escape:'html'}" {if $MT_FILTERS.status == $S}selected{/if}>{vtranslate('LBL_MT_STATE_'|cat:$S,$QUALIFIED_MODULE)}</option>{/foreach}
                </select></label>
                <label class="mt-filter-field" for="mailTrackerSource"><span class="mt-filter-label">{vtranslate('LBL_MT_SOURCE',$QUALIFIED_MODULE)}</span><select name="source" id="mailTrackerSource">
                    <option value="">{vtranslate('LBL_MT_ALL',$QUALIFIED_MODULE)}</option>
                    <option value="workflow" {if $MT_FILTERS.source == 'workflow'}selected{/if}>{vtranslate('LBL_MT_WORKFLOW',$QUALIFIED_MODULE)}</option>
                    <option value="existing" {if $MT_FILTERS.source == 'existing'}selected{/if}>{vtranslate('LBL_MT_EXISTING',$QUALIFIED_MODULE)}</option>
                </select></label>
                <label class="mt-filter-field" for="mailTrackerDateFrom"><span class="mt-filter-label">{vtranslate('LBL_MT_DATE_FROM',$QUALIFIED_MODULE)}</span><span class="input-append date mt-filter-date"><input type="text" id="mailTrackerDateFrom" name="from" value="{$MT_DATE_VALUES.from|escape:'html'}" class="dateField" data-date-format="{$MT_DATE_FORMAT|escape:'html'}" placeholder="{$MT_DATE_FORMAT|escape:'html'}" autocomplete="off" maxlength="10" aria-invalid="{if isset($MT_DATE_ERRORS.from)}true{else}false{/if}"><span class="add-on"><i class="icon-calendar" aria-hidden="true"></i></span></span></label>
                <label class="mt-filter-field" for="mailTrackerDateTo"><span class="mt-filter-label">{vtranslate('LBL_MT_DATE_TO',$QUALIFIED_MODULE)}</span><span class="input-append date mt-filter-date"><input type="text" id="mailTrackerDateTo" name="to" value="{$MT_DATE_VALUES.to|escape:'html'}" class="dateField" data-date-format="{$MT_DATE_FORMAT|escape:'html'}" placeholder="{$MT_DATE_FORMAT|escape:'html'}" autocomplete="off" maxlength="10" aria-invalid="{if isset($MT_DATE_ERRORS.to)}true{else}false{/if}"><span class="add-on"><i class="icon-calendar" aria-hidden="true"></i></span></span></label>
                <label class="mt-filter-field" for="mailTrackerRecipient"><span class="mt-filter-label">{vtranslate('LBL_MT_RECIPIENT_SEARCH',$QUALIFIED_MODULE)}</span><input type="text" id="mailTrackerRecipient" name="recipient" maxlength="255" value="{$MT_FILTERS.recipient|escape:'html'}"></label>
                <label class="mt-filter-field" for="mailTrackerSubject"><span class="mt-filter-label">{vtranslate('LBL_MT_SUBJECT',$QUALIFIED_MODULE)}</span><input type="text" id="mailTrackerSubject" name="subject" maxlength="255" value="{$MT_FILTERS.subject|escape:'html'}"></label>
                <label class="mt-filter-field" for="mailTrackerWorkflow"><span class="mt-filter-label">{vtranslate('LBL_MT_WORKFLOW',$QUALIFIED_MODULE)}</span><input type="text" id="mailTrackerWorkflow" name="workflow" maxlength="255" value="{$MT_FILTERS.workflow|escape:'html'}"></label>
                <label class="mt-filter-field" for="mailTrackerUser"><span class="mt-filter-label">{vtranslate('LBL_MT_USER',$QUALIFIED_MODULE)}</span><input type="number" id="mailTrackerUser" name="user" min="1" value="{$MT_FILTERS.user|escape:'html'}"></label>
            </div>
            <button class="btn btn-primary" type="submit">{vtranslate('LBL_MT_FILTER',$QUALIFIED_MODULE)}</button>
            <a class="btn" style="margin-left:8px" href="{$MT_BACK|escape:'html'}">{vtranslate('LBL_MT_RESET',$QUALIFIED_MODULE)}</a>
        </form>
        <p>{vtranslate('LBL_MT_PAGE',$QUALIFIED_MODULE)} {$MT_DATA.page|escape:'html'} · {vtranslate('LBL_MT_RESULTS',$QUALIFIED_MODULE)} {$MT_DATA.first|escape:'html'}–{$MT_DATA.last|escape:'html'} {vtranslate('LBL_MT_OF',$QUALIFIED_MODULE)} {$MT_DATA.total|escape:'html'}</p>
        {if !$MT_ERROR}
        <div class="mt-export-toolbar">
            <a class="btn" href="{$MT_EXPORT_CSV|escape:'html'}"><i class="icon-download-alt" aria-hidden="true"></i> {vtranslate('LBL_MT_EXPORT_CSV',$QUALIFIED_MODULE)}</a>
            <a class="btn mt-export-pdf" data-count="{$MT_DATA.total|escape:'html'}" data-limit="{$MT_PDF_LIMIT|escape:'html'}" href="{$MT_EXPORT_PDF|escape:'html'}"><i class="icon-file" aria-hidden="true"></i> {vtranslate('LBL_MT_EXPORT_PDF',$QUALIFIED_MODULE)}</a>
            <span class="muted">{vtranslate('LBL_MT_EXPORT_SCOPE',$QUALIFIED_MODULE)}</span>
        </div>
        <p id="mailTrackerPdfWarning" class="alert alert-warning{if !$MT_PDF_LIMIT_WARNING} hide{/if}" role="alert" tabindex="-1">{vtranslate('LBL_MT_PDF_LIMIT_WARNING',$QUALIFIED_MODULE)}</p>
        {/if}
        <div style="overflow-x:auto"><table class="table table-bordered table-striped">
            <thead><tr><th>{vtranslate('LBL_MT_DATE',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_SOURCE',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_SUBJECT',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_RECIPIENTS',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_STATUS',$QUALIFIED_MODULE)}</th><th></th></tr></thead>
            <tbody>{foreach $MT_DATA.rows as $R}<tr>
                <td>{$R.sent_at|escape:'html'}</td>
                <td>{if $R.workflow_id}{$R.workflow_name|escape:'html'}<br><small>{$R.task_name|escape:'html'}</small>{else}{vtranslate('LBL_MT_EXISTING',$QUALIFIED_MODULE)}{/if}</td>
                <td>{$R.subject|escape:'html'}</td>
                <td style="max-width:340px;overflow-wrap:anywhere">{if $R.context_id}{foreach array('TO','CC','BCC') as $ROLE}{vtranslate('LBL_MT_ROLE_'|cat:$ROLE,$QUALIFIED_MODULE)}: {$R.recipients[$ROLE]|@count}{if !$ROLE@last} · {/if}{/foreach}{else}{$R.legacy_receivers|escape:'html'}{/if}</td>
                <td><span class="mt-list-status"><span class="mt-legend-dot mt-legend-{$R.state|escape:'html'}" aria-hidden="true"></span>{vtranslate('LBL_MT_STATE_'|cat:$R.state,$QUALIFIED_MODULE)}</span></td>
                <td><a class="btn btn-primary btn-small mt-details" href="{$R.detail_url|escape:'html'}" data-kind="{if $R.context_id}context{else}existing{/if}" data-id="{if $R.context_id}{$R.context_id|escape:'html'}{else}{$R.tracker_id|escape:'html'}{/if}">{vtranslate('LBL_MT_DETAILS',$QUALIFIED_MODULE)}</a></td>
            </tr>{foreachelse}<tr><td colspan="6">{vtranslate('LBL_MT_EMPTY',$QUALIFIED_MODULE)}</td></tr>{/foreach}</tbody>
        </table></div>
        <div class="listViewPageDiv btn-toolbar" style="display:flex;flex-wrap:wrap;gap:10px;margin:0;padding:16px 0 24px">
            {if $MT_DATA.page > 1}<a class="btn btn-primary" href="{$MT_PREVIOUS|escape:'html'}"><i class="icon-chevron-left icon-white" aria-hidden="true"></i> {vtranslate('LBL_MT_PREVIOUS',$QUALIFIED_MODULE)}</a>{/if}
            {if $MT_DATA.page < $MT_DATA.pages}<a class="btn btn-primary" href="{$MT_NEXT|escape:'html'}">{vtranslate('LBL_MT_NEXT',$QUALIFIED_MODULE)} <i class="icon-chevron-right icon-white" aria-hidden="true"></i></a>{/if}
        </div>
        <section class="mt-status-help" id="mailTrackerStatusHelp" aria-labelledby="mailTrackerStatusHelpTitle">
            <header class="mt-help-heading">
                <h3 id="mailTrackerStatusHelpTitle">{vtranslate('LBL_MT_HELP_TITLE',$QUALIFIED_MODULE)}</h3>
                <p>{vtranslate('LBL_MT_HELP_NOTICE',$QUALIFIED_MODULE)}</p>
            </header>
            <div class="mt-help-grid">
                <section class="mt-help-card" aria-labelledby="mailTrackerSendStatesTitle">
                    <header class="mt-help-card-header"><h4 id="mailTrackerSendStatesTitle">{vtranslate('LBL_MT_HELP_SEND_STATES',$QUALIFIED_MODULE)}</h4></header>
                    <dl class="mt-help-entries">
                        {foreach array('waiting','preparing','sending','accepted','partial','failed','unknown') as $STATE}
                            <div class="mt-help-entry">
                                <dt><span class="mt-legend-dot mt-legend-{$STATE|escape:'html'}" aria-hidden="true"></span>{vtranslate('LBL_MT_STATE_'|cat:$STATE,$QUALIFIED_MODULE)}</dt>
                                <dd>{vtranslate('LBL_MT_STATE_HELP_'|cat:$STATE,$QUALIFIED_MODULE)}</dd>
                            </div>
                        {/foreach}
                    </dl>
                </section>
                <section class="mt-help-card" aria-labelledby="mailTrackerRecipientStatesTitle">
                    <header class="mt-help-card-header"><h4 id="mailTrackerRecipientStatesTitle">{vtranslate('LBL_MT_HELP_RECIPIENT_STATES',$QUALIFIED_MODULE)}</h4></header>
                    <dl class="mt-help-entries">
                        <div class="mt-help-entry">
                            <dt><span class="mt-legend-dot" aria-hidden="true"></span>{vtranslate('LBL_MT_TO_MAILER',$QUALIFIED_MODULE)}</dt>
                            <dd>{vtranslate('LBL_MT_HELP_RECIPIENT_NOTICE',$QUALIFIED_MODULE)}</dd>
                        </div>
                        {foreach array('invalid','duplicate','pending','accepted','rejected') as $RESULT}
                            <div class="mt-help-entry">
                                <dt><span class="mt-legend-dot mt-legend-{$RESULT|escape:'html'}" aria-hidden="true"></span>{vtranslate('LBL_MT_RECIPIENT_'|cat:$RESULT,$QUALIFIED_MODULE)}</dt>
                                <dd>{vtranslate('LBL_MT_RECIPIENT_HELP_'|cat:$RESULT,$QUALIFIED_MODULE)}</dd>
                            </div>
                        {/foreach}
                    </dl>
                </section>
            </div>
        </section>
    <div id="mailTrackerDetailTemplate" class="hide">
        <div class="modelContainer mt-detail-shell" role="dialog" aria-modal="true" aria-labelledby="mailTrackerDetailTitle" data-loading="{vtranslate('LBL_MT_LOADING',$QUALIFIED_MODULE)|escape:'html'}" data-error="{vtranslate('LBL_MT_UNAVAILABLE',$QUALIFIED_MODULE)|escape:'html'}">
            <div class="modal-header">
                <div class="mt-modal-heading">
                    <span class="mt-modal-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 7 8 6 8-6"/></svg></span>
                    <div><p class="mt-modal-kicker">{vtranslate('LBL_MAIL_TRACKER',$QUALIFIED_MODULE)}</p><h3 class="mt-detail-title">{vtranslate('LBL_MT_DETAILS',$QUALIFIED_MODULE)}</h3></div>
                </div>
                <div class="mt-modal-actions">
                    <span class="mt-detail-position"></span>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{vtranslate('LBL_MT_CLOSE',$QUALIFIED_MODULE)|escape:'html'}">&times;</button>
                </div>
            </div>
            <div class="modal-body" style="height:70vh;max-height:none;overflow:auto;overflow-wrap:anywhere" aria-live="polite"></div>
            <div class="modal-footer">
                <button type="button" class="btn" data-dismiss="modal">{vtranslate('LBL_MT_CLOSE',$QUALIFIED_MODULE)}</button>
                <div class="mt-detail-navigation">
                    <button type="button" class="btn mt-detail-retry" style="display:none">{vtranslate('LBL_MT_RETRY',$QUALIFIED_MODULE)}</button>
                    <button type="button" class="btn mt-detail-previous"><span aria-hidden="true">&larr;</span> {vtranslate('LBL_MT_PREVIOUS_MAIL',$QUALIFIED_MODULE)}</button>
                    <button type="button" class="btn btn-primary mt-detail-next">{vtranslate('LBL_MT_NEXT_MAIL',$QUALIFIED_MODULE)} <span aria-hidden="true">&rarr;</span></button>
                </div>
            </div>
        </div>
    </div>
    {/if}
</div>
