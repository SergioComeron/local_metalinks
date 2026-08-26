// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * SVG graph of course meta-link enrolments.
 *
 * @module     local_metalinks/graph
 * @copyright  2026, Sergio Comerón <info@sergiocomeron.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SVGNS = 'http://www.w3.org/2000/svg';
const NODE_W = 176;
const NODE_H = 54;
const LAYER_GAP = 240;
const NODE_GAP = 82;
const COMP_GAP = 96;
const ISSUE_PRIORITY = [
    'cycle',
    'broken',
    'crossyear',
    'duplicate',
    'longchain',
    'sourcevisible',
    'disabled',
];
const ARROW_COLOURS = {
    ok: '#2f5d50',
    cycle: '#b42318',
    crossyear: '#b54708',
    duplicate: '#6941c6',
    broken: '#667085',
    disabled: '#98a2b3',
    longchain: '#026aa2',
    sourcevisible: '#0e7c66',
};

/**
 * Boot the graph from the JSON payload embedded in the page.
 */
export const init = () => {
    bindConfirms();
    const holder = document.getElementById('local-metalinks-data');
    const mount = document.getElementById('local-metalinks-graph');
    if (!holder || !mount) {
        return;
    }
    let payload;
    try {
        payload = JSON.parse(holder.textContent);
    } catch (error) {
        return;
    }
    if (!payload.nodes || !payload.nodes.length) {
        return;
    }
    renderGraph(mount, payload);
};

/**
 * Ask before enabling or disabling a meta instance.
 */
