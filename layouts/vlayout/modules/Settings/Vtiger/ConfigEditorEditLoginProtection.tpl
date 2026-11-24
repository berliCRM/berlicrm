{strip}
{assign var=WIDTHTYPE value=$CURRENT_USER_MODEL->get('rowheight')}
<div class="container-fluid" id="ConfigLoginProtectionEdit">
	<div class="contents">
		<form class="form-horizontal" method="POST" action="index.php">
			<input type="hidden" name="module" value="{$QUALIFIED_MODULE}" />
			<input type="hidden" name="parent" value="Settings" />
			<input type="hidden" name="action" value="SaveConfigLoginProtection" />

			<div class="widget_header row-fluid">
				<div class="span8"><h3>{vtranslate('LBL_LOGIN_PROTECTION_CONFIG', $QUALIFIED_MODULE)}</h3></div>
				<div class="span4 btn-toolbar">
					<div class="pull-right">
						<button class="btn btn-success" type="submit" title="{vtranslate('LBL_SAVE', $QUALIFIED_MODULE)}"><strong>{vtranslate('LBL_SAVE', $QUALIFIED_MODULE)}</strong></button>
						<a class="btn" href="{$MODEL->getDetailViewUrl()}" title="{vtranslate('LBL_CANCEL', $QUALIFIED_MODULE)}">{vtranslate('LBL_CANCEL', $QUALIFIED_MODULE)}</a>
					</div>
				</div>
			</div>
			<p>{vtranslate('LBL_LOGIN_PROTECTION_DESCRIPTION', $QUALIFIED_MODULE)}</p>
			<hr>

			{if !empty($LOGIN_PROTECTION_ERROR)}
				<div class="alert alert-error">{$LOGIN_PROTECTION_ERROR|escape:'html'}</div>
			{/if}

			<table class="table table-bordered table-condensed themeTableColor">
				<thead><tr class="blockHeader"><th colspan="2" class="{$WIDTHTYPE}">{vtranslate('LBL_LOGIN_PROTECTION_IP_WHITELIST', $QUALIFIED_MODULE)}</th></tr></thead>
				<tbody><tr>
					<td width="30%" class="{$WIDTHTYPE}"><label class="muted pull-right marginRight10px">{vtranslate('LBL_LOGIN_PROTECTION_IP_WHITELIST', $QUALIFIED_MODULE)}</label></td>
					<td style="border-left:none" class="{$WIDTHTYPE}">
						<textarea name="ip_whitelist" rows="12" class="input-xxlarge" placeholder="192.0.2.10&#10;198.51.100.0/24&#10;2001:db8::/32">{$LOGIN_PROTECTION_DATA.ip_whitelist|escape:'html'}</textarea>
						<p class="help-block">{vtranslate('LBL_LOGIN_PROTECTION_IP_WHITELIST_HELP', $QUALIFIED_MODULE)}</p>
					</td>
				</tr></tbody>
			</table>
		</form>
	</div>
</div>
{/strip}
