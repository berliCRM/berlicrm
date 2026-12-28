<?php
/** Map labels and area-search messages. @package berlimap */
$languageStrings = Array (
	'berlimap' => 'Map View',
	'SINGLE_berlimap' => 'Map View',
	'Mapname' => 'Map Name',
	'Map' => 'Map View',
	'GOOGLEINAVTIVE_ERROR' => 'Unable to init the map view! The map view can not be activated because the Google module in your CRM has not been installed or is deactivated.',
	'GOOGLEKEY_ERROR' => 'A determination of the geo data is not possible with the entered Google key. Please enter a correct key or remove the key. Without a key, the number of possible geo-data inquiries is limited according to Google\'s policies per day.',
	'LBL_VIEW_MAP' => 'Show Map',
);
$jsLanguageStrings = array(
	'JS_SEARCH_GEODATA' => 'Search Geo Data',
	'JS_SEARCH_GEODATA_TXT' => 'It is now searched for geodata of your addresses. If these have to be determined, this can take a while. You can add max. 1000 of new locations on a single day.',
	'JS_GEODATA_RESULT_NUMBER' => 'Number of Data',
	'JS_GEODATA_RESULT_NUMBER_TXT1' => 'The coordinates for ',
	'JS_GEODATA_RESULT_NUMBER_TXT2' => ' data sets has been found.',
	'JS_GEODATA_MY_LOCATION' => 'My Location',
	'JS_GEODATA_NO_LOCATION'=> 'no geodata available',
	'JS_LOCALDATA_GEODATA'=> 'Get geodata of location',
	'JS_BROWSERERROR_TXT'=> 'Your browser does not provide geo data. Please use another browser.',
	'JS_LOCALDATA_INFORMATION'=> 'My coordinates',
	'Permission denied'=> 'you have switched off this Browser function',
	'Permission unavailable'=> 'the geolocation function is currently not available',
	'Permission request timeout'=> 'the geolocation function has timed out',
	'JS_GEODATA_LIMIT' => 'Google API Key',
	'JS_GEODATA_LIMIT_INFO' => 'Your CRM administrator did not specify a Google key.',
	'JS_OVER_24H_LIMIT' => 'Geo data could not be determined!',
	'JS_OVER_24H_MESSAGE1' => 'You have reached the 24h limit set by Google. Unable to get the geo data for at least ',
	'JS_OVER_24H_MESSAGE2' => ' addresses.',
);


