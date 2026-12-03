/**
 * Presents module installation outcomes, including server failures and unreadable responses.
 * @file ModuleManager.js
 */
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/
jQuery.Class('Settings_Module_Manager_Js', {
}, {
	
	/*
	 * function to update the module status for the module
	 * @params: currentTarget - checkbox related to module.
	 */
	updateModuleStatus : function(currentTarget) {
		var aDeferred = jQuery.Deferred();
		var forModule = currentTarget.data('module');
		var status = currentTarget.is(':checked');
		
		var progressIndicatorElement = jQuery.progressIndicator({
				'position' : 'html',
				'blockInfo' : {
					'enabled' : true
				}
			});
			
		var params = {}
		params['module'] = app.getModuleName();
		params['parent'] = app.getParentModuleName();
		params['updateStatus'] = status;
		params['forModule'] = forModule
		params['action'] = 'Basic';
		params['mode'] = 'updateModuleStatus';
		
		AppConnector.request(params).then(
			function(data) {
				progressIndicatorElement.progressIndicator({'mode' : 'hide'});
				aDeferred.resolve(data);
			},
			function(error) {
				progressIndicatorElement.progressIndicator({'mode' : 'hide'});
				//TODO : Handle error
				aDeferred.reject(error);
			}
		);
		return aDeferred.promise();
	},
	
	//This will show the notification message using pnotify
	showNotify : function(customParams) {
		var params = {
			title : app.vtranslate('JS_MESSAGE'),
			text: customParams.text,
			animation: 'show',
			type: 'info'
		};
		Vtiger_Helper_Js.showPnotify(params);
	},
        
        
        /** Render package results safely in the native modal, including failed requests. */
        showImportStatus : function(container, update, success, message, unconfirmed) {
            var modal = container.find('.importStatusModal').clone(false, false).removeClass('hide');
            var title = app.vtranslate(unconfirmed ? 'JS_MODULE_RESULT_UNCONFIRMED' :
                (update ? (success ? 'JS_UPDATE_SUCCESSFULL' : 'JS_UPDATE_FAILED') : (success ? 'JS_IMPORT_SUCCESSFULL' : 'JS_IMPORT_FAILED')));
            modal.attr({'role': success ? 'dialog' : 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': 'moduleImportStatusTitle', 'aria-describedby': 'moduleImportStatusMessage'});
            modal.find('.statusHeader').attr('id', 'moduleImportStatusTitle').text(title);
            modal.find('.statusContainer').attr('id', 'moduleImportStatusMessage').text(message);
            app.showModalWindow({data: modal, css: {width: '600px', 'max-width': 'calc(100% - 32px)'}, cb: function(dialog) {
                dialog.find('[type="submit"]').first().focus();
            }});
        },

        registerEventsForImportFromZip : function(container) {
           var thisInstance = this;
           container.on('change','[ name="acceptDisclaimer"]', function(e){
                var element = jQuery(e.currentTarget);
                var importFromZip = container.find('[name="importFromZip"]');
                var uploadedFile = jQuery('#moduleZip').val();
                var disabledStatus = importFromZip.attr('disabled');
                if((element.is(':checked')) && (uploadedFile != '')){
                    if(typeof disabledStatus != "undefined"){
                        importFromZip.removeAttr('disabled');
                    }
                } else {
                    if(typeof disabledStatus == "undefined"){
                        importFromZip.attr('disabled', "disabled");
                    }
                }
            });
            
            container.on('change','[name="moduleZip"]', function(){
               container.find('[ name="acceptDisclaimer"]').trigger('click'); 
            });
            
            container.on('click','.importModule,.updateModule',function(e){
               e.preventDefault();
               var element = jQuery(e.currentTarget);
               if (element.prop('disabled')) { return; }
               var update = element.hasClass('updateModule');
               var buttons = container.find('.importModule,.updateModule').prop('disabled', true);
               var params = {};
               if(element.hasClass('updateModule')){
                   params = {
                       'module' : app.getModuleName(),
                       'parent' : app.getParentModuleName(),
                       'action' : 'Basic',
                       'mode'   : 'updateUserModuleStep3'
                   };
               } else if(element.hasClass('importModule')){
                   params = {
                       'module' : app.getModuleName(),
                       'parent' : app.getParentModuleName(),
                       'action' : 'Basic',
                       'mode'   : 'importUserModuleStep3'
                   };
               }
               params['module_import_file'] = container.find('[name="module_import_file"]').val();
               params['module_import_type'] = container.find('[name="module_import_type"]').val();
               params['module_import_name'] = container.find('[name="module_import_name"]').val();
               
               var progressIndicatorElement = jQuery.progressIndicator({
                        'position' : 'html',
                        'blockInfo' : {
                                'enabled' : true
                        }
                });
                
                AppConnector.request(params).then(function(data) {
                    progressIndicatorElement.progressIndicator({'mode': 'hide'});
                    buttons.prop('disabled', false);
                    var result = data && data.result;
                    if (data && data.success === true && result && typeof result === 'object' && result.success !== false && result.importModuleName) {
                        element.addClass('hide');
                        var text = result.importModuleName + ' ' + app.vtranslate(update ? 'JS_UPDATED_MODULE' : 'JS_IMPORTED_MODULE');
                        if (result.warning) { text += ' ' + result.warning; }
                        thisInstance.showImportStatus(container, update, true, text, false);
                    } else if (data && (data.success === false || (result && result.success === false))) {
                        var error = data.error || (result && result.error) || {};
                        var message = typeof error === 'string' ? error : error.message;
                        thisInstance.showImportStatus(container, update, false, message || app.vtranslate('JS_MODULE_OPERATION_FAILED'), false);
                    } else {
                        thisInstance.showImportStatus(container, update, false, app.vtranslate('JS_MODULE_RESPONSE_FAILED'), true);
                    }
                }, function() {
                    progressIndicatorElement.progressIndicator({'mode': 'hide'});
                    buttons.prop('disabled', false);
                    thisInstance.showImportStatus(container, update, false, app.vtranslate('JS_MODULE_RESPONSE_FAILED'), true);
                });
               
            });
            
            container.on('click','.acceptLicense', function(e){
               var element = jQuery(e.currentTarget);
               var saveButton = container.find('[name="saveButton"]')
               if(element.is(':checked')){
                   saveButton.removeAttr("disabled");
               } else {
                   if(typeof saveButton.attr('disabled') == 'undefined'){
                       saveButton.attr('disabled',"disabled");
                   }
               }
            });
        },
	
	registerEvents : function(e){
		var thisInstance = this;
		var container = jQuery('#moduleManagerContents');
                var importFromZipContainer = jQuery('#importModules');
                if(importFromZipContainer.length > 0){
                    thisInstance.registerEventsForImportFromZip(importFromZipContainer);
                }
		
		//register click event for check box to update the module status
		container.on('click', '[name="moduleStatus"]', function(e){
			var currentTarget = jQuery(e.currentTarget);
			var moduleBlock = currentTarget.closest('.moduleManagerBlock');
			var actionButtons = moduleBlock.find('.actions');
			var forModule = currentTarget.data('moduleTranslation');
			var moduleDetails = moduleBlock.find('.moduleImage, .moduleName');
			
			if(currentTarget.is(':checked')){
				//show the settings button for the module.
				actionButtons.removeClass('hide');
				
				//changing opacity of the block if the module is enabled
				moduleDetails.removeClass('dull');
				
				//update the module status as enabled
				thisInstance.updateModuleStatus(currentTarget).then(
					function(data) {
						var params = {
							text: forModule+' '+app.vtranslate('JS_MODULE_ENABLED')
						}
						thisInstance.showNotify(params);
					},
					function(error){
						//TODO: Handle Error
					}
				);
					
			} else {
				//hide the settings button for the module.
				actionButtons.addClass('hide');
				
				//changing opacity of the block if the module is disabled
				moduleDetails.addClass('dull');
				
				//update the module status as disabled
				thisInstance.updateModuleStatus(currentTarget).then(
					function(data) {
						var params = {
							text: forModule+' '+app.vtranslate('JS_MODULE_DISABLED')
						}
						thisInstance.showNotify(params);
					},
					function(error){
						//TODO: Handle Error
					}
				);
			}
			
		});
	}
});


jQuery(document).ready(function(){
	var settingModuleManagerInstance = new Settings_Module_Manager_Js();
	settingModuleManagerInstance.registerEvents();
})
