/**
 * Accessible berlimap workspace: native CRM lists, stored-coordinate area searches and result navigation.
 * @file List.js
 * @package berlimap
 */
Vtiger_List_Js('berlimap_List_Js', {
    // BERLIMAP_SPATIAL_UI
    // BERLIMAP_MAP_RESULTS
    // BERLIMAP_FIT_MARKERS

    /** Initialize instance-local map/search state. */
    init: function () {
        this.area = null;
        this.center = null;
        this.locations = [];
        this.features = {};
        this.requestVersion = 0;
        this.centerVersion = 0;
        this.distanceAscending = true;
    },

    /** Translate a module message and substitute named placeholders as plain text. */
    message: function (key, values) {
        var text = app.vtranslate('JS_MAP_' + key);
        Object.keys(values || {}).forEach(function (name) { text = text.split('{' + name + '}').join(String(values[name])); });
        return text;
    },

    /** Render an accessible non-HTML status message. */
    status: function (text, kind) {
        jQuery('#berliStatus').removeClass('is-error is-warning').addClass(kind ? 'is-' + kind : '').text(text);
    },

    /** Construct the OSM map, selection layer, marker layer and safe popup handlers. */
    showMap: function () {
        var self = this;
        this.markerSource = new ol.source.Vector();
        this.vectorLayer = new ol.layer.Vector({ source: this.markerSource });
        this.areaSource = new ol.source.Vector();
        this.areaLayer = new ol.layer.Vector({
            source: this.areaSource,
            style: new ol.style.Style({ stroke: new ol.style.Stroke({ color: '#17617a', width: 2 }), fill: new ol.style.Fill({ color: 'rgba(23,97,122,0.12)' }) })
        });
        this.overlay = new ol.Overlay({ element: document.getElementById('popup'), autoPan: { animation: { duration: 200 } } });
        this.map = new ol.Map({
            target: 'map', layers: [new ol.layer.Tile({ source: new ol.source.OSM() }), this.areaLayer, this.vectorLayer],
            overlays: [this.overlay], view: new ol.View({ center: ol.proj.fromLonLat([10.45, 51.16]), zoom: 6 })
        });
        jQuery('#popup-closer').on('click.berlimap', function () { self.closePopup(); });
        this.map.on('singleclick', function (event) {
            if (self.pickCenter) { self.setCenter(ol.proj.toLonLat(event.coordinate)); return; }
            if (self.draw) { return; }
            var feature = self.map.forEachFeatureAtPixel(event.pixel, function (candidate, layer) {
                return layer === self.vectorLayer ? candidate : undefined;
            });
            if (feature) { self.openLocation(feature.get('location')); }
            else { self.closePopup(); }
        });
        this.map.on('pointermove', function (event) {
            if (self.draw || self.pickCenter) { return; }
            var hit = self.map.hasFeatureAtPixel(event.pixel, { layerFilter: function (layer) { return layer === self.vectorLayer; } });
            self.map.getTargetElement().style.cursor = hit ? 'pointer' : '';
        });
    },

    /** Close the anchored popup. */
    closePopup: function () {
        jQuery('#popup').prop('hidden', true);
        this.overlay.setPosition(undefined);
    },

    /** Register native list display and module-selection changes once. */
    registerShowButton: function () {
        var self = this;
        jQuery('#showButton').on('click.berlimap', function (event) { event.preventDefault(); self.resetArea(false); self.loadLocations(false); });
        jQuery('#modulefilter').on('change.berlimap', function () {
            ++self.requestVersion;
            self.locations = [];
            self.markerSource.clear();
            self.renderResults();
            self.closePopup();
            self.busy(false);
            jQuery('#berliFocusNote').prop('hidden', true).text('');
            self.status(self.message('LIST_CHANGED'));
        });
    },

    /** Bind area tools, address lookup, radius editing and result-list navigation. */
    registerTools: function () {
        var self = this;
        jQuery('#berliRectangle').on('click.berlimap', function () { self.selectRectangle(); });
        jQuery('#berliCircle').on('click.berlimap', function () { self.selectRadius(); });
        jQuery('#berliViewport').on('click.berlimap', function () {
            self.cancelDrawing();
            self.invalidateResults();
            self.center = null;
            self.map.updateSize();
            self.area = self.areaFromExtent(self.map.getView().calculateExtent(self.map.getSize()));
            self.drawArea();
            self.setMode('bbox');
            self.updateAreaHint(self.message('VIEWPORT_READY'));
        });
        jQuery('#berliRadius').on('input.berlimap change.berlimap', function () { if (self.center) { self.setCenter(self.center); } });
        jQuery('#berliFindCenter').on('click.berlimap', function () { self.findCenter(); });
        jQuery('#berliCenterAddress').on('keydown.berlimap', function (event) {
            if (event.key === 'Enter' || event.which === 13) { event.preventDefault(); self.findCenter(); }
        });
        jQuery('#berliSearchButton').on('click.berlimap', function () { if (self.area) { self.cancelDrawing(); self.loadLocations(true); } });
        jQuery('#berliReset').on('click.berlimap', function () { self.resetArea(true); });
        jQuery('#berliLocate').on('click.berlimap', function () { self.locate(); });
        jQuery('#berliFit').on('click.berlimap', function () { self.fitLocations(true); });
        jQuery('#berliDistanceSort').on('click.berlimap', function () {
            self.distanceAscending = !self.distanceAscending;
            self.renderResults();
        });
        jQuery('#berliResultsBody').on('click.berlimap', 'button[data-record]', function () {
            var id = jQuery(this).attr('data-record');
            var feature = self.features[id];
            if (!feature) { return; }
            self.map.getView().animate({ center: feature.getGeometry().getCoordinates(), zoom: 15, duration: 250 });
            self.openLocation(feature.get('location'));
        });
        jQuery(document).on('keydown.berlimap', function (event) {
            if (event.key === 'Escape') { self.cancelDrawing(); self.closePopup(); self.updateAreaHint(self.message(self.area ? 'AREA_READY' : 'DRAW_HINT')); }
        });
    },

    /** Stop a draw/click tool without discarding the completed search boundary. */
    cancelDrawing: function () {
        if (this.draw) { this.map.removeInteraction(this.draw); this.draw = null; }
        this.pickCenter = false;
        ++this.centerVersion;
        jQuery('#berliFindCenter').prop('disabled', false);
        jQuery('#map').removeClass('is-selecting');
    },

    /** Update selected tool styling and radius controls. */
    setMode: function (mode) {
        jQuery('#berliRectangle').attr('aria-pressed', mode === 'bbox' ? 'true' : 'false');
        jQuery('#berliCircle').attr('aria-pressed', mode === 'radius' ? 'true' : 'false');
        jQuery('#berliRadiusFields').prop('hidden', mode !== 'radius');
    },

    /** Select a rectangle by dragging or by clicking two opposite corners, without a modifier key. */
    selectRectangle: function () {
        var self = this;
        this.cancelDrawing();
        this.invalidateResults();
        this.area = null;
        this.center = null;
        this.areaSource.clear();
        this.setMode('bbox');
        this.closePopup();
        this.updateAreaHint(this.message('RECTANGLE_HINT'));
        jQuery('#map').addClass('is-selecting');
        var firstCorner = null, downCoordinate = null, downPixel = null;
        var preview = function (last) {
            var first = firstCorner || downCoordinate;
            if (!first) { return; }
            var ring = [[first[0], first[1]], [last[0], first[1]], [last[0], last[1]], [first[0], last[1]], [first[0], first[1]]];
            self.areaSource.clear();
            self.areaSource.addFeature(new ol.Feature(new ol.geom.Polygon([ring])));
        };
        this.draw = new ol.interaction.Pointer({
            handleDownEvent: function (event) {
                if (event.originalEvent.button !== 0 || event.originalEvent.isPrimary === false) { return false; }
                downCoordinate = event.coordinate.slice();
                downPixel = event.pixel.slice();
                return true;
            },
            handleDragEvent: function (event) { preview(event.coordinate); },
            handleMoveEvent: function (event) { if (firstCorner) { preview(event.coordinate); } },
            handleUpEvent: function (event) {
                if (!downCoordinate) { return false; }
                var dragged = Math.hypot(event.pixel[0] - downPixel[0], event.pixel[1] - downPixel[1]) > 3;
                if (!firstCorner && !dragged) { firstCorner = downCoordinate; return false; }
                var first = firstCorner || downCoordinate;
                var last = event.coordinate;
                var area = self.areaFromExtent([Math.min(first[0], last[0]), Math.min(first[1], last[1]), Math.max(first[0], last[0]), Math.max(first[1], last[1])]);
                self.cancelDrawing();
                if (area.south === area.north || area.west === area.east) { self.areaSource.clear(); self.updateAreaHint(self.message('RECTANGLE_HINT')); return false; }
                self.area = area;
                self.drawArea();
                self.updateAreaHint(self.message('AREA_READY'));
                return false;
            },
            stopDown: function (handled) { return handled; }
        });
        this.map.addInteraction(this.draw);
    },
    /** Select a radius centre by the next map click or an address lookup. */
    selectRadius: function () {
        this.cancelDrawing();
        this.invalidateResults();
        if (!this.area || this.area.type !== 'radius') { this.area = null; this.center = null; this.areaSource.clear(); }
        this.setMode('radius');
        this.pickCenter = true;
        this.closePopup();
        jQuery('#map').addClass('is-selecting');
        this.updateAreaHint(this.message('RADIUS_HINT'));
    },

    /** Convert a projected map extent into normalized WGS84 bounds. */
    areaFromExtent: function (extent) {
        var geographic = ol.proj.transformExtent(extent, 'EPSG:3857', 'EPSG:4326');
        var wrap = function (value) { return ((value + 180) % 360 + 360) % 360 - 180; };
        var world = geographic[2] - geographic[0] >= 360;
        return { type: 'bbox', west: world ? -180 : wrap(geographic[0]), south: Math.max(-90, geographic[1]), east: world ? 180 : wrap(geographic[2]), north: Math.min(90, geographic[3]) };
    },

    /** Apply a selected centre and validate the editable radius before enabling search. */
    setCenter: function (coordinates) {
        this.cancelDrawing();
        this.invalidateResults();
        this.center = [((Number(coordinates[0]) + 180) % 360 + 360) % 360 - 180, Number(coordinates[1])];
        var radius = Number(jQuery('#berliRadius').val());
        this.setMode('radius');
        if (!Number.isFinite(radius) || radius < 0.1 || radius > 1000) {
            this.area = null; this.areaSource.clear(); this.updateAreaHint(this.message('INVALID_RADIUS')); return;
        }
        this.area = { type: 'radius', longitude: this.center[0], latitude: this.center[1], radius: radius };
        this.drawArea();
        this.fitExtent(this.areaSource.getExtent(), 15);
        this.updateAreaHint(this.message('CENTER_READY', { latitude: this.center[1].toFixed(5), longitude: this.center[0].toFixed(5), radius: radius }));
    },

    /** Render the selected geographic rectangle or a geodesic circle and its centre. */
    drawArea: function () {
        this.areaSource.clear();
        if (!this.area) { return; }
        var geometry;
        if (this.area.type === 'radius') {
            geometry = ol.geom.Polygon.circular([this.area.longitude, this.area.latitude], this.area.radius * 1000, 128).transform('EPSG:4326', 'EPSG:3857');
            var center = new ol.Feature(new ol.geom.Point(ol.proj.fromLonLat([this.area.longitude, this.area.latitude])));
            center.setStyle(new ol.style.Style({ image: new ol.style.Circle({ radius: 5, fill: new ol.style.Fill({ color: '#17617a' }), stroke: new ol.style.Stroke({ color: '#fff', width: 2 }) }) }));
            this.areaSource.addFeature(center);
        } else {
            var east = this.area.east < this.area.west ? this.area.east + 360 : this.area.east;
            geometry = new ol.geom.Polygon([[[this.area.west, this.area.south], [east, this.area.south], [east, this.area.north], [this.area.west, this.area.north], [this.area.west, this.area.south]]]).transform('EPSG:4326', 'EPSG:3857');
        }
        this.areaSource.addFeature(new ol.Feature(geometry));
    },

    /** Update the selection instruction and available search action. */
    updateAreaHint: function (text) {
        jQuery('#berliAreaHint').text(text);
        jQuery('#berliSearchButton').prop('disabled', !this.area || !!this.loading);
    },

    /** Clear the geographic filter and optionally redisplay the native list. */
    resetArea: function (reload) {
        this.cancelDrawing();
        this.invalidateResults();
        this.area = null; this.center = null;
        this.areaSource.clear();
        this.setMode('');
        this.updateAreaHint(this.message('DRAW_HINT'));
        if (reload) { this.loadLocations(false); }
    },

    /** Resolve a search address once through the CRM adapter; discard stale responses. */
    findCenter: function () {
        var self = this;
        var address = jQuery('#berliCenterAddress').val().trim();
        if (!address) { this.status(this.message('ADDRESS_REQUIRED'), 'warning'); return; }
        var version = ++this.centerVersion;
        jQuery('#berliFindCenter').prop('disabled', true);
        this.status(this.message('FINDING_CENTER'));
        AppConnector.request({ module: 'berlimap', action: 'SpatialSearch', mode: 'center', address: address }).then(function (response) {
            if (version !== self.centerVersion) { return; }
            jQuery('#berliFindCenter').prop('disabled', false);
            if (!response.success) { self.status(self.errorText(response), 'error'); return; }
            self.setCenter([response.result.longitude, response.result.latitude]);
            if (self.area) { self.fitExtent(self.areaSource.getExtent(), 15); }
            self.status(self.message(response.result.approx ? 'CENTER_APPROX' : 'CENTER_FOUND'), response.result.approx ? 'warning' : '');
        }, function () {
            if (version !== self.centerVersion) { return; }
            jQuery('#berliFindCenter').prop('disabled', false);
            self.status(self.message('REQUEST_FAILED'), 'error');
        });
    },

    /** Use browser location only after an explicit user click. */
    locate: function () {
        var self = this;
        if (!navigator.geolocation) { this.status(this.message('LOCATION_FAILED'), 'warning'); return; }
        var version = ++this.centerVersion;
        this.status(this.message('LOCATING'));
        navigator.geolocation.getCurrentPosition(function (position) {
            if (version !== self.centerVersion) { return; }
            self.setCenter([position.coords.longitude, position.coords.latitude]);
            if (self.area) { self.fitExtent(self.areaSource.getExtent(), 15); }
            self.status(self.message('LOCATION_FOUND'));
        }, function () { if (version === self.centerVersion) { self.status(self.message('LOCATION_FAILED'), 'warning'); } }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 });
    },

    /** Discard responses and results belonging to a previous geographic selection. */
    invalidateResults: function () {
        ++this.requestVersion;
        this.locations = [];
        this.features = {};
        this.markerSource.clear();
        this.renderResults();
        this.closePopup();
        this.busy(false);
        jQuery('#berliResultScope').text('');
        jQuery('#berliFocusNote').prop('hidden', true).text('');
        this.status(this.message('AREA_CHANGED'));
    },
    /** Set request state and mark old results as pending while preventing duplicate requests. */
    busy: function (active) {
        this.loading = active;
        jQuery('#showButton').prop('disabled', active);
        jQuery('#berliSearchButton').prop('disabled', active || !this.area);
        jQuery('.berli-results').toggleClass('is-stale', active).attr('aria-busy', active ? 'true' : 'false');
    },

    /** Retrieve native list markers or search all stored coordinates in the selected authorized list. */
    loadLocations: function (spatial) {
        var self = this;
        var selected = jQuery('#modulefilter option:selected');
        var module = selected.attr('data-module');
        if (!module) { this.status(this.message('SELECT_LIST'), 'warning'); return; }
        if (spatial && !this.area) { return; }
        var version = ++this.requestVersion;
        var params = { module: 'berlimap', targetModule: module, vid: selected.val(), action: spatial ? 'SpatialSearch' : 'ListAjax', mode: spatial ? 'search' : 'getGeoData' };
        if (spatial) { params.area = JSON.stringify(this.area); }
        this.busy(true);
        this.closePopup();
        this.status(this.message(spatial ? 'SEARCHING' : 'LOADING'));
        AppConnector.request(params).then(function (response) {
            if (version !== self.requestVersion) { return; }
            self.busy(false);
            if (!response.success) { self.status(self.errorText(response), 'error'); return; }
            var result = response.result;
            self.showMapOverlay(result.locations || {});
            self.renderResults();
            var shown = self.locations.length;
            var text;
            var warning = false;
            if (spatial) {
                text = self.message('SEARCH_RESULT', { shown: shown, matched: result.matched, total: result.total });
                if (result.missing) { text += ' ' + self.message('MISSING', { count: result.missing }); warning = true; }
                if (result.truncated) { text += ' ' + self.message('TRUNCATED'); warning = true; }
            } else {
                text = self.message('LIST_RESULT', { shown: shown });
                if (result.missing || (result.errors && result.errors.length)) { text += ' ' + self.message('MISSING', { count: result.missing || result.errors.length }); warning = true; }
                if (result.limitwarning) { text += ' ' + self.message('QUOTA'); warning = true; }
            }
            self.status(text, warning ? 'warning' : '');
            jQuery('#berliResultScope').text(self.message(spatial ? 'SCOPE_AREA' : 'SCOPE_LIST'));
            if (!spatial) { self.fitLocations(false); }
        }, function () {
            if (version !== self.requestVersion) { return; }
            self.busy(false);
            self.status(self.message('REQUEST_FAILED'), 'error');
        });
    },

    /** Extract a safe public failure message from the native CRM response. */
    errorText: function (response) {
        var error = response.error || {};
        return error.message || (error.code ? app.vtranslate(error.code) : this.message('REQUEST_FAILED'));
    },

    /** Decode legacy entity-escaped labels without interpreting markup. */
    plainText: function (value) {
        return jQuery('<textarea>').html(String(value == null ? '' : value).replace(/</g, '&lt;').replace(/>/g, '&gt;')).text();
    },

    /** Replace markers using numeric WGS84 positions; construct detail links from validated record IDs. */
    showMapOverlay: function (geodata) {
        var self = this;
        jQuery('#berliFocusNote').prop('hidden', true).text('');
        this.markerSource.clear();
        this.features = {};
        this.locations = [];
        Object.keys(geodata).forEach(function (key) {
            var value = geodata[key];
            if (value.latitude === '' || value.longitude === '' || value.latitude == null || value.longitude == null) { return; }
            var longitude = Number(value.longitude), latitude = Number(value.latitude), id = Number(value.id || key);
            if (!Number.isFinite(longitude) || !Number.isFinite(latitude) || Math.abs(longitude) > 180 || Math.abs(latitude) > 90 || !Number.isInteger(id) || id < 1) { return; }
            var module = value.targetModule || jQuery('#modulefilter option:selected').attr('data-module');
            if (['Accounts', 'Contacts', 'Leads'].indexOf(module) < 0) { return; }
            var location = Object.assign({}, value, { id: id, longitude: longitude, latitude: latitude, name: value.label != null ? String(value.label) : self.plainText(value.name || '#' + id), targetURL: 'index.php?module=' + encodeURIComponent(module) + '&view=Detail&record=' + id });
            var feature = new ol.Feature({ geometry: new ol.geom.Point(ol.proj.fromLonLat([longitude, latitude])), location: location });
            var icon = /^modules\/berlimap\/icons\/[a-zA-Z0-9_-]+\.png$/.test(value.iconpath || '') ? value.iconpath : 'modules/berlimap/icons/blueIcon.png';
            feature.setStyle(new ol.style.Style({ image: new ol.style.Icon({ anchor: [0.5, 1], src: icon }) }));
            self.markerSource.addFeature(feature);
            self.features[id] = feature;
            self.locations.push(location);
        });
    },

    /** Choose a compact, clear geographic majority for the initial view while retaining all locations. */
    focusLocations: function () {
        var locations = this.locations;
        if (locations.length < 5) { return locations; }
        var median = function (values) {
            var sorted = values.slice().sort(function (a, b) { return a - b; });
            var middle = Math.floor(sorted.length / 2);
            return sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2;
        };
        // Unwrap around a circular longitude mean so a majority near the date line stays together.
        var sine = 0, cosine = 0;
        locations.forEach(function (item) { var angle = item.longitude * Math.PI / 180; sine += Math.sin(angle); cosine += Math.cos(angle); });
        var anchor = Math.atan2(sine, cosine) * 180 / Math.PI;
        var longitude = median(locations.map(function (item) { return anchor + ((item.longitude - anchor + 540) % 360) - 180; }));
        longitude = ((longitude + 540) % 360) - 180;
        var latitude = median(locations.map(function (item) { return item.latitude; }));
        var distances = locations.map(function (item) { return ol.sphere.getDistance([longitude, latitude], [item.longitude, item.latitude]); });
        var threshold = Math.max(1500000, median(distances) * 6);
        var nearby = [], furthestNearby = 0, closestRemote = Infinity;
        locations.forEach(function (item, index) {
            if (distances[index] <= threshold) { nearby.push(item); furthestNearby = Math.max(furthestNearby, distances[index]); }
            else { closestRemote = Math.min(closestRemote, distances[index]); }
        });
        if (nearby.length < locations.length && nearby.length >= Math.ceil(locations.length * 0.8)
                && closestRemote > Math.max(2500000, furthestNearby * 3)) { return nearby; }
        return locations;
    },

    /** Synchronize the physical map dimensions before calculating a camera fit. */
    fitExtent: function (extent, maxZoom) {
        this.map.updateSize();
        var size = this.map.getSize();
        if (!size || size[0] <= 0 || size[1] <= 0 || !extent.every(Number.isFinite)) { return; }
        var view = this.map.getView();
        view.cancelAnimations();
        view.fit(extent, { size: size.slice(), padding: [45, 45, 45, 45], maxZoom: maxZoom });
    },

    /** Fit the initial majority or, on explicit request, every marker without changing the result set. */
    fitLocations: function (showAll) {
        var locations = showAll ? this.locations : this.focusLocations();
        var distant = this.locations.length - locations.length;
        jQuery('#berliFocusNote').prop('hidden', !distant).text(distant ? this.message('FOCUS_NOTICE', { count: distant }) : '');
        if (!locations.length) { return; }
        var self = this;
        var coordinates = locations.map(function (item) { return self.features[item.id].getGeometry().getCoordinates(); });
        this.fitExtent(ol.extent.boundingExtent(coordinates), 16);
    },
    /** Format area/distance values using the browser's locale. */
    number: function (value, digits) {
        if (value == null || value === '' || !Number.isFinite(Number(value))) { return '–'; }
        return Number(value).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: digits });
    },

    /** Render all response values through text nodes; radius results default to nearest-first order. */
    renderResults: function () {
        var self = this;
        var rows = this.locations.slice();
        var hasDistance = rows.some(function (item) { return Number.isFinite(item.distance); });
        if (hasDistance) { rows.sort(function (a, b) { return (self.distanceAscending ? 1 : -1) * (a.distance - b.distance || a.id - b.id); }); }
        var body = jQuery('#berliResultsBody').empty();
        jQuery('#berliCount').text(rows.length);
        jQuery('#berliDistanceSort').prop('disabled', !hasDistance).closest('th').attr('aria-sort', hasDistance ? (this.distanceAscending ? 'ascending' : 'descending') : 'none');
        if (!rows.length) { body.append(jQuery('<tr>').append(jQuery('<td>').attr('colspan', 6).addClass('berli-empty').text(this.message('NO_RESULTS')))); return; }
        rows.forEach(function (item) {
            var row = jQuery('<tr>');
            row.append(jQuery('<td>').append(jQuery('<a>').attr('href', item.targetURL).text(item.name)));
            ['street', 'zip', 'city'].forEach(function (field) { row.append(jQuery('<td>').text(self.plainText(item[field] || '–'))); });
            row.append(jQuery('<td>').text(Number.isFinite(item.distance) ? self.number(item.distance, 2) + ' km' : '–'));
            row.append(jQuery('<td>').append(jQuery('<button>').attr({ type: 'button', 'data-record': item.id }).addClass('btn btn-small').text(self.message('SHOW_POSITION'))));
            body.append(row);
        });
    },

    /** Build the popup from text-only CRM values and an internal detail link. */
    openLocation: function (location) {
        var content = jQuery('#popup-content').empty();
        content.append(jQuery('<a>').attr('href', location.targetURL).text(location.name));
        if (location.city) { content.append(jQuery('<p>').text(this.plainText(location.city))); }
        if (Number.isFinite(location.distance)) { content.append(jQuery('<p>').addClass('berli-distance').text(this.message('CENTER_DISTANCE') + ': ' + this.number(location.distance, 2) + ' km')); }
        if (location.approx) { content.append(jQuery('<p>').text(this.message('APPROXIMATE'))); }
        jQuery('#popup').prop('hidden', false);
        this.overlay.setPosition(ol.proj.fromLonLat([location.longitude, location.latitude]));
    },

    /** Register once and retain automatic display when opened for an explicitly selected core module. */
    registerEvents: function () {
        if (this.berliReady) { return; }
        this.berliReady = true;
        this._super();
        this.init();
        this.showMap();
        this.registerShowButton();
        this.registerTools();
        // BERLIMAP_TARGET_MODULE
        var target = new URLSearchParams(window.location.search).get('targetModule');
        if (['Accounts', 'Contacts', 'Leads'].indexOf(target) >= 0 && jQuery('#modulefilter option:selected').attr('data-module') === target) {
            jQuery('#showButton').trigger('click');
        }
    }
});