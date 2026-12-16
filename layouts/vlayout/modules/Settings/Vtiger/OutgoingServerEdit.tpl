{*<!--
/*********************************************************************************
** The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ********************************************************************************/
-->*}
{strip}
<div class="container-fluid">
	<div class="contents row-fluid">
		{assign var=WIDTHTYPE value=$CURRENT_USER_MODEL->get('rowheight')}
		{assign var=GOOGLE_SELECTED value=($OAUTH_DETAILS.provider eq 'GOOGLE')}
		{assign var=MICROSOFT_SELECTED value=($OAUTH_DETAILS.provider eq 'AZURE')}
		{assign var=OAUTH_SELECTED value=($GOOGLE_SELECTED || $MICROSOFT_SELECTED)}
		<form id="OutgoingServerForm" class="form-horizontal" data-detail-url="{$MODEL->getDetailViewUrl()}" method="POST">
			<div class="widget_header row-fluid">
				<div class="span8"><h3>{vtranslate('LBL_OUTGOING_SERVER', $QUALIFIED_MODULE)}</h3>&nbsp;{vtranslate('LBL_OUTGOING_SERVER_DESC', $QUALIFIED_MODULE)}</div>
				<div class="span4 btn-toolbar"><div class="pull-right">
					<button class="btn btn-success saveButton" type="submit" title="{vtranslate('LBL_SAVE', $QUALIFIED_MODULE)}"><strong>{vtranslate('LBL_SAVE', $QUALIFIED_MODULE)}</strong></button>
					<a type="reset" class="cancelLink" title="{vtranslate('LBL_CANCEL', $QUALIFIED_MODULE)}">{vtranslate('LBL_CANCEL', $QUALIFIED_MODULE)}</a>
				</div></div>
			</div>
			<hr>
	
			<input type="hidden" name="default" value="false" />
            <input type="hidden" name="smtp_auth" value="0">

			<span id="smtp_save_error_label" class="hide">{vtranslate('LBL_SMTP_TEST_FAILED', $QUALIFIED_MODULE)}</span>
			<div class="row-fluid hide errorMessage" role="alert">
				<div class="alert alert-error">
				  {vtranslate('LBL_TESTMAILSTATUS', $QUALIFIED_MODULE)}<strong>{vtranslate('LBL_MAILSENDERROR', $QUALIFIED_MODULE)}</strong>  
				</div>
				<div class="alert alert-error" id="error-thrown">
				</div>
			</div>
			<table class="table table-bordered table-condensed themeTableColor">
				<thead>
					<tr class="blockHeader"><th colspan="2" class="{$WIDTHTYPE}">{vtranslate('LBL_MAIL_SERVER_SMTP', $QUALIFIED_MODULE)}</th></tr>
				</thead>
				<tbody>
					<tr>
						<td width="20%"><label for="provider" class="muted pull-right marginRight10px">{vtranslate('LBL_SMTP_AUTH_METHOD', $QUALIFIED_MODULE)}</label></td>
						<td>
							<select id="provider" name="provider">
								<option value="">{vtranslate('LBL_SMTP_STANDARD', $QUALIFIED_MODULE)}</option>
								{foreach $OAUTH_PROVIDERS as $PROVIDER => $LABEL}
									<option value="{$PROVIDER}" {if $PROVIDER eq $OAUTH_DETAILS.provider}selected{/if}>{vtranslate($LABEL, $QUALIFIED_MODULE)}</option>
								{/foreach}
								{if $OAUTH_DETAILS.provider && $OAUTH_DETAILS.provider neq '-' && !isset($OAUTH_PROVIDERS[$OAUTH_DETAILS.provider])}
									<option value="{$OAUTH_DETAILS.provider|escape:'html'}" selected>{vtranslate('LBL_SMTP_OAUTH_PROVIDER_UNAVAILABLE', $QUALIFIED_MODULE)}</option>
								{/if}
							</select>
						</td>
					</tr>
					<tr>
						<td><label for="smtp_server" class="muted pull-right marginRight10px">{vtranslate('LBL_SERVER_NAME', $QUALIFIED_MODULE)}</label></td>
						<td>
							<input type="text" id="smtp_server" name="server" {if $OAUTH_SELECTED}class="hide" disabled{/if} data-validation-engine="validate[required]" value="{$MODEL->get('server')|escape:'html'}">
							<span {if !$OAUTH_SELECTED}class="hide"{/if} id="oauth_smtp_host">{if $GOOGLE_SELECTED}smtp.gmail.com:587{elseif $MICROSOFT_SELECTED}smtp.office365.com:587{/if}</span>
						</td>
					</tr>
					<tr>
						<td><label for="smtp_username" class="muted pull-right marginRight10px">{vtranslate('LBL_USER_NAME', $QUALIFIED_MODULE)}</label></td>
						<td><input type="text" id="smtp_username" name="server_username" value="{$OAUTH_USERNAME|escape:'html'}"></td>
					</tr>
					<tr data-auth="smtp"{if $OAUTH_SELECTED} class="hide"{/if}>
						<td><label for="smtp_password" class="muted pull-right marginRight10px">{vtranslate('LBL_PASSWORD', $QUALIFIED_MODULE)}</label></td>
						<td><input type="password" id="smtp_password" name="server_password" {if $OAUTH_SELECTED}disabled{/if} autocomplete="new-password"></td>
					</tr>
					<tr>
						<td><label for="smtp_from" class="muted pull-right marginRight10px">{vtranslate('LBL_FROM_EMAIL', $QUALIFIED_MODULE)}</label></td>
						<td><input type="text" id="smtp_from" name="from_email_field" data-validation-engine="validate[funcCall[Vtiger_Base_Validator_Js.invokeValidation]]" data-validator='{json_encode([['name' => 'Email']])}' value="{$OAUTH_FROM|escape:'html'}"></td>
					</tr>
					<tr data-auth="smtp"{if $OAUTH_SELECTED} class="hide"{/if}>
						<td><label for="smtp_auth" class="muted pull-right marginRight10px">{vtranslate('LBL_REQUIRES_AUTHENTICATION', $QUALIFIED_MODULE)}</label></td>
						<td><input type="checkbox" id="smtp_auth" name="smtp_auth" {if $OAUTH_SELECTED}disabled{/if} {if $MODEL->isSmtpAuthEnabled()}checked{/if}></td>
					</tr>
					<tr data-auth="azure"{if !$MICROSOFT_SELECTED} class="hide"{/if}>
						<td><label for="tenant_id" class="muted pull-right marginRight10px">{vtranslate('LBL_SMTP_OAUTH_TENANT', $QUALIFIED_MODULE)}</label></td>
						<td><input type="text" id="tenant_id" name="tenant_id" {if !$MICROSOFT_SELECTED}disabled{/if} value="{$OAUTH_DETAILS.tenant_id|escape:'html'}"></td>
					</tr>
					<tr data-auth="oauth"{if !$OAUTH_SELECTED} class="hide"{/if}>
						<td><label for="client_id" class="muted pull-right marginRight10px">{vtranslate('LBL_SMTP_OAUTH_CLIENT_ID', $QUALIFIED_MODULE)}</label></td>
						<td><input type="text" id="client_id" name="client_id" {if !$OAUTH_SELECTED}disabled{/if} value="{$OAUTH_DETAILS.client_id|escape:'html'}"></td>
					</tr>
					<tr data-auth="oauth"{if !$OAUTH_SELECTED} class="hide"{/if}>
						<td><label for="client_secret" class="muted pull-right marginRight10px">{vtranslate('LBL_SMTP_OAUTH_CLIENT_SECRET', $QUALIFIED_MODULE)}</label></td>
						<td><input type="password" id="client_secret" name="client_secret" {if !$OAUTH_SELECTED}disabled{/if} autocomplete="new-password"></td>
					</tr>
					<tr data-auth="oauth"{if !$OAUTH_SELECTED} class="hide"{/if}>
						<td><span class="muted pull-right marginRight10px">{vtranslate('LBL_SMTP_OAUTH_CALLBACK_URL', $QUALIFIED_MODULE)}</span></td>
						<td><code>{$OAUTH_CALLBACK_URL|escape:'html'}</code></td>
					</tr>
					<tr data-auth="oauth"{if !$OAUTH_SELECTED} class="hide"{/if}>
						<td></td>
						<td>
							<button type="button" class="btn" id="refresh_token_button">{if $GOOGLE_SELECTED}{vtranslate('LBL_SMTP_CONNECT_GOOGLE', $QUALIFIED_MODULE)}{else}{vtranslate('LBL_SMTP_CONNECT_MICROSOFT', $QUALIFIED_MODULE)}{/if}</button>
							<span id="oauth_google_label" class="hide">{vtranslate('LBL_SMTP_CONNECT_GOOGLE', $QUALIFIED_MODULE)}</span>
							<span id="oauth_microsoft_label" class="hide">{vtranslate('LBL_SMTP_CONNECT_MICROSOFT', $QUALIFIED_MODULE)}</span>
							<span id="oauth_link_error_label" class="hide">{vtranslate('LBL_SMTP_OAUTH_FAILED', $QUALIFIED_MODULE)}</span>
							<span id="oauth_connected" role="status" {if !$OAUTH_AUTHORIZED}class="hide"{/if}>
								{if $OAUTH_DRAFT}{vtranslate('LBL_SMTP_OAUTH_READY_TO_SAVE', $QUALIFIED_MODULE)}{else}{vtranslate('LBL_SMTP_OAUTH_CONNECTED', $QUALIFIED_MODULE)}{/if}
							</span>
						</td>
					</tr>
				</tbody>
			</table>
			<p class="alert alert-info{if !$GOOGLE_SELECTED} hide{/if}" data-auth="google">{vtranslate('LBL_SMTP_GOOGLE_NOTE', $QUALIFIED_MODULE)}</p>
			{if $OAUTH_ERROR}
				<p class="alert alert-error" role="alert">{vtranslate($OAUTH_ERROR, $QUALIFIED_MODULE)}</p>
			{/if}
			<div class="alert alert-info">{vtranslate('LBL_OUTGOING_SERVER_NOTE', $QUALIFIED_MODULE)}</div>
		</form>
	</div>
</div>
{/strip}