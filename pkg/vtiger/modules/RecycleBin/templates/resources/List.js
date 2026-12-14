/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

Vtiger_List_Js('RecycleBin_List_Js', {
    runAction:function(mode,selected,confirmation,useExclusions) {
        var list=Vtiger_List_Js.getInstance();
        Vtiger_Helper_Js.showConfirmationBox({message:app.vtranslate(confirmation)}).then(function() {
            var params=jQuery.extend({},list.getDefaultParams(),{module:'RecycleBin',action:'RecycleBinAjax',mode:mode});
            delete params.view;
            if (selected!==undefined) { params.selected_ids=selected; params.excluded_ids=useExclusions?list.readExcludedIds(true):'[]'; }
            var progress=jQuery.progressIndicator({position:'html',blockInfo:{enabled:true}});
            AppConnector.request(params).then(function(data) {
                progress.progressIndicator({mode:'hide'}); list.recycleBinActionPostOperations(data);
            },function() { progress.progressIndicator({mode:'hide'}); list.searchError(app.vtranslate('JS_RB_REQUEST_FAILED')); });
        });
    },
    emptyRecycleBin:function(url) { this.runAction('emptyRecycleBin',undefined,'JS_MSG_EMPTY_RB_CONFIRMATION'); },
    deleteRecords:function(url) {
        var list=Vtiger_List_Js.getInstance();
        if (list.checkListRecordSelected()===true) { list.noRecordSelectedAlert(); return; }
        this.runAction('deleteRecords',list.readSelectedIds(true),'LBL_MASS_DELETE_CONFIRMATION',true);
    },
    restoreRecords:function(url) {
        var list=Vtiger_List_Js.getInstance();
        if (list.checkListRecordSelected()===true) { list.noRecordSelectedAlert(); return; }
        this.runAction('restoreRecords',list.readSelectedIds(true),'JS_LBL_RESTORE_RECORDS_CONFIRMATION',true);
    },
    deleteRecord:function(id) { this.runAction('deleteRecords',JSON.stringify([id]),'LBL_DELETE_CONFIRMATION'); },
    restoreRecord:function(id) { this.runAction('restoreRecords',JSON.stringify([id]),'JS_LBL_RESTORE_RECORD_CONFIRMATION'); }
}, {
    getCurrentCvId:function() { return jQuery('#customFilter').val(); },
    searchFilters:function() {
        var data=jQuery('#rb-search').attr('data-rb-filters');
        return data ? JSON.parse(data) : {rb_query:'',rb_from:'',rb_to:'',rb_actor:''};
    },
    getDefaultParams:function() {
        return jQuery.extend({module:'RecycleBin',parent:app.getParentModuleName(),page:jQuery('#pageNumber').val()||1,
            view:'List',orderby:jQuery('#orderBy').val()||'',sortorder:jQuery('#sortOrder').val()||'DESC',sourceModule:jQuery('#customFilter').val()},this.searchFilters());
    },
    getPageJumpParams:function() { return jQuery.extend({},this.getDefaultParams(),{view:'ListAjax',mode:'getPageCount'}); },
    getRecordsCount:function() {
        var deferred=jQuery.Deferred(),cached=jQuery('#recordsCount').val();
        if (cached!=='' && cached!==undefined) { deferred.resolve(cached); return deferred.promise(); }
        AppConnector.request(jQuery.extend({},this.getDefaultParams(),{view:'ListAjax',mode:'getRecordsCount'})).then(function(data) {
            if (typeof data==='string') { data=JSON.parse(data); }
            if (!data.success) { deferred.reject(data); return; }
            jQuery('#recordsCount').val(data.result.count); deferred.resolve(data.result.count);
        },function(error) { deferred.reject(error); });
        return deferred.promise();
    },
    ListViewPostOperation:function() { jQuery('.clearRecycleBin').prop('disabled',parseInt(jQuery('#deletedRecordsTotalCount').val(),10)!==1); },
    clearSearchSelection:function() {
        this.writeSelectedIds([]); this.writeExcludedIds([]);
        jQuery('#recordsCount').val(''); jQuery('#totalPageCount').text('');
        jQuery('#selectAllMsgDiv,#deSelectAllMsgDiv').hide();
    },
    searchError:function(message) { jQuery('#rb-search .rb-search-error').prop('hidden',false).text(message); },
    applySearch:function(reset) {
        var form=jQuery('#rb-search'),filters={rb_query:'',rb_from:'',rb_to:'',rb_actor:''},self=this;
        if (!reset) { jQuery.each(filters,function(key) { filters[key]=form.find('[name="'+key+'"]').val()||''; }); }
        if (filters.rb_from && filters.rb_to && filters.rb_from>filters.rb_to) { this.searchError(app.vtranslate('JS_RB_INVALID_DATES')); return; }
        form.attr('data-rb-filters',JSON.stringify(filters));
        if (reset) { form.find('input,select').val(''); }
        this.clearSearchSelection(); form.find('.rb-search-error').prop('hidden',true);
        this.getListViewRecords({page:1}).then(function() { self.ListViewPostOperation(); self.updatePagination(); },function() { self.searchError(app.vtranslate('JS_RB_REQUEST_FAILED')); });
    },
    recycleBinActionPostOperations:function(data) {
        if (!data || !data.success) { this.searchError(data&&data.error?data.error.message:app.vtranslate('JS_RB_REQUEST_FAILED')); return; }
        this.clearSearchSelection();
        var self=this;
        this.getListViewRecords({page:1}).then(function() { self.ListViewPostOperation(); self.updatePagination(); },function() { self.searchError(app.vtranslate('JS_RB_REQUEST_FAILED')); });
    },
    registerChangeCustomFilterEvent:function() {
        var self=this;
        jQuery('#customFilter').on('change',function() { self.applySearch(false); });
    },
    registerDeleteRecordClickEvent:function() {
        this.getListViewContentContainer().on('click','.deleteRecordButton',function(event) { event.stopPropagation(); RecycleBin_List_Js.deleteRecord(jQuery(this).closest('tr').data('id')); });
    },
    registerRestoreRecordClickEvent:function() {
        this.getListViewContentContainer().on('click','.restoreRecordButton',function(event) { event.stopPropagation(); RecycleBin_List_Js.restoreRecord(jQuery(this).closest('tr').data('id')); });
    },
    registerEvents:function() {
        this._super(); this.registerRestoreRecordClickEvent();
        var self=this,container=this.getListViewContentContainer();
        container.on('submit','#rb-search',function(event) { event.preventDefault(); self.applySearch(false); });
        container.on('click','.rb-search-reset',function() { self.applySearch(true); });
        this.ListViewPostOperation();
    }
});
