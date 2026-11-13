{* Shared permission-checked mail metadata; stored text is always escaped. *}
<div class="mt-detail-content" data-load-error="{if $MT_ERROR}1{else}0{/if}">
    {if $MT_ERROR}
        <p class="alert alert-error">{$MT_ERROR|escape:'html'}</p>
    {elseif $MT_DETAIL}
        {assign var=D value=$MT_DETAIL}
        <div class="mt-detail-summary">
            <div class="mt-subject">
                <p class="mt-eyebrow">{vtranslate('LBL_MT_SUBJECT',$QUALIFIED_MODULE)}</p>
                <h4>{$D.subject|escape:'html'}</h4>
            </div>
            <span class="mt-status mt-state-{$D.state|escape:'html'}">{vtranslate('LBL_MT_STATE_'|cat:$D.state,$QUALIFIED_MODULE)}</span>
        </div>
        {if $D.state == 'failed'}<p class="alert alert-error mt-result-notice">{vtranslate($D.notice_key,$QUALIFIED_MODULE)}</p>{/if}
        {if $D.state == 'partial'}<p class="alert alert-warning mt-result-notice">{vtranslate('LBL_MT_PARTIAL_NOTICE',$QUALIFIED_MODULE)}</p>{/if}
        {if $D.state == 'unknown'}<p class="alert alert-warning mt-result-notice">{vtranslate('LBL_MT_UNKNOWN_NOTICE',$QUALIFIED_MODULE)}</p>{/if}
        <div class="mt-detail-grid">
            <section class="mt-info-card">
                <h5>{vtranslate('LBL_MT_DELIVERY_DETAILS',$QUALIFIED_MODULE)}</h5>
                <dl class="mt-meta-list">
                    <dt>{vtranslate('LBL_MT_FROM',$QUALIFIED_MODULE)}</dt><dd>{$D.sender|default:'—'|escape:'html'}</dd>
                    <dt>{vtranslate('LBL_MT_REPLY_TO',$QUALIFIED_MODULE)}</dt><dd>{$D.reply_to|default:'—'|escape:'html'}</dd>
                    <dt>{vtranslate('LBL_MT_DATE',$QUALIFIED_MODULE)}</dt><dd>{$D.created_at|escape:'html'}</dd>
                    <dt>{vtranslate('LBL_MT_STARTED',$QUALIFIED_MODULE)}</dt><dd>{$D.started_at|default:'—'|escape:'html'}</dd>
                    <dt>{vtranslate('LBL_MT_FINISHED',$QUALIFIED_MODULE)}</dt><dd>{$D.finished_at|default:'—'|escape:'html'}</dd>
                </dl>
            </section>
            <section class="mt-info-card">
                <h5>{vtranslate('LBL_MT_RECORD_DETAILS',$QUALIFIED_MODULE)}</h5>
                <dl class="mt-meta-list">
                    <dt>{vtranslate('LBL_MT_RECORD',$QUALIFIED_MODULE)}</dt><dd>{if $D.record_url}<a href="{$D.record_url|escape:'html'}" target="_blank" rel="noopener noreferrer">#{$D.record_id|escape:'html'}</a>{else}{$D.record_id|default:'—'|escape:'html'}{/if}{if $D.record_module|default:''} <span class="mt-record-module">({vtranslate($D.record_module,$D.record_module)|escape:'html'})</span>{/if}</dd>
                    <dt>{vtranslate('LBL_MT_EMAIL',$QUALIFIED_MODULE)}</dt><dd>{if $D.email_url}<button type="button" class="btn btn-small mt-email" data-email-id="{$D.email_id|escape:'html'}" data-record-id="{$D.record_id|default:0|escape:'html'}">{vtranslate('LBL_MT_EMAIL_PREVIEW',$QUALIFIED_MODULE)} <span>#{$D.email_id|escape:'html'}</span></button>{else}{$D.email_id|default:'—'|escape:'html'}{/if}</dd>
                    {if $D.workflow_id}
                        <dt>{vtranslate('LBL_MT_WORKFLOW',$QUALIFIED_MODULE)}</dt><dd>{if $D.workflow_url}<a href="{$D.workflow_url|escape:'html'}">{$D.workflow_name|escape:'html'} (#{$D.workflow_id|escape:'html'})</a>{else}{vtranslate('LBL_MT_NOT_RECORDED',$QUALIFIED_MODULE)}{/if}</dd>
                        <dt>{vtranslate('LBL_MT_TASK',$QUALIFIED_MODULE)}</dt><dd>{if $D.task_url}<a href="{$D.task_url|escape:'html'}">{$D.task_name|escape:'html'} (#{$D.task_id|escape:'html'})</a>{else}{vtranslate('LBL_MT_NOT_RECORDED',$QUALIFIED_MODULE)}{/if}</dd>
                    {/if}
                </dl>
                {if $D.workflow_id && $D.run_url}<p class="mt-run-link"><a href="{$D.run_url|escape:'html'}" target="_blank" rel="noopener noreferrer">{vtranslate('LBL_MT_RELATED_ATTEMPTS',$QUALIFIED_MODULE)} <span aria-hidden="true">&rarr;</span></a></p>{/if}
            </section>
        </div>
        <section class="mt-info-card mt-recipients-card">
            <h5>{vtranslate('LBL_MT_RECIPIENTS',$QUALIFIED_MODULE)}</h5>
            {if isset($D.legacy_receivers)}
                <p class="mt-section-note">{vtranslate('LBL_MT_LEGACY_NOTICE',$QUALIFIED_MODULE)}</p>
                <p class="mt-legacy-addresses">{$D.legacy_receivers|escape:'html'}</p>
            {else}
                <p class="mt-section-note">{vtranslate('LBL_MT_RECIPIENT_NOTICE',$QUALIFIED_MODULE)}</p>
                <div class="mt-recipient-table-wrap">
                    <table class="table mt-recipient-table">
                        <thead><tr><th>{vtranslate('LBL_MT_ROLE',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_ADDRESS',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_TO_MAILER',$QUALIFIED_MODULE)}</th><th>{vtranslate('LBL_MT_ENVELOPE',$QUALIFIED_MODULE)}</th></tr></thead>
                        <tbody>{foreach $D.recipients as $R}<tr>
                            <td><span class="mt-role">{vtranslate('LBL_MT_ROLE_'|cat:$R.role,$QUALIFIED_MODULE)}</span></td>
                            <td class="mt-recipient-address">{$R.address|escape:'html'}</td>
                            <td>{if $R.submitted}{vtranslate('LBL_MT_YES',$QUALIFIED_MODULE)}{else}{vtranslate('LBL_MT_NO',$QUALIFIED_MODULE)}{/if}</td>
                            <td><span class="mt-recipient-result mt-recipient-{$R.result|escape:'html'}">{vtranslate('LBL_MT_RECIPIENT_'|cat:$R.result,$QUALIFIED_MODULE)}</span>
                                {if $R.smtp_reply}<details class="mt-recipient-technical"><summary>{vtranslate('LBL_MT_TECHNICAL',$QUALIFIED_MODULE)}</summary><pre>{$R.smtp_reply|escape:'html'}</pre></details>{/if}
                            </td>
                        </tr>{foreachelse}<tr><td colspan="4">{vtranslate('LBL_MT_NOT_RECORDED',$QUALIFIED_MODULE)}</td></tr>{/foreach}</tbody>
                    </table>
                </div>
            {/if}
        </section>
        <details class="mt-technical-panel">
            <summary>{vtranslate('LBL_MT_TECHNICAL',$QUALIFIED_MODULE)}</summary>
            <div class="mt-technical-body">
                <dl class="mt-meta-list">
                    <dt>{vtranslate('LBL_MT_PHASE',$QUALIFIED_MODULE)}</dt>
                    <dd>
                        {if $D.phase|default:''}
                            {assign var=PHASE_KEY value='LBL_MT_PHASE_'|cat:$D.phase}
                            {assign var=PHASE_LABEL value=vtranslate($PHASE_KEY,$QUALIFIED_MODULE)}
                            {if $PHASE_LABEL neq $PHASE_KEY}{$PHASE_LABEL|escape:'html'}{else}{$D.phase|escape:'html'}{/if}
                        {else}—{/if}
                    </dd>
                    <dt>{vtranslate('LBL_MT_ENVELOPE_FROM',$QUALIFIED_MODULE)}</dt><dd>{$D.envelope_from|default:'—'|escape:'html'}</dd>
                    <dt>{vtranslate('LBL_MT_MESSAGE_ID',$QUALIFIED_MODULE)}</dt><dd>{$D.message_id|default:'—'|escape:'html'}</dd>
                    <dt>{vtranslate('LBL_MT_TRANSACTION',$QUALIFIED_MODULE)}</dt><dd>{$D.transaction_id|default:'—'|escape:'html'}</dd>
                    {if $D.workflow_id}
                        <dt>{vtranslate('LBL_MT_RUN',$QUALIFIED_MODULE)}</dt><dd>{$D.group_id|default:'—'|escape:'html'}</dd>
                    {/if}
                </dl>
                {if $D.error_text}<pre>{$D.error_text|escape:'html'}</pre>{/if}
                {if $D.smtp_reply}<pre>{$D.smtp_reply|escape:'html'}</pre>{/if}
            </div>
        </details>
    {/if}
</div>
