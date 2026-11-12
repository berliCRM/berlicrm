{* Administrator-only outgoing mail history. Every stored/request value is escaped; message HTML is never rendered. *}
<div class="container-fluid" id="mailTrackerSettings" style="padding-bottom:32px">
    <h3>{vtranslate('LBL_MAIL_TRACKER',$QUALIFIED_MODULE)}</h3>
    <p class="alert alert-info">{vtranslate('LBL_MT_NOTICE',$QUALIFIED_MODULE)}</p>
    {if $MT_ERROR}<p class="alert alert-error">{$MT_ERROR|escape:'html'}</p>{/if}
    {if $MT_DETAIL}
        {assign var=D value=$MT_DETAIL}
        <p><a class="btn" href="{$MT_BACK|escape:'html'}">{vtranslate('LBL_MT_BACK',$QUALIFIED_MODULE)}</a></p>
        <h4>{$D.subject|escape:'html'}</h4>
        <p><strong>{vtranslate('LBL_MT_STATE_'|cat:$D.state,$QUALIFIED_MODULE)}</strong></p>
        {if $D.state == 'failed'}<p class="alert alert-error">{vtranslate($D.notice_key,$QUALIFIED_MODULE)}</p>{/if}
        {if $D.state == 'partial'}<p class="alert alert-warning">{vtranslate('LBL_MT_PARTIAL_NOTICE',$QUALIFIED_MODULE)}</p>{/if}
        {if $D.state == 'unknown'}<p class="alert alert-warning">{vtranslate('LBL_MT_UNKNOWN_NOTICE',$QUALIFIED_MODULE)}</p>{/if}
        <dl class="dl-horizontal">
            <dt>{vtranslate('LBL_MT_DATE',$QUALIFIED_MODULE)}</dt><dd>{$D.created_at|escape:'html'}</dd>
            <dt>{vtranslate('LBL_MT_STARTED',$QUALIFIED_MODULE)}</dt><dd>{$D.started_at|default:'—'|escape:'html'}</dd>
            <dt>{vtranslate('LBL_MT_FINISHED',$QUALIFIED_MODULE)}</dt><dd>{$D.finished_at|default:'—'|escape:'html'}</dd>
            <dt>{vtranslate('LBL_MT_WORKFLOW',$QUALIFIED_MODULE)}</dt><dd>{if $D.workflow_url}<a href="{$D.workflow_url|escape:'html'}">{$D.workflow_name|escape:'html'} (#{$D.workflow_id|escape:'html'})</a>{else}{vtranslate('LBL_MT_NOT_RECORDED',$QUALIFIED_MODULE)}{/if}</dd>
            <dt>{vtranslate('LBL_MT_TASK',$QUALIFIED_MODULE)}</dt><dd>{if $D.task_url}<a href="{$D.task_url|escape:'html'}">{$D.task_name|escape:'html'} (#{$D.task_id|escape:'html'})</a>{else}{vtranslate('LBL_MT_NOT_RECORDED',$QUALIFIED_MODULE)}{/if}</dd>
            <dt>{vtranslate('LBL_MT_RECORD',$QUALIFIED_MODULE)}</dt><dd>{if $D.record_url}<a href="{$D.record_url|escape:'html'}">#{$D.record_id|escape:'html'}</a>{else}{$D.record_id|default:'—'|escape:'html'}{/if}</dd>
            <dt>{vtranslate('LBL_MT_EMAIL',$QUALIFIED_MODULE)}</dt><dd>{if $D.email_url}<button type="button" class="btn btn-small mt-email" data-email-id="{$D.email_id|escape:'html'}" data-record-id="{$D.record_id|default:0|escape:'html'}">#{$D.email_id|escape:'html'}</button>{else}{$D.email_id|default:'—'|escape:'html'}{/if}</dd>
            <dt>{vtranslate('LBL_MT_FROM',$QUALIFIED_MODULE)}</dt><dd>{$D.sender|default:'—'|escape:'html'}</dd>
            <dt>Reply-To</dt><dd>{$D.reply_to|default:'—'|escape:'html'}</dd>
        </dl>
        {if $D.run_url}<p><a href="{$D.run_url|escape:'html'}">{vtranslate('LBL_MT_RELATED_ATTEMPTS',$QUALIFIED_MODULE)}</a></p>{/if}
        {if isset($D.legacy_receivers)}
            <p>{vtranslate('LBL_MT_LEGACY_NOTICE',$QUALIFIED_MODULE)}</p>
            <p><strong>{vtranslate('LBL_MT_RECIPIENTS',$QUALIFIED_MODULE)}:</strong> {$D.legacy_receivers|escape:'html'}</p>
        {else}
            <h4>{vtranslate('LBL_MT_RECIPIENTS',$QUALIFIED_MODULE)}</h4>
            <p>{vtranslate('LBL_MT_RECIPIENT_NOTICE',$QUALIFIED_MODULE)}</p>
            <table class="table table-bordered">
                <thead><tr><th>{vtranslate('LBL_MT_ROLE',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_ADDRESS',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_TO_MAILER',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_ENVELOPE',$QUALIFIED_MODULE)}</th></tr></thead>
                <tbody>{foreach $D.recipients as $R}<tr>
                    <td>{vtranslate('LBL_MT_ROLE_'|cat:$R.role,$QUALIFIED_MODULE)}</td>
                    <td>{$R.address|escape:'html'}</td>
                    <td>{if $R.submitted}{vtranslate('LBL_MT_YES',$QUALIFIED_MODULE)}{else}{vtranslate('LBL_MT_NO',$QUALIFIED_MODULE)}{/if}</td>
                    <td>{vtranslate('LBL_MT_RECIPIENT_'|cat:$R.result,$QUALIFIED_MODULE)}
                        {if $R.smtp_reply}<details><summary>{vtranslate('LBL_MT_TECHNICAL',$QUALIFIED_MODULE)}</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">{$R.smtp_reply|escape:'html'}</pre></details>{/if}
                    </td>
                </tr>{foreachelse}<tr><td colspan="4">{vtranslate('LBL_MT_NOT_RECORDED',$QUALIFIED_MODULE)}</td></tr>{/foreach}</tbody>
            </table>
        {/if}
        <details>
            <summary>{vtranslate('LBL_MT_TECHNICAL',$QUALIFIED_MODULE)}</summary>
            <dl class="dl-horizontal">
                <dt>{vtranslate('LBL_MT_PHASE',$QUALIFIED_MODULE)}</dt><dd>{$D.phase|default:'—'|escape:'html'}</dd>
                <dt>Envelope-From</dt><dd>{$D.envelope_from|default:'—'|escape:'html'}</dd>
                <dt>Message-ID</dt><dd style="overflow-wrap:anywhere">{$D.message_id|default:'—'|escape:'html'}</dd>
                <dt>{vtranslate('LBL_MT_TRANSACTION',$QUALIFIED_MODULE)}</dt><dd>{$D.transaction_id|default:'—'|escape:'html'}</dd>
                <dt>{vtranslate('LBL_MT_RUN',$QUALIFIED_MODULE)}</dt><dd>{$D.group_id|default:'—'|escape:'html'}</dd>
            </dl>
            {if $D.error_text}<pre style="white-space:pre-wrap;overflow-wrap:anywhere">{$D.error_text|escape:'html'}</pre>{/if}
            {if $D.smtp_reply}<pre style="white-space:pre-wrap;overflow-wrap:anywhere">{$D.smtp_reply|escape:'html'}</pre>{/if}
        </details>
    {else}
        <form method="get" action="index.php" class="well">
            <input type="hidden" name="module" value="MailTracker"><input type="hidden" name="parent" value="Settings"><input type="hidden" name="view" value="List">
            <input type="hidden" name="run" value="{$MT_FILTERS.run|escape:'html'}">
            <div class="row-fluid">
                <label class="span3">{vtranslate('LBL_MT_STATUS',$QUALIFIED_MODULE)}<br><select name="status" class="span12">
                    <option value="">{vtranslate('LBL_MT_ALL',$QUALIFIED_MODULE)}</option>
                    {foreach array('waiting','preparing','sending','accepted','failed','partial','unknown') as $S}<option value="{$S|escape:'html'}" {if $MT_FILTERS.status == $S}selected{/if}>{vtranslate('LBL_MT_STATE_'|cat:$S,$QUALIFIED_MODULE)}</option>{/foreach}
                </select></label>
                <label class="span3">{vtranslate('LBL_MT_SOURCE',$QUALIFIED_MODULE)}<br><select name="source" class="span12">
                    <option value="">{vtranslate('LBL_MT_ALL',$QUALIFIED_MODULE)}</option>
                    <option value="workflow" {if $MT_FILTERS.source == 'workflow'}selected{/if}>{vtranslate('LBL_MT_WORKFLOW',$QUALIFIED_MODULE)}</option>
                    <option value="existing" {if $MT_FILTERS.source == 'existing'}selected{/if}>{vtranslate('LBL_MT_EXISTING',$QUALIFIED_MODULE)}</option>
                </select></label>
                <label class="span3">{vtranslate('LBL_MT_DATE_FROM',$QUALIFIED_MODULE)}<br><input type="date" name="from" value="{$MT_FILTERS.from|escape:'html'}" class="span12"></label>
                <label class="span3">{vtranslate('LBL_MT_DATE_TO',$QUALIFIED_MODULE)}<br><input type="date" name="to" value="{$MT_FILTERS.to|escape:'html'}" class="span12"></label>
            </div>
            <div class="row-fluid">
                <label class="span3">{vtranslate('LBL_MT_RECIPIENT_SEARCH',$QUALIFIED_MODULE)}<br><input type="text" name="recipient" maxlength="255" value="{$MT_FILTERS.recipient|escape:'html'}" class="span12"></label>
                <label class="span3">{vtranslate('LBL_MT_SUBJECT',$QUALIFIED_MODULE)}<br><input type="text" name="subject" maxlength="255" value="{$MT_FILTERS.subject|escape:'html'}" class="span12"></label>
                <label class="span3">{vtranslate('LBL_MT_WORKFLOW',$QUALIFIED_MODULE)}<br><input type="text" name="workflow" maxlength="255" value="{$MT_FILTERS.workflow|escape:'html'}" class="span12"></label>
                <label class="span3">{vtranslate('LBL_MT_USER',$QUALIFIED_MODULE)}<br><input type="number" name="user" min="1" value="{$MT_FILTERS.user|escape:'html'}" class="span12"></label>
            </div>
            <button class="btn btn-primary" type="submit">{vtranslate('LBL_MT_FILTER',$QUALIFIED_MODULE)}</button>
            <a class="btn" style="margin-left:8px" href="{$MT_BACK|escape:'html'}">{vtranslate('LBL_MT_RESET',$QUALIFIED_MODULE)}</a>
        </form>
        <p>{vtranslate('LBL_MT_PAGE',$QUALIFIED_MODULE)} {$MT_DATA.page|escape:'html'} · {vtranslate('LBL_MT_RESULTS',$QUALIFIED_MODULE)} {$MT_DATA.first|escape:'html'}–{$MT_DATA.last|escape:'html'} {vtranslate('LBL_MT_OF',$QUALIFIED_MODULE)} {$MT_DATA.total|escape:'html'}</p>
        <div style="overflow-x:auto"><table class="table table-bordered table-striped">
            <thead><tr><th>{vtranslate('LBL_MT_DATE',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_SOURCE',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_SUBJECT',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_RECIPIENTS',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_STATUS',$QUALIFIED_MODULE)}</th><th></th></tr></thead>
            <tbody>{foreach $MT_DATA.rows as $R}<tr>
                <td>{$R.sent_at|escape:'html'}</td>
                <td>{if $R.context_id}{$R.workflow_name|escape:'html'}<br><small>{$R.task_name|escape:'html'}</small>{else}{vtranslate('LBL_MT_EXISTING',$QUALIFIED_MODULE)}{/if}</td>
                <td>{$R.subject|escape:'html'}</td>
                <td style="max-width:340px;overflow-wrap:anywhere">{if $R.context_id}{foreach array('TO','CC','BCC') as $ROLE}{vtranslate('LBL_MT_ROLE_'|cat:$ROLE,$QUALIFIED_MODULE)}: {$R.recipients[$ROLE]|@count}{if !$ROLE@last} · {/if}{/foreach}{else}{$R.legacy_receivers|escape:'html'}{/if}</td>
                <td>{vtranslate('LBL_MT_STATE_'|cat:$R.state,$QUALIFIED_MODULE)}</td>
                <td><a class="btn btn-primary btn-small" href="{$R.detail_url|escape:'html'}">{vtranslate('LBL_MT_DETAILS',$QUALIFIED_MODULE)}</a></td>
            </tr>{foreachelse}<tr><td colspan="6">{vtranslate('LBL_MT_EMPTY',$QUALIFIED_MODULE)}</td></tr>{/foreach}</tbody>
        </table></div>
        <div class="listViewPageDiv btn-toolbar" style="display:flex;flex-wrap:wrap;gap:10px;margin:0;padding:16px 0 24px">
            {if $MT_DATA.page > 1}<a class="btn btn-primary" href="{$MT_PREVIOUS|escape:'html'}"><i class="icon-chevron-left icon-white" aria-hidden="true"></i> {vtranslate('LBL_MT_PREVIOUS',$QUALIFIED_MODULE)}</a>{/if}
            {if $MT_DATA.page < $MT_DATA.pages}<a class="btn btn-primary" href="{$MT_NEXT|escape:'html'}">{vtranslate('LBL_MT_NEXT',$QUALIFIED_MODULE)} <i class="icon-chevron-right icon-white" aria-hidden="true"></i></a>{/if}
        </div>
    {/if}
</div>
