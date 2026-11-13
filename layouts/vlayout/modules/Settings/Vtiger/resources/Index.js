/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

jQuery.Class("Settings_Vtiger_Index_Js",{

	showMessage : function(customParams){
		var params = {};
		params.animation = "show";
		params.type = 'info';
		params.title = app.vtranslate('JS_MESSAGE');

		if(typeof customParams != 'undefined') {
			var params = jQuery.extend(params,customParams);
		}
		Vtiger_Helper_Js.showPnotify(params);
	}
},{

	/** Bind shortcut-card removal without navigating to the card's destination. */
	registerDeleteShortCutEvent : function(shortCutBlock) {
		var thisInstance = this;
		shortCutBlock = shortCutBlock || jQuery('#settingsShortCutsContainer');
		shortCutBlock.off('click.settingsShortcut', '.unpin').on('click.settingsShortcut', '.unpin', function(e) {
			e.preventDefault();
			e.stopPropagation();
			var button = jQuery(e.currentTarget);
			thisInstance.updateShortcut(button.data('id'), button.closest('.moduleBlock').data('actionurl'), false);
		});
	},

	/** Bind sidebar pins on every settings page; repeated registration remains safe. */
	registerPinUnpinShortCutEvent : function() {
		var thisInstance = this;
		jQuery('#settingsQuickWidgetContainer').off('click.settingsShortcut', '.pinUnpinShortCut')
			.on('click.settingsShortcut', '.pinUnpinShortCut', function(e) {
				e.preventDefault();
				e.stopPropagation();
				var icon = jQuery(e.currentTarget);
				thisInstance.updateShortcut(icon.data('id'), icon.closest('.menuItem').data('actionurl'), icon.data('action') === 'pin');
			});
	},

	/** Persist a pin change, then synchronize the sidebar and optional shortcut grid. */
	updateShortcut : function(fieldId, actionUrl, pinned) {
		var thisInstance = this;
		var icon = jQuery('#' + fieldId + '_menuItem');
		var card = jQuery('#shortcut_' + fieldId);
		var lock = icon.length ? icon : card;
		if (!actionUrl || lock.data('shortcutPending')) {
			return;
		}
		lock.data('shortcutPending', true);
		var progress = jQuery.progressIndicator({'blockInfo': {'enabled': true}});
		var finish = function() {
			lock.removeData('shortcutPending');
			progress.progressIndicator({'mode': 'hide'});
		};
		var failed = function() {
			Settings_Vtiger_Index_Js.showMessage({
				type: 'error', title: app.vtranslate('JS_ERROR'), text: app.vtranslate('JS_FAILED_TO_SAVE')
			});
		};
		AppConnector.request(actionUrl + '&pin=' + (pinned ? 'true' : 'false')).then(function(data) {
			if (!data || data.success !== true || !data.result || data.result.SUCCESS !== 'OK') {
				failed();
				finish();
				return;
			}
			var action = pinned ? 'unpin' : 'pin';
			icon.attr('src', icon.data(action + 'imageurl')).attr('title', icon.data(action + 'title'))
				.attr('data-action', action).data('action', action);
			if (!pinned) {
				card.remove();
			}
			Settings_Vtiger_Index_Js.showMessage({text: app.vtranslate(pinned ? 'JS_SUCCESSFULLY_PINNED' : 'JS_SUCCESSFULLY_UNPINNED')});
			if (jQuery('#settingsShortCutsContainer').length) {
				thisInstance.registerReAlign().always(finish);
			} else {
				finish();
			}
		}, function() {
			failed();
			finish();
		});
	},

	registerSettingsShortcutClickEvent : function() {
		jQuery('#settingsShortCutsContainer').on('click','.moduleBlock',function(e){
			var url = jQuery(e.currentTarget).data('url');
			window.location.href = url;
		});
	},

	registerSettingShortCutAlignmentEvent : function() {
		jQuery('#settingsShortCutsContainer').find('.moduleBlock').removeClass('marginLeftZero');
		jQuery('#settingsShortCutsContainer').find('.moduleBlock:nth-child(3n+1)').addClass('marginLeftZero');
	},

	registerWidgetsEvents : function() {
		var widgets = jQuery('div.widgetContainer');
		widgets.on({
			shown: function(e) {
				var widgetContainer = jQuery(e.currentTarget);
				var quickWidgetHeader = widgetContainer.closest('.quickWidget').find('.quickWidgetHeader');
				var imageEle = quickWidgetHeader.find('.imageElement')
				var imagePath = imageEle.data('downimage');
				imageEle.attr('src',imagePath);
			},
			hidden: function(e) {
				var widgetContainer = jQuery(e.currentTarget);
				var quickWidgetHeader = widgetContainer.closest('.quickWidget').find('.quickWidgetHeader');
				var imageEle = quickWidgetHeader.find('.imageElement')
				var imagePath = imageEle.data('rightimage');
				imageEle.attr('src',imagePath);
			}
		});
	},

	registerAddShortcutDragDropEvent : function() {
		var thisInstance = this;

		jQuery( ".menuItemLabel" ).draggable({
			appendTo: "body",
			helper: "clone"
		});
		jQuery( "#settingsShortCutsContainer" ).droppable({
			activeClass: "ui-state-default",
			hoverClass: "ui-state-hover",
			accept: ".menuItemLabel",
			drop: function( event, ui ) {
				var actionElement = ui.draggable.closest('.menuItem').find('.pinUnpinShortCut');
				var pinStatus = actionElement.data('action');
				if(pinStatus == 'unpin') {
					var params = {
						title : app.vtranslate('JS_MESSAGE'),
						text: app.vtranslate('JS_SHORTCUT_ALREADY_ADDED'),
						animation: 'show',
						type: 'info'
					};
					Vtiger_Helper_Js.showPnotify(params);
				} else {
					ui.draggable.closest('.menuItem').find('.pinUnpinShortCut').trigger('click');
					thisInstance.registerSettingShortCutAlignmentEvent();
				}
			}
		});
	},
        
	/** Reload the complete grid so empty and partially filled rows are handled alike. */
	registerReAlign : function() {
		var thisInstance = this;
		return AppConnector.request({
			mode: 'realignSettingsShortCutBlock', module: 'Vtiger', parent: 'Settings', view: 'IndexAjax'
		}).pipe(function(data) {
			if (typeof data !== 'string') {
				return jQuery.Deferred().reject().promise();
			}
			jQuery('#settingsShortCutsContainer').html(data);
			thisInstance.registerSettingShortCutAlignmentEvent();
		}).fail(function() {
			Settings_Vtiger_Index_Js.showMessage({type: 'error', text: app.vtranslate('JS_ERROR')});
		});
	},

	registerEvents: function() {
		this.registerSettingsShortcutClickEvent();
		this.registerDeleteShortCutEvent();
		this.registerWidgetsEvents();
		this.registerPinUnpinShortCutEvent();
		this.registerAddShortcutDragDropEvent();
		this.registerSettingShortCutAlignmentEvent();
	}

});
// The sidebar also appears on settings pages with their own page controller.
jQuery(function() {
	if (jQuery('#settingsQuickWidgetContainer').length) {
		new Settings_Vtiger_Index_Js().registerPinUnpinShortCutEvent();
	}
});
