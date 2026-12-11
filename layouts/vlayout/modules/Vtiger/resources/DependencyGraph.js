/* Shared dependency network. Native HTML/SVG; independent of vendor chart implementations. */
(function (global) {
    'use strict';
    function layout(nodes, links, options) {
        options = options || {}; var width = options.nodeWidth || 240, gap = 100, spacing = 26, padding = 22;
        if (nodes.length > 5000 || links.length > 20000) { throw new Error('Graph too large'); }
        var records = new Map(), incoming = new Map(), outgoing = new Map(), neighbors = new Map(), degree = new Map(), ranks = new Map(), pairs = new Set();
        nodes.forEach(function (node) {
            if (typeof node.id !== 'string' || records.has(node.id)) { throw new Error('Invalid graph node'); }
            records.set(node.id, node); incoming.set(node.id, []); outgoing.set(node.id, []); neighbors.set(node.id, []); degree.set(node.id, 0); ranks.set(node.id, 0);
        });
        links.forEach(function (link) {
            if (!records.has(link.source) || !records.has(link.target) || link.source === link.target) { throw new Error('Invalid graph edge'); }
            var pair = JSON.stringify([link.source, link.target]); if (pairs.has(pair)) { return; } pairs.add(pair);
            outgoing.get(link.source).push(link.target); incoming.get(link.target).push(link.source); neighbors.get(link.source).push(link.target); neighbors.get(link.target).push(link.source); degree.set(link.target, degree.get(link.target) + 1);
        });
        var queue = []; nodes.forEach(function (node) { if (!degree.get(node.id)) { queue.push(node.id); } });
        for (var index = 0; index < queue.length; index++) {
            var id = queue[index]; outgoing.get(id).forEach(function (target) {
                ranks.set(target, Math.max(ranks.get(target), ranks.get(id) + 1)); degree.set(target, degree.get(target) - 1); if (!degree.get(target)) { queue.push(target); }
            });
        }
        if (queue.length !== nodes.length) { throw new Error('Cyclic graph'); }
        var visited = new Set(), positions = new Map(), offset = padding, totalWidth = 0;
        nodes.forEach(function (root) {
            if (visited.has(root.id)) { return; } var component = [], pending = [root.id]; visited.add(root.id);
            for (var i = 0; i < pending.length; i++) { var current = pending[i]; component.push(current); neighbors.get(current).forEach(function (other) { if (!visited.has(other)) { visited.add(other); pending.push(other); } }); }
            var levels = new Map(); component.forEach(function (nodeId) { var rank = ranks.get(nodeId); if (!levels.has(rank)) { levels.set(rank, []); } levels.get(rank).push(nodeId); });
            var bottom = offset;
            Array.from(levels.keys()).sort(function (a, b) { return a - b; }).forEach(function (rank) {
                var y = offset;
                levels.get(rank).forEach(function (nodeId) {
                    var node = records.get(nodeId), height = Math.max(100, Math.min(1200, Number(node.height) || 130)), predecessors = incoming.get(nodeId);
                    if (predecessors.length) { var centers = predecessors.map(function (previous) { var p = positions.get(previous); return p ? p.y + p.height / 2 : offset; }); y = Math.max(y, centers.reduce(function (a, b) { return a + b; }, 0) / centers.length - height / 2); }
                    var position = {id: nodeId, x: padding + rank * (width + gap), y: y, width: width, height: height}; positions.set(nodeId, position); y += height + spacing; bottom = Math.max(bottom, y - spacing); totalWidth = Math.max(totalWidth, position.x + width + padding);
                });
            });
            offset = bottom + 44;
        });
        return {positions: positions, width: Math.max(totalWidth, 1), height: Math.max(offset - 44 + padding, 1)};
    }
    function element(tag, className, text) { var node = document.createElement(tag); if (className) { node.className = className; } if (text != null) { node.textContent = text; } return node; }
    function svg(tag, attributes) { var node = document.createElementNS('http://www.w3.org/2000/svg', tag); Object.keys(attributes || {}).forEach(function (key) { node.setAttribute(key, attributes[key]); }); return node; }
    var instance = 0;
    function DependencyGraph(root, options) {
        this.root = root; this.options = options || {}; this.labels = this.options.labels || {}; this.scale = 1; this.autoFit = true; this.id = 'crm-dependency-arrow-' + (++instance);
        root.classList.add('crm-dependency-graph'); this.controls = element('div', 'depgraph-controls'); this.zoomOut = this.button('−', this.labels.zoomOut, this.zoom.bind(this, -0.1)); this.zoomIn = this.button('+', this.labels.zoomIn, this.zoom.bind(this, 0.1)); this.zoomValue = element('output', 'depgraph-zoom', '100 %'); this.zoomValue.setAttribute('aria-live', 'polite');
        this.fitButton = this.button(this.labels.fit || 'Fit', this.labels.fit, this.fit.bind(this)); this.controls.append(this.zoomOut, this.zoomValue, this.zoomIn, this.fitButton);
        this.empty = element('p', 'depgraph-empty', this.labels.empty); this.viewport = element('div', 'depgraph-viewport'); this.viewport.tabIndex = 0; this.viewport.setAttribute('role', 'region'); this.viewport.setAttribute('aria-label', this.labels.title || 'Dependency network'); this.bounds = element('div', 'depgraph-bounds'); this.stage = element('div', 'depgraph-stage'); this.bounds.appendChild(this.stage); this.viewport.appendChild(this.bounds); root.append(this.controls, this.empty, this.viewport);
        this.controls.hidden = this.viewport.hidden = true;
    }
    DependencyGraph.prototype.button = function (text, title, action) { var button = element('button', 'btn', text); button.type = 'button'; if (title) { button.setAttribute('aria-label', title); button.title = title; } button.addEventListener('click', action); return button; };
    DependencyGraph.prototype.zoom = function (delta) { this.autoFit = false; this.setScale(this.scale + delta); };
    DependencyGraph.prototype.setScale = function (value) {
        if (!this.size) { return; }
        var old = this.scale, middleX = (this.viewport.scrollLeft + this.viewport.clientWidth / 2) / old, middleY = (this.viewport.scrollTop + this.viewport.clientHeight / 2) / old;
        this.scale = Math.max(0.25, Math.min(2, value)); this.stage.style.transform = 'scale(' + this.scale + ')'; this.bounds.style.width = Math.ceil(this.size.width * this.scale) + 'px'; this.bounds.style.height = Math.ceil(this.size.height * this.scale) + 'px'; this.zoomValue.textContent = Math.round(this.scale * 100) + ' %'; this.viewport.scrollLeft = Math.max(0, middleX * this.scale - this.viewport.clientWidth / 2); this.viewport.scrollTop = Math.max(0, middleY * this.scale - this.viewport.clientHeight / 2);
    };
    DependencyGraph.prototype.fit = function () { if (!this.size) { return; } this.autoFit = true; this.setScale(Math.min(1, (this.viewport.clientWidth - 16) / this.size.width)); this.viewport.scrollLeft = this.viewport.scrollTop = 0; };
    DependencyGraph.prototype.resize = function () { if (this.autoFit && this.size) { this.fit(); } };
    DependencyGraph.prototype.render = function (nodes, links) {
        var self = this; this.stage.replaceChildren(); this.viewport.hidden = !nodes.length; this.empty.hidden = !!nodes.length; this.controls.hidden = !nodes.length; if (!nodes.length) { return; }
        var cards = new Map(), fragment = document.createDocumentFragment(), dimensions = [], nodeWidth = 240;
        nodes.forEach(function (node) {
            var card = element('button', 'depgraph-node' + (node.kind === 'milestone' ? ' depgraph-milestone' : '') + (node.emphasis ? ' depgraph-emphasis' : '')); card.type = 'button'; card.dataset.nodeId = node.id; card.style.width = nodeWidth + 'px'; card.title = node.title; card.appendChild(element('strong', 'depgraph-node-title', (node.kind === 'milestone' ? '◆ ' : '') + node.title));
            var body = element('div', 'depgraph-node-body'); (node.lines || []).forEach(function (line) { var row = element('div', 'depgraph-node-line'); row.append(element('span', '', line.label), element('span', '', line.value)); body.appendChild(row); }); card.appendChild(body);
            card.addEventListener('click', function () { if (self.options.onNodeSelect) { self.options.onNodeSelect(node.id); } }); cards.set(node.id, card); fragment.appendChild(card);
        });
        this.stage.appendChild(fragment); cards.forEach(function (card, id) { dimensions.push({id: id, height: card.offsetHeight}); });
        var result = layout(dimensions, links, {nodeWidth: nodeWidth}); this.size = result; this.stage.style.width = result.width + 'px'; this.stage.style.height = result.height + 'px';
        result.positions.forEach(function (position, id) { var card = cards.get(id); card.style.left = position.x + 'px'; card.style.top = position.y + 'px'; });
        var drawing = svg('svg', {class: 'depgraph-edges', width: result.width, height: result.height, 'aria-label': this.labels.links || ''}), defs = svg('defs'), marker = svg('marker', {id: this.id, viewBox: '0 0 10 10', refX: 9, refY: 5, markerWidth: 7, markerHeight: 7, orient: 'auto-start-reverse'}); marker.appendChild(svg('path', {d: 'M 0 0 L 10 5 L 0 10 z', fill: '#61778d'})); defs.appendChild(marker); drawing.appendChild(defs);
        var emphasisMarker = marker.cloneNode(true); emphasisMarker.id = this.id + '-emphasis'; emphasisMarker.firstChild.setAttribute('fill', '#bd303b'); defs.appendChild(emphasisMarker);
        links.forEach(function (link) {
            var start = result.positions.get(link.source), end = result.positions.get(link.target), x1 = start.x + start.width, y1 = start.y + start.height / 2, x2 = end.x - 3, y2 = end.y + end.height / 2, middle = (x1 + x2) / 2;
            var group = svg('g', {class: 'depgraph-edge' + (link.emphasis ? ' depgraph-edge-emphasis' : ''), 'data-link-id': link.id}), path = 'M ' + x1 + ' ' + y1 + ' H ' + middle + ' V ' + y2 + ' H ' + x2;
            var title = svg('title'); title.textContent = link.title || link.label || ''; group.append(title, svg('path', {d: path, class: 'depgraph-edge-hit'}), svg('path', {d: path, class: 'depgraph-edge-line', 'marker-end': 'url(#' + self.id + (link.emphasis ? '-emphasis' : '') + ')'}));
            if (link.label) { var bent = Math.abs(y2 - y1) > 32, label = svg('text', {x: middle + (bent ? 8 : 0), y: bent ? (y1 + y2) / 2 : y1 - 8, 'text-anchor': bent ? 'start' : 'middle', class: 'depgraph-edge-label'}); label.textContent = link.label; group.appendChild(label); }
            if (self.options.onEdgeSelect) { group.setAttribute('role', 'button'); group.setAttribute('tabindex', '0'); group.setAttribute('aria-label', link.title || link.label || self.labels.links); group.addEventListener('click', function () { self.options.onEdgeSelect(link.id); }); group.addEventListener('keydown', function (event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); self.options.onEdgeSelect(link.id); } }); }
            drawing.appendChild(group);
        });
        this.stage.prepend(drawing); if (this.autoFit) { this.fit(); } else { this.setScale(this.scale); }
    };
    DependencyGraph.layout = layout; global.BerliCRM_DependencyGraph = DependencyGraph;
    if (typeof module === 'object' && module.exports) { module.exports = DependencyGraph; }
})(typeof window !== 'undefined' ? window : globalThis);