// BERLIMAP_SPATIAL_LABELS
$languageStrings += [
    'LBL_MAP_WORKSPACE' => 'Explore locations',
    'LBL_MAP_INTRO' => 'Display CRM lists on the map and find suitable locations within your selected area.',
    'LBL_MAP_LIST' => 'Module and list',
    'LBL_MAP_SHOW_LIST' => 'Show list',
    'LBL_MAP_MY_LOCATION' => 'My location',
    'LBL_MAP_AREA_SEARCH' => 'Area search',
    'LBL_MAP_STORED_ONLY' => 'Searches stored positions in the selected list',
    'LBL_MAP_RECTANGLE' => 'Draw rectangle',
    'LBL_MAP_RADIUS' => 'Search radius',
    'LBL_MAP_VIEWPORT' => 'Use map extent',
    'LBL_MAP_RESET' => 'Reset area',
    'LBL_MAP_CENTER_ADDRESS' => 'Address for search centre',
    'LBL_MAP_ADDRESS_PLACEHOLDER' => 'e.g. Friedrich-Ebert-Straße 79, Potsdam',
    'LBL_MAP_FIND_CENTER' => 'Find centre',
    'LBL_MAP_RADIUS_KM' => 'Radius (km)',
    'LBL_MAP_DRAW_HINT' => 'Choose rectangle or radius and define your search area on the map.',
    'LBL_MAP_SEARCH' => 'Search',
    'LBL_MAP_INITIAL_HINT' => 'Select and display a CRM list or define a search area.',
    'LBL_MAP_POINT_HINT' => 'Positions are based on stored CRM addresses.',
    'LBL_MAP_FIT' => 'Show all results',
    'LBL_MAP_RESULTS' => 'Results',
    'LBL_MAP_RESULTS_PDF' => 'Route as PDF',
    'LBL_MAP_RESULTS_GPX' => 'Navigation data (GPX)',
    'LBL_MAP_EXPORT_HINT' => 'Load a list or area search before exporting.',
    'LBL_MAP_EXPORT_PROGRESS' => 'Preparing export …',
    'LBL_MAP_EXPORT_FAILED' => 'The results could not be exported. Refresh the results and try again.',
    'LBL_MAP_PDF_ADDRESS' => 'Address',
    'LBL_MAP_PDF_CENTER_DISTANCE' => 'Straight line',
    'LBL_MAP_ROUTE_ORDER' => 'Note: The stop order is based on straight-line distances between stored locations. Larger result sets use an approximation. The navigation system calculates the driving route using the road network.',
    'LBL_MAP_CENTER_DISTANCE_NOTE' => 'The table shows the straight-line distance from the centre of the selected search circle to each location.',
    'LBL_MAP_PDF_SEARCH_CENTER' => 'Search centre %1$s° latitude, %2$s° longitude · Radius %3$s km',
    'LBL_MAP_PDF_CREATED' => 'Created on %1$s at %2$s (%3$s)',
    'LBL_MAP_PDF_PAGE' => 'Page',
    'LBL_MAP_PDF_ROUTE_NOTE' => 'The stop order is based on straight-line distances. Larger result sets use an approximation. The navigation system calculates the driving route using the road network.',
    'LBL_MAP_NAME' => 'Name',
    'LBL_MAP_CITY' => 'City',
    'LBL_MAP_STREET' => 'Street',
    'LBL_MAP_ZIP' => 'Postal code',
    'LBL_MAP_DISTANCE' => 'Distance',
    'LBL_MAP_POSITION' => 'Map position',
    'LBL_MAP_CLOSE' => 'Close',
    'LBL_MAP_INVALID_AREA' => 'Please define a valid search area or a radius between 0.1 and 1,000 km.',
    'LBL_MAP_ADDRESS_REQUIRED' => 'Please enter an address for the search centre.',
    'LBL_MAP_CENTER_FAILED' => 'Unable to resolve the centre. Check the address, Google configuration and request quota.',
    'LBL_MAP_FIELD_ACCESS' => 'Area search requires read access to the coordinate or address fields.',
];
$jsLanguageStrings += [
    'JS_MAP_EXPORT_FAILED' => $languageStrings['LBL_MAP_EXPORT_FAILED'],
    'JS_MAP_LIST_CHANGED' => 'List changed. Choose Show list or Search.',
    'JS_MAP_VIEWPORT_READY' => 'The current map extent is selected. Choose Search.',
    'JS_MAP_AREA_READY' => 'Search area selected. Choose Search.',
    'JS_MAP_DRAW_HINT' => 'Choose rectangle or radius and define your search area on the map.',
    'JS_MAP_RECTANGLE_HINT' => 'Click two opposite corners or drag a rectangle. Escape cancels drawing.',
    'JS_MAP_RADIUS_HINT' => 'Click a centre on the map or resolve an address. Then set the radius and search.',
    'JS_MAP_INVALID_RADIUS' => 'Please enter a radius between 0.1 and 1,000 km.',
    'JS_MAP_CENTER_READY' => 'Centre: {latitude}, {longitude} · Radius: {radius} km. Choose Search.',
    'JS_MAP_ADDRESS_REQUIRED' => 'Please enter an address for the search centre.',
    'JS_MAP_FINDING_CENTER' => 'Resolving the centre using the existing Google geocoder …',
    'JS_MAP_CENTER_APPROX' => 'Approximate centre found. Please check the map position.',
    'JS_MAP_CENTER_FOUND' => 'Centre found. Check the radius and choose Search.',
    'JS_MAP_PERMISSION_DENIED' => 'Permission denied',
    'JS_MAP_REQUEST_FAILED' => 'The request could not be completed. Please try again.',
    'JS_MAP_LOCATION_FAILED' => 'Your location is unavailable. Use a map click or an address instead.',
    'JS_MAP_LOCATION_SECURE_CONTEXT' => 'Location access requires a secure connection (HTTPS).',
    'JS_MAP_LOCATION_DENIED' => 'The browser denied location access. You can change this in your browser’s site settings.',
    'JS_MAP_ZOOM_IN' => 'Zoom in',
    'JS_MAP_ZOOM_OUT' => 'Zoom out',
    'JS_MAP_LOCATING' => 'The browser is determining your location …',
    'JS_MAP_LOCATION_FOUND' => 'Your location is now the search centre. Check the radius and choose Search.',
    'JS_MAP_SELECT_LIST' => 'Please select an accessible CRM list first.',
    'JS_MAP_SEARCHING' => 'Searching stored positions within the selected area …',
    'JS_MAP_LOADING' => 'Loading locations from the selected list …',
    'JS_MAP_SEARCH_RESULT' => '{shown} of {matched} results in the search area · {total} visible records in the list.',
    'JS_MAP_MISSING' => '{count} list records have no valid stored position and could not be checked geographically.',
    'JS_MAP_TRUNCATED' => 'Only 500 results are displayed. Narrow the area or list further. Radius searches show the nearest results.',
    'JS_MAP_LIST_RESULT' => '{shown} locations on the map.',
    'JS_MAP_QUOTA' => 'The geocoding quota was reached. Please check your Google configuration and request limit.',
    'JS_MAP_SCOPE_AREA' => 'Selected search area · stored positions',
    'JS_MAP_SCOPE_LIST' => 'Selected CRM list',
    'JS_MAP_NO_RESULTS' => 'No results. Display a list or check the search area and list filters.',
    'JS_MAP_SHOW_POSITION' => 'Show on map',
    'JS_MAP_CENTER_DISTANCE' => 'Distance to search centre',
    'JS_MAP_APPROXIMATE' => 'Approximate position – please check.',
];