const bindConfirms = () => {
    document.querySelectorAll('.local-metalinks-actions a[data-confirm]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const message = link.getAttribute('data-confirm');
            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
};

/**
 * Draw the graph and wire interaction.
 *
 * @param {HTMLElement} mount Graph container.
 * @param {Object} payload Nodes, edges and strings.
 */
const renderGraph = (mount, payload) => {
    const positions = layout(payload.nodes, payload.edges);
    const svg = document.createElementNS(SVGNS, 'svg');
    const defs = document.createElementNS(SVGNS, 'defs');
    Object.keys(ARROW_COLOURS).forEach((key) => {
        defs.appendChild(arrowMarker('ml-arrow-' + key, ARROW_COLOURS[key]));
    });
    svg.appendChild(defs);

    const viewport = document.createElementNS(SVGNS, 'g');
    const edgeLayer = document.createElementNS(SVGNS, 'g');
    const nodeLayer = document.createElementNS(SVGNS, 'g');
    viewport.appendChild(edgeLayer);
    viewport.appendChild(nodeLayer);
    svg.appendChild(viewport);
    mount.innerHTML = '';
    mount.appendChild(svg);

    const nodeEls = new Map();
    const edgeEls = [];

    payload.edges.forEach((edge) => {
        const from = positions.get(edge.from);
        const to = positions.get(edge.to);
        if (!from || !to) {
            return;
        }
        const path = document.createElementNS(SVGNS, 'path');
        const issue = primaryIssue(edge.issues);
        const klass = issue ? 'local-metalinks-edge local-metalinks-edge--' + issue
            : 'local-metalinks-edge';
        path.setAttribute('class', klass);
        path.setAttribute('d', edgePath(from, to));
        path.dataset.from = String(edge.from);
        path.dataset.to = String(edge.to);
        path.dataset.enrolid = String(edge.id);
        edgeLayer.appendChild(path);
        edgeEls.push(path);
    });

    payload.nodes.forEach((node) => {
        const pos = positions.get(node.id);
        if (!pos) {
            return;
        }
        const group = buildNode(node, pos);
        nodeLayer.appendChild(group);
        nodeEls.set(node.id, group);
        group.addEventListener('click', (event) => {
            event.stopPropagation();
            selectCourse(node.id, payload, nodeEls, edgeEls);
        });
    });

    const bounds = boundingBox(positions);
    const view = {
        x: bounds.minX - 40,
        y: bounds.minY - 40,
        w: bounds.width + 80,
        h: bounds.height + 80,
        scale: 1,
    };
    applyView(svg, viewport, view);
    bindPanZoom(mount, svg, viewport, view);
    svg.addEventListener('click', () => clearSelection(nodeEls, edgeEls));

    const zoomIn = document.querySelector('[data-metalinks="zoom-in"]');
    if (zoomIn) {
        zoomIn.addEventListener('click', () => {
            zoomAt(svg, viewport, view, 1.2);
        });
    }
    const zoomOut = document.querySelector('[data-metalinks="zoom-out"]');
    if (zoomOut) {
        zoomOut.addEventListener('click', () => {
            zoomAt(svg, viewport, view, 1 / 1.2);
        });
    }
    const fit = document.querySelector('[data-metalinks="fit"]');
    if (fit) {
        fit.addEventListener('click', () => {
            view.scale = 1;
            applyView(svg, viewport, view);
            clearSelection(nodeEls, edgeEls);
        });
    }
};

/**
 * Layered layout, one connected component under the next.
 *
 * @param {Array} nodes Graph nodes.
 * @param {Array} edges Graph edges.
 * @return {Map} Course id to {x, y, node}.
 */
const layout = (nodes, edges) => {
    const byId = new Map(nodes.map((node) => [node.id, node]));
    const outgoing = new Map();
    const incoming = new Map();
    const undirected = new Map();
    nodes.forEach((node) => {
        outgoing.set(node.id, []);
        incoming.set(node.id, []);
        undirected.set(node.id, []);
    });
    edges.forEach((edge) => {
        if (!byId.has(edge.from) || !byId.has(edge.to)) {
            return;
        }
        outgoing.get(edge.from).push(edge.to);
        incoming.get(edge.to).push(edge.from);
        undirected.get(edge.from).push(edge.to);
        undirected.get(edge.to).push(edge.from);
    });

    const comps = connectedComponents(nodes.map((node) => node.id), undirected);
    const positions = new Map();
    let offsetY = 0;

    comps.forEach((comp) => {
        const layers = assignLayers(comp, outgoing, incoming);
        const buckets = new Map();
        comp.forEach((id) => {
            const index = layers.get(id) || 0;
            if (!buckets.has(index)) {
                buckets.set(index, []);
            }
            buckets.get(index).push(id);
        });
        const layerIndexes = Array.from(buckets.keys()).sort((a, b) => a - b);
        let maxHeight = NODE_H;
        layerIndexes.forEach((index) => {
            const bucket = buckets.get(index);
            bucket.forEach((id, row) => {
                const x = index * LAYER_GAP;
                const y = offsetY + row * NODE_GAP;
                positions.set(id, {x, y, node: byId.get(id)});
                maxHeight = Math.max(maxHeight, y - offsetY + NODE_H);
            });
        });
        offsetY += maxHeight + COMP_GAP;
    });

    return positions;
};

/**
 * Undirected connected components.
 *
 * @param {number[]} ids Course ids.
 * @param {Map} undirected Adjacency.
 * @return {Array} List of id arrays.
 */
const connectedComponents = (ids, undirected) => {
    const seen = new Set();
    const comps = [];
    ids.forEach((id) => {
        if (seen.has(id)) {
            return;
        }
        const stack = [id];
        const comp = [];
        seen.add(id);
        while (stack.length) {
            const current = stack.pop();
            comp.push(current);
            (undirected.get(current) || []).forEach((next) => {
                if (!seen.has(next)) {
                    seen.add(next);
                    stack.push(next);
                }
            });
        }
        comps.push(comp);
    });
    return comps;
};

/**
 * Place sources on the left and follow outgoing edges.
 *
 * @param {number[]} comp Component ids.
 * @param {Map} outgoing Directed adjacency.
 * @param {Map} incoming Reverse adjacency.
 * @return {Map} id to layer index.
 */
const assignLayers = (comp, outgoing, incoming) => {
    const inSet = new Set(comp);
    const sources = comp.filter((id) => {
        const inbound = (incoming.get(id) || []).filter((other) => inSet.has(other));
        return inbound.length === 0;
    });
    const start = sources.length ? sources : [comp[0]];
    const layer = new Map();
    const queue = [];
    start.forEach((id) => {
        layer.set(id, 0);
        queue.push(id);
    });
    while (queue.length) {
        const current = queue.shift();
        (outgoing.get(current) || []).forEach((next) => {
            if (!inSet.has(next)) {
                return;
            }
            const candidate = (layer.get(current) || 0) + 1;
            if (candidate > comp.length) {
                return;
            }
            if (!layer.has(next) || layer.get(next) < candidate) {
                layer.set(next, candidate);
                queue.push(next);
            }
        });
    }
    comp.forEach((id) => {
        if (!layer.has(id)) {
            layer.set(id, 0);
        }
    });
    return layer;
};

/**
 * Cubic path from the right of the origin to the left of the destination.
 *
 * @param {Object} from Origin position.
 * @param {Object} to Destination position.
 * @return {string}
 */
const edgePath = (from, to) => {
    const x1 = from.x + NODE_W;
    const y1 = from.y + NODE_H / 2;
    const x2 = to.x;
    const y2 = to.y + NODE_H / 2;
    const dx = Math.max(48, Math.abs(x2 - x1) / 2);
    return `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
};

/**
 * SVG node group.
 *
 * @param {Object} node Course node.
 * @param {Object} pos Layout position.
 * @return {SVGGElement}
 */
const buildNode = (node, pos) => {
    const group = document.createElementNS(SVGNS, 'g');
    const issue = primaryIssue(node.issues);
    const classes = ['local-metalinks-node'];
    if (issue) {
        classes.push('local-metalinks-node--issue');
        classes.push('local-metalinks-node--' + issue);
    }
    if (!node.visible && !node.missing) {
        classes.push('local-metalinks-node--hidden');
    }
    if (node.missing) {
        classes.push('local-metalinks-node--missing');
    }
    group.setAttribute('class', classes.join(' '));
    group.setAttribute('transform', `translate(${pos.x},${pos.y})`);
    group.dataset.id = String(node.id);

    const rect = document.createElementNS(SVGNS, 'rect');
    rect.setAttribute('class', 'local-metalinks-node__box');
    rect.setAttribute('width', String(NODE_W));
    rect.setAttribute('height', String(NODE_H));
    rect.setAttribute('rx', '10');
    if (issue) {
        rect.setAttribute('stroke', ARROW_COLOURS[issue] || ARROW_COLOURS.cycle);
    }
    group.appendChild(rect);

    const label = document.createElementNS(SVGNS, 'text');
    label.setAttribute('class', 'local-metalinks-node__label');
    label.setAttribute('x', '12');
    label.setAttribute('y', '22');
    label.textContent = truncate(node.label || '', 22);
    group.appendChild(label);

    const sub = document.createElementNS(SVGNS, 'text');
    sub.setAttribute('class', 'local-metalinks-node__sub');
    sub.setAttribute('x', '12');
    sub.setAttribute('y', '40');
    const bits = [];
    if (node.year) {
        bits.push(node.year);
    }
    if (node.role === 'source') {
        bits.push('→');
    } else if (node.role === 'dest') {
        bits.push('←');
    } else if (node.role === 'both') {
        bits.push('↔');
    }
    sub.textContent = bits.join('  ');
    group.appendChild(sub);

    return group;
};

/**
 * Arrow marker for a given issue colour.
 *
 * @param {string} id Marker id.
 * @param {string} colour Fill colour.
 * @return {SVGMarkerElement}
 */
const arrowMarker = (id, colour) => {
    const marker = document.createElementNS(SVGNS, 'marker');
    marker.setAttribute('id', id);
    marker.setAttribute('viewBox', '0 0 10 10');
    marker.setAttribute('refX', '9');
    marker.setAttribute('refY', '5');
    marker.setAttribute('markerWidth', '7');
    marker.setAttribute('markerHeight', '7');
    marker.setAttribute('orient', 'auto-start-reverse');
    const path = document.createElementNS(SVGNS, 'path');
    path.setAttribute('d', 'M 0 0 L 10 5 L 0 10 z');
    path.setAttribute('fill', colour);
    marker.appendChild(path);
    return marker;
};

/**
 * Highest-severity issue on a node or edge.
 *
 * @param {string[]} issues Issue identifiers.
 * @return {string} Empty when there is no issue.
 */
const primaryIssue = (issues) => {
    if (!issues || !issues.length) {
        return '';
    }
    for (let i = 0; i < ISSUE_PRIORITY.length; i++) {
        if (issues.indexOf(ISSUE_PRIORITY[i]) !== -1) {
            return ISSUE_PRIORITY[i];
        }
    }
    return issues[0];
};

/**
 * Bounding box of laid-out nodes.
 *
 * @param {Map} positions Layout map.
 * @return {Object}
 */
const boundingBox = (positions) => {
    let minX = 0;
    let minY = 0;
    let maxX = NODE_W;
    let maxY = NODE_H;
    let first = true;
    positions.forEach((pos) => {
        if (first) {
            minX = pos.x;
            minY = pos.y;
            maxX = pos.x + NODE_W;
            maxY = pos.y + NODE_H;
            first = false;
            return;
        }
        minX = Math.min(minX, pos.x);
        minY = Math.min(minY, pos.y);
        maxX = Math.max(maxX, pos.x + NODE_W);
        maxY = Math.max(maxY, pos.y + NODE_H);
    });
    return {minX, minY, width: Math.max(400, maxX - minX), height: Math.max(240, maxY - minY)};
};

/**
 * Apply viewBox from the current pan/zoom state.
 *
 * @param {SVGSVGElement} svg Root svg.
 * @param {SVGGElement} viewport Transformed group.
 * @param {Object} view View state.
 */
const applyView = (svg, viewport, view) => {
    svg.setAttribute('viewBox', `${view.x} ${view.y} ${view.w / view.scale} ${view.h / view.scale}`);
    viewport.setAttribute('transform', '');
};

/**
 * Mouse wheel zoom and drag pan.
 *
 * @param {HTMLElement} mount Container.
 * @param {SVGSVGElement} svg Root svg.
 * @param {SVGGElement} viewport Transformed group.
 * @param {Object} view View state.
 */
const bindPanZoom = (mount, svg, viewport, view) => {
    let dragging = false;
    let lastX = 0;
    let lastY = 0;

    svg.addEventListener('wheel', (event) => {
        event.preventDefault();
        const factor = event.deltaY < 0 ? 1.12 : 1 / 1.12;
        zoomAt(svg, viewport, view, factor);
    }, {passive: false});

    svg.addEventListener('mousedown', (event) => {
        dragging = true;
        lastX = event.clientX;
        lastY = event.clientY;
        mount.classList.add('is-dragging');
    });
    window.addEventListener('mouseup', () => {
        dragging = false;
        mount.classList.remove('is-dragging');
    });
    window.addEventListener('mousemove', (event) => {
        if (!dragging) {
            return;
        }
        const rect = svg.getBoundingClientRect();
        const dx = (event.clientX - lastX) * (view.w / view.scale) / rect.width;
        const dy = (event.clientY - lastY) * (view.h / view.scale) / rect.height;
        view.x -= dx;
        view.y -= dy;
        lastX = event.clientX;
        lastY = event.clientY;
        applyView(svg, viewport, view);
    });
};

/**
 * Zoom keeping the current centre.
 *
 * @param {SVGSVGElement} svg Root svg.
 * @param {SVGGElement} viewport Transformed group.
 * @param {Object} view View state.
 * @param {number} factor Scale multiplier.
 */
const zoomAt = (svg, viewport, view, factor) => {
    const next = Math.min(4, Math.max(0.4, view.scale * factor));
    view.scale = next;
    applyView(svg, viewport, view);
};

/**
 * Highlight a course and its immediate links.
 *
 * @param {number} courseid Course id.
 * @param {Object} payload Graph payload.
 * @param {Map} nodeEls Node elements.
 * @param {Array} edgeEls Edge elements.
 */
const selectCourse = (courseid, payload, nodeEls, edgeEls) => {
    const related = new Set([courseid]);
    payload.edges.forEach((edge) => {
        if (edge.from === courseid || edge.to === courseid) {
            related.add(edge.from);
            related.add(edge.to);
        }
    });
    nodeEls.forEach((el, id) => {
        el.classList.toggle('local-metalinks-node--dim', !related.has(id));
        el.classList.toggle('local-metalinks-node--active', id === courseid);
    });
    edgeEls.forEach((el) => {
        const from = Number(el.dataset.from);
        const to = Number(el.dataset.to);
        const hot = from === courseid || to === courseid;
        el.classList.toggle('local-metalinks-edge--dim', !hot);
    });

    document.querySelectorAll('#local-metalinks-table tbody tr').forEach((row) => {
        const match = Number(row.dataset.sourceid) === courseid || Number(row.dataset.destid) === courseid;
        row.classList.toggle('local-metalinks-row--active', match);
    });

    const node = payload.nodes.find((item) => item.id === courseid);
    const detail = document.getElementById('local-metalinks-detail');
    const wrap = document.querySelector('.local-metalinks-graphwrap');
    if (wrap) {
        wrap.classList.add('is-open');
    }
    if (detail && node) {
        detail.hidden = false;
        detail.replaceChildren();
        const title = document.createElement('h4');
        title.textContent = payload.strings.selected;
        const name = document.createElement('p');
        const strong = document.createElement('strong');
        strong.textContent = node.label;
        name.appendChild(strong);
        name.appendChild(document.createTextNode(' — ' + (node.fullname || '')));
        const meta = document.createElement('p');
        const year = node.year || payload.strings.yearunknown;
        const vis = node.visible ? '' : payload.strings.hidden;
        meta.textContent = [year, vis, node.category].filter(Boolean).join(' · ');
        const list = document.createElement('ul');
        (node.issues || []).forEach((issue) => {
            const item = document.createElement('li');
            const labels = payload.issuelabels || {};
            item.textContent = labels[issue] || issue;
            list.appendChild(item);
        });
        detail.appendChild(title);
        detail.appendChild(name);
        detail.appendChild(meta);
        detail.appendChild(list);
        if (node.url) {
            const link = document.createElement('a');
            link.href = node.url;
            link.textContent = node.fullname || node.label;
            detail.appendChild(link);
        }
        const focus = new URL(window.location.href);
        focus.searchParams.set('courseid', String(courseid));
        const focusLink = document.createElement('div');
        const anchor = document.createElement('a');
        anchor.href = focus.toString();
        anchor.className = 'btn btn-sm btn-outline-primary mt-2';
        anchor.textContent = payload.strings.focus;
        focusLink.appendChild(anchor);
        detail.appendChild(focusLink);
    }
};

/**
 * Clear node/edge/table highlighting.
 *
 * @param {Map} nodeEls Node elements.
 * @param {Array} edgeEls Edge elements.
 */
const clearSelection = (nodeEls, edgeEls) => {
    nodeEls.forEach((el) => {
        el.classList.remove('local-metalinks-node--dim', 'local-metalinks-node--active');
    });
    edgeEls.forEach((el) => el.classList.remove('local-metalinks-edge--dim'));
    document.querySelectorAll('#local-metalinks-table tbody tr').forEach((row) => {
        row.classList.remove('local-metalinks-row--active');
    });
    const detail = document.getElementById('local-metalinks-detail');
    if (detail) {
        detail.hidden = true;
        detail.replaceChildren();
    }
    const wrap = document.querySelector('.local-metalinks-graphwrap');
    if (wrap) {
        wrap.classList.remove('is-open');
    }
};

/**
 * Truncate a label to keep node boxes readable.
 *
 * @param {string} value Original label.
 * @param {number} max Maximum characters.
 * @return {string}
 */
const truncate = (value, max) => {
    if (value.length <= max) {
        return value;
    }
    return value.substring(0, max - 1) + '…';
};
