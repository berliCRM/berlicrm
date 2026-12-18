/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/
jQuery.Class("Settings_MailConverter_Edit_Js",{
	
	firstStep : function() {
		jQuery('form[name="step1"]').validationEngine(jQuery.extend({}, app.validationEngineOptions, {
			promptPosition: 'bottomRight',
			onValidationComplete: function(form, isValid) {
				if (isValid) {
					Settings_MailConverter_Edit_Js.saveMailBox(form);
				}
				return false;
			}
		}));
	},
    
	saveMailBox : function(form) {
		var submitButton = form.find('button[type="submit"]');
		if (submitButton.prop('disabled')) {
			return;
		}
		submitButton.prop('disabled', true);
		var progressInstance = jQuery.progressIndicator({
			'position' : 'html',
			'blockInfo' : {
				'enabled' : true
			}
		});
		var showError = function(message) {
			progressInstance.progressIndicator({'mode': 'hide'});
			submitButton.prop('disabled', false);
			Vtiger_Helper_Js.showPnotify({
				title: app.vtranslate('JS_MESSAGE'),
				text: message || app.vtranslate('JS_FAILED_TO_SAVE'),
				animation: 'show',
				type: 'error'
			});
		};
		var data = form.serialize() + '&module=' + app.getModuleName() + '&parent=' + app.getParentModuleName() + '&action=SaveMailBox';
		AppConnector.request(data).then(
			function(response){
				if (response && response.result && response.result.id) {
					var create = jQuery("#create").val();
					window.location.href = "index.php?module="+app.getModuleName()+"&parent="+app.getParentModuleName()+"&view=Edit&mode=step2&create="+create+"&record="+response.result.id;
				} else {
					showError(response && response.error && response.error.message);
				}
			},
			function() {
				showError();
			}
		);
	},
    
	secondStep : function(e) {
		jQuery('form[name="step2"]').submit(function(e) {
			e.preventDefault();
			var checked = jQuery("input[type=checkbox][name=folders]:checked").length;
			if(checked < 1) {
				var params = {
					title : app.vtranslate('JS_MESSAGE'),
					text: "You must select atleast one folder...",
					animation: 'show',
					type: 'error'
				};
				Vtiger_Helper_Js.showPnotify(params);
				return false;
			}
			var selectedFolders = jQuery('input[name=folders]:checked').map(function()
			{
				return jQuery(this).val();
			}).get();
			var response = Settings_MailConverter_Edit_Js.saveFolders(selectedFolders);
		});
	},
    
	saveFolders : function(selectedFolders) {
		var progressIndicatorElement = jQuery.progressIndicator({
			'position' : 'html',
			'blockInfo' : {
				'enabled' : true
			}
		});
		var create = jQuery("#create").val();
		var id = jQuery("#recordId").val();
		var data = {
			module: app.getModuleName(),
			parent: app.getParentModuleName(),
			action: 'SaveFolders',
			folders: JSON.stringify(selectedFolders),
			record: id
		};
		var showError = function(message) {
			Vtiger_Helper_Js.showPnotify({
				title: app.vtranslate('JS_MESSAGE'),
				text: message || app.vtranslate('JS_FAILED_TO_SAVE'),
				type: 'error'
			});
		};
		AppConnector.request(data).then(function(response) {
			if (!response || !response.result || !response.result.id) {
				showError(response && response.error && response.error.message);
				return;
			}
			if (create === 'new') {
				window.location.href = "index.php?module="+app.getModuleName()+"&parent="+app.getParentModuleName()+"&view=Edit&mode=step3&create="+create+"&record="+response.result.id;
			} else {
				window.location.href = "index.php?parent="+app.getParentModuleName()+"&module="+app.getModuleName()+"&view=List&record="+response.result.id;
			}
		}, function() {
			showError();
		}).always(function() {
			progressIndicatorElement.progressIndicator({mode: 'hide'});
		});
	},
    
	thirdStep : function(e) {
		jQuery('form[name="step3"]').submit(function(e) {
			e.preventDefault();
			Settings_MailConverter_Edit_Js.saveRule(e);
		});
	},
    
	saveRule : function(e) {
		var form = jQuery(e.currentTarget);
		var progressIndicatorElement = jQuery.progressIndicator({
			'position' : 'html',
			'blockInfo' : {
				'enabled' : true
			}
		});
		var params = form.serializeFormData();
		params.record = "";
		AppConnector.request(params).then(function(data) {
			progressIndicatorElement.progressIndicator({
				'mode' : 'hide'
			});
			if(typeof data.result != 'undefined') {
				window.location.href = "index.php?parent="+app.getParentModuleName()+"&module="+app.getModuleName()+"&view=List&record="+data.result.scannerId;
			}
		});
	},
	
	/*
	 * Function to activate the header based on the class
	 * @params class name
	 */
	activateHeader : function() {
		var step = jQuery("#step").val();
       jQuery('#'+step).addClass('active');
	},
	
	registerAuthenticationEvents : function() {
		var form = jQuery('form[name="step1"]');
		if (!form.length) {
			return;
		}

		var method = form.find('input[name="oauth_type"]');
		var passwordControls = form.find('[data-mailbox-auth="password"]');
		var oauthControls = form.find('[data-mailbox-auth="oauth"]');
		var oauthFields = oauthControls.find('input');
		var connectButton = oauthControls.find('#refresh_token_button');

		var updateAuthenticationFields = function() {
			var useOAuth = method.filter(':checked').val() === 'Office 365';
			passwordControls.prop('hidden', useOAuth).find('input').prop('disabled', useOAuth);
			oauthControls.prop('hidden', !useOAuth).find(':input').prop('disabled', !useOAuth);
			(useOAuth ? passwordControls : oauthControls).find('input').validationEngine('hide');
		};
		method.on('change', updateAuthenticationFields);
		updateAuthenticationFields();

		oauthFields.on('input', function() {
			jQuery(this).validationEngine('hide').removeAttr('aria-invalid');
		});

		connectButton.on('click', function() {
			var missing = oauthFields.filter(function() {
				return !this.value.trim();
			});
			if (missing.length) {
				missing.each(function() {
					jQuery(this).attr('aria-invalid', 'true').validationEngine(
						'showPrompt', jQuery.validationEngineLanguage.allRules.required.alertText, 'error'
					);
				});
				missing.first().trigger('focus');
				return;
			}

			var data = {
				module: 'Vtiger',
				parent: 'Settings',
				action: 'CreateoAuthLink',
				provider: method.filter(':checked').val(),
				type: 'mailscanner_' + form.find('#oauthId').val()
			};
			oauthFields.each(function() {
				data[this.name] = this.value;
			});

			var progressIndicator = jQuery.progressIndicator({
				position: 'html',
				blockInfo: {enabled: true}
			});
			AppConnector.request(data).then(function(response) {
				if (response && response.success && response.result) {
					window.open(response.result, '_blank', 'noopener');
				} else {
					Vtiger_Helper_Js.showPnotify({
						title: app.vtranslate('JS_MESSAGE'),
						text: response && response.error ? response.error.message : app.vtranslate('JS_FAILED_TO_SAVE'),
						type: 'error'
					});
				}
			}, function() {
				Vtiger_Helper_Js.showPnotify({
					title: app.vtranslate('JS_MESSAGE'),
					text: app.vtranslate('JS_FAILED_TO_SAVE'),
					type: 'error'
				});
			}).always(function() {
				progressIndicator.progressIndicator({mode: 'hide'});
			});
		});
	}


},
{	
	registerEvents : function() {
		Settings_MailConverter_Edit_Js.firstStep();
		Settings_MailConverter_Edit_Js.activateHeader();
		Settings_MailConverter_Edit_Js.registerAuthenticationEvents();
	}
});
