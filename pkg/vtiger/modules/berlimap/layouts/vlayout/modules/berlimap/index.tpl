{*<!--/************************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/-->*}
{*
/**
 * Responsive map workspace with list selection, geographic search tools and accessible results.
 * @package berlimap
 */
*}
{strip}
<div class="berlimap-page" id="berlimapApp">
    <header class="berli-heading"><div><h2>{vtranslate('LBL_MAP_WORKSPACE', $MODULE)}</h2><p>{vtranslate('LBL_MAP_INTRO', $MODULE)}</p></div></header>
    <section class="berli-toolbar" aria-label="{vtranslate('LBL_MAP_LIST', $MODULE)}">
        <div class="berli-list-control"><label id="berliListLabel" for="modulefilter">{vtranslate('LBL_MAP_LIST', $MODULE)}</label>
        <select id="modulefilter" aria-labelledby="berliListLabel">
				{foreach key=GROUP_LABEL item=GROUP_CUSTOM_VIEWS from=$CUSTOMVIEWSBYMODULE}
					<optgroup label="{vtranslate($GROUP_LABEL)}">
						{foreach item="CUSTOM_VIEW" from=$GROUP_CUSTOM_VIEWS}
							<option  data-editurl="{$CUSTOM_VIEW->getEditUrl()}" data-module="{$GROUP_LABEL}" data-public="{$CUSTOM_VIEW->isPublic() && $CURRENT_USER_MODEL->isAdminUser()}" id="filterOptionId_{$CUSTOM_VIEW->get('cvid')}" value="{$CUSTOM_VIEW->get('cvid')}" data-id="{$CUSTOM_VIEW->get('cvid')}" {if $VIEWID neq '' && $VIEWID neq '0'  && $VIEWID == $CUSTOM_VIEW->getId()} selected="selected" {elseif ($VIEWID == '' or $VIEWID == '0')&& $CUSTOM_VIEW->isDefault() eq 'true'} selected="selected" {/if} class="filterOptionId_{$CUSTOM_VIEW->get('cvid')}">{if $CUSTOM_VIEW->get('viewname') eq 'All'}{vtranslate($CUSTOM_VIEW->get('viewname'), $MODULE)} {else}{vtranslate($CUSTOM_VIEW->get('viewname'), $MODULE)}{/if}{if $CUSTOM_VIEW->get('viewname') neq 'All'} [ {$CUSTOM_VIEW->getOwnerName()} ]  {/if}</option>
						{/foreach}
					</optgroup>
				{/foreach}
			</select>
        </div>
        <button type="button" class="btn btn-primary berli-show-list" id="showButton"><i class="icon-map-marker" aria-hidden="true"></i> {vtranslate('LBL_MAP_SHOW_LIST', $MODULE)}</button>
        <button type="button" class="btn" id="berliLocate"><i class="icon-screenshot" aria-hidden="true"></i> {vtranslate('LBL_MAP_MY_LOCATION', $MODULE)}</button>
    </section>
    <section class="berli-search" aria-labelledby="berliSearchTitle">
        <div class="berli-section-heading"><h3 id="berliSearchTitle">{vtranslate('LBL_MAP_AREA_SEARCH', $MODULE)}</h3><span>{vtranslate('LBL_MAP_STORED_ONLY', $MODULE)}</span></div>
        <div class="berli-tools" role="group" aria-label="{vtranslate('LBL_MAP_AREA_SEARCH', $MODULE)}">
            <button type="button" class="btn" id="berliRectangle" aria-pressed="false"><i class="icon-crop" aria-hidden="true"></i> {vtranslate('LBL_MAP_RECTANGLE', $MODULE)}</button>
            <button type="button" class="btn" id="berliCircle" aria-pressed="false"><i class="icon-bullseye" aria-hidden="true"></i> {vtranslate('LBL_MAP_RADIUS', $MODULE)}</button>
            <button type="button" class="btn" id="berliViewport">{vtranslate('LBL_MAP_VIEWPORT', $MODULE)}</button>
            <button type="button" class="btn berli-reset" id="berliReset">{vtranslate('LBL_MAP_RESET', $MODULE)}</button>
        </div>
        <div class="berli-radius-fields" id="berliRadiusFields" hidden>
            <div class="berli-address"><label for="berliCenterAddress">{vtranslate('LBL_MAP_CENTER_ADDRESS', $MODULE)}</label><div class="berli-input-action"><input type="text" id="berliCenterAddress" maxlength="250" placeholder="{vtranslate('LBL_MAP_ADDRESS_PLACEHOLDER', $MODULE)}"><button type="button" class="btn" id="berliFindCenter">{vtranslate('LBL_MAP_FIND_CENTER', $MODULE)}</button></div></div>
            <div><label for="berliRadius">{vtranslate('LBL_MAP_RADIUS_KM', $MODULE)}</label><input id="berliRadius" type="number" min="0.1" max="1000" step="0.1" value="10"></div>
        </div>
        <div class="berli-search-footer"><p id="berliAreaHint" aria-live="polite">{vtranslate('LBL_MAP_DRAW_HINT', $MODULE)}</p><button type="button" class="btn btn-primary" id="berliSearchButton" disabled>{vtranslate('LBL_MAP_SEARCH', $MODULE)}</button></div>
    </section>
    <div id="berliStatus" class="berli-status" role="status" aria-live="polite">{vtranslate('LBL_MAP_INITIAL_HINT', $MODULE)}</div>
    <section class="berli-map-card" id="berliMapCard" aria-label="{vtranslate('LBL_MAP_WORKSPACE', $MODULE)}">
        <div class="berli-map-controls">
            <div class="berli-map-size"><label for="berliMapHeight">{vtranslate('LBL_MAP_HEIGHT', $MODULE)}</label><input id="berliMapHeight" type="range" min="320" max="1600" step="10" value="560"><output id="berliMapHeightValue" for="berliMapHeight">560 px</output><button type="button" class="btn btn-small" id="berliMapHeightReset">{vtranslate('LBL_MAP_HEIGHT_RESET', $MODULE)}</button></div>
            <button type="button" class="btn" id="berliFullscreen" aria-controls="berliMapCard" aria-pressed="false" title="{vtranslate('LBL_MAP_FULLSCREEN_HINT', $MODULE)}"><i class="icon-fullscreen" aria-hidden="true"></i> <span>{vtranslate('LBL_MAP_FULLSCREEN', $MODULE)}</span></button>
        </div>
        <div id="berliMapStatus" class="berli-status berli-map-status" role="status" aria-live="polite" hidden></div>
        <div id="berliMapFrame" class="berli-map-frame" title="{vtranslate('LBL_MAP_HEIGHT_HINT', $MODULE)}"><div id="map" class="berli-map" tabindex="0" aria-label="{vtranslate('LBL_MAP_WORKSPACE', $MODULE)}"></div></div>
        <div class="berli-map-caption"><div class="berli-map-legend"><span><i class="berli-dot" aria-hidden="true"></i> {vtranslate('LBL_MAP_POINT_HINT', $MODULE)}</span><span id="berliOwnLocationLegend" class="berli-own-location" hidden><i class="berli-dot" aria-hidden="true"></i> {vtranslate('LBL_MAP_MY_LOCATION', $MODULE)}</span><span id="berliFocusNote" class="berli-focus-note" hidden role="status"></span></div><button type="button" class="btn btn-small" id="berliFit">{vtranslate('LBL_MAP_FIT', $MODULE)}</button></div>
    </section>
    <section class="berli-results" aria-labelledby="berliResultsTitle">
        <div class="berli-section-heading"><h3 id="berliResultsTitle">{vtranslate('LBL_MAP_RESULTS', $MODULE)} <span class="berli-count" id="berliCount">0</span></h3><div class="berli-results-actions">
            <span id="berliResultScope"></span>
            <span id="berliExportButtons">
                <button type="button" class="btn btn-small" data-format="pdf" disabled>
                    <i class="icon-file" aria-hidden="true"></i> {vtranslate('LBL_MAP_RESULTS_PDF', $MODULE)}
                </button>
                <button type="button" class="btn btn-small" data-format="gpx" disabled>
                    <i class="icon-globe" aria-hidden="true"></i> {vtranslate('LBL_MAP_RESULTS_GPX', $MODULE)}
                </button>
            </span>
            <small id="berliExportHint">{vtranslate('LBL_MAP_EXPORT_HINT', $MODULE)}</small>
            <small id="berliExportProgress" role="status" hidden>{vtranslate('LBL_MAP_EXPORT_PROGRESS', $MODULE)}</small>
        </div></div>
        <div class="berli-table-scroll"><table class="table table-striped"><thead><tr>
            <th scope="col">{vtranslate('LBL_MAP_NAME', $MODULE)}</th><th scope="col">{vtranslate('LBL_MAP_STREET', $MODULE)}</th><th scope="col">{vtranslate('LBL_MAP_ZIP', $MODULE)}</th><th scope="col">{vtranslate('LBL_MAP_CITY', $MODULE)}</th><th scope="col"><button type="button" class="berli-sort" id="berliDistanceSort">{vtranslate('LBL_MAP_DISTANCE', $MODULE)} <span aria-hidden="true">↕</span></button></th><th scope="col">{vtranslate('LBL_MAP_POSITION', $MODULE)}</th>
        </tr></thead><tbody id="berliResultsBody"><tr><td colspan="6" class="berli-empty">{vtranslate('LBL_MAP_INITIAL_HINT', $MODULE)}</td></tr></tbody></table></div>
    </section>
    <div id="popup" class="berli-popup" hidden><button type="button" id="popup-closer" class="berli-popup-closer" aria-label="{vtranslate('LBL_MAP_CLOSE', $MODULE)}">×</button><div id="popup-content"></div></div>
</div>
{/strip}
