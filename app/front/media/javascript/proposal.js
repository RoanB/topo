/**
 * Proposal modal helpers for the front cave detail and share pages:
 * lazy HugeRTE initialization and an interactive entrance map picker
 * (click/drag/geolocation) wired to the latitude/longitude proposal inputs.
 */
(function () {
	'use strict';

	var modal = document.getElementById('proposal-modal');
	if (!modal) {
		return;
	}

	var editors = [];
	var editors_initialized = false;
	var map = null;
	var marker = null;
	var terrain_layer = null;
	var street_layer = null;
	var map_initialized = false;

	function topo_t_fallback(key, replacements) {
		if (typeof window.topo_t === 'function') {
			return window.topo_t(key, replacements);
		}
		var text = key;
		if (replacements) {
			Object.keys(replacements).forEach(function (name) {
				text = text.replace('%' + name + '%', replacements[name]);
			});
		}
		return text;
	}

	function init_rich_editors() {
		if (editors_initialized === true || typeof hugerte === 'undefined') {
			return;
		}
		editors_initialized = true;
		hugerte.init({
			selector: '#proposal-modal .rte-editor',
			license_key: 'gpl',
			height: 260,
			menubar: false,
			branding: false,
			promotion: false,
			plugins: 'lists link code table',
			toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link | code',
			setup: function (editor) {
				editors.push(editor);
			}
		});
	}

	function init_map() {
		if (map_initialized === true || typeof L === 'undefined') {
			return;
		}
		var map_element = document.getElementById('proposal-entrance-map');
		if (!map_element) {
			return;
		}
		map_initialized = true;

		var lat_input = document.getElementById('proposal-latitude');
		var lng_input = document.getElementById('proposal-longitude');
		var start_lat = parseFloat(map_element.getAttribute('data-lat'));
		var start_lng = parseFloat(map_element.getAttribute('data-lng'));
		var has_point = !isNaN(start_lat) && !isNaN(start_lng);

		map = L.map(map_element).setView(has_point ? [start_lat, start_lng] : [50.64, 4.67], has_point ? 14 : 8);
		terrain_layer = L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
			maxZoom: 17,
			attribution: 'Map data © <a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap</a> contributors, SRTM | Style © <a href="https://opentopomap.org" rel="noopener">OpenTopoMap</a>'
		}).addTo(map);
		street_layer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
			maxZoom: 19,
			attribution: '© <a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap</a> contributors'
		});
		L.control.scale({ imperial: false }).addTo(map);

		var pin_icon = L.divIcon({
			className: 'cave-pin-wrap',
			html: '<div style="width:32px;height:32px;background:#b45309;color:#fff;border-radius:50% 50% 50% 0;transform:rotate(-45deg);display:flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,.35);"><span class="cave-icon" style="transform:rotate(45deg);width:18px;height:18px;background-color:#fff;"></span></div>',
			iconSize: [32, 38],
			iconAnchor: [16, 36]
		});

		function set_inputs(latitude, longitude) {
			if (lat_input) {
				lat_input.value = Number(latitude).toFixed(6);
			}
			if (lng_input) {
				lng_input.value = Number(longitude).toFixed(6);
			}
		}

		function set_point(latitude, longitude, zoom) {
			if (marker === null) {
				marker = L.marker([latitude, longitude], { draggable: true, icon: pin_icon }).addTo(map);
				marker.on('dragend', function () {
					var position = marker.getLatLng();
					set_inputs(position.lat, position.lng);
				});
			} else {
				marker.setLatLng([latitude, longitude]);
			}
			set_inputs(latitude, longitude);
			map.setView([latitude, longitude], zoom || map.getZoom());
		}

		function distance_m(lat1, lng1, lat2, lng2) {
			var to_rad = Math.PI / 180;
			var d_lat = (lat2 - lat1) * to_rad;
			var d_lng = (lng2 - lng1) * to_rad;
			var a = Math.sin(d_lat / 2) * Math.sin(d_lat / 2)
				+ Math.cos(lat1 * to_rad) * Math.cos(lat2 * to_rad) * Math.sin(d_lng / 2) * Math.sin(d_lng / 2);
			return 6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
		}

		if (has_point) {
			set_point(start_lat, start_lng, 14);
		}
		map.on('click', function (event) {
			set_point(event.latlng.lat, event.latlng.lng, map.getZoom());
		});

		var layer_select = document.getElementById('proposal-coordinate-layer');
		if (layer_select && window.jQuery) {
			jQuery(layer_select).on('change', function () {
				if (this.value === 'street') {
					map.removeLayer(terrain_layer);
					street_layer.addTo(map);
				} else {
					map.removeLayer(street_layer);
					terrain_layer.addTo(map);
				}
			});
		}

		function use_geolocation(position) {
			var accuracy = position.coords.accuracy;
			if (accuracy > 100) {
				if (window.confirm(topo_t_fallback('The browser reports an accuracy of ±%accuracy% m (more than 100 m). Use this point anyway?', { accuracy: Math.round(accuracy) })) === false) {
					return;
				}
			}
			var new_latitude = position.coords.latitude;
			var new_longitude = position.coords.longitude;
			var reference_latitude = marker !== null ? marker.getLatLng().lat : start_lat;
			var reference_longitude = marker !== null ? marker.getLatLng().lng : start_lng;
			if (marker !== null && !isNaN(start_lat) && !isNaN(start_lng)) {
				reference_latitude = marker.getLatLng().lat;
				reference_longitude = marker.getLatLng().lng;
			}
			if (!isNaN(reference_latitude) && !isNaN(reference_longitude)) {
				var moved_distance = distance_m(reference_latitude, reference_longitude, new_latitude, new_longitude);
				if (moved_distance > 1000) {
					if (window.confirm(topo_t_fallback('The new point is %distance% m from the current entrance point (more than 1 km). Use this point anyway?', { distance: Math.round(moved_distance) })) === false) {
						return;
					}
				}
			}
			set_point(new_latitude, new_longitude, 15);
		}

		var locate_button = document.getElementById('proposal-coordinate-locate');
		if (locate_button) {
			locate_button.addEventListener('click', function () {
				if (!navigator.geolocation) {
					window.alert(topo_t_fallback('Geolocation is not available in this browser.'));
					return;
				}
				navigator.geolocation.getCurrentPosition(use_geolocation, function () {
					navigator.geolocation.getCurrentPosition(use_geolocation, function () {
						window.alert(topo_t_fallback('Your position is unavailable.'));
					}, { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 });
				}, { enableHighAccuracy: true, timeout: 15000, maximumAge: 300000 });
			});
		}

		setTimeout(function () {
			if (map) {
				map.invalidateSize();
			}
		}, 150);
	}

	modal.addEventListener('shown.bs.modal', function () {
		init_rich_editors();
		init_map();
		if (map) {
			setTimeout(function () {
				map.invalidateSize();
			}, 150);
		}
	});

	var edit_tab = document.getElementById('proposal-edit-tab');
	if (edit_tab) {
		edit_tab.addEventListener('shown.bs.tab', function () {
			if (map) {
				setTimeout(function () {
					map.invalidateSize();
				}, 50);
			}
		});
	}

	modal.querySelectorAll('form').forEach(function (form) {
		form.addEventListener('submit', function () {
			editors.forEach(function (editor) {
				editor.save();
			});
		});
	});
})();
