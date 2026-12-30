/**
 * Small read-only entrance map (cave detail and share pages).
 *
 * Uses Leaflet with the OpenTopoMap topographic raster (OSM + SRTM contours
 * and hillshade) as terrain background and OpenStreetMap as fallback. Browser
 * only, respecting OpenTopoMap's tile usage policy.
 */
(function () {
	'use strict';

	function init_map(element) {
		if (!element || element.getAttribute('data-map-ready') === '1' || typeof L === 'undefined') {
			return;
		}
		var latitude = parseFloat(element.getAttribute('data-lat'));
		var longitude = parseFloat(element.getAttribute('data-lng'));
		if (isNaN(latitude) || isNaN(longitude)) {
			return;
		}
		element.setAttribute('data-map-ready', '1');

		var name = element.getAttribute('data-name') || '';
		var map = L.map(element, { scrollWheelZoom: false }).setView([latitude, longitude], 14);

		var terrain = L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
			maxZoom: 17,
			attribution: 'Map data © <a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap</a> contributors, SRTM | Style © <a href="https://opentopomap.org" rel="noopener">OpenTopoMap</a>'
		});
		var street = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
			maxZoom: 19,
			attribution: '© <a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap</a> contributors'
		});
		var fallback_used = false;
		terrain.on('tileerror', function () {
			if (fallback_used === true) {
				return;
			}
			fallback_used = true;
			map.removeLayer(terrain);
			street.addTo(map);
		});
		terrain.addTo(map);
		L.control.scale({ imperial: false }).addTo(map);

		var icon = L.divIcon({
			className: 'cave-pin-wrap',
			html: '<div class="cave-pin"><span class="cave-icon" aria-hidden="true"></span></div>',
			iconSize: [32, 38],
			iconAnchor: [16, 36],
			popupAnchor: [0, -34]
		});
		var marker = L.marker([latitude, longitude], { icon: icon }).addTo(map);
		var popup = '<strong>' + escape_html(name) + '</strong>';
		popup += '<br><small>' + latitude.toFixed(5) + ', ' + longitude.toFixed(5) + '</small>';
		marker.bindPopup(popup);

		function update_theme() {
			var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
			element.classList.toggle('entrance-map-dark', dark);
		}
		update_theme();
		document.addEventListener('themechange', update_theme);
		if (window.ResizeObserver) {
			new ResizeObserver(function () {
				map.invalidateSize();
			}).observe(element);
		}
		window.addEventListener('resize', function () {
			map.invalidateSize();
		});
	}

	function escape_html(value) {
		var span = document.createElement('span');
		span.textContent = value === null || value === undefined ? '' : String(value);
		return span.innerHTML;
	}

	function init_all() {
		document.querySelectorAll('[data-entrance-map]').forEach(init_map);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init_all);
	} else {
		init_all();
	}
})();
