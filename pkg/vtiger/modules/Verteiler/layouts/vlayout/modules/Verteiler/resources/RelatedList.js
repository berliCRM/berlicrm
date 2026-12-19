/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

Vtiger_RelatedList_Js("Verteiler_RelatedList_Js",{
	
	/*
	 * function to trigger send Email
	 * @params: send email url , module name.
	 */
	triggerSendEmail : function(massActionUrl, module){
		var params = {"relatedLoad" : true};
		//To get the current module
		params['sourceModule'] = app.getModuleName();
		//to get current campaign id 
		params['sourceRecord'] = jQuery('#recordId').val();
		Vtiger_List_Js.triggerSendEmail(massActionUrl, module, params);
	}
},{
	
	loadRelatedList : function(params){
		var aDeferred = jQuery.Deferred();
		var thisInstance = this;
		this._super(params).then(function(data){
			thisInstance.registerEvents();
			var moduleName = app.getModuleName();
			var className = moduleName+"_List_Js";
			var listInstance = new window[className]();
			listInstance.registerEvents();
			aDeferred.resolve(data);
		});
		return aDeferred.promise();
	},
	
	getCompleteParams : function(){
		var params = {};
		params['view'] = "Detail";
		params['module'] = this.parentModuleName;
		params['record'] = this.getParentId(),
		params['relatedModule'] = this.relatedModulename,
		params['sortorder'] =  this.getSortOrder(),
		params['orderby'] =  this.getOrderBy(),
		params['page'] = this.getCurrentPageNum();
		params['mode'] = "showRelatedList",
		params['selectedIds'] = jQuery('#selectedIds').data('selectedIds');
		params['excludedIds'] = jQuery('#excludedIds').data('excludedIds');
		params['filter'] = jQuery('#relatedFilter').val();
		return params;
	},
	
	changeCustomFilterElementView : function() {
		var filterSelectElement = jQuery('#recordsFilter');
		if(filterSelectElement.length > 0){
			app.showSelect2ElementView(filterSelectElement);
		}
	},
    
    changeLoadVerteilerElementView : function() {
		var filterSelectElement = jQuery('#loadVerteiler');
		if(filterSelectElement.length > 0){
			app.showSelect2ElementView(filterSelectElement);
		}
	},
	/**
	 * Function to register change event for custom filter
	 */
	
	registerChangeCustomFilterEvent : function(){
		var filterSelectElement = jQuery('#recordsFilter');
		filterSelectElement.off();  // make sure it isn't attached twice after reloading list        
		filterSelectElement.change(function(e){
             var message = app.vtranslate('JS_LBL_ARE_YOU_SURE_YOU_WANT_TO_ADD_THIS_FILTER');
             Vtiger_Helper_Js.showConfirmationBox({'message' : message}).then(     
             	function() {
			var element = jQuery(e.currentTarget);
			var cvId = element.find('option:selected').data('id');
			var relatedModuleName = jQuery('.relatedModuleName').val();
			var params = {
				'sourceRecord' : jQuery('#recordId').val(),
				'relatedModule' :relatedModuleName,
				'viewId' : cvId,
				'module' : app.getModuleName(),
				'action': "RelationAjax",
				'mode' : 'addRelationsFromRelatedModuleViewId'
			}
			
			var progressIndicatorElement = jQuery.progressIndicator({
				'position' : 'html',
				'blockInfo' : {
					'enabled' : true
				}
			});
			AppConnector.request(params).then(
				function(responseData){
					progressIndicatorElement.progressIndicator({
						'mode' : 'hide'
					})
                    if(!responseData.success) {
						var params = {
							text: responseData.error.message,
							type: 'error'
						};
						Vtiger_Helper_Js.showMessage(params);
                    }
					else if(responseData.result == 0){
						var message = app.vtranslate('JS_LBL_NO_RECORDS');
						var params = {
							text: message,
							type: 'info'
						};
						Vtiger_Helper_Js.showMessage(params);
					} else {
						Vtiger_Detail_Js.reloadRelatedList();
					}
				},

				function(textStatus, errorThrown){
				}
			);
            },
           function(error, err){
                       }
       );
		});
		
	},
 
	/**
	 * Function to register change event for load verteiler
	 */
	
	registerLoadVerteilerEvent : function(){
		var filterSelectElement = jQuery('#loadVerteiler');
		filterSelectElement.off();  // make sure it isn't attached twice after reloading list        
		filterSelectElement.change(function(e){
             var message = app.vtranslate('JS_LBL_ARE_YOU_SURE_YOU_WANT_TO_ADD_THIS_VERTEILER');
             Vtiger_Helper_Js.showConfirmationBox({'message' : message}).then(     
             	function() {
			var params = {
				'sourceRecord' : jQuery('#recordId').val(),
				'verteilerId' : filterSelectElement.val(),
				'module' : app.getModuleName(),
				'action': "RelationAjax",
				'mode' : 'addRelationsFromOtherVerteiler'
			}
			
			var progressIndicatorElement = jQuery.progressIndicator({
				'position' : 'html',
				'blockInfo' : {
					'enabled' : true
				}
			});
			AppConnector.request(params).then(
				function(responseData){
					progressIndicatorElement.progressIndicator({
						'mode' : 'hide'
					})
                    if(!responseData.success) {
						var params = {
							text: responseData.error.message,
							type: 'error'
						};
						Vtiger_Helper_Js.showMessage(params);
                    }
					else if(responseData.result == 0){
						var message = app.vtranslate('JS_LBL_NO_RECORDS');
						var params = {
							text: message,
							type: 'info'
						};
						Vtiger_Helper_Js.showMessage(params);
					} else {
						Vtiger_Detail_Js.reloadRelatedList();
					}
				},

				function(textStatus, errorThrown){
				}
			);
            },
           function(error, err){
                       }
       );
		});
		
	},
    
    registerRemoveEntriesEvent : function() {
        jQuery('#removeEntries').off('click.verteilerRemoveEntries').on('click.verteilerRemoveEntries', function(event) {
            event.preventDefault();
            var entries = [];
            // collect selected entries and their respective userid
            jQuery('.listViewEntriesCheckBox:checked').each(function() {
                var row = jQuery(this).closest('tr');
                var entry = [jQuery(this).val(),row.find(".addedByUser").data("id")];
                entries.push(entry);
            });     
            if (entries.length == 0) {
                alert(app.vtranslate('JS_LBL_PLEASE_SELECT_ENTRIES'));
                return;
            }

            var message = app.vtranslate('JS_LBL_ARE_YOU_SURE_YOU_WANT_TO_REMOVE_ENTRIES');
             Vtiger_Helper_Js.showConfirmationBox({'message' : message}).then(     
             	function() {
                    var params = {};
                    params['action'] = 'RelationAjax';
                    params['mode'] = 'massDeleteRelation';
                    params['module'] = 'Verteiler';
                    params['related_module'] = 'Contacts';
                    params['src_record'] = jQuery('#recordId').val();
                    params['related_records'] = JSON.stringify(entries);
                    const progress = jQuery.progressIndicator({position: 'html', blockInfo: {enabled: true}});
                    const notifyError = description => Vtiger_Helper_Js.showMessage({
                        text: description || app.vtranslate('JS_LBL_REMOVE_ENTRIES_FAILED'),
                        type: 'error'
                    });
                    AppConnector.request(params).always(function() {
                        progress.progressIndicator({mode: 'hide'});
                    }).then(function(responseData) {
                        if (responseData?.success) {
                            Vtiger_Detail_Js.reloadRelatedList();
                        } else {
                            notifyError(responseData?.error?.message);
                        }
                    }, () => notifyError());
                });
        });
    },
	
    registerFindDuplicatesEvent : function() {
        jQuery('#findDuplicates').off('click.verteilerDuplicates').on('click.verteilerDuplicates', function(event) {
            event.preventDefault();
            AppConnector.request({
                module: 'Verteiler',
                view: 'findDuplicatesMenuAjax',
                record: jQuery('#recordId').val()
            }).then(function(html) {
                app.showModalWindow(html, function(modal) {
                    const form = modal.find('#dupForm');
                    const feedback = form.find('.duplicateFeedback');
                    const checks = form.find('input[type="checkbox"]');
                    const manual = form.find('[name=autodelete][value="0"]');
                    const buttons = form.find('[name=autodelete]');
                    const genericError = app.vtranslate('JS_DUPLICATES_FAILED');
                    const updateManual = () => manual.prop('disabled', !checks.is(':checked'));
                    const showError = message => feedback.text(message || genericError).removeClass('hide').trigger('focus');
                    checks.on('change', updateManual);

                    form.on('submit', function(submit) {
                        submit.preventDefault();
                        const button = submit.originalEvent?.submitter;
                        if (!button || button.disabled) return;

                        feedback.addClass('hide').empty();
                        const params = form.serializeFormData();
                        Object.assign(params, {module: 'Verteiler', action: 'deleteDuplicates', autodelete: button.value});
                        buttons.prop('disabled', true);
                        const spinner = jQuery('<img>', {src: app.vimage_path('loading.gif'), alt: ''})
                            .css({width: '16px', height: '16px', marginRight: '6px'}).prependTo(button);
                        form.attr('aria-busy', 'true');
                        AppConnector.request(params).then(function(response) {
                            if (response?.success) {
                                app.hideModalWindow();
                                Vtiger_Detail_Js.reloadRelatedList();
                            } else {
                                showError(response?.error?.message);
                            }
                        }, () => showError()).always(function() {
                            spinner.remove();
                            form.removeAttr('aria-busy');
                            buttons.prop('disabled', false);
                            updateManual();
                        });
                    });
                }, {width: 'min(70rem, calc(100vw - 32px))'});
            }, function() {
                Vtiger_Helper_Js.showMessage({type: 'error', text: app.vtranslate('JS_DUPLICATES_FAILED')});
            });
        });
    },

	registerEvents : function(){
		this.changeCustomFilterElementView();
		this.changeLoadVerteilerElementView();
		this.registerChangeCustomFilterEvent();
		this.registerLoadVerteilerEvent();
		this.registerRemoveEntriesEvent();
		this.registerFindDuplicatesEvent();
	}
})