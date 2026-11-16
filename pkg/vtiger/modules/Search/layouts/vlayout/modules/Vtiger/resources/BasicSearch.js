/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/


jQuery.Class('Vtiger_BasicSearch_Js',{},{
	//stores the module that need to be searched
	searchModule : false,

	//stores the module that need to be searched which is selected by the user
	currentSearchModule : false,

	/**
	 * Function to get the search module
	 */
	getSearchModule : function() {
		if(this.searchModule === false) {
			//default gives current module
			var module = app.getModuleName();
			if(typeof this.getCurrentSearchModule() != 'undefined') {
				module = this.getCurrentSearchModule();
			}

			this.setSearchModule(module);
		}
		return this.searchModule;
	},

	/**
	 * Function to set the search module
	 */
	setSearchModule : function(moduleName) {
		this.searchModule = moduleName;
		return this;
	},

	/**
	 * Function to get the user selected search module
	 */
	getCurrentSearchModule : function() {
		if(this.currentSearchModule === false) {
			this.currentSearchModule = jQuery('#basicSearchModulesList').val();
		}
		return this.currentSearchModule;
	},

	/**
	 * Function which will perform the search
	 */
	_search : function(params) {
		var aDeferred = jQuery.Deferred();

		if(typeof params == 'undefined') {
			params = {};
		}

		params.view = 'BasicAjax';
		params.mode = 'showSearchResults';

		if(typeof params.module == 'undefined') {
			params.module = app.getModuleName();
            //if you are in Settings then module should be Vtiger for normal text search
            if(app.getParentModuleName().length > 0) {
                params.module = 'Vtiger';
            }
		}

		AppConnector.request(params).then(
			function(data){
				aDeferred.resolve(data);
			},

			function(error,err){
				aDeferred.reject(error);
			}
		);
		return aDeferred.promise();
	},

	/**
	 * Helper function whicn invokes search
	 */
	search : function(value) {
		var searchModule = this.getCurrentSearchModule();
		var params = {};
		params.value = value;
		if(typeof searchModule != 'undefined') {
			params.searchModule = searchModule;
		}

		return this._search(params);
	},

	/**
	 * Show search results below the header input using the existing scrollable content height.
	 * @param {string} data Rendered search results.
	 * @return {Object} Deferred resolved with the modal container after positioning.
	 */
	showSearchResults : function(data){
		var aDeferred = jQuery.Deferred();
		var postLoad = function(data) {
			var blockMsg = jQuery(data).closest('.blockMsg');
			var contents = jQuery(data).find('.contents');
			app.showScrollBar(contents);
			blockMsg.position({
				my: "left top",
				at: "left bottom",
				of: "#globalSearchValue",
				offset: "0 4",
				collision: "fit none"
			});
			aDeferred.resolve(data);
		}
		var params = {};
		params.data = data ;
		params.cb = postLoad;
		params.css = {'width':'23%','text-align':'left'};
		//not showing overlay
		params.overlayCss = {'opacity':'0.2'};
		app.showModalWindow(params);
        jQuery(".globalSearchResults a").on("click",function(e) {
            jQuery(this).css("background-color","#eeeeee");
        });
		return aDeferred.promise();
	}

});

/* Keep the clear control available in both search fields without submitting a search. */
(function ($) {
    $(function () {
        $('.global-search-clear-input').each(function () {
            var input = $(this), button = input.siblings('.global-search-clear');
            // Reserve room for the control while retaining the field's current outer width.
            var width = input.outerWidth(), height = input.outerHeight();
            input.css({'box-sizing': 'border-box', width: width + 'px', height: height + 'px', 'padding-right': '28px'});
            function refresh() { button.toggle(input.val() !== ''); }
            input.on('input change keyup', refresh);
            button.on('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                input.val('').trigger('input').focus();
            });
            refresh();
        });

        var moduleSelect = $('#basicSearchModulesList');
        /** Size the native selector and Chosen control using the widest translated label. */
        function fitModuleSelect() {
            if (!moduleSelect.length) { return; }
            var container = $('#basicSearchModulesList_chzn');
            var caption = container.length ? container.find('.chzn-single span') : moduleSelect;
            var measure = $('<span>').css({position:'absolute',left:'-10000px',visibility:'hidden',
                'white-space':'pre','font-family':caption.css('font-family'),'font-size':caption.css('font-size'),
                'font-weight':caption.css('font-weight'),'font-style':caption.css('font-style'),
                'letter-spacing':caption.css('letter-spacing')}).appendTo('body');
            var widest = 0;
            moduleSelect.find('option').each(function () {
                widest = Math.max(widest,measure.text($(this).text()).outerWidth());
            });
            measure.remove();
            // Reserve space for the arrow, item padding and a vertical scrollbar.
            var width = Math.max(150,Math.ceil(widest)+50);
            moduleSelect.css('width',width+'px');
            container.css('width',width+'px');
        }
        moduleSelect.off('.globalSearchModules').on('liszt:ready.globalSearchModules liszt:updated.globalSearchModules liszt:showing_dropdown.globalSearchModules change.globalSearchModules',fitModuleSelect);
        $(window).off('resize.globalSearchModules').on('resize.globalSearchModules',fitModuleSelect);
        fitModuleSelect();
        if (document.fonts && document.fonts.ready) { document.fonts.ready.then(fitModuleSelect); }
    });
}(jQuery));
