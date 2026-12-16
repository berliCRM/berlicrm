/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

jQuery.Class("Settings_Vtiger_OutgoingServer_Js",{},{
	
	/*
	 * function to Save the Outgoing Server Details
	 */
	saveOutgoingDetails : function(form) {
		var data = form.serializeFormData() || {};
		var saveButton = form.find('button[type="submit"]');
		var progress = jQuery.progressIndicator({
			position: 'html',
			blockInfo: {enabled: true}
		});
		saveButton.prop('disabled', true);
		form.find('.errorMessage').addClass('hide');
		data.module = app.getModuleName();
		data.parent = app.getParentModuleName();
		data.action = 'OutgoingServerSaveAjax';

		function finish() {
			saveButton.prop('disabled', false);
			progress.progressIndicator({mode: 'hide'});
		}

		function showError(message) {
			form.find('#error-thrown').text(message || form.find('#smtp_save_error_label').text());
			form.find('.errorMessage').removeClass('hide');
			finish();
		}

		AppConnector.request(data).then(function (response) {
			if (response.success) {
				window.location.assign(form.data('detailUrl'));
			} else {
				showError(response.error && response.error.message);
			}
		}, function () { showError(); });

	},
	
	/*
	 * function to register the events in editView
	 */
	registerEditViewEvents : function() {
		var thisInstance = this;
		var form = jQuery('#OutgoingServerForm');
		var cancelLink = jQuery('.cancelLink', form);
		
		//register validation engine
		var params = app.validationEngineOptions;
		params.onValidationComplete = function(form, valid){
			if(valid) {
				thisInstance.saveOutgoingDetails(form);
				return valid;
			}
		}
		form.validationEngine(params);
		
		form.submit(function(e) {
			e.preventDefault();
		})
		
		//register click event for cancelLink
		cancelLink.click(function(e) {
			var OutgoingServerDetailUrl = form.data('detailUrl');
			var progressIndicatorElement = jQuery.progressIndicator({
				'position' : 'html',
				'blockInfo' : {
					'enabled' : true
				}
			});
			
			AppConnector.request({
				module: app.getModuleName(), parent: app.getParentModuleName(),
				action: 'CreateoAuthLink', type: 'smtp', mode: 'cancel'
			}).always(function () {
				window.location.assign(OutgoingServerDetailUrl);
			});
		})
	},
	
	registerButtonEvents : function() {
		var form = jQuery('#OutgoingServerForm');
		var provider = form.find('#provider');
		var button = form.find('#refresh_token_button');

		function updateFields() {
			var mode = provider.val();
			var google = mode === 'GOOGLE';
			var microsoft = mode === 'AZURE';
			var oauth = google || microsoft;
			var visible = {smtp: !mode, oauth: oauth, google: google, azure: microsoft};
			form.find('[data-auth]').each(function () {
				var row = jQuery(this);
				var show = visible[row.attr('data-auth')];
				row.toggleClass('hide', !show).find('input').prop('disabled', !show);
			});
			form.find('#smtp_server').toggleClass('hide', oauth).prop('disabled', oauth);
			form.find('#oauth_smtp_host').toggleClass('hide', !oauth)
				.text(google ? 'smtp.gmail.com:587' : 'smtp.office365.com:587');
			button.text(form.find(google ? '#oauth_google_label' : '#oauth_microsoft_label').text());
		}

		updateFields();
		provider.on('change', updateFields);
		form.find('#provider, #smtp_username, #client_id, #client_secret, #tenant_id').on('change', function () {
			form.find('#oauth_connected').addClass('hide');
		});
		button.on('click', function () {
			var data = form.serializeFormData() || {};
			delete data.server_password;
			data.module = app.getModuleName();
			data.parent = app.getParentModuleName();
			data.action = 'CreateoAuthLink';
			data.type = 'smtp';
			button.prop('disabled', true);
			var showError = function (message) {
				button.prop('disabled', false);
				form.find('#error-thrown').text(message || form.find('#oauth_link_error_label').text());
				form.find('.errorMessage').removeClass('hide');
			};
			AppConnector.request(data).then(function (response) {
				if (response.success) {
					window.location.assign(response.result);
				} else {
					showError(response.error && response.error.message);
				}
			}, function () { showError(); });
		});
	},

	registerEvents: function() {
		this.registerEditViewEvents();
		this.registerButtonEvents();
	}

});

jQuery(document).ready(function(e){
	var instance = new Settings_Vtiger_OutgoingServer_Js();
	instance.registerEvents();
})