$jsLanguageStrings['JS_MAP_AREA_CHANGED'] = 'Search area changed. Complete your selection and choose Search.';

$languageStrings += [
    'LBL_MAP_LIST_LIMIT' => 'Narrow the map list to at most 500 records or use area search with stored positions.',
    'LBL_MAP_REQUEST_FAILED' => 'The map request could not be processed.',
    'LBL_MAP_INVALID_COORDINATES' => 'Please provide valid coordinates for both positions.',
];
$jsLanguageStrings['JS_MAP_FOCUS_NOTICE'] = 'The initial view is centred on the main geographic group. Distant locations: {count}. Choose Show all results to see every location.';

// Bounded SQL-backed map results for all core modules.
$jsLanguageStrings += [
    'JS_MAP_DATA_RESULT' => '{matched} of {total} stored locations in this view · {groups} map elements · {rows} detail rows.',
    'JS_MAP_DATA_GROUPS' => 'Large result sets are grouped. Zoom in or click a group to see individual locations. The table shows up to 500 matches.',
    'JS_MAP_SCOPE_VIEWPORT' => 'Current map extent · stored positions',
    'JS_MAP_LARGE_STORED_ONLY' => 'Lists with more than 500 records only use stored positions. Resolve missing coordinates through smaller CRM lists when needed.',
];

$jsLanguageStrings += [
    'JS_MAP_VISUAL_GROUPS' => 'Nearby locations are grouped by number. Click a group or zoom in to expand it.',
    'JS_MAP_GROUP_MEMBERS' => '{shown} of {total} locations at this position:',
];

$languageStrings += [
    'LBL_MAP_HEIGHT' => 'Map height',
    'LBL_MAP_HEIGHT_RESET' => 'Default height',
    'LBL_MAP_HEIGHT_HINT' => 'Drag the bottom-right edge of the map frame or use the height slider.',
    'LBL_MAP_FULLSCREEN' => 'Fullscreen',
    'LBL_MAP_FULLSCREEN_HINT' => 'Open the current map fullscreen. Return with Esc or the button.',
];
$jsLanguageStrings += [
    'JS_MAP_FULLSCREEN' => 'Fullscreen',
    'JS_MAP_EXIT_FULLSCREEN' => 'Exit fullscreen',
];
