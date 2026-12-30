/**
 * Topo index - base JavaScript (admin and front share this file)
 *
 * Theme switching, CSRF wiring, universal Select2 enhancement (including
 * ajax-backed selects, data-keep-params and data-no-submit), page loader,
 * file lightbox with a two-slot blob prefetch queue and AJAX favorite star.
 */
(function () {
	'use strict';

	var theme_storage_key = 'topo-theme';
	var base_uri = window.base_uri || '';

	window.topo_t = function (source, replacements) {
		var map = window.topo_i18n || {};
		var translated = Object.prototype.hasOwnProperty.call(map, source) ? map[source] : source;
		if (replacements) {
			Object.keys(replacements).forEach(function (key) {
				translated = translated.split('%' + key + '%').join(String(replacements[key]));
			});
		}
		return translated;
	};

	function resolve_url(url) {
		if (!url) {
			return url;
		}
		if (url.charAt(0) === '/' && base_uri !== '' && url.indexOf(base_uri + '/') !== 0 && url !== base_uri) {
			return base_uri + url;
		}
		return url;
	}

	/* ------------------------------------------------------------------
	 * Theme
	 * ------------------------------------------------------------------ */
	function theme_media() {
		return window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
	}

	function read_theme_preference() {
		try {
			var saved = localStorage.getItem(theme_storage_key);
			if (saved === 'light' || saved === 'dark' || saved === 'auto') {
				return saved;
			}
		} catch (error) {
			// Storage can be disabled; default remains light.
		}
		return 'light';
	}

	function resolve_theme(preference) {
		if (preference === 'dark' || preference === 'light') {
			return preference;
		}
		var media = theme_media();
		return media && media.matches ? 'dark' : 'light';
	}

	function apply_theme(preference, dispatch) {
		var theme = resolve_theme(preference);
		var root = document.documentElement;
		root.setAttribute('data-theme', theme);
		root.setAttribute('data-theme-preference', preference);
		root.setAttribute('data-bs-theme', theme);

		document.querySelectorAll('[data-theme-option]').forEach(function (button) {
			var active = button.getAttribute('data-theme-option') === preference;
			button.classList.toggle('is-active', active);
			button.setAttribute('aria-pressed', active ? 'true' : 'false');
		});

		if (dispatch === true) {
			document.dispatchEvent(new CustomEvent('themechange', {
				detail: { theme: theme, preference: preference }
			}));
		}
	}

	function set_theme_preference(preference) {
		try {
			localStorage.setItem(theme_storage_key, preference);
		} catch (error) {
			// Theme still changes for this page view.
		}
		apply_theme(preference, true);
	}

	function init_theme() {
		document.addEventListener('click', function (event) {
			var button = event.target.closest('[data-theme-option]');
			if (!button) {
				return;
			}
			set_theme_preference(button.getAttribute('data-theme-option'));
		});

		var media = theme_media();
		if (media) {
			var on_change = function () {
				if (read_theme_preference() === 'auto') {
					apply_theme('auto', true);
				}
			};
			if (media.addEventListener) {
				media.addEventListener('change', on_change);
			} else if (media.addListener) {
				media.addListener(on_change);
			}
		}

		window.addEventListener('storage', function (event) {
			if (event.key === theme_storage_key) {
				apply_theme(read_theme_preference(), true);
			}
		});

		apply_theme(read_theme_preference(), false);
	}


	/* ------------------------------------------------------------------
	 * Collapsible filter sidebar (sgraffitobelgium pattern)
	 * ------------------------------------------------------------------ */
	function set_advanced_filters(open) {
		var filter_card = document.getElementById('filter-card');
		var small_search = document.getElementById('small-search');
		var result_card = document.getElementById('result-card');
		if (!filter_card || !result_card) {
			return;
		}
		filter_card.classList.toggle('d-none', open === false);
		if (small_search) {
			small_search.classList.toggle('d-none', open === true);
		}
		result_card.classList.toggle('col-lg-9', open === true);
		result_card.classList.toggle('col-12', open === false);
		document.querySelectorAll('[data-advanced-toggle]').forEach(function (button) {
			button.setAttribute('aria-expanded', open === true ? 'true' : 'false');
		});
	}

	function init_advanced_filters() {
		if (!document.getElementById('filter-card') || !document.getElementById('result-card')) {
			return;
		}
		document.addEventListener('click', function (event) {
			var button = event.target.closest('[data-advanced-toggle]');
			if (!button) {
				return;
			}
			event.preventDefault();
			var filter_card = document.getElementById('filter-card');
			var open = filter_card.classList.contains('d-none') === true;
			set_advanced_filters(open);
			var token = jQuery('meta[name="csrf-token"]').attr('content') || '';
			jQuery.ajax({
				url: (window.base_uri || '') + '/?action=set_advanced',
				method: 'POST',
				data: { advanced: open ? 'true' : 'false' },
				headers: token !== '' ? { 'X-CSRF-Token': token } : {},
				dataType: 'json'
			});
		});
	}

	/* ------------------------------------------------------------------
	 * Page loader
	 * ------------------------------------------------------------------ */
	var loader_timeout = null;

	function page_loader_show() {
		var loader = document.getElementById('page-loader');
		if (!loader) {
			return;
		}
		loader.hidden = false;
		if (loader_timeout !== null) {
			clearTimeout(loader_timeout);
		}
		loader_timeout = setTimeout(page_loader_hide, 30000);
	}

	function page_loader_hide() {
		var loader = document.getElementById('page-loader');
		if (loader) {
			loader.hidden = true;
		}
		if (loader_timeout !== null) {
			clearTimeout(loader_timeout);
			loader_timeout = null;
		}
	}

	function init_page_loader() {
		document.addEventListener('click', function (event) {
			var link = event.target.closest('a[href]');
			if (!link) {
				return;
			}
			if (link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-loader')) {
				return;
			}
			var href = link.getAttribute('href');
			if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) {
				return;
			}
			try {
				var url = new URL(href, window.location.href);
				if (url.origin !== window.location.origin) {
					return;
				}
			} catch (error) {
				return;
			}
			page_loader_show();
		});

		document.addEventListener('submit', function (event) {
			var form = event.target;
			if (!(form instanceof HTMLFormElement)) {
				return;
			}
			if (event.defaultPrevented || form.target === '_blank') {
				return;
			}
			if (form.hasAttribute('data-favorite-ajax') || form.hasAttribute('data-no-loader')) {
				return;
			}
			page_loader_show();
		});

		window.addEventListener('pageshow', page_loader_hide);
	}

	/* ------------------------------------------------------------------
	 * Select2 everywhere
	 * ------------------------------------------------------------------ */
	function select2_extra_params(select) {
		var params = {};
		var raw = select.attr('data-ajax-params');
		if (raw) {
			try {
				var parsed = JSON.parse(raw);
				if (parsed && typeof parsed === 'object') {
					params = parsed;
				}
			} catch (error) {
				// Ignore malformed extra params.
			}
		}
		return params;
	}

	function init_select2($select) {
		if (!window.jQuery || !jQuery.fn.select2) {
			return;
		}
		if (!$select || $select.length === 0) {
			return;
		}
		if ($select.hasClass('select2-hidden-accessible')) {
			return;
		}
		if ($select.data('select2-skip') === true) {
			return;
		}

		var is_tags = $select.is('[data-tags]') || $select.attr('data-tags') !== undefined;
		var option_count = $select.find('option').length;
		var show_search = $select.is('[data-ajax]') || is_tags || option_count > 2;
		var options = {
			theme: 'bootstrap-5',
			width: $select.data('width') || '100%',
			minimumResultsForSearch: show_search ? 0 : Infinity,
			language: {
				inputTooShort: function (args) {
					return topo_t('Please enter %n% or more characters', { n: args.minimum - args.input.length });
				},
				noResults: function () {
					return topo_t('No results found');
				},
				searching: function () {
					return topo_t('Searching…');
				},
				loadingMore: function () {
					return topo_t('Loading more results…');
				},
				maximumSelected: function (args) {
					return topo_t(args.maximum === 1 ? 'You can only select %n% item' : 'You can only select %n% items', { n: args.maximum });
				}
			}
		};

		var placeholder = $select.data('placeholder');
		if (!placeholder) {
			var empty_option = $select.find('option[value=""]').first();
			if (empty_option.length > 0 && empty_option.text().trim() !== '') {
				placeholder = empty_option.text().trim();
			}
		}
		if (placeholder) {
			options.placeholder = placeholder;
		}

		var has_empty = $select.find('option[value=""]').length > 0;
		if (
			$select.is('[data-ajax]')
			|| $select.is('[data-allow-clear]')
			|| (has_empty && $select.data('no-clear') === undefined)
		) {
			options.allowClear = true;
		}

		var $container = $select.closest('.modal, .offcanvas');
		if ($container.length > 0) {
			options.dropdownParent = $container;
		}

		if ($select.is('[data-ajax]')) {
			options.ajax = {
				url: resolve_url($select.data('ajax')),
				dataType: 'json',
				delay: 250,
				data: function (params) {
					var request = select2_extra_params($select);
					request.q = params.term || '';
					return request;
				},
				processResults: function (data) {
					return { results: (data && data.results) ? data.results : [] };
				},
				cache: true
			};
			options.minimumInputLength = is_tags ? 0 : 2;
		}

		if (is_tags) {
			options.tags = true;
			options.createTag = function (params) {
				return { id: params.term, text: params.term };
			};
		}

		$select.select2(options);

		// data-ajax change: submit enclosing form unless data-no-submit.
		if ($select.is('[data-ajax]')) {
			var auto_submit = function () {
				if ($select.is('[data-no-submit]')) {
					return;
				}
				var form = $select.closest('form');
				if (form.length > 0) {
					form.trigger('submit');
				}
			};
			$select.on('select2:select select2:clear', auto_submit);
		}

		// data-keep-params: navigate with the changed value and the other
		// query parameters preserved.
		if ($select.is('[data-keep-params]')) {
			var keep_navigating = false;
			var keep_params = function () {
				if (keep_navigating === true) {
					return;
				}
				keep_navigating = true;
				var name = $select.attr('name');
				if (!name) {
					keep_navigating = false;
					return;
				}
				var params = new URLSearchParams(window.location.search);
				var value = $select.val();
				if (Array.isArray(value)) {
					params.delete(name);
					value.forEach(function (item) {
						params.append(name, item);
					});
				} else {
					params.set(name, value === null ? '' : String(value));
				}
				params.delete('p');
				params.delete('q');
				page_loader_show();
				window.location.href = window.location.pathname + '?' + params.toString();
			};
			$select.on('change select2:select select2:clear', keep_params);
		}

		// Generic auto-submit selects (explicit opt-in).
		if ($select.is('[data-auto-submit]')) {
			$select.on('change', function () {
				if ($select.is('[data-no-submit]') || $select.is('[data-keep-params]')) {
					return;
				}
				var form = $select.closest('form');
				if (form.length > 0) {
					form.trigger('submit');
				}
			});
		}
	}

	function init_select2_all(root) {
		if (!window.jQuery || !jQuery.fn.select2) {
			return;
		}
		var scope = root ? jQuery(root) : jQuery(document);
		scope.find('select').each(function () {
			init_select2(jQuery(this));
		});
	}

	window.init_select2 = init_select2;
	window.init_select2_all = init_select2_all;

	/* ------------------------------------------------------------------
	 * File lightbox (blob fetch, 2 concurrent, prefetch <= 50 MB)
	 * ------------------------------------------------------------------ */
	var MAX_PREFETCH_BYTES = 52428800;
	var lightbox_active = false;
	var lightbox_buttons = [];
	var lightbox_index = 0;
	var lightbox_cache = {};
	var lightbox_queue = [];
	var lightbox_running = 0;
	var lightbox_modal = null;

	function lightbox_show_content(index) {
		var modal_body = document.getElementById('file-lightbox-body');
		var title_el = document.getElementById('file-lightbox-title');
		var download_el = document.getElementById('file-lightbox-download');
		var button = lightbox_buttons[index];
		if (!button || !modal_body) {
			return;
		}

		var filename = button.getAttribute('data-filename') || topo_t('File');
		if (title_el) {
			title_el.textContent = filename;
		}
		if (download_el) {
			var file_url = resolve_url(button.getAttribute('data-file-url') || '');
			download_el.setAttribute('href', file_url + (file_url.indexOf('?') >= 0 ? '&' : '?') + 'download=1');
		}

		var entry = lightbox_cache[index];
		if (entry && entry.status === 'loaded') {
			render_lightbox_blob(modal_body, entry);
			return;
		}
		if (entry && entry.status === 'error') {
			render_lightbox_error(modal_body, button, entry.message || topo_t('The file could not be loaded.'));
			return;
		}

		modal_body.innerHTML = '<div class="text-center text-light py-5"><span class="spinner-border"></span><div class="mt-2 small">' + topo_t('Loading…') + '</div></div>';
		load_lightbox_file(index).then(function (result) {
			if (lightbox_active === false || lightbox_index !== index) {
				if (result.status === 'loaded' && result.object_url) {
					// Keep the cached entry for later navigation.
				}
				return;
			}
			if (result.status === 'loaded') {
				render_lightbox_blob(modal_body, result);
			} else {
				render_lightbox_error(modal_body, button, result.message || topo_t('The file could not be loaded.'));
			}
		});
	}

	function render_lightbox_blob(container, entry) {
		container.innerHTML = '';
		if (entry.mime.indexOf('image/') === 0) {
			var image = document.createElement('img');
			image.id = 'file-lightbox-image';
			image.alt = '';
			image.src = entry.object_url;
			container.appendChild(image);
			return;
		}
		var frame = document.createElement('iframe');
		frame.id = 'file-lightbox-frame';
		frame.src = entry.object_url;
		frame.title = topo_t('File preview');
		container.appendChild(frame);
	}

	function render_lightbox_error(container, button, message) {
		container.innerHTML = '';
		var wrapper = document.createElement('div');
		wrapper.className = 'text-center text-light py-5';
		var text = document.createElement('p');
		text.textContent = message;
		wrapper.appendChild(text);
		var link = document.createElement('a');
		link.className = 'btn btn-outline-light btn-sm';
		link.target = '_blank';
		link.rel = 'noopener';
		link.href = resolve_url(button.getAttribute('data-file-url') || '');
		link.textContent = topo_t('Open file');
		wrapper.appendChild(link);
		container.appendChild(wrapper);
	}

	function lightbox_queue_add(index) {
		if (lightbox_cache[index] || lightbox_queue.indexOf(index) >= 0) {
			return;
		}
		lightbox_queue.push(index);
		lightbox_pump();
	}

	function lightbox_pump() {
		while (lightbox_running < 2 && lightbox_queue.length > 0) {
			var next_index = lightbox_queue.shift();
			if (!lightbox_cache[next_index]) {
				load_lightbox_file(next_index);
			}
		}
	}

	function load_lightbox_file(index) {
		if (lightbox_cache[index]) {
			return lightbox_cache[index].promise;
		}
		var button = lightbox_buttons[index];
		var file_url = resolve_url(button.getAttribute('data-file-url') || '');
		var mime = button.getAttribute('data-mime') || 'application/octet-stream';
		var entry = { status: 'loading', mime: mime, object_url: null, message: '' };
		lightbox_running++;
		lightbox_cache[index] = entry;
		entry.promise = fetch(file_url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (response) {
				var content_type = (response.headers.get('Content-Type') || '').toLowerCase();
				if (!response.ok) {
					if (content_type.indexOf('text/plain') === 0) {
						return response.text().then(function (text) {
							var message = (text || '').trim();
							throw new Error(message !== '' ? message : topo_t('The file could not be loaded.'));
						});
					}
					throw new Error(topo_t('The file could not be loaded.'));
				}
				if (content_type.indexOf('text/html') === 0 && mime.indexOf('text/html') !== 0) {
					throw new Error(topo_t('The file could not be loaded.'));
				}
				return response.blob();
			})
			.then(function (blob) {
				entry.status = 'loaded';
				entry.object_url = URL.createObjectURL(blob);
				return entry;
			})
			.catch(function (error) {
				entry.status = 'error';
				entry.message = error && error.message ? error.message : topo_t('The file could not be loaded.');
				return entry;
			})
			.then(function (result) {
				lightbox_running--;
				lightbox_pump();
				return result;
			});
		return entry.promise;
	}

	function lightbox_prefetch_around(index) {
		[ index - 1, index + 1, index + 2 ].forEach(function (candidate) {
			if (candidate < 0 || candidate >= lightbox_buttons.length) {
				return;
			}
			var button = lightbox_buttons[candidate];
			var size = parseInt(button.getAttribute('data-file-size') || '0', 10);
			if (!isNaN(size) && size > 0 && size > MAX_PREFETCH_BYTES) {
				return;
			}
			lightbox_queue_add(candidate);
		});
	}

	function lightbox_open(index) {
		if (lightbox_buttons.length === 0) {
			return;
		}
		lightbox_active = true;
		lightbox_index = (index + lightbox_buttons.length) % lightbox_buttons.length;
		var modal_el = document.getElementById('file-lightbox');
		if (!modal_el) {
			return;
		}
		if (window.bootstrap && window.bootstrap.Modal) {
			lightbox_modal = window.bootstrap.Modal.getOrCreateInstance(modal_el);
			lightbox_modal.show();
		} else {
			modal_el.classList.add('show');
			modal_el.style.display = 'block';
		}
		lightbox_show_content(lightbox_index);
		lightbox_prefetch_around(lightbox_index);
	}

	function lightbox_cleanup() {
		lightbox_active = false;
		Object.keys(lightbox_cache).forEach(function (key) {
			var entry = lightbox_cache[key];
			if (entry && entry.object_url) {
				URL.revokeObjectURL(entry.object_url);
			}
		});
		lightbox_cache = {};
		lightbox_queue = [];
	}

	function init_lightbox() {
		if (!document.getElementById('file-lightbox')) {
			return;
		}
		document.addEventListener('click', function (event) {
			var button = event.target.closest('.topo-view-btn');
			if (!button) {
				return;
			}
			event.preventDefault();
			lightbox_buttons = Array.from(document.querySelectorAll('.topo-view-btn'));
			lightbox_open(lightbox_buttons.indexOf(button));
		});

		document.addEventListener('keydown', function (event) {
			if (lightbox_active === false) {
				return;
			}
			if (event.key === 'ArrowLeft') {
				event.preventDefault();
				lightbox_open(lightbox_index - 1);
			} else if (event.key === 'ArrowRight') {
				event.preventDefault();
				lightbox_open(lightbox_index + 1);
			} else if (event.key === 'Escape') {
				var modal_el = document.getElementById('file-lightbox');
				if (lightbox_modal) {
					lightbox_modal.hide();
				} else if (modal_el) {
					modal_el.classList.remove('show');
					modal_el.style.display = 'none';
					lightbox_cleanup();
				}
			}
		});

		var modal_el = document.getElementById('file-lightbox');
		if (modal_el) {
			modal_el.addEventListener('hidden.bs.modal', lightbox_cleanup);
		}
	}

	/* ------------------------------------------------------------------
	 * AJAX favorite star and confirm guard
	 * ------------------------------------------------------------------ */
	function init_favorite_ajax() {
		if (!window.jQuery) {
			return;
		}
		jQuery(document).on('submit', 'form[data-favorite-ajax]', function (event) {
			event.preventDefault();
			var form = this;
			var $form = jQuery(form);
			var form_data = new FormData(form);
			jQuery.ajax({
				url: form.action,
				method: 'POST',
				data: form_data,
				processData: false,
				contentType: false,
				dataType: 'json',
				headers: { 'X-Requested-With': 'XMLHttpRequest' }
			}).done(function (response) {
				var favorite = response && response.favorite ? 1 : 0;
				var hidden = $form.find('input[name="favorite"]');
				var button = $form.find('button[type="submit"]');
				var file_id = $form.attr('data-file-id') || '';
				hidden.val(favorite === 1 ? '0' : '1');
				button.removeClass('btn-warning btn-outline-secondary').addClass(favorite === 1 ? 'btn-warning' : 'btn-outline-secondary');
				button.find('i').attr('class', favorite === 1 ? 'ti ti-star-filled' : 'ti ti-star');
				button.attr('title', topo_t(favorite === 1 ? 'Remove the star' : 'Star as favorite'));
				if (file_id !== '') {
					jQuery('[data-favorite-star="' + file_id + '"]').css('display', favorite === 1 ? '' : 'none');
				}
				page_loader_hide();
			}).fail(function () {
				page_loader_hide();
			});
		});
	}

	function activate_language_group(group, language) {
		document.querySelectorAll('[data-language-switch="' + group + '"] [data-language]').forEach(function (button) {
			var active = button.getAttribute('data-language') === language;
			button.classList.toggle('btn-primary', active);
			button.classList.toggle('btn-outline-secondary', active === false);
			button.classList.toggle('active', active);
		});
		document.querySelectorAll('[data-language-group="' + group + '"]').forEach(function (panel) {
			panel.classList.toggle('d-none', panel.getAttribute('data-language') !== language);
		});
		window.dispatchEvent(new Event('resize'));
	}

	window.activate_language_group = activate_language_group;

	function init_language_switch() {
		document.addEventListener('click', function (event) {
			var button = event.target.closest('[data-language-switch] [data-language]');
			if (!button) {
				return;
			}
			event.preventDefault();
			var switcher = button.closest('[data-language-switch]');
			activate_language_group(switcher.getAttribute('data-language-switch'), button.getAttribute('data-language'));
		});
	}

	function observe_dynamic_selects() {
		if (!window.MutationObserver || !document.body) {
			return;
		}
		var observer = new MutationObserver(function (mutations) {
			mutations.forEach(function (mutation) {
				mutation.addedNodes.forEach(function (node) {
					if (!(node instanceof Element)) {
						return;
					}
					if (node.tagName === 'SELECT') {
						init_select2(jQuery(node));
					}
					if (node.querySelectorAll) {
						node.querySelectorAll('select').forEach(function (select) {
							init_select2(jQuery(select));
						});
					}
				});
			});
		});
		observer.observe(document.body, { childList: true, subtree: true });
	}

	function init_validated_toggle() {
		document.addEventListener('change', function (event) {
			var input = event.target.closest('input.validated-toggle');
			if (!input) {
				return;
			}
			if (input.form) {
				input.form.submit();
			}
		});
	}

	function init_confirm_forms() {
		document.addEventListener('submit', function (event) {
			var form = event.target;
			if (!(form instanceof HTMLFormElement)) {
				return;
			}
			var message = form.getAttribute('data-confirm');
			if (!message) {
				return;
			}
			if (window.confirm(message) === false) {
				event.preventDefault();
			}
		});
	}

	/* ------------------------------------------------------------------
	 * Bootstrap hooks
	 * ------------------------------------------------------------------ */
	function init_form_polish() {
		if (!window.jQuery) {
			return;
		}
		var token = jQuery('meta[name="csrf-token"]').attr('content') || '';
		if (token !== '') {
			jQuery.ajaxSetup({
				headers: { 'X-CSRF-Token': token }
			});
		}

		jQuery(document).on('submit', 'form', function () {
			if (token === '') {
				return;
			}
			var $form = jQuery(this);
			if ($form.find('input[name="csrf_token"]').length === 0) {
				jQuery('<input>').attr({ type: 'hidden', name: 'csrf_token', value: token }).appendTo($form);
			}
		});

		jQuery(document).on('select2:open', 'select', function () {
			var field = document.querySelector('.select2-container--open .select2-search__field');
			if (field) {
				field.setAttribute('placeholder', topo_t('Search…'));
				field.setAttribute('aria-label', topo_t('Search options'));
			}
		});

		jQuery(document).on('show.bs.modal shown.bs.modal shown.bs.offcanvas', '.modal, .offcanvas', function () {
			var container = this;
			setTimeout(function () {
				init_select2_all(container);
			}, 80);
		});

		jQuery(document).on('click', '#reset-button', function (event) {
			event.preventDefault();
			var $form = jQuery(this).closest('form');
			$form.find('input[type="text"], input[type="number"], input[type="date"], select').val('');
			$form.find('select').trigger('change');
			$form.trigger('submit');
		});

		setTimeout(function () {
			init_select2_all(document);
		}, 0);
		jQuery(window).on('load', function () {
			init_select2_all(document);
		});
		observe_dynamic_selects();
	}


	/* ------------------------------------------------------------------
	 * Free-text autocomplete inputs
	 * ------------------------------------------------------------------ */
	function init_autocomplete_input(input) {
		if (!input || input.getAttribute('data-autocomplete-ready') === '1') {
			return;
		}
		input.setAttribute('data-autocomplete-ready', '1');
		input.setAttribute('autocomplete', 'off');

		var menu = document.createElement('div');
		menu.className = 'topo-autocomplete-menu';
		menu.setAttribute('role', 'listbox');
		menu.hidden = true;
		document.body.appendChild(menu);

		var items = [];
		var active = -1;
		var timer = null;
		var controller = null;
		var programmatic_input = false;

		function close_menu() {
			menu.hidden = true;
			active = -1;
		}

		function position_menu() {
			var rect = input.getBoundingClientRect();
			menu.style.left = (rect.left + window.scrollX) + 'px';
			menu.style.top = (rect.bottom + window.scrollY + 4) + 'px';
			menu.style.width = Math.max(rect.width, 220) + 'px';
		}

		function render_menu() {
			menu.innerHTML = '';
			if (items.length === 0) {
				close_menu();
				return;
			}
			items.forEach(function (item, index) {
				var button = document.createElement('button');
				button.type = 'button';
				button.className = 'topo-autocomplete-item' + (index === active ? ' is-active' : '');
				button.setAttribute('role', 'option');
				button.textContent = item.text || item.value || '';
				button.addEventListener('mousedown', function (event) {
					event.preventDefault();
					choose_item(item);
				});
				menu.appendChild(button);
			});
			position_menu();
			menu.hidden = false;
		}

		function choose_item(item) {
			var value = item.value;
			if (value === undefined || value === null) {
				value = item.id !== undefined && item.id !== null ? item.id : (item.text || '');
			}
			if (timer !== null) {
				clearTimeout(timer);
				timer = null;
			}
			input.value = String(value);
			close_menu();
			programmatic_input = true;
			input.dispatchEvent(new Event('input', { bubbles: true }));
			programmatic_input = false;
			input.dispatchEvent(new Event('change', { bubbles: true }));
			input.dispatchEvent(new CustomEvent('topo:autocomplete-select', { bubbles: true, detail: item }));
		}

		function load_items() {
			var query = input.value.trim();
			if (query.length < 1) {
				items = [];
				close_menu();
				return;
			}
			var url = input.getAttribute('data-autocomplete');
			if (!url) {
				return;
			}
			var separator = url.indexOf('?') === -1 ? '?' : '&';
			if (controller !== null) {
				controller.abort();
			}
			controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
			fetch(url + separator + 'q=' + encodeURIComponent(query), {
				credentials: 'same-origin',
				headers: { 'Accept': 'application/json' },
				signal: controller !== null ? controller.signal : undefined
			}).then(function (response) {
				if (!response.ok) {
					throw new Error('autocomplete failed');
				}
				return response.json();
			}).then(function (data) {
				if (document.activeElement !== input) {
					items = [];
					close_menu();
					return;
				}
				var raw = (data && (data.results || data.suggestions)) ? (data.results || data.suggestions) : [];
				items = raw.slice(0, 15).map(function (item) {
					if (typeof item === 'string') {
						return { value: item, text: item };
					}
					return item;
				});
				active = -1;
				render_menu();
			}).catch(function () {
				items = [];
				close_menu();
			});
		}

		input.addEventListener('input', function () {
			if (programmatic_input === true) {
				return;
			}
			if (timer !== null) {
				clearTimeout(timer);
			}
			timer = setTimeout(load_items, 180);
		});
		input.addEventListener('focus', function () {
			if (input.value.trim() !== '' && items.length === 0) {
				load_items();
			}
		});
		input.addEventListener('keydown', function (event) {
			if (menu.hidden === true) {
				return;
			}
			if (event.key === 'ArrowDown') {
				event.preventDefault();
				active = (active + 1) % items.length;
				render_menu();
			} else if (event.key === 'ArrowUp') {
				event.preventDefault();
				active = (active - 1 + items.length) % items.length;
				render_menu();
			} else if (event.key === 'Enter') {
				if (active >= 0 && active < items.length) {
					event.preventDefault();
					choose_item(items[active]);
				} else {
					close_menu();
				}
			} else if (event.key === 'Escape') {
				close_menu();
			}
		});
		document.addEventListener('mousedown', function (event) {
			if (event.target !== input && !menu.contains(event.target)) {
				close_menu();
			}
		});
		window.addEventListener('resize', close_menu);
		window.addEventListener('scroll', function () {
			if (menu.hidden === false) {
				position_menu();
			}
		}, true);
	}

	function init_autocomplete_all() {
		document.querySelectorAll('input[data-autocomplete]').forEach(function (input) {
			init_autocomplete_input(input);
		});
	}

	function init_all() {
		init_theme();
		init_page_loader();
		init_lightbox();
		init_favorite_ajax();
		init_validated_toggle();
		init_language_switch();
		init_advanced_filters();
		init_autocomplete_all();
		init_confirm_forms();
		init_form_polish();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init_all);
	} else {
		init_all();
	}
})();
