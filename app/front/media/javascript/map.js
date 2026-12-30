/**
 * Topo terrain map (standard and fullscreen layouts).
 *
 * Basemaps:
 *  - terrain_vector: OpenFreeMap Bright/Dark vector style + Mapterhorn DEM
 *    hillshade + maplibre-contour contour lines + optional 3D terrain;
 *  - topo_raster: OpenTopoMap topographic raster (OSM + SRTM contours/hillshade);
 *  - street_raster: OpenStreetMap standard tiles.
 * Caves are loaded for the current map viewport and the active filter values;
 * only catalogue caves approved for the front are returned server-side.
 */
(function () {
	'use strict';

	var map_element = document.getElementById('topo-map');
	if (!map_element || typeof L === 'undefined') {
		return;
	}

	var is_full = map_element.getAttribute('data-layout') === 'full';
	var current_language = map_element.getAttribute('data-language') || 'en';
	var details_url = '/map/caves';
	var DEM_URL_TEMPLATE = 'https://tiles.mapterhorn.com/{z}/{x}/{y}.webp';

	var with_topos_select = document.getElementById('map-with-topos');
	var layer_select = document.getElementById('map-layer');
	var terrain_checkbox = document.getElementById('map-terrain-3d');
	var status_element = document.getElementById('map-status');
	var count_element = document.getElementById('map-count');
	var detail_element = document.getElementById('cave-detail');
	var detail_body_element = document.getElementById('cave-detail-body');
	var filter_apply_button = document.getElementById('map-filter-apply');
	var locate_button = document.getElementById('map-locate');
	var commune_search_form = document.getElementById('map-commune-search');
	var commune_search_input = document.getElementById('map-commune-search-input');

	function webgl_probe() {
		try {
			var canvas = document.createElement('canvas');
			return Boolean(window.WebGLRenderingContext && (canvas.getContext('webgl2') || canvas.getContext('webgl')));
		} catch (error) {
			return false;
		}
	}

	var webgl_ok = typeof L.maplibreGL === 'function' && typeof maplibregl !== 'undefined' && (!maplibregl.supported || maplibregl.supported()) && webgl_probe();

	var dem_source = null;
	var contour_url = null;

	function ensure_contour_setup() {
		if (dem_source !== null || webgl_ok === false || typeof mlcontour === 'undefined') {
			return;
		}
		dem_source = new mlcontour.DemSource({
			url: DEM_URL_TEMPLATE,
			encoding: 'terrarium',
			maxzoom: 15,
			worker: false,
			cacheSize: 100,
			timeoutMs: 15000
		});
		dem_source.setupMaplibre(maplibregl);
		contour_url = dem_source.contourProtocolUrl({
			thresholds: {
				11: [ 100, 500 ],
				13: [ 50, 250 ],
				15: [ 20, 100 ]
			},
			contourLayer: 'contours',
			elevationKey: 'ele',
			levelKey: 'level',
			extent: 4096,
			buffer: 1
		});
	}

	var map = L.map(map_element, {
		scrollWheelZoom: true,
		zoomControl: false,
		attributionControl: false
	}).setView([ 50.38, 4.95 ], 10);

	L.control.zoom({ position: 'bottomright' }).addTo(map);
	L.control.scale({ imperial: false }).addTo(map);

	var vector_layer = null;
	var raster_layer = null;
	var current_mode = 'terrain_vector';
	if (!webgl_ok) {
		current_mode = 'topo_raster';
		if (layer_select) {
			layer_select.value = 'topo_raster';
			var vector_option = layer_select.querySelector('option[value="terrain_vector"]');
			if (vector_option) {
				vector_option.disabled = true;
			}
		}
		if (terrain_checkbox) {
			terrain_checkbox.checked = false;
			terrain_checkbox.disabled = true;
		}
	}

	var marker_layer = L.layerGroup().addTo(map);
	var cluster_layer = L.layerGroup().addTo(map);
	var cluster_zoom_threshold = 16;
	var cluster_distance = 56;
	var markers = [];
	var results = [];
	var origin = null;
	var origin_marker = null;
	var accuracy_circle = null;
	var detail_index = -1;
	var detail_cave_id = null;
	var map_full_stage = document.querySelector('.map-full-stage');
	var fetch_sequence = 0;
	var load_timer = null;
	var ignore_next_moveend = false;
	var description_cache = {};

	function read_map_filters_collapsed() {
		try {
			return localStorage.getItem('topo-map-filters-collapsed') === '1';
		} catch (error) {
			return false;
		}
	}

	function write_map_filters_collapsed(collapsed) {
		try {
			localStorage.setItem('topo-map-filters-collapsed', collapsed ? '1' : '0');
		} catch (error) {
			// Storage can be disabled; the collapse still works for this page view.
		}
	}

	function set_button_loading(button, loading) {
		if (!button) {
			return;
		}
		button.classList.toggle('is-loading', loading);
		button.setAttribute('aria-busy', loading ? 'true' : 'false');
		if (button.tagName === 'BUTTON') {
			button.disabled = loading;
		}
	}

	function set_view_without_reload(latitude, longitude, zoom) {
		ignore_next_moveend = true;
		map.setView([ latitude, longitude ], zoom, { animate: false });
		setTimeout(function () {
			ignore_next_moveend = false;
		}, 80);
	}

	var LAYER_DESCRIPTIONS = {
		terrain_vector: topo_t('OpenFreeMap vector map with hillshade and contour lines from Mapterhorn, plus optional 3D terrain.'),
		topo_raster: topo_t('OpenTopoMap topographic raster with contour lines and hillshade from OpenStreetMap and SRTM data.'),
		street_raster: topo_t('OpenStreetMap standard street map, useful as a simple reference background.')
	};

	function update_layer_description() {
		var description = document.getElementById('map-layer-description');
		if (!description) {
			return;
		}
		var mode = layer_select ? layer_select.value : current_mode;
		description.textContent = LAYER_DESCRIPTIONS[mode] || LAYER_DESCRIPTIONS.terrain_vector;
	}

	var ATTRIBUTION_VECTOR = '&copy; <a href="https://openfreemap.org" target="_blank" rel="noopener">OpenFreeMap</a> &copy; <a href="https://www.openmaptiles.org/" target="_blank" rel="noopener">OpenMapTiles</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors &copy; <a href="https://mapterhorn.com" target="_blank" rel="noopener">Mapterhorn</a>';

	function escape_html(value) {
		var span = document.createElement('span');
		span.textContent = value === null || value === undefined ? '' : String(value);
		return span.innerHTML;
	}

	function clone_style(style) {
		return JSON.parse(JSON.stringify(style));
	}

	function prepare_style(base_style, dark) {
		var style = clone_style(base_style);
		style.sources = style.sources || {};

		style.sources.dem = {
			type: 'raster-dem',
			url: 'https://tiles.mapterhorn.com/tilejson.json',
			encoding: 'terrarium',
			tileSize: 512
		};

		var insert_at = style.layers.length;
		for (var i = 0; i < style.layers.length; i++) {
			var layer = style.layers[i];
			if (layer.type === 'symbol' || /^(highway|road|bridge|tunnel|railway|boundary|label)/.test(layer.id)) {
				insert_at = i;
				break;
			}
		}

		var hillshade = {
			id: 'topo-hillshade',
			type: 'hillshade',
			source: 'dem',
			paint: dark ? {
				'hillshade-exaggeration': 0.62,
				'hillshade-shadow-color': '#050b14',
				'hillshade-highlight-color': '#7d9ab8',
				'hillshade-accent-color': '#31465f',
				'hillshade-illumination-direction': 315
			} : {
				'hillshade-exaggeration': 0.58,
				'hillshade-shadow-color': '#7b8794',
				'hillshade-highlight-color': '#ffffff',
				'hillshade-accent-color': '#aeb9c4',
				'hillshade-illumination-direction': 315
			}
		};
		style.layers.splice(insert_at, 0, hillshade);

		return style;
	}

	function apply_terrain() {
		if (!vector_layer || typeof vector_layer.getMaplibreMap !== 'function') {
			return;
		}
		var gl_map = vector_layer.getMaplibreMap();
		if (!gl_map) {
			return;
		}
		if (!webgl_ok || !terrain_checkbox || terrain_checkbox.checked !== true || current_mode !== 'terrain_vector') {
			try {
				gl_map.setTerrain(null);
			} catch (error) {
				// Terrain not applied yet.
			}
			return;
		}
		if (gl_map.getSource('dem')) {
			try {
				gl_map.setTerrain({ source: 'dem', exaggeration: 1.2 });
			} catch (error) {
				// Terrain unsupported; hillshade and contours still show.
			}
		}
	}

	function attach_contours(gl_map) {
		if (!gl_map) {
			return;
		}
		ensure_contour_setup();
		if (contour_url === null) {
			return;
		}
		var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
		try {
			if (!gl_map.getSource('topo-contours')) {
				gl_map.addSource('topo-contours', {
					type: 'vector',
					tiles: [ contour_url ],
					maxzoom: 15
				});
			}
			if (!gl_map.getLayer('topo-contours')) {
				var before_id = null;
				var style = gl_map.getStyle();
				if (style && style.layers) {
					for (var i = 0; i < style.layers.length; i++) {
						if (style.layers[i].type === 'symbol') {
							before_id = style.layers[i].id;
							break;
						}
					}
				}
				var layer = {
					id: 'topo-contours',
					type: 'line',
					source: 'topo-contours',
					'source-layer': 'contours',
					paint: {
						'line-color': dark ? 'rgba(56, 189, 248, 0.46)' : 'rgba(37, 99, 235, 0.42)',
						'line-width': [ 'match', [ 'get', 'level' ], 0, 0.75, 1, 1.4, 0.75 ],
						'line-opacity': 0.9
					}
				};
				if (before_id !== null) {
					gl_map.addLayer(layer, before_id);
				} else {
					gl_map.addLayer(layer);
				}
			}
		} catch (error) {
			// Contour overlay failed; the base map and hillshade remain usable.
		}
	}

	function register_vector_events(gl_map) {
		if (!gl_map) {
			return;
		}
		var initial_load_done = false;
		gl_map.on('style.load', function () {
			apply_terrain();
			if (initial_load_done === true) {
				setTimeout(function () {
					attach_contours(gl_map);
					apply_terrain();
				}, 80);
			}
		});
		gl_map.on('load', function () {
			initial_load_done = true;
			setTimeout(function () {
				apply_terrain();
				map.invalidateSize();
				var center = map.getCenter();
				set_view_without_reload(center.lat, center.lng, map.getZoom());
				gl_map.resize();
				gl_map.triggerRepaint();
			}, 500);
		});
		var idle_nudged = false;
		gl_map.on('idle', function () {
			if (idle_nudged === true) {
				return;
			}
			idle_nudged = true;
			setTimeout(function () {
				attach_contours(gl_map);
				apply_terrain();
				map.invalidateSize();
				var center = map.getCenter();
				set_view_without_reload(center.lat, center.lng, map.getZoom());
				gl_map.resize();
				gl_map.triggerRepaint();
			}, 50);
		});
		if (gl_map.loaded() === true) {
			initial_load_done = true;
			setTimeout(function () {
				attach_contours(gl_map);
				apply_terrain();
			}, 80);
		}
	}

	function set_base_layer(mode) {
		if (mode === 'terrain_vector' && !webgl_ok) {
			mode = 'topo_raster';
		}
		if (mode !== 'terrain_vector' && mode !== 'topo_raster' && mode !== 'street_raster') {
			mode = 'terrain_vector';
		}
		current_mode = mode;

		if (vector_layer !== null) {
			map.removeLayer(vector_layer);
			vector_layer = null;
		}
		if (raster_layer !== null) {
			map.removeLayer(raster_layer);
			raster_layer = null;
		}

		var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
		map_element.classList.toggle('map-theme-dark', dark);

		if (current_mode === 'terrain_vector') {
			var style = dark
				? (window.TOPO_MAP_STYLE_DARK || window.TOPO_MAP_STYLE)
				: (window.TOPO_MAP_STYLE || window.TOPO_MAP_STYLE_DARK);
			if (style) {
				var candidate = null;
				try {
					candidate = L.maplibreGL({
						style: prepare_style(style, dark),
						attributionControl: false
					});
					candidate.addTo(map);
					vector_layer = candidate;
				} catch (error) {
					if (candidate !== null) {
						try {
							candidate._glMap = { remove: function () {} };
							map.removeLayer(candidate);
						} catch (remove_error) {
							try {
								map.off('move', candidate._throttledUpdate, candidate);
							} catch (off_error) {
								// Nothing more to clean up.
							}
						}
						if (candidate._container && candidate._container.parentNode) {
							candidate._container.parentNode.removeChild(candidate._container);
						}
					}
					webgl_ok = false;
					vector_layer = null;
					current_mode = 'topo_raster';
					if (layer_select) {
						layer_select.value = 'topo_raster';
						var disabled_vector = layer_select.querySelector('option[value="terrain_vector"]');
						if (disabled_vector) {
							disabled_vector.disabled = true;
						}
					}
					if (terrain_checkbox) {
						terrain_checkbox.checked = false;
						terrain_checkbox.disabled = true;
					}
					set_base_layer('topo_raster');
					return;
				}
				var gl_map = null;
				try {
					gl_map = vector_layer.getMaplibreMap();
				} catch (error) {
					gl_map = null;
				}
				if (gl_map) {
					register_vector_events(gl_map);
				} else {
					vector_layer.on('add', function () {
						try {
							register_vector_events(vector_layer.getMaplibreMap());
						} catch (error) {
							// MapLibre layer could not be initialised.
						}
					});
				}
			}
		} else if (current_mode === 'topo_raster') {
			raster_layer = L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
				maxZoom: 17,
				attribution: ATTRIBUTION_VECTOR
			}).addTo(map);
		} else {
			raster_layer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
				maxZoom: 19,
				attribution: ATTRIBUTION_VECTOR
			}).addTo(map);
		}

		if (terrain_checkbox) {
			terrain_checkbox.disabled = !(webgl_ok && current_mode === 'terrain_vector');
		}
		update_layer_description();
		apply_terrain();
	}

	function update_theme() {
		var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
		map_element.classList.toggle('map-theme-dark', dark);
		if (current_mode === 'terrain_vector' && vector_layer !== null) {
			try {
				var gl_map = vector_layer.getMaplibreMap();
				var base_style = dark
					? (window.TOPO_MAP_STYLE_DARK || window.TOPO_MAP_STYLE)
					: (window.TOPO_MAP_STYLE || window.TOPO_MAP_STYLE_DARK);
				if (gl_map && base_style) {
					gl_map.setStyle(prepare_style(base_style, dark));
				}
			} catch (error) {
				// Theme change on the vector layer failed; keep the current style.
			}
		}
	}

	function draw_origin() {
		if (origin_marker !== null) {
			map.removeLayer(origin_marker);
			origin_marker = null;
		}
		if (accuracy_circle !== null) {
			map.removeLayer(accuracy_circle);
			accuracy_circle = null;
		}
		if (origin === null) {
			return;
		}
		if (origin.kind === 'me' && origin.accuracy !== null) {
			accuracy_circle = L.circle([ origin.lat, origin.lng ], {
				radius: origin.accuracy,
				weight: 1,
				color: '#3f7482',
				fillColor: '#3f7482',
				fillOpacity: 0.14
			}).addTo(map);
		}
		var colors = {
			me: { color: '#0369a1', fill: '#0ea5e9' },
			commune: { color: '#6d28d9', fill: '#a78bfa' },
			cave: { color: '#92400e', fill: '#d97706' },
			fallback: { color: '#b45309', fill: '#f59e0b' }
		};
		var palette = colors[origin.kind] || colors.fallback;
		origin_marker = L.circleMarker([ origin.lat, origin.lng ], {
			radius: 7,
			weight: 2,
			color: palette.color,
			fillColor: palette.fill,
			fillOpacity: 0.92
		}).bindTooltip(escape_html(origin.label)).addTo(map);
	}

	function popup_html(cave) {
		var parts = [];
		parts.push('<strong>' + escape_html(cave.name) + '</strong>');
		if (cave.location) {
			parts.push('<br><small>' + escape_html(cave.location) + (cave.country ? ', ' + escape_html(cave.country) : '') + '</small>');
		}
		if (cave.depth_m !== null && cave.depth_m !== undefined) {
			var depth_label = cave.depth_m > 0
				? topo_t('− %depth% m deep', { depth: cave.depth_m })
				: topo_t('0 m deep');
			parts.push('<br><small>' + escape_html(depth_label) + '</small>');
		}
		if (cave.length_m !== null && cave.length_m !== undefined) {
			parts.push('<br><small>' + escape_html(topo_t('Development: %length% m', { length: cave.length_m })) + '</small>');
		}
		parts.push('<br><small>' + escape_html(topo_t(cave.file_count === 1 ? '%count% file' : '%count% files', { count: cave.file_count })) + '</small>');
		parts.push('<div class="map-popup-description" data-popup-description>' + escape_html(topo_t('Loading description…')) + '</div>');
		if (cave.url) {
			parts.push('<br><a href="' + escape_html(cave.url) + '">' + escape_html(topo_t('Open cave detail')) + '</a>');
		}
		if (cave.share_url) {
			parts.push(' · <a href="' + escape_html(cave.share_url) + '" target="_blank" rel="noopener">' + escape_html(topo_t('Share page')) + '</a>');
		}
		return parts.join('');
	}

	function cave_pin_icon(cave) {
		var count = parseInt(cave.file_count, 10) || 0;
		return L.divIcon({
			className: 'cave-marker-holder',
			html: '<span class="cave-marker">'
				+ '<span class="cave-marker-pin"><span class="cave-icon" aria-hidden="true"></span></span>'
				+ (count > 0 ? '<span class="cave-marker-count">' + count + '</span>' : '')
				+ '</span>',
			iconSize: [ 38, 44 ],
			iconAnchor: [ 19, 42 ],
			popupAnchor: [ 0, -38 ]
		});
	}

	function cluster_icon(count) {
		return L.divIcon({
			className: 'map-cluster-holder',
			html: '<span class="map-cluster"><span class="map-cluster-count">' + count + '</span></span>',
			iconSize: [ 48, 48 ],
			iconAnchor: [ 24, 24 ]
		});
	}

	function render_markers() {
		markers.forEach(function (marker) {
			if (map.hasLayer(marker)) {
				map.removeLayer(marker);
			}
		});
		cluster_layer.clearLayers();

		var zoom = map.getZoom();
		if (zoom >= cluster_zoom_threshold || markers.length < 2) {
			markers.forEach(function (marker) {
				marker.addTo(map);
			});
			return;
		}

		var remaining = markers.slice();
		var clusters = [];
		while (remaining.length > 0) {
			var seed = remaining.shift();
			var seed_point = map.project(seed.getLatLng(), zoom);
			var group = [ seed ];
			var rest = [];
			remaining.forEach(function (marker) {
				var point = map.project(marker.getLatLng(), zoom);
				var dx = point.x - seed_point.x;
				var dy = point.y - seed_point.y;
				if (Math.sqrt(dx * dx + dy * dy) <= cluster_distance) {
					group.push(marker);
				} else {
					rest.push(marker);
				}
			});
			remaining = rest;
			clusters.push(group);
		}

		clusters.forEach(function (group) {
			if (group.length === 1) {
				group[0].addTo(map);
				return;
			}
			var latitude = 0;
			var longitude = 0;
			group.forEach(function (marker) {
				var position = marker.getLatLng();
				latitude += position.lat;
				longitude += position.lng;
			});
			latitude /= group.length;
			longitude /= group.length;
			var cluster = L.marker([ latitude, longitude ], { icon: cluster_icon(group.length) });
			cluster.on('click', function () {
				map.setView([ latitude, longitude ], Math.min(cluster_zoom_threshold, zoom + 3));
			});
			cluster.addTo(cluster_layer);
		});
	}

	map.on('zoomend', render_markers);

	function position_message() {
		if (origin === null || origin.kind === 'fallback') {
			return topo_t('Showing caves in the current map view.');
		}
		if (origin.kind === 'commune') {
			return topo_t('Centered on %label%.', { label: origin.label });
		}
		if (origin.kind === 'cave') {
			return topo_t('Centered on %label%.', { label: origin.label });
		}
		var message = topo_t('Position: %latitude%, %longitude%', {
			latitude: origin.lat.toFixed(4),
			longitude: origin.lng.toFixed(4)
		});
		if (origin.accuracy !== null) {
			message += ' ' + topo_t('(±%accuracy% m)', { accuracy: Math.round(origin.accuracy) });
		}
		return message;
	}

	function update_status(count) {
		if (status_element) {
			status_element.textContent = position_message();
		}
		if (count_element) {
			var count_message = topo_t(count === 1 ? '%count% cave entrance in view' : '%count% cave entrances in view', { count: count });
			if (count >= 1000) {
				count_message += ' ' + topo_t('(capped)');
			}
			count_element.textContent = count_message;
		}
	}

	function clear_commune_focus() {
		if (origin !== null && origin.kind === 'commune') {
			origin = null;
			draw_origin();
		}
		if (commune_search_input) {
			commune_search_input.value = '';
		}
	}

	function close_detail() {
		if (!detail_element) {
			return;
		}
		detail_element.classList.remove('is-open');
		detail_element.setAttribute('aria-hidden', 'true');
		detail_index = -1;
		detail_cave_id = null;
	}

	function load_description(cave, callback) {
		if (cave.description_html !== undefined) {
			callback(cave.description_html);
			return;
		}
		if (description_cache[cave.uuid] !== undefined) {
			cave.description_html = description_cache[cave.uuid];
			callback(cave.description_html);
			return;
		}
		fetch('/map/cave?uuid=' + encodeURIComponent(cave.uuid) + '&language=' + encodeURIComponent(current_language), {
			credentials: 'same-origin',
			headers: { 'Accept': 'application/json' }
		}).then(function (response) {
			if (!response.ok) {
				throw new Error('description unavailable');
			}
			return response.json();
		}).then(function (data) {
			var html = data && data.description_html ? data.description_html : '';
			description_cache[cave.uuid] = html;
			cave.description_html = html;
			callback(html);
		}).catch(function () {
			description_cache[cave.uuid] = '';
			cave.description_html = '';
			callback('');
		});
	}

	function render_detail() {
		if (!detail_body_element || detail_index < 0 || detail_index >= results.length) {
			return;
		}
		var cave = results[detail_index];
		var place = [ cave.location, cave.province, cave.country ].filter(Boolean).join(' · ');
		var html = '<div class="cave-detail-panel-body">';
		html += '<div class="cave-detail-hero">';
		html += '<span class="cave-detail-icon"><span class="cave-icon" aria-hidden="true"></span></span>';
		html += '<div class="min-width-0">';
		html += '<h3><a href="' + escape_html(cave.url) + '">' + escape_html(cave.name) + '</a></h3>';
		if (place !== '') {
			html += '<p class="text-secondary mb-1">' + escape_html(place) + '</p>';
		}
		html += '<div class="cave-detail-badges">';
		html += '<span class="badge badge-cave">' + escape_html(topo_t(cave.file_count === 1 ? '%count% file' : '%count% files', { count: cave.file_count })) + '</span>';
		if (cave.depth_m !== null && cave.depth_m !== undefined) {
			var depth_badge = cave.depth_m > 0
				? topo_t('− %depth% m deep', { depth: cave.depth_m })
				: topo_t('0 m deep');
			html += '<span class="badge badge-sky">' + escape_html(depth_badge) + '</span>';
		}
		if (cave.length_m !== null && cave.length_m !== undefined) {
			html += '<span class="badge badge-lantern">' + escape_html(topo_t('%length% m development', { length: cave.length_m })) + '</span>';
		}
		html += '</div></div></div>';

		html += '<div class="cave-detail-stats">';
		html += '<div class="cave-detail-stat"><span class="cave-detail-stat-label">' + escape_html(topo_t('Depth')) + '</span><strong>' + (cave.depth_m !== null && cave.depth_m !== undefined ? (cave.depth_m > 0 ? '−' + escape_html(cave.depth_m) + ' m' : '0 m') : '—') + '</strong></div>';
		html += '<div class="cave-detail-stat"><span class="cave-detail-stat-label">' + escape_html(topo_t('Development')) + '</span><strong>' + (cave.length_m !== null && cave.length_m !== undefined ? escape_html(cave.length_m) + ' m' : '—') + '</strong></div>';
		html += '<div class="cave-detail-stat cave-detail-stat-wide"><span class="cave-detail-stat-label">' + escape_html(topo_t('Coordinates')) + '</span><strong class="cave-detail-coord">' + cave.latitude.toFixed(5) + ', ' + cave.longitude.toFixed(5) + '</strong></div>';
		html += '</div>';

		html += '<div class="cave-detail-description">';
		html += '<h4>' + escape_html(topo_t('Description')) + '</h4>';
		html += '<div class="cave-prose" id="cave-detail-description">' + escape_html(topo_t('Loading description…')) + '</div>';
		html += '</div>';

		var navigation = cave.navigation || {};
		var navigation_providers = Object.keys(navigation);
		if (navigation_providers.length > 0) {
			html += '<div class="cave-detail-nav">';
			html += '<h4>' + escape_html(topo_t('Navigate')) + '</h4>';
			html += '<div class="cave-detail-nav-buttons">';
			navigation_providers.forEach(function (provider) {
				html += '<a class="btn btn-sm btn-outline-secondary" href="' + escape_html(navigation[provider]) + '" target="_blank" rel="noopener">' + escape_html(provider) + '</a>';
			});
			html += '</div></div>';
		}

		html += '<div class="cave-detail-actions">';
		html += '<a class="btn btn-primary btn-sm" href="' + escape_html(cave.url) + '">' + escape_html(topo_t('Open cave detail')) + '</a>';
		html += '<a class="btn btn-outline-secondary btn-sm" href="' + escape_html(cave.share_url) + '" target="_blank" rel="noopener">' + escape_html(topo_t('Share page')) + '</a>';
		html += '</div>';
		html += '<div class="cave-detail-pager">';
		html += '<button type="button" class="btn btn-sm btn-outline-secondary" data-cave-step="-1">' + escape_html(topo_t('Previous')) + '</button>';
		html += '<span class="text-secondary small">' + (detail_index + 1) + ' / ' + results.length + '</span>';
		html += '<button type="button" class="btn btn-sm btn-outline-secondary" data-cave-step="1">' + escape_html(topo_t('Next')) + '</button>';
		html += '</div></div>';
		detail_body_element.innerHTML = html;
		load_description(cave, function (description_html) {
			if (detail_cave_id !== cave.id || detail_element.classList.contains('is-open') === false) {
				return;
			}
			var container = document.getElementById('cave-detail-description');
			if (!container) {
				return;
			}
			if (description_html === '') {
				container.innerHTML = '<p class="text-secondary mb-0">' + escape_html(topo_t('No description available yet.')) + '</p>';
			} else {
				container.innerHTML = description_html;
			}
		});
	}

	function open_detail(cave) {
		if (!detail_element || !detail_body_element) {
			return;
		}
		detail_cave_id = cave.id;
		detail_index = -1;
		for (var i = 0; i < results.length; i++) {
			if (results[i].id === cave.id) {
				detail_index = i;
				break;
			}
		}
		if (detail_index < 0) {
			return;
		}
		render_detail();
		detail_element.classList.add('is-open');
		detail_element.setAttribute('aria-hidden', 'false');
	}

	function step_detail(delta) {
		if (results.length === 0 || detail_index < 0) {
			return;
		}
		detail_index = (detail_index + delta + results.length) % results.length;
		detail_cave_id = results[detail_index].id;
		var cave = results[detail_index];
		render_detail();
		map.setView([ cave.latitude, cave.longitude ], Math.max(map.getZoom(), 12));
	}

	function input_value(id) {
		var element = document.getElementById(id);
		return element ? element.value.trim() : '';
	}

	function filter_params() {
		var params = {
			with_topos: with_topos_select ? with_topos_select.value : '',
			language: current_language,
			name: input_value('map-filter-name'),
			country: input_value('map-filter-country'),
			traversee: input_value('map-filter-traversee'),
			depth_min: input_value('map-depth-min'),
			depth_max: input_value('map-depth-max'),
			length_min: input_value('map-length-min'),
			length_max: input_value('map-length-max')
		};
		return params;
	}

	function build_query(params) {
		var query = [];
		Object.keys(params).forEach(function (key) {
			if (params[key] !== '' && params[key] !== null && params[key] !== undefined) {
				query.push(encodeURIComponent(key) + '=' + encodeURIComponent(params[key]));
			}
		});
		return query.join('&');
	}

	function load_caves(options) {
		var settings = options || {};
		var show_all = settings.all === true;
		var fit_results = settings.fit === true;
		var clear_commune = settings.clear_commune === true;

		if (load_timer !== null) {
			clearTimeout(load_timer);
			load_timer = null;
		}

		var bounds = map.getBounds();
		var params = filter_params();
		if (show_all === true) {
			params.all = '1';
		} else {
			params.north = bounds.getNorth().toFixed(6);
			params.south = bounds.getSouth().toFixed(6);
			params.east = bounds.getEast().toFixed(6);
			params.west = bounds.getWest().toFixed(6);
		}

		var query = build_query(params);

		fetch_sequence++;
		var sequence = fetch_sequence;
		set_button_loading(filter_apply_button, true);
		if (status_element) {
			status_element.textContent = show_all === true
				? topo_t('Loading all caves…')
				: topo_t('Loading caves in view…');
		}

		fetch(details_url + '?' + query, {
			credentials: 'same-origin',
			headers: { 'Accept': 'application/json' }
		}).then(function (response) {
			if (!response.ok) {
				throw new Error('Map data could not be loaded');
			}
			return response.json();
		}).then(function (data) {
			if (sequence !== fetch_sequence) {
				return;
			}
			results = data.results || [];
			markers.forEach(function (marker) {
				if (map.hasLayer(marker)) {
					map.removeLayer(marker);
				}
			});
			markers = [];
			cluster_layer.clearLayers();

			results.forEach(function (cave) {
				var marker = L.marker([ cave.latitude, cave.longitude ], { icon: cave_pin_icon(cave) });
				var tooltip_label = escape_html(cave.name);
				if (cave.file_count > 0) {
					tooltip_label += ' · ' + escape_html(topo_t(cave.file_count === 1 ? '%count% document' : '%count% documents', { count: cave.file_count }));
				}
				marker.bindTooltip(tooltip_label);
				if (is_full && detail_element) {
					marker.on('click', function () {
						open_detail(cave);
					});
				} else {
					marker.bindPopup(popup_html(cave), { maxWidth: 320 });
					marker.on('popupopen', function (event) {
						var popup_element = event.popup.getElement();
						if (!popup_element) {
							return;
						}
						var target = popup_element.querySelector('[data-popup-description]');
						if (!target) {
							return;
						}
						load_description(cave, function (description_html) {
							if (description_html === '') {
								target.textContent = topo_t('No description available yet.');
							} else {
								target.innerHTML = description_html;
							}
							if (typeof event.popup.update === 'function') {
								event.popup.update();
							}
						});
					});
				}
				markers.push(marker);
			});

			render_markers();
			update_status(results.length);

			if (show_all === true && results.length === 0 && status_element) {
				status_element.textContent = topo_t('No caves match the current filters.');
			}

			if (fit_results === true && results.length > 0) {
				if (clear_commune === true) {
					clear_commune_focus();
				}
				var result_bounds = L.latLngBounds([]);
				results.forEach(function (cave) {
					result_bounds.extend([ cave.latitude, cave.longitude ]);
				});
				if (result_bounds.isValid()) {
					ignore_next_moveend = true;
					map.fitBounds(result_bounds.pad(0.18), { maxZoom: 13, animate: false });
					setTimeout(function () {
						ignore_next_moveend = false;
					}, 80);
				}
			}

			if (is_full && detail_cave_id !== null) {
				var found = -1;
				for (var i = 0; i < results.length; i++) {
					if (results[i].id === detail_cave_id) {
						found = i;
						break;
					}
				}
				if (found >= 0) {
					detail_index = found;
					render_detail();
				} else {
					close_detail();
				}
			}
			if (sequence === fetch_sequence) {
				set_button_loading(filter_apply_button, false);
			}
		}).catch(function () {
			if (sequence !== fetch_sequence) {
				return;
			}
			set_button_loading(filter_apply_button, false);
			if (status_element) {
				status_element.textContent = topo_t('The caves could not be loaded.');
			}
		});
	}

	function schedule_load_caves() {
		if (load_timer !== null) {
			clearTimeout(load_timer);
		}
		load_timer = setTimeout(function () {
			load_timer = null;
			load_caves();
		}, 260);
	}

	function bind_filter_inputs() {
		if (layer_select) {
			var change_layer = function () {
				set_base_layer(layer_select.value);
			};
			if (window.jQuery) {
				jQuery(layer_select).on('change select2:select', change_layer);
			} else {
				layer_select.addEventListener('change', change_layer);
			}
		}

		var apply_button = document.getElementById('map-filter-apply');
		if (apply_button) {
			apply_button.addEventListener('click', function () {
				load_caves({ all: true, fit: true, clear_commune: true });
			});
		}

		var reset_button = document.getElementById('map-filter-reset');
		if (reset_button) {
			reset_button.addEventListener('click', function () {
				['map-filter-name', 'map-depth-min', 'map-depth-max',
					'map-length-min', 'map-length-max'].forEach(function (id) {
					var input = document.getElementById(id);
					if (input) {
						input.value = '';
					}
				});
				['map-filter-country', 'map-with-topos', 'map-filter-traversee'].forEach(function (id) {
					var select = document.getElementById(id);
					if (!select) {
						return;
					}
					select.value = '';
					if (window.jQuery) {
						jQuery(select).trigger('change.select2');
					}
				});
				load_caves({ all: true, fit: true, clear_commune: true });
			});
		}
	}

	function locate(on_success) {
		if (!navigator.geolocation) {
			on_success(null);
			return;
		}
		navigator.geolocation.getCurrentPosition(function (position) {
			on_success(position);
		}, function () {
			navigator.geolocation.getCurrentPosition(function (position) {
				on_success(position);
			}, function () {
				on_success(null);
			}, { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 });
		}, { enableHighAccuracy: true, timeout: 15000, maximumAge: 300000 });
	}

	function set_me_origin(position) {
		origin = {
			lat: position.coords.latitude,
			lng: position.coords.longitude,
			accuracy: position.coords.accuracy,
			kind: 'me',
			label: topo_t('My position')
		};
		draw_origin();
	}

	function set_commune_origin(latitude, longitude, label) {
		origin = {
			lat: latitude,
			lng: longitude,
			accuracy: null,
			kind: 'commune',
			label: label
		};
		draw_origin();
		map.setView([ latitude, longitude ], 13);
		if (status_element) {
			status_element.textContent = position_message();
		}
	}

	function focus_commune(location, latitude, longitude) {
		var label = String(location || '').trim();
		if (label === '') {
			return;
		}
		var parsed_latitude = parseFloat(latitude);
		var parsed_longitude = parseFloat(longitude);
		if (isNaN(parsed_latitude) === false && isNaN(parsed_longitude) === false) {
			set_commune_origin(parsed_latitude, parsed_longitude, label);
			return;
		}
		fetch('/map/commune_focus?location=' + encodeURIComponent(label), {
			credentials: 'same-origin',
			headers: { 'Accept': 'application/json' }
		}).then(function (response) {
			if (!response.ok) {
				throw new Error('commune focus failed');
			}
			return response.json();
		}).then(function (data) {
			if (data && data.centre && data.centre.lat !== undefined && data.centre.lng !== undefined) {
				var matched_label = data.location ? String(data.location) : label;
				if (commune_search_input && data.location) {
					commune_search_input.value = matched_label;
				}
				set_commune_origin(parseFloat(data.centre.lat), parseFloat(data.centre.lng), matched_label);
				return;
			}
			return fetch('/map/suggest?field=location&q=' + encodeURIComponent(label), {
				credentials: 'same-origin',
				headers: { 'Accept': 'application/json' }
			}).then(function (response) {
				if (!response.ok) {
					throw new Error('commune lookup failed');
				}
				return response.json();
			}).then(function (suggest_data) {
				var suggestions = suggest_data && suggest_data.results ? suggest_data.results : [];
				var chosen = null;
				for (var i = 0; i < suggestions.length; i++) {
					if (String(suggestions[i].value || '').toLowerCase() === label.toLowerCase()) {
						chosen = suggestions[i];
						break;
					}
				}
				if (chosen === null && suggestions.length > 0) {
					chosen = suggestions[0];
				}
				if (chosen === null || chosen.lat === undefined || chosen.lng === undefined) {
					if (status_element) {
						status_element.textContent = topo_t('No commune found.');
					}
					return;
				}
				if (commune_search_input && chosen.value) {
					commune_search_input.value = chosen.value;
				}
				set_commune_origin(parseFloat(chosen.lat), parseFloat(chosen.lng), chosen.value || chosen.text || label);
			});
		}).catch(function () {
			if (status_element) {
				status_element.textContent = topo_t('No commune found.');
			}
		});
	}

	function bind_commune_search() {
		if (commune_search_input) {
			commune_search_input.addEventListener('topo:autocomplete-select', function (event) {
				var item = event.detail || {};
				var value = item.value !== undefined ? item.value : (item.id !== undefined ? item.id : item.text);
				focus_commune(value || commune_search_input.value, item.lat, item.lng);
			});
		}
		if (commune_search_form) {
			commune_search_form.addEventListener('submit', function (event) {
				event.preventDefault();
				focus_commune(commune_search_input ? commune_search_input.value : '');
				if (commune_search_input) {
					commune_search_input.blur();
				}
			});
		}
	}

	function init() {
		set_base_layer(current_mode);
		draw_origin();
		bind_filter_inputs();
		bind_commune_search();

		map.on('moveend', function () {
			if (ignore_next_moveend === true) {
				return;
			}
			schedule_load_caves();
		});

		if (terrain_checkbox) {
			terrain_checkbox.addEventListener('change', apply_terrain);
		}

		document.addEventListener('themechange', update_theme);

		if (locate_button) {
			locate_button.addEventListener('click', function () {
				set_button_loading(locate_button, true);
				locate(function (position) {
					set_button_loading(locate_button, false);
					if (position === null) {
						if (status_element) {
							status_element.textContent = topo_t('Your position is unavailable. Allow location access (https only) and try again.');
						}
						return;
					}
					set_me_origin(position);
					map.setView([ origin.lat, origin.lng ], 14);
				});
			});
		}

		var fit_button = document.getElementById('map-fit');
		if (fit_button) {
			fit_button.addEventListener('click', function () {
				load_caves({ all: true, fit: true, clear_commune: true });
			});
		}

		if (detail_element && detail_body_element) {
			detail_element.addEventListener('click', function (event) {
				var close_button = event.target.closest('[data-cave-detail-close]');
				if (close_button) {
					close_detail();
					return;
				}
				var step = event.target.closest('[data-cave-step]');
				if (step) {
					step_detail(parseInt(step.getAttribute('data-cave-step'), 10));
				}
			});
			document.addEventListener('keydown', function (event) {
				if (detail_element.classList.contains('is-open') === false) {
					return;
				}
				var tag = (event.target.tagName || '').toLowerCase();
				if (tag === 'input' || tag === 'textarea' || tag === 'select' || event.target.isContentEditable) {
					return;
				}
				if (event.key === 'Escape') {
					close_detail();
				} else if (event.key === 'ArrowLeft') {
					event.preventDefault();
					step_detail(-1);
				} else if (event.key === 'ArrowRight') {
					event.preventDefault();
					step_detail(1);
				}
			});
		}

		var fullscreen_button = document.getElementById('map-fullscreen');
		if (fullscreen_button) {
			fullscreen_button.addEventListener('click', function () {
				if (!document.fullscreenElement) {
					if (document.documentElement.requestFullscreen) {
						document.documentElement.requestFullscreen();
					}
				} else if (document.exitFullscreen) {
					document.exitFullscreen();
				}
			});
			document.addEventListener('fullscreenchange', function () {
				var is_fullscreen = Boolean(document.fullscreenElement);
				fullscreen_button.setAttribute('aria-pressed', is_fullscreen ? 'true' : 'false');
				setTimeout(function () {
					map.invalidateSize();
				}, 100);
			});
		}

		var standard_filter_column = document.getElementById('map-filter-column');
		var standard_canvas_column = document.getElementById('map-canvas-column');
		var standard_filter_close = document.getElementById('map-filter-collapse');
		var standard_filter_toggle = document.getElementById('map-sidebar-toggle');
		var standard_filter_reopen = document.getElementById('map-filter-reopen');
		if (standard_filter_column && standard_canvas_column && standard_filter_close && standard_filter_toggle && standard_filter_reopen) {
			var standard_is_small = window.matchMedia ? window.matchMedia('(max-width: 991.98px)').matches : false;
			var set_standard_filters_open = function (open) {
				standard_filter_column.classList.toggle('d-none', open === false);
				standard_canvas_column.classList.toggle('col-lg-9', open === true);
				standard_canvas_column.classList.toggle('col-lg-12', open === false);
				standard_filter_close.setAttribute('aria-expanded', open ? 'true' : 'false');
				standard_filter_toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
				standard_filter_toggle.classList.toggle('btn-primary', open === true);
				standard_filter_toggle.classList.toggle('btn-outline-secondary', open === false);
				standard_filter_toggle.classList.toggle('d-none', open === false);
				standard_filter_reopen.hidden = open === true;
				setTimeout(function () {
					map.invalidateSize();
				}, 60);
			};
			set_standard_filters_open(standard_is_small === true ? false : (read_map_filters_collapsed() === false));
			standard_filter_close.addEventListener('click', function () {
				set_standard_filters_open(false);
				write_map_filters_collapsed(true);
			});
			standard_filter_toggle.addEventListener('click', function () {
				var opening = standard_filter_column.classList.contains('d-none');
				set_standard_filters_open(opening);
				write_map_filters_collapsed(!opening);
			});
			standard_filter_reopen.addEventListener('click', function () {
				set_standard_filters_open(true);
				write_map_filters_collapsed(false);
			});
		}

		var filter_toggle = document.getElementById('map-filters-toggle');
		var filter_panel = document.getElementById('map-filters');
		var filter_close = document.getElementById('map-filters-close');
		var filter_backdrop = document.getElementById('map-filters-backdrop');

		function set_filters_open(open, persist) {
			if (!filter_panel) {
				return;
			}
			filter_panel.classList.toggle('is-open', open);
			if (filter_backdrop) {
				filter_backdrop.classList.toggle('is-open', open);
			}
			if (filter_toggle) {
				filter_toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
				filter_toggle.hidden = open;
			}
			if (map_full_stage) {
				map_full_stage.classList.toggle('filters-collapsed', open === false);
			}
			if (persist === true) {
				write_map_filters_collapsed(open === false);
			}
			if (open === false) {
				setTimeout(function () {
					map.invalidateSize();
				}, 250);
			}
		}

		if (filter_toggle && filter_panel) {
			var is_small_screen = window.matchMedia ? window.matchMedia('(max-width: 991.98px)').matches : false;
			var initial_open = is_small_screen === true ? false : (read_map_filters_collapsed() === false);
			set_filters_open(initial_open, false);
			filter_toggle.addEventListener('click', function () {
				set_filters_open(filter_panel.classList.contains('is-open') === false, true);
			});
		}
		if (filter_close) {
			filter_close.addEventListener('click', function () {
				set_filters_open(false, true);
			});
		}
		if (filter_backdrop) {
			filter_backdrop.addEventListener('click', function () {
				set_filters_open(false, true);
			});
		}
		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && filter_panel && filter_panel.classList.contains('is-open')) {
				set_filters_open(false, true);
			}
		});

		if (window.ResizeObserver) {
			new ResizeObserver(function () {
				map.invalidateSize();
			}).observe(map_element);
		}
		window.addEventListener('resize', function () {
			map.invalidateSize();
		});

		load_caves();
		if (commune_search_input && commune_search_input.value.trim() !== '') {
			focus_commune(commune_search_input.value.trim());
		}

		function refresh_map_view() {
			map.invalidateSize();
			var center = map.getCenter();
			set_view_without_reload(center.lat, center.lng, map.getZoom());
			if (vector_layer !== null && typeof vector_layer.getMaplibreMap === 'function') {
				try {
					var gl_map = vector_layer.getMaplibreMap();
					if (gl_map) {
						gl_map.resize();
						gl_map.triggerRepaint();
					}
				} catch (error) {
					// Vector map not ready yet.
				}
			}
		}
		setTimeout(refresh_map_view, 300);
		setTimeout(refresh_map_view, 1200);
	}

	init();
})();
