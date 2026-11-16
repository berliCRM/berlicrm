/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/
jQuery.Class('Settings_Menu_Editor_Js', {}, {
    menuEditorContainer: false,
    menuListSelectElement: false,
    menuEditorForm: false,

    /** Return the settings container. */
    getContainer: function () {
        if (this.menuEditorContainer === false) {
            this.menuEditorContainer = jQuery('#menuEditorContainer');
        }
        return this.menuEditorContainer;
    },

    /** Return the native module selector. */
    getMenuListSelectElement: function () {
        if (this.menuListSelectElement === false) {
            this.menuListSelectElement = this.getContainer().find('#menuListSelectElement');
        }
        return this.menuListSelectElement;
    },

    /** Return the form itself so submit validation attaches to the correct node. */
    getForm: function () {
        if (this.menuEditorForm === false) {
            this.menuEditorForm = this.getContainer().find('#menuEditor');
        }
        return this.menuEditorForm;
    },

    /** Read a choice's module ID independently of its translated caption. */
    getChoiceModuleId: function (choice) {
        var data = jQuery(choice).data('select2-data');
        return data && data.id !== undefined && data.id !== null ? String(data.id) : null;
    },

    /** Sort only module chips; Select2's hidden-input sort API does not support selects. */
    makeMenuItemsListSortable: function () {
        var thisInstance = this;
        var select2Element = app.getSelect2ElementFromSelect(this.getMenuListSelectElement());
        select2Element.find('ul.select2-choices').sortable({
            items: '> li.select2-search-choice',
            containment: 'parent',
            update: function () { thisInstance.showSaveButton(); }
        });
    },

    /** Restore the configured chip order using module IDs, including duplicate captions. */
    arrangeSelectChoicesInOrder: function () {
        var thisInstance = this;
        var select2Element = app.getSelect2ElementFromSelect(this.getMenuListSelectElement());
        var choicesContainer = select2Element.find('ul.select2-choices');
        var choicesById = {};
        choicesContainer.find('li.select2-search-choice').each(function () {
            var id = thisInstance.getChoiceModuleId(this);
            if (id !== null) { choicesById[id] = jQuery(this); }
        });
        var selectedOrder = JSON.parse(this.getForm().find('input[name="topMenuIdsList"]').val() || '[]');
        for (var index = selectedOrder.length - 1; index >= 0; index--) {
            var choice = choicesById[String(selectedOrder[index])];
            if (choice) { choicesContainer.prepend(choice); }
        }
    },

    /** Serialize chip order by ID, retaining any selected option missing from the widget DOM. */
    getSelectedColumns: function () {
        var thisInstance = this;
        var selectElement = this.getMenuListSelectElement();
        var selectedIds = selectElement.val() || [];
        var selected = {}, seen = {}, result = {}, position = 1;
        jQuery.each(selectedIds, function (index, id) { selected[String(id)] = true; });
        var select2Element = app.getSelect2ElementFromSelect(selectElement);
        select2Element.find('li.select2-search-choice').each(function () {
            var id = thisInstance.getChoiceModuleId(this);
            if (id !== null && selected[id] && !seen[id]) {
                result[position++] = id;
                seen[id] = true;
            }
        });
        jQuery.each(selectedIds, function (index, id) {
            id = String(id);
            if (!seen[id]) {
                result[position++] = id;
                seen[id] = true;
            }
        });
        return result;
    },

    /** Reveal the save button after selection or order changes. */
    showSaveButton: function () {
        this.getContainer().find('[name="saveMenusList"]').removeClass('hide');
    },

    /** Initialize the current Select2 widget before binding events and form submission. */
    registerEvents: function () {
        var thisInstance = this;
        var selectElement = this.getMenuListSelectElement();
        app.showSelect2ElementView(selectElement, {dropdownCss: {'z-index': 0}});
        var select2Element = app.getSelect2ElementFromSelect(selectElement);
        selectElement.on('change', function () {
            select2Element.validationEngine('hide');
            thisInstance.showSaveButton();
        });
        this.arrangeSelectChoicesInOrder();
        this.makeMenuItemsListSortable();
        var params = app.getvalidationEngineOptions(true);
        params.onValidationComplete = function (form, valid) {
            if (!valid) { return false; }
            thisInstance.getForm().find('input[name="selectedModulesList"]').val(
                JSON.stringify(thisInstance.getSelectedColumns())
            );
            jQuery.progressIndicator({position: 'html', blockInfo: {enabled: true}});
            return true;
        };
        this.getForm().validationEngine(params);
    }
});

jQuery(document).ready(function () {
    var menuEditor = new Settings_Menu_Editor_Js();
    menuEditor.registerEvents();
});
