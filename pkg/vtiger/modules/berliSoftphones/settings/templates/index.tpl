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
<div class="container-fluid" id="softphoneConfigDetails">
	<div class="widget_header row-fluid">
		<div class="span8"><h3>{vtranslate('LBL_SOFTPHONE_SETTINGS', $QUALIFIED_MODULE)}</h3></div>
	</div>
	<hr>
 	<div class="widget_header row-fluid">
       
    <div class="contents row-fluid">
		<span>{vtranslate('LBL_PHONE_INSTRUCTIONS', $QUALIFIED_MODULE)}</span>
	</div>
	<br>
		<table class="table table-bordered table-condensed themeTableColor">
			<thead>
				<tr class="blockHeader">
					<th colspan="5" class="mediumWidthType">
						<span class="alignMiddle">{vtranslate('LBL_SOFTPHONE_SELECTION', $QUALIFIED_MODULE)}</span>
					</th>
				</tr>
				<tr>
					<td valign="top" class="small">
						{$ERROR}
					</td>
				</tr>
				<tr>
					<td  class="alignMiddle"><strong>{vtranslate('LBL_PHONE_ID', $QUALIFIED_MODULE)}</strong></td>
					<td  class="alignMiddle"><strong>{vtranslate('LBL_PHONE_NAME', $QUALIFIED_MODULE)}</strong></td>
					<td  class="alignMiddle"><strong>{vtranslate('LBL_PHONE_PREFIX', $QUALIFIED_MODULE)}</strong></td>
					<td  class="alignMiddle"><strong>{vtranslate('LBL_PHONE_ACTIVE', $QUALIFIED_MODULE)}</strong></td>
					<td  class="alignMiddle"><strong>{vtranslate('LBL_PHONE_DESCRIPTION', $QUALIFIED_MODULE)}</strong></td>
				</tr>
			</thead>
			<tbody>
				{assign var=FIELDS value= $PHONESETTINGS->getData()}
				{foreach key=phonechar item=phonecont from=$FIELDS}
					<tr>
						<td class="muted">{$phonecont.phoneid}</td>
						<td class="muted">{$phonecont.phonename}</td>
						<td class="muted">{$phonecont.phoneprefix}</td>
						<td class="muted">
							<strong><input class="muted" type="checkbox" id="phactive_{$phonechar}"  name="radiocheck" {$phonecont.phactive}/></strong>
						</td>
						<td class="muted">{vtranslate({$phonecont.phdescription}, $QUALIFIED_MODULE)}</td>
					</tr>
				{/foreach}	
						
				<tr>
					<td colspan="5" class="muted">{vtranslate('LBL_PHONE_INACTIVE_ALL', $QUALIFIED_MODULE)}	
						<input type="checkbox" id="phactive_all"  name="radiocheck" {$PHONECOUNT} />
				    </td>
      			</tr>
                 <input type="hidden" name="module" value="berliSoftphones"/>
				<input type="hidden" name="action" value="SaveAjax"/>
				<input type="hidden" name="parent" value="Settings"/>
				<input type="hidden" class="recordid" name="id" value="{$RECORD_ID}">
			</tbody>
		</table>
	</div>
	<div class="softphoneSetupHelp" style="max-width: 1100px; margin: 20px 0; font-size: 14px; line-height: 1.65; color: #444;">
		<div class="alert" style="padding: 14px 18px; color: #6f541b;">
			<strong>{vtranslate('LBL_PHONE_IMPORTANT', $QUALIFIED_MODULE)}</strong>
			<p style="margin: 4px 0 0;">{vtranslate('LBL_PHONE_IMPORTANT1', $QUALIFIED_MODULE)}</p>
		</div>
		<div class="well contentsBackground" style="background: #fff; padding: 20px; box-shadow: none;">
			<h4 class="themeTextColor" style="margin: 0 0 18px; font-size: 16px; line-height: 1.5;">
				<i class="icon-info-sign" aria-hidden="true"></i>&nbsp;{vtranslate('LBL_PHONE_HINT', $QUALIFIED_MODULE)}
			</h4>
			<ol style="margin: 0 0 0 24px;">
				<li style="padding-left: 6px; margin-bottom: 18px;">
					<p style="margin: 0 0 10px;">{vtranslate('LBL_PHONE_HINT1', $QUALIFIED_MODULE)}</p>
					<pre style="margin: 0; padding: 12px; font-size: 13px; line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere; word-break: break-all;">{vtranslate('LBL_PHONE_INBOUND_URL', $QUALIFIED_MODULE)|escape:'html'}</pre>
				</li>
				<li style="padding-left: 6px; margin-bottom: 18px;">
					<p style="margin: 0;">{vtranslate('LBL_PHONE_HINT2', $QUALIFIED_MODULE)}</p>
				</li>
				<li style="padding-left: 6px;">
					<p style="margin: 0;">{vtranslate('LBL_PHONE_HINT3', $QUALIFIED_MODULE)}</p>
				</li>
			</ol>
		</div>
	</div>
</div>
{/strip}
