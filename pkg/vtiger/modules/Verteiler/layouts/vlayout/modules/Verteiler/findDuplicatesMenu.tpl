{strip}
<div class="modelContainer">
<div class="modal-header">
    <button type="button" class="close" data-dismiss="modal" aria-label="{vtranslate('LBL_CLOSE', 'Vtiger')|escape:'html'}">&times;</button>
    <h3>{vtranslate('LBL_DUPLICATE_SEARCH', $MODULE)}</h3>
</div>
{if empty($DUPLICATE_GROUPS)}
    <div class="modal-body">
        <p class="muted">{vtranslate('LBL_DUPLICATES_CRITERIA', $MODULE)}</p>
        {if !empty($DUPLICATE_ERROR)}
            <p class="text-error" role="alert">{$DUPLICATE_ERROR|escape:'html'}</p>
        {else}
            <p style="margin: 0;">{vtranslate('LBL_NO_DUPLICATES', $MODULE)}</p>
        {/if}
    </div>
    <div class="modal-footer">
        <button type="button" class="btn" data-dismiss="modal">{vtranslate('LBL_CLOSE', 'Vtiger')}</button>
    </div>
{else}
    <form action="index.php?module=Verteiler&amp;action=deleteDuplicates" method="post" id="dupForm" style="margin: 0;">
        <div class="modal-body">
            <p class="muted" id="verteilerDuplicatesHelp">{vtranslate('LBL_DUPLICATES_CRITERIA', $MODULE)}</p>
            {if $CAN_REMOVE_DUPLICATES}<p class="muted">{vtranslate('LBL_DUPLICATES_COMMENT', $MODULE)}</p>{/if}
            <div class="alert hide duplicateFeedback" role="alert" tabindex="-1"></div>
            <div style="max-height: 45vh; overflow: auto;">
                <table class="table table-bordered table-condensed table-hover" aria-describedby="verteilerDuplicatesHelp">
                    <thead class="blockHeader">
                        <tr>
                            <th scope="col">{vtranslate('LBL_FIRSTNAME', $MODULE)}</th>
                            <th scope="col">{vtranslate('LBL_LASTNAME', $MODULE)}</th>
                            <th scope="col">{vtranslate('LBL_ORG', $MODULE)}</th>
                            <th scope="col">{vtranslate('LBL_EMAIL', $MODULE)}</th>
                            <th scope="col">{vtranslate('LBL_ADDEDBY', $MODULE)}</th>
                            <th scope="col">{vtranslate('LBL_FROM_LIST', $MODULE)}</th>
                            {if $CAN_REMOVE_DUPLICATES}<th scope="col" class="textAlignCenter">{vtranslate('LBL_DELETE', $MODULE)}</th>{/if}
                        </tr>
                    </thead>
                    {foreach from=$DUPLICATE_GROUPS item=GROUP}
                        <tbody>
                            <tr class="blockHeader duplicateGroupHeading">
                                <th scope="rowgroup" colspan="{if $CAN_REMOVE_DUPLICATES}7{else}6{/if}">
                                    {if $GROUP.sameContact}
                                        {vtranslate('LBL_DUPLICATES_SAME_CONTACT', $MODULE)}
                                    {else}
                                        {vtranslate('LBL_DUPLICATES_SAME_EMAIL', $MODULE)}
                                    {/if}
                                </th>
                            </tr>
                            {foreach from=$GROUP.members item=CONTACT}
                                <tr>
                                    <td>{$CONTACT.firstname|escape:'html':'UTF-8':false}</td>
                                    <td>
                                        {$CONTACT.lastname|escape:'html':'UTF-8':false}
                                        {if $CAN_REMOVE_DUPLICATES && $CONTACT@first}
                                            <br><small class="muted">{vtranslate('LBL_DUPLICATES_KEEP_MARKER', $MODULE)}</small>
                                        {/if}
                                    </td>
                                    <td>{$CONTACT.accountname|default:''|escape:'html':'UTF-8':false}</td>
                                    <td>{$CONTACT.email|default:''|escape:'html':'UTF-8':false}</td>
                                    <td>{$CONTACT.added_by_user_name|default:''|escape:'html':'UTF-8':false}</td>
                                    <td>{$CONTACT.parent|default:''|escape:'html':'UTF-8':false}</td>
                                    {if $CAN_REMOVE_DUPLICATES}
                                        <td class="textAlignCenter">
                                            <input type="checkbox" name="del[{$CONTACT.crmid}][{$CONTACT.added_by_user_id}]"
                                                aria-label="{vtranslate('LBL_DELETE', $MODULE)|escape:'html'} {$CONTACT.firstname|escape:'html'} {$CONTACT.lastname|escape:'html'}">
                                        </td>
                                    {/if}
                                </tr>
                            {/foreach}
                        </tbody>
                    {/foreach}
                </table>
            </div>
        </div>
        <input type="hidden" name="record" value="{$RECORD|escape:'html'}">
        <div class="modal-footer">
            {if $CAN_REMOVE_DUPLICATES}
                <button type="button" class="btn" data-dismiss="modal">{vtranslate('LBL_CANCEL', $MODULE)}</button>
                <button type="submit" class="btn" name="autodelete" value="0" disabled>
                    {vtranslate('LBL_MANUAL_DELETE', $MODULE)}
                </button>
                <button type="submit" class="btn btn-primary" name="autodelete" value="1">
                    {vtranslate('LBL_AUTOMATIC_DELETE', $MODULE)}
                </button>
            {else}
                <button type="button" class="btn" data-dismiss="modal">{vtranslate('LBL_CLOSE', 'Vtiger')}</button>
            {/if}
        </div>
    </form>
{/if}
</div>
{/strip}
