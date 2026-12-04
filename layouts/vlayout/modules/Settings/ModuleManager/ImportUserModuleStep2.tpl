{*<!--
/*********************************************************************************
** The contents of this file are subject to the vtiger CRM Public License Version 1.0
* ("License"); You may not use this file except in compliance with the License
* The Original Code is:  vtiger CRM Open Source
* The Initial Developer of the Original Code is vtiger.
* Portions created by vtiger are Copyright (C) vtiger.
* All Rights Reserved.
*
********************************************************************************/
-->*}
{strip}
<div class="container-fluid" id="importModules">
        <div>
            <div class="row-fluid">
                        <div id="vtlib_modulemanager_import_div">
                                        {if $MODULEIMPORT_FAILED neq ''}
                                            <div class="span10">
                                                    <b>{vtranslate('LBL_FAILED', $QUALIFIED_MODULE)}</b>
                                            </div>
                                            <div class="span10">
                                                    {if $MODULEIMPORT_ERROR}
                                                        <p class="alert alert-error" role="alert">{$MODULEIMPORT_ERROR|escape:'html'}</p>
                                                    {elseif $VERSION_NOT_SUPPORTED eq 'true'}
                                                            <font color=red><b>{vtranslate('LBL_VERSION_NOT_SUPPORTED', $QUALIFIED_MODULE)}</b></font>
                                                    {else} 
                                                            {if $MODULEIMPORT_FILE_INVALID eq "true"}
                                                                    <font color=red><b>{vtranslate('LBL_INVALID_FILE', $QUALIFIED_MODULE)}</b></font> {vtranslate('LBL_INVALID_IMPORT_TRY_AGAIN', $QUALIFIED_MODULE)}
                                                            {else}
                                                                    <font color=red>{vtranslate('LBL_UNABLE_TO_UPLOAD', $QUALIFIED_MODULE)}</font> {vtranslate('LBL_UNABLE_TO_UPLOAD2', $QUALIFIED_MODULE)}
                                                            {/if}
                                                    {/if}
                                            </div>
                                            <input type="hidden" name="view" value="List">
                                            <button  class="btn btn-success" type="submit" onclick="history.back()"><strong>{vtranslate('LBL_FINISH', $QUALIFIED_MODULE)}</strong></button>
                                        {else}
                                            <div class="row-fluid" style="margin-top: 2%">
                                                <div>
                                                    <h3>{vtranslate('LBL_VERIFY_IMPORT_DETAILS',$QUALIFIED_MODULE)}</h3>
                                                </div><hr>
                                            </div>
                                            <div class="container-fluid"><br>
                                                <div class="row-fluid">
                                                    <div class="span12">
                                                        <h4>
                                                            {vtranslate($MODULEIMPORT_NAME, $QUALIFIED_MODULE)}
                                                            {if $MODULEIMPORT_EXISTS eq 'true'} <font color=red><b>{vtranslate('LBL_EXISTS', $QUALIFIED_MODULE)}</b></font> {/if}
                                                        </h4>
                                                    </div>
                                                </div>
                                                <div class="row-fluid">
                                                    <div class="span12">
                                                        <p>
                                                            <small>{vtranslate('LBL_REQ_VTIGER_VERSION', $QUALIFIED_MODULE)} : {$MODULEIMPORT_DEP_VTVERSION}</small>
                                                        </p>
                                                    </div>
                                                </div>
                                                {if $MODULEIMPORT_LICENSE}
                                                    <p>{vtranslate('LBL_LICENSE', $QUALIFIED_MODULE)}</p>
                                                    <div style="background: #eee; padding: 20px; box-sizing: border-box; max-height: 150px; overflow-y: auto; margin-bottom: 15px;">
                                                        {$MODULEIMPORT_LICENSE|escape:'html'|nl2br}
                                                    </div>
                                                    {if $MODULEIMPORT_EXISTS neq 'true'}
                                                        <label class="checkbox" style="margin-bottom: 15px;">
                                                            <input type="checkbox" class="acceptLicense">
                                                            {vtranslate('LBL_LICENSE_ACCEPT_AGREEMENT', $QUALIFIED_MODULE)}
                                                        </label>
                                                    {/if}
                                                {/if}
                                                {if $MODULEIMPORT_REPAIR_REQUIRED}
                                                    <div class="alert alert-warning moduleImportRepairNotice" role="alert">
                                                        <p>{vtranslate('LBL_MODULE_FILES_WITHOUT_REGISTRATION', $QUALIFIED_MODULE)}</p>
                                                        <p><code>{$MODULEIMPORT_DIR|escape:'html'}</code></p>
                                                        <label class="checkbox">
                                                            <input type="checkbox" class="confirmExistingFiles">
                                                            {vtranslate('LBL_MODULE_REPAIR_CONFIRM', $QUALIFIED_MODULE)}
                                                        </label>
                                                    </div>
                                                {/if}
                                                <input type="hidden" name="module_import_file" value="{$MODULEIMPORT_FILE|escape:'html'}">
                                                <input type="hidden" name="module_import_type" value="{$MODULEIMPORT_TYPE|escape:'html'}">
                                                <input type="hidden" name="module_import_name" value="{$MODULEIMPORT_NAME|escape:'html'}">
                                                <div class="moduleImportActions" style="display: flex; flex-wrap: wrap; align-items: center; gap: 15px; margin-top: 20px;">
                                                    {if $MODULEIMPORT_EXISTS eq 'true'}
                                                        <button type="button" class="btn btn-success updateModule" name="saveButton">{vtranslate('LBL_UPDATE_NOW', $QUALIFIED_MODULE)}</button>
                                                    {else}
                                                        <button type="button" class="btn btn-success importModule" name="saveButton"{if $MODULEIMPORT_LICENSE || $MODULEIMPORT_REPAIR_REQUIRED} disabled="disabled"{/if}>
                                                            <strong>{vtranslate('LBL_IMPORT_NOW', $QUALIFIED_MODULE)}</strong>
                                                        </button>
                                                    {/if}
                                                    <a class="cancelLink" href="index.php?module=ModuleManager&amp;parent=Settings&amp;view=List">{vtranslate('LBL_CANCEL', $QUALIFIED_MODULE)}</a>
                                                </div>
                                            </div><br><br>
                                        {/if}
                        </div>
                </div>
        </div>
        <div class="modelContainer importStatusModal hide">
            <div class="modal-header contentsBackground">
                <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                <h3 class="statusHeader"></h3>
            </div>
            <form class="form-horizontal setUpCardForm">
                <input type="hidden" name="module" value="ModuleManager" />
                <input type="hidden" name="parent" value="Settings" />
                <input type="hidden" name="view" value="List" />
                <div class="modal-body statusContainer"></div>
                <div class="modal-footer">
                    <div class="row-fluid">
                        <div class="pull-right">
                            <button class="btn btn-success" type="submit" name="saveButton"><strong>{vtranslate('LBL_OK', $QUALIFIED_MODULE)}</strong></button>
                        </div>
                    </div>
                </div>
            </form>
    </div>
</div>
{/strip}
