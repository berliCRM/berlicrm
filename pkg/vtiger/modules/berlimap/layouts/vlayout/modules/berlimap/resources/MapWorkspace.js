/**
 * Accessible berlimap workspace: native CRM lists, stored-coordinate area searches and result navigation.
 * @file MapWorkspace.js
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
        this.exportSelection = null;
        this.mapLocations = [];
        this.features = {};
        this.requestVersion = 0;
        this.centerVersion = 0;
        this.mapInteractionVersion = 0;
        this.distanceAscending = true;
        this.mapDataReady = false;
        this.locationViewportActive = false;
    },

    /** Translate a module message and substitute named placeholders as plain text. */
    message: function (key, values) {
        var text = app.vtranslate('JS_MAP_' + key);
        Object.keys(values || {}).forEach(function (name) { text = text.split('{' + name + '}').join(String(values[name])); });
        return text;
    },

    /** Render an accessible non-HTML status message. */
    status: function (text, kind) {
        jQuery('#berliStatus,#berliMapStatus').removeClass('is-error is-warning').addClass(kind ? 'is-' + kind : '').text(text);
    },

    /** Observe native drag resizing, keyboard height controls and browser fullscreen transitions. */
    registerMapSize: function () {
        var self = this, frame = document.getElementById('berliMapFrame');
        jQuery('#berliMapStatus').text(jQuery('#berliStatus').text());
        jQuery('#berliMapHeight').on('input.berlimap change.berlimap', function () {
            frame.style.height = Math.max(320, Math.min(1600, Number(this.value))) + 'px';
            self.queueMapResize();
        });
        jQuery('#berliMapHeightReset').on('click.berlimap', function () { frame.style.height = ''; self.queueMapResize(); });
        jQuery('#berliFullscreen').on('click.berlimap', function () { self.toggleMapFullscreen(); });
        jQuery(document).on('fullscreenchange.berlimap webkitfullscreenchange.berlimap', function () {
            var active = document.fullscreenElement || document.webkitFullscreenElement;
            if (active === document.getElementById('berliMapCard')) { self.setMapFullscreen(true, false); }
            else if (self.mapFullscreen && !self.fullscreenFallback) { self.setMapFullscreen(false, false); }
        });
        jQuery(document).on('keydown.berlimap', function (event) {
            if (!self.mapFullscreen) { return; }
            if (event.key === 'Escape') {
                event.preventDefault(); event.stopImmediatePropagation(); self.toggleMapFullscreen();
            } else if (event.key === 'Tab') {
                var focusable = jQuery('#berliMapCard').find('button,input,select,a[href],[tabindex]').filter(':visible:not(:disabled)').filter(function () { return this.tabIndex >= 0; });
                var edge = focusable[event.shiftKey ? 0 : focusable.length - 1];
                if (document.activeElement === edge || !document.getElementById('berliMapCard').contains(document.activeElement)) {
                    event.preventDefault(); focusable[event.shiftKey ? focusable.length - 1 : 0].focus();
                }
            }
        });
        if (typeof ResizeObserver !== 'undefined') {
            this.mapResizeObserver = new ResizeObserver(function () { self.queueMapResize(); });
            this.mapResizeObserver.observe(frame);
        }
        jQuery(window).on('resize.berlimap pointerup.berlimap', function () { self.queueMapResize(); });
        this.queueMapResize();
    },

    /** Synchronize OpenLayers with physical dimensions while retaining the current centre and zoom. */
    queueMapResize: function () {
        var self = this;
        if (this.mapResizeFrame) { return; }
        this.mapResizeFrame = window.requestAnimationFrame(function () {
            self.mapResizeFrame = null;
            var view = self.map.getView(), center = view.getCenter(), resolution = view.getResolution();
            if (!center || !resolution) { return; }
            center = center.slice();
            var before = (self.map.getSize() || [0, 0]).slice();
            self.map.updateSize();
            var size = self.map.getSize();
            if (!size) { return; }
            if (!self.mapFullscreen) {
                var height = Math.round(document.getElementById('berliMapFrame').getBoundingClientRect().height);
                jQuery('#berliMapHeight').val(height).attr('aria-valuetext', height + ' px');
                jQuery('#berliMapHeightValue').text(height + ' px');
            }
            if (before[0] === size[0] && before[1] === size[1]) { return; }
            self.userMapMove = false;
            clearTimeout(self.viewportRefreshTimer);
            view.setCenter(center); view.setResolution(resolution);
            clearTimeout(self.mapResizeRefreshTimer);
            self.mapResizeRefreshTimer = setTimeout(function () { self.refreshResizedMap(); }, 250);
        });
    },

    /** Refresh bounded stored-coordinate results for an expanded viewport without refitting the camera. */
    refreshResizedMap: function () {
        if (this.loading) { this.resizeReloadPending = true; return; }
        if (!this.mapDataReady || (!this.groupedLocations && !this.locationViewportActive)) { return; }
        this.loadLocations(this.lastSpatialMode, this.areaFromExtent(this.map.getView().calculateExtent(this.map.getSize())));
    },

    /** Prefer browser fullscreen, with a browser-window fallback when the API is unavailable or denied. */
    toggleMapFullscreen: function () {
        var self = this, card = document.getElementById('berliMapCard');
        if (this.fullscreenPending) { return; }
        if (this.mapFullscreen && this.fullscreenFallback) { this.setMapFullscreen(false, true); return; }
        var active = document.fullscreenElement || document.webkitFullscreenElement;
        if (active !== card) { this.captureMapFullscreenLayout(); }
        var operation = active === card ? (document.exitFullscreen || document.webkitExitFullscreen) : (card.requestFullscreen || card.webkitRequestFullscreen);
        if (!operation) { this.setMapFullscreen(!this.mapFullscreen, true); return; }
        this.fullscreenPending = true;
        jQuery('#berliFullscreen').prop('disabled', true);
        try {
            var result = operation.call(active === card ? document : card);
            if (result && typeof result.then === 'function') {
                result.then(function () {
                    self.setMapFullscreen((document.fullscreenElement || document.webkitFullscreenElement) === card, false);
                }, function () {
                    if (active === card) { self.fullscreenPending = false; jQuery('#berliFullscreen').prop('disabled', false); }
                    else { self.setMapFullscreen(true, true); }
                });
            }
        } catch (error) {
            this.fullscreenPending = false;
            jQuery('#berliFullscreen').prop('disabled', false);
            if (active !== card) { this.setMapFullscreen(true, true); }
        }
    },

    /** Capture the normal page before the browser changes its scroll position on fullscreen entry. */
    captureMapFullscreenLayout: function () {
        this.fullscreenScroll = [window.scrollX, window.scrollY];
        this.fullscreenOverflow = [document.body.style.overflow, document.documentElement.style.overflow];
    },

    /** Enter/leave the same map surface, restoring layout, document scrolling and keyboard focus on exit. */
    setMapFullscreen: function (active, fallback) {
        var card = document.getElementById('berliMapCard');
        this.fullscreenPending = false;
        jQuery('#berliFullscreen').prop('disabled', false);
        if (!!this.mapFullscreen === active) { this.queueMapResize(); return; }
        this.mapFullscreen = active;
        if (active) {
            this.fullscreenFallback = fallback;
            if (!this.fullscreenScroll) { this.captureMapFullscreenLayout(); }
            document.body.style.overflow = 'hidden'; document.documentElement.style.overflow = 'hidden';
            if (fallback) {
                this.mapPlaceholder = document.createComment('berlimap position');
                card.parentNode.insertBefore(this.mapPlaceholder, card);
                this.mapPortal = document.createElement('div'); this.mapPortal.className = 'berlimap-page berli-map-portal';
                document.body.appendChild(this.mapPortal); this.mapPortal.appendChild(card);
            }
            card.setAttribute('role', 'dialog'); card.setAttribute('aria-modal', 'true');
        } else {
            if (this.mapPortal) {
                this.mapPlaceholder.parentNode.replaceChild(card, this.mapPlaceholder);
                this.mapPortal.parentNode.removeChild(this.mapPortal); this.mapPortal = null; this.mapPlaceholder = null;
            }
            document.body.style.overflow = this.fullscreenOverflow[0]; document.documentElement.style.overflow = this.fullscreenOverflow[1];
            card.removeAttribute('role'); card.removeAttribute('aria-modal');
            this.fullscreenFallback = false;
        }
        jQuery(card).toggleClass('is-fullscreen', active);
        jQuery('#berliMapStatus').prop('hidden', !active);
        jQuery('#berliFullscreen').attr('aria-pressed', active ? 'true' : 'false').find('span').text(this.message(active ? 'EXIT_FULLSCREEN' : 'FULLSCREEN'));
        document.getElementById('berliFullscreen').focus({preventScroll: true});
        if (!active) {
            var scroll = this.fullscreenScroll, self = this;
            this.fullscreenScroll = null;
            window.requestAnimationFrame(function () {
                if (!self.mapFullscreen) { window.scrollTo(scroll[0], scroll[1]); document.getElementById('berliFullscreen').focus({preventScroll: true}); }
            });
        }
        this.queueMapResize();
    },

    /** Construct the OSM map, selection layer, marker layer and safe popup handlers. */
    showMap: function () {
        var self = this;
        this.markerSource = new ol.source.Vector();
        this.positionSource = new ol.source.Vector();
        this.clusterSource = new ol.source.Cluster({ distance: 40, source: this.markerSource });
        this.vectorLayer = new ol.layer.Vector({ source: this.clusterSource, style: function (feature) {
            var members = feature.get('features'), location = self.renderedLocation(feature);
            return location.cluster ? self.groupStyle(location.count) : members[0].getStyle();
        }});
        this.highlightSource = new ol.source.Vector();
        this.highlightLayer = new ol.layer.Vector({ source: this.highlightSource });
        this.areaSource = new ol.source.Vector();
        this.areaLayer = new ol.layer.Vector({
            source: this.areaSource,
            style: new ol.style.Style({ stroke: new ol.style.Stroke({ color: '#17617a', width: 2 }), fill: new ol.style.Fill({ color: 'rgba(23,97,122,0.12)' }) })
        });
        this.overlay = new ol.Overlay({ element: document.getElementById('popup'), autoPan: { animation: { duration: 200 } } });
        const positionLayer = new ol.layer.Vector({ source: this.positionSource, style: new ol.style.Style({
            image: new ol.style.Circle({ radius: 7, fill: new ol.style.Fill({ color: '#1466cc' }), stroke: new ol.style.Stroke({ color: '#fff', width: 2 }) })
        }) });
        this.map = new ol.Map({
            target: 'map', layers: [new ol.layer.Tile({ source: new ol.source.OSM() }), this.areaLayer, this.vectorLayer, this.highlightLayer, positionLayer],
            controls: ol.control.defaults.defaults({ zoomOptions: {
                zoomInLabel: '+', zoomOutLabel: '−', zoomInTipLabel: this.message('ZOOM_IN'), zoomOutTipLabel: this.message('ZOOM_OUT')
            } }),
            overlays: [this.overlay], view: new ol.View({ center: ol.proj.fromLonLat([10.45, 51.16]), zoom: 6 })
        });
        this.map.on('postrender', function () {
            if (!self.loading && self.resultSummary && self.lastMapElementCount !== self.mapElementCount()) { self.updateResultStatus(); }
        });
        ['pointerdown','wheel','keydown'].forEach(function (name) {
            // OpenLayers may consume wheel events before they reach a bubbling jQuery listener.
            document.getElementById('map').addEventListener(name, function () {
                self.userMapMove = !self.draw && !self.pickCenter;
                if (self.userMapMove) {
                    ++self.mapInteractionVersion;
                    clearTimeout(self.viewportRefreshTimer);
                }
            }, true);
        });
        this.map.on('moveend', function () {
            if (!self.userMapMove || !self.mapDataReady || (!self.groupedLocations && !self.locationViewportActive)) { return; }
            self.userMapMove = false;
            clearTimeout(self.viewportRefreshTimer);
            self.viewportRefreshTimer = setTimeout(function () {
                if (!self.mapDataReady) { return; }
                self.map.updateSize();
                var viewport = self.areaFromExtent(self.map.getView().calculateExtent(self.map.getSize()));
                self.loadLocations(self.lastSpatialMode, viewport);
            }, 200);
        });
        jQuery('#popup-closer').on('click.berlimap', function () { self.closePopup(); });
        this.map.on('singleclick', function (event) {
            if (self.pickCenter) { self.setCenter(ol.proj.toLonLat(event.coordinate)); return; }
            if (self.draw) { return; }
            var feature = self.map.forEachFeatureAtPixel(event.pixel, function (candidate, layer) {
                return layer === self.vectorLayer || layer === self.highlightLayer ? candidate : undefined;
            });
            if (feature) { self.openLocation(self.renderedLocation(feature)); }
            else { self.closePopup(); }
        });
        this.map.on('pointermove', function (event) {
            if (self.draw || self.pickCenter) { return; }
            var hit = self.map.hasFeatureAtPixel(event.pixel, { layerFilter: function (layer) { return layer === self.vectorLayer || layer === self.highlightLayer; } });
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
        jQuery('#showButton').on('click.berlimap', function (event) {
            event.preventDefault();
            self.resetArea(false);
            self.loadLocations(false);
            if (event.originalEvent && !self.positionSource.getFeatures().length) {
                const requestVersion = self.requestVersion;
                const centerVersion = self.centerVersion;
                const mapInteractionVersion = self.mapInteractionVersion;
                self.requestLocation(coordinates => {
                    if (self.centerVersion !== centerVersion) return;
                    self.showOwnLocation(coordinates);
                    if (requestVersion === self.requestVersion && mapInteractionVersion === self.mapInteractionVersion
                        && !self.loading && self.resultSummary) {
                        self.fitLocations(false);
                    }
                });
            }
        });
        jQuery('#modulefilter').on('change.berlimap', function () {
            clearTimeout(self.viewportRefreshTimer);
            ++self.requestVersion;
            self.locations = [];
            self.exportSelection = null;
            self.mapLocations = [];
            self.mapDataReady = false;
            self.resultSummary = null;
            self.highlightSource.clear();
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
        jQuery('#berliFit').on('click.berlimap', function () {
            if (self.locationViewportActive) { self.loadLocations(self.lastSpatialMode, null, true); }
            else { self.fitLocations(true); }
        });
        jQuery('#berliExportButtons').on('click.berlimap', 'button[data-format]', event => self.downloadResults(event.currentTarget.dataset.format));
        jQuery('#berliDistanceSort').on('click.berlimap', function () {
            self.distanceAscending = !self.distanceAscending;
            self.renderResults();
        });
        jQuery('#berliResultsBody').on('click.berlimap', 'button[data-record]', function () {
            var id = jQuery(this).attr('data-record');
            var record = self.locations.filter(function (item) { return String(item.id) === id; })[0];
            if (!record) { return; }
            self.userMapMove = false; clearTimeout(self.viewportRefreshTimer);
            self.highlightSource.clear();
            var feature = self.addMapFeature(record, true);
            self.selectedFeature = feature;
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
        AppConnector.request({ module: 'berlimap', action: 'SpatialSearch', mode: 'center', address: address, targetModule: jQuery('#modulefilter option:selected').attr('data-module') }).then(function (response) {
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

    /** Ask the browser for the current coordinates after a user action. */
    requestLocation: function (onFound, onFailure = () => {}) {
        if (!window.isSecureContext) { onFailure('LOCATION_SECURE_CONTEXT'); return; }
        if (!navigator.geolocation) { onFailure('LOCATION_FAILED'); return; }
        navigator.geolocation.getCurrentPosition(position => {
            onFound([position.coords.longitude, position.coords.latitude]);
        }, error => {
            onFailure(error.code === 1 ? 'LOCATION_DENIED' : 'LOCATION_FAILED');
        }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 });
    },

    /** Show the current position separately from CRM records and selected search areas. */
    showOwnLocation: function (coordinates) {
        this.positionSource.clear();
        this.positionSource.addFeature(new ol.Feature(new ol.geom.Point(ol.proj.fromLonLat(coordinates))));
        jQuery('#berliOwnLocationLegend').prop('hidden', false);
    },

    /** Use the current position as the radius centre when explicitly requested. */
    locate: function () {
        const version = ++this.centerVersion;
        this.status(this.message('LOCATING'));
        this.requestLocation(coordinates => {
            if (version !== this.centerVersion) return;
            this.showOwnLocation(coordinates);
            this.setCenter(coordinates);
            this.status(this.message('LOCATION_FOUND'));
        }, reason => {
            if (version === this.centerVersion) this.status(this.message(reason), 'warning');
        });
    },

    /** Discard responses and results belonging to a previous geographic selection. */
    invalidateResults: function () {
        clearTimeout(this.viewportRefreshTimer);
        this.mapDataReady = false;
        this.locationViewportActive = false;
        ++this.requestVersion;
        this.locations = [];
        this.exportSelection = null;
        this.mapLocations = [];
        this.features = {};
        this.resultSummary = null;
        this.highlightSource.clear();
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
        jQuery('#berliStatus,#berliMapStatus').toggleClass('is-loading', active).attr('aria-busy', active ? 'true' : 'false');
        jQuery('#showButton').prop('disabled', active);
        jQuery('#berliSearchButton').prop('disabled', active || !this.area);
        jQuery('.berli-results').toggleClass('is-stale', active).attr('aria-busy', active ? 'true' : 'false');
        this.updateExportButtons();
        if (!active && this.resizeReloadPending) {
            this.resizeReloadPending = false;
            var self = this;
            setTimeout(function () { self.refreshResizedMap(); }, 0);
        }
    },

    /** Retrieve native list markers or search all stored coordinates in the selected authorized list. */
    loadLocations: function (spatial, viewport, showAll) {
        var self = this;
        var selected = jQuery('#modulefilter option:selected');
        var module = selected.attr('data-module');
        if (!module) { this.status(this.message('SELECT_LIST'), 'warning'); return; }
        if (spatial && !this.area) { return; }
        var version = ++this.requestVersion;
        var params = { module: 'berlimap', targetModule: module, vid: selected.val(), action: spatial ? 'SpatialSearch' : 'ListAjax', mode: spatial ? 'search' : 'getGeoData' };
        if (spatial) { params.area = JSON.stringify(this.area); }
        const exportSelection = {targetModule: module, vid: params.vid, area: spatial && this.area.type === 'radius' ? params.area : null};
        if (viewport) { params.viewport = JSON.stringify(viewport); }
        clearTimeout(this.viewportRefreshTimer);
        this.userMapMove = false;
        this.resultSummary = null;
        this.busy(true);
        this.closePopup();
        this.status(this.message(spatial || viewport ? 'SEARCHING' : 'LOADING'));
        AppConnector.request(params).then(function (response) {
            if (version !== self.requestVersion) { return; }
            if (!response.success) {
                self.busy(false);
                self.status(self.errorText(response), 'error');
                return;
            }
            var result = response.result;
            self.mapDataReady = result.mapData === true;
            self.groupedLocations = result.grouped === true;
            self.locationViewportActive = result.viewport === true;
            self.lastSpatialMode = spatial;
            self.showMapOverlay(result.locations || {}, result.records);
            self.exportSelection = exportSelection;
            self.resultSummary = { result: result, spatial: spatial };
            self.renderResults();
            self.busy(false);
            self.updateResultStatus();
            jQuery('#berliResultScope').text(self.message(result.viewport ? 'SCOPE_VIEWPORT' : (spatial ? 'SCOPE_AREA' : 'SCOPE_LIST')));
            if (!viewport && (!spatial || showAll)) { self.fitLocations(!!showAll); }
        }, function () {
            if (version !== self.requestVersion) { return; }
            self.busy(false);
            self.status(self.message('REQUEST_FAILED'), 'error');
        });
    },

    /** Count the rendered groups after the map has recomputed their screen-distance clusters. */
    mapElementCount: function () {
        return this.clusterSource.getFeatures().length || this.mapLocations.length;
    },


    /** Keep result counts in sync with visual clusters without changing exact record totals. */
    updateResultStatus: function () {
        if (!this.resultSummary) { return; }
        var result = this.resultSummary.result, spatial = this.resultSummary.spatial;
        var shown = this.locations.length;
        var text;
        var warning = false;
        if (result.mapData) {
            text = this.message('DATA_RESULT', {matched: this.number(result.matched, 0), total: this.number(result.globalMatched, 0), groups: this.mapElementCount(), rows: this.locations.length});
            if (result.truncated) { text += ' ' + this.message('DATA_GROUPS'); }
            if (result.missing) { text += ' ' + this.message('MISSING', {count: result.missing}); warning = true; }
            if (!spatial && result.total > 500 && result.missing) { text += ' ' + this.message('LARGE_STORED_ONLY'); }
        } else if (spatial) {
            text = this.message('SEARCH_RESULT', { shown: shown, matched: result.matched, total: result.total });
            if (result.missing) { text += ' ' + this.message('MISSING', { count: result.missing }); warning = true; }
            if (result.truncated) { text += ' ' + this.message('TRUNCATED'); warning = true; }
        } else {
            text = this.message('LIST_RESULT', { shown: shown });
            if (result.missing || (result.errors && result.errors.length)) { text += ' ' + this.message('MISSING', { count: result.missing || result.errors.length }); warning = true; }
            if (result.limitwarning) { text += ' ' + this.message('QUOTA'); warning = true; }
        }
        if (this.mapElementCount() < this.mapLocations.length && !result.truncated) { text += ' ' + this.message('VISUAL_GROUPS'); }
        this.lastMapElementCount = this.mapElementCount();
        this.status(text, warning ? 'warning' : '');
    },

    /** Extract a safe public failure message from the native CRM response. */
    errorText: function (response) {
        var error = response.error || {};
        // Older endpoints may send a PHP language key as either message or code.
        if ((error.message || error.code) === 'LBL_PERMISSION_DENIED') { return this.message('PERMISSION_DENIED'); }
        return error.message || (error.code ? app.vtranslate(error.code) : this.message('REQUEST_FAILED'));
    },

    /** Decode legacy entity-escaped labels without interpreting markup. */
    plainText: function (value) {
        return jQuery('<textarea>').html(String(value == null ? '' : value).replace(/</g, '&lt;').replace(/>/g, '&gt;')).text();
    },

    /** Normalize authorized record labels without interpreting HTML or external links. */
    normaliseLocation: function (value, key) {
        if (value.latitude === '' || value.longitude === '' || value.latitude == null || value.longitude == null) { return null; }
        var longitude = Number(value.longitude), latitude = Number(value.latitude), id = Number(value.id || key);
        var module = value.targetModule || jQuery('#modulefilter option:selected').attr('data-module');
        if (!Number.isFinite(longitude) || !Number.isFinite(latitude) || Math.abs(longitude) > 180 || Math.abs(latitude) > 90 || !Number.isInteger(id) || id < 1
                || ['Accounts', 'Contacts', 'Leads'].indexOf(module) < 0) { return null; }
        return Object.assign({}, value, {id: id, longitude: longitude, latitude: latitude,
            name: value.label != null ? String(value.label) : this.plainText(value.name || '#' + id),
            targetURL: 'index.php?module=' + encodeURIComponent(module) + '&view=Detail&record=' + id});
    },

    /** Add one bounded record/group feature; group counts replace thousands of individual markers. */
    addMapFeature: function (location, highlight) {
        var feature = new ol.Feature({geometry: new ol.geom.Point(ol.proj.fromLonLat([location.longitude, location.latitude])), location: location});
        if (location.cluster) {
            feature.setStyle(this.groupStyle(location.count));
        } else {
            var icon = /^modules\/berlimap\/icons\/[a-zA-Z0-9_-]+\.png$/.test(location.iconpath || '') ? location.iconpath : 'modules/berlimap/icons/blueIcon.png';
            feature.setStyle(new ol.style.Style({image:new ol.style.Icon({anchor:[0.5,1],src:icon})}));
        }
        if (highlight) { this.highlightSource.addFeature(feature); }
        else { this.markerSource.addFeature(feature); this.features[location.id] = feature; }
        return feature;
    },

    /** Cache numbered group styles for the current response only. */
    groupStyle: function (count) {
        this.groupStyles = this.groupStyles || {};
        if (!this.groupStyles[count]) {
            this.groupStyles[count] = new ol.style.Style({
                image: new ol.style.Circle({radius: Math.min(28, 14 + Math.log(count) / Math.log(10) * 3), fill: new ol.style.Fill({color:'#17617a'}), stroke: new ol.style.Stroke({color:'#fff',width:2})}),
                text: new ol.style.Text({text:String(count),fill:new ol.style.Fill({color:'#fff'}),font:'bold 12px Arial'})
            });
        }
        return this.groupStyles[count];
    },


    /** Resolve a visible cluster into one record or a weighted group of SQL groups and records. */
    renderedLocation: function (feature) {
        var members = feature.get('features');
        if (!members) { return feature.get('location'); }
        if (members.length === 1) { return members[0].get('location'); }
        var bounds = ol.extent.createEmpty(), count = 0, serverGroups = false;
        var locations = members.map(function (member) { return member.get('location'); });
        locations.forEach(function (item) {
            count += item.cluster ? item.count : 1;
            serverGroups = serverGroups || item.cluster === true;
            ol.extent.extend(bounds, item.cluster ? item.bounds : [item.longitude,item.latitude,item.longitude,item.latitude]);
        });
        var center = ol.proj.toLonLat(feature.getGeometry().getCoordinates());
        return { cluster: true, visualCluster: true, serverGroups: serverGroups, count: count,
            latitude: center[1], longitude: center[0], bounds: bounds, members: locations };
    },


    /** Replace a bounded marker layer and independently render at most 500 detail rows. */
    showMapOverlay: function (geodata, records) {
        var self = this;
        jQuery('#berliFocusNote').prop('hidden', true).text('');
        this.resultSummary = null; this.groupStyles = {}; this.highlightSource.clear();
        this.markerSource.clear(); this.features = {}; this.locations = []; this.mapLocations = []; this.selectedFeature = null;
        Object.keys(geodata).forEach(function (key) {
            var value = geodata[key], location;
            if (value.cluster === true) {
                if (!/^group_-?\d+_-?\d+$/.test(key) || !Number.isFinite(value.latitude) || !Number.isFinite(value.longitude)
                    || !Array.isArray(value.bounds) || value.bounds.length !== 4 || !value.bounds.every(Number.isFinite) || !(value.count > 1)) { return; }
                location = Object.assign({},value,{id:key});
            } else { location = self.normaliseLocation(value,key); }
            if (!location) { return; }
            self.addMapFeature(location); self.mapLocations.push(location);
            if (!location.cluster) { self.locations.push(location); }
        });
        if (Array.isArray(records)) {
            this.locations = records.map(function (record) { return self.normaliseLocation(record,record.id); }).filter(function (record) { return record !== null; });
        }
    },
    /** Choose the geographic majority, weighting database groups by their actual record counts. */
    focusLocations: function () {
        var locations = this.mapLocations;
        var total = locations.reduce(function (sum,item) { return sum + (item.count || 1); },0);
        if (total < 5) { return locations; }
        var median = function (values) {
            var sorted = values.map(function (value,index) { return {value:value,weight:locations[index].count || 1}; }).sort(function (a,b) { return a.value-b.value; });
            var weight = 0;
            for (var index=0; index<sorted.length; ++index) {
                weight += sorted[index].weight;
                if (weight === total/2 && index+1<sorted.length) { return (sorted[index].value+sorted[index+1].value)/2; }
                if (weight >= total/2) { return sorted[index].value; }
            }
            return sorted[sorted.length-1].value;
        };
        var sine=0,cosine=0;
        locations.forEach(function (item) { var angle=item.longitude*Math.PI/180,weight=item.count || 1;sine+=Math.sin(angle)*weight;cosine+=Math.cos(angle)*weight; });
        var anchor=Math.atan2(sine,cosine)*180/Math.PI;
        var longitude=median(locations.map(function (item) { return anchor+((item.longitude-anchor+540)%360)-180; }));
        longitude=((longitude+540)%360)-180;
        var latitude=median(locations.map(function (item) { return item.latitude; }));
        var distances=locations.map(function (item) { return ol.sphere.getDistance([longitude,latitude],[item.longitude,item.latitude]); });
        var threshold=Math.max(1500000,median(distances)*6),nearby=[],nearbyWeight=0,furthest=0,closest=Infinity;
        locations.forEach(function (item,index) { if(distances[index]<=threshold){nearby.push(item);nearbyWeight+=item.count || 1;furthest=Math.max(furthest,distances[index]);}else{closest=Math.min(closest,distances[index]);} });
        return nearby.length<locations.length && nearbyWeight>=Math.ceil(total*0.8) && closest>Math.max(2500000,furthest*3) ? nearby : locations;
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
        this.userMapMove = false;
        clearTimeout(this.viewportRefreshTimer);
        var locations = showAll ? this.mapLocations : this.focusLocations();
        var weight = function (items) { return items.reduce(function (sum,item) { return sum+(item.count || 1); },0); };
        var distant = weight(this.mapLocations)-weight(locations);
        jQuery('#berliFocusNote').prop('hidden', !distant).text(distant ? this.message('FOCUS_NOTICE', { count: distant }) : '');
        var self = this;
        var coordinates = locations.map(function (item) { return self.features[item.id].getGeometry().getCoordinates(); });
        if (!this.lastSpatialMode) {
            const position = this.positionSource.getFeatures()[0];
            if (position) coordinates.push(position.getGeometry().getCoordinates());
        }
        if (!coordinates.length) { return; }
        var extent = ol.extent.boundingExtent(coordinates);
        locations.forEach(function (item) { if (item.cluster) { ol.extent.extend(extent,ol.proj.transformExtent(item.bounds,'EPSG:4326','EPSG:3857')); } });
        this.fitExtent(extent,16);
    },
    /** Format area/distance values using the browser's locale. */
    number: function (value, digits) {
        if (value == null || value === '' || !Number.isFinite(Number(value))) { return '–'; }
        return Number(value).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: digits });
    },

    /** Share the current result order between the table and export. */
    resultRows: function () {
        const rows = this.locations.slice();
        if (rows.some(item => Number.isFinite(item.distance))) {
            const direction = this.distanceAscending ? 1 : -1;
            rows.sort((a, b) => direction * (a.distance - b.distance || a.id - b.id));
        }
        return rows;
    },

    updateExportButtons: function () {
        const hasResults = this.locations.length > 0;
        jQuery('#berliExportButtons button').prop('disabled', !hasResults || !!this.loading || !!this.exportingResults);
        jQuery('#berliExportHint').prop('hidden', hasResults || !!this.loading);
        jQuery('#berliExportProgress').prop('hidden', !this.exportingResults);
    },

    /** Export the visible rows in route order after server-side permission checks. */
    downloadResults: async function (format) {
        if (!this.exportSelection || !this.locations.length || this.loading || this.exportingResults) return;
        const {targetModule, vid, area} = this.exportSelection;
        const params = new URLSearchParams({
            module: 'berlimap', action: 'ExportResults', format,
            targetModule, vid,
            recordIds: JSON.stringify(this.resultRows().map(row => row.id)),
            [csrfMagicName]: csrfMagicToken
        });
        if (area) { params.set('area', area); }
        this.exportingResults = true;
        this.updateExportButtons();
        try {
            const response = await fetch('index.php', {method: 'POST', credentials: 'same-origin', body: params});
            const mimeType = format === 'gpx' ? 'application/gpx+xml' : 'application/pdf';
            if (!response.ok || !response.headers.get('Content-Type')?.startsWith(mimeType)) {
                throw new Error(this.message('EXPORT_FAILED'));
            }
            const url = URL.createObjectURL(await response.blob());
            const download = document.createElement('a');
            download.href = url;
            download.download = 'karten-trefferliste.' + format;
            document.body.append(download);
            download.click();
            download.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 60000);
        } catch {
            Vtiger_Helper_Js.showPnotify({text: this.message('EXPORT_FAILED'), type: 'error'});
        } finally {
            this.exportingResults = false;
            this.updateExportButtons();
        }
    },

    /** Render all response values through text nodes; radius results default to nearest-first order. */
    renderResults: function () {
        var self = this;
        var rows = this.resultRows();
        var hasDistance = rows.some(function (item) { return Number.isFinite(item.distance); });
        this.updateExportButtons();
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
        if (location.cluster) {
            this.closePopup(); this.userMapMove = false; clearTimeout(this.viewportRefreshTimer);
            var view = this.map.getView(), zoom = view.getZoom();
            var identical = location.bounds[0] === location.bounds[2] && location.bounds[1] === location.bounds[3];
            if ((identical && zoom >= 18) || zoom >= view.getMaxZoom()) {
                var members = location.visualCluster && !location.serverGroups ? location.members : this.locations.filter(function (item) {
                    return item.longitude >= location.bounds[0] && item.longitude <= location.bounds[2] && item.latitude >= location.bounds[1] && item.latitude <= location.bounds[3];
                });
                if (members.length) { this.openGroupMembers(location, members); return; }
            }
            this.fitExtent(ol.proj.transformExtent(location.bounds,'EPSG:4326','EPSG:3857'),Math.min(view.getMaxZoom(),Math.max(18,zoom+2)));
            // Client-only groups already contain every record and need no extra request.
            if (location.visualCluster && !location.serverGroups) { return; }
            var viewport = this.areaFromExtent(view.calculateExtent(this.map.getSize()));
            this.loadLocations(this.lastSpatialMode, viewport);
            return;
        }
        var content = jQuery('#popup-content').empty();
        content.append(jQuery('<a>').attr('href', location.targetURL).text(location.name));
        if (location.city) { content.append(jQuery('<p>').text(this.plainText(location.city))); }
        if (Number.isFinite(location.distance)) { content.append(jQuery('<p>').addClass('berli-distance').text(this.message('CENTER_DISTANCE') + ': ' + this.number(location.distance, 2) + ' km')); }
        if (location.approx) { content.append(jQuery('<p>').text(this.message('APPROXIMATE'))); }
        jQuery('#popup').prop('hidden', false);
        this.overlay.setPosition(ol.proj.fromLonLat([location.longitude, location.latitude]));
    },

    /** Offer individually accessible records when several locations share the same position. */
    openGroupMembers: function (group, members) {
        var content = jQuery('#popup-content').empty();
        content.append(jQuery('<p>').text(this.message('GROUP_MEMBERS', {shown: members.length, total: group.count})));
        var list = jQuery('<ul>').addClass('berli-cluster-members');
        members.slice().sort(function (a,b) { return a.id-b.id; }).forEach(function (member) {
            list.append(jQuery('<li>').append(jQuery('<a>').attr('href',member.targetURL).text(member.name)));
        });
        content.append(list);
        jQuery('#popup').prop('hidden',false);
        this.overlay.setPosition(ol.proj.fromLonLat([group.longitude,group.latitude]));
    },


    /** Register once and retain automatic display when opened for an explicitly selected core module. */
    registerEvents: function () {
        if (this.berliReady) { return; }
        this.berliReady = true;
        this._super();
        this.init();
        const menu = document.getElementById('nav-inner');
        if (menu) {
            document.getElementById('berlimapApp').style.setProperty('--berli-menu-background', getComputedStyle(menu).backgroundColor);
        }
        this.showMap();
        this.registerMapSize();
        this.registerShowButton();
        this.registerTools();
        // BERLIMAP_TARGET_MODULE
        var target = new URLSearchParams(window.location.search).get('targetModule');
        if (['Accounts', 'Contacts', 'Leads'].indexOf(target) >= 0 && jQuery('#modulefilter option:selected').attr('data-module') === target) {
            jQuery('#showButton').trigger('click');
        }
    }
});
