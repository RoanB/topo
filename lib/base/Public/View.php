<?php
/**
 * Public_View
 *
 * Small front-end view helpers: absolute site URLs and external navigation
 * links for cave entrance coordinates.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Public_View {

	/**
	 * Build an absolute URL on the current host
	 *
	 * @access public
	 * @param string $path
	 * @return string $url
	 */
	public static function site_url(string $path = '/'): string {
		$scheme = 'https';
		if (
			(isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off') === false
			&& (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) === false || strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) !== 'https')
			&& (isset($_SERVER['REQUEST_SCHEME']) === true && $_SERVER['REQUEST_SCHEME'] === 'http')
		) {
			$scheme = 'http';
		}

		$host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'topo.buysse.io'));
		if ($host === '') {
			$host = 'topo.buysse.io';
		}

		if ($path === '') {
			$path = '/';
		}
		if ($path[0] !== '/') {
			$path = '/' . $path;
		}

		return $scheme . '://' . $host . $path;
	}

	/**
	 * Build navigation links for coordinates or an address
	 *
	 * @access public
	 * @param mixed $latitude
	 * @param mixed $longitude
	 * @param string $address
	 * @return array $links Provider name => URL
	 */
	public static function navigation_links($latitude, $longitude, string $address = ''): array {
		$address = trim($address);
		$has_coordinates = is_numeric($latitude) && is_numeric($longitude);
		if ($has_coordinates) {
			$lat = (float) $latitude;
			$lng = (float) $longitude;
			$has_coordinates = $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && ($lat != 0 || $lng != 0);
		}

		if ($has_coordinates === false && $address === '') {
			return [];
		}

		if ($has_coordinates) {
			$coordinates = $lat . ',' . $lng;

			return [
				'OpenStreetMap' => 'https://www.openstreetmap.org/directions?to=' . rawurlencode($coordinates),
				'Google Maps' => 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($coordinates),
				'Apple Maps' => 'https://maps.apple.com/?daddr=' . rawurlencode($coordinates) . '&dirflg=d',
				'Waze' => 'https://www.waze.com/ul?ll=' . rawurlencode($coordinates) . '&navigate=yes',
			];
		}

		return [
			'OpenStreetMap' => 'https://www.openstreetmap.org/search?query=' . rawurlencode($address),
			'Google Maps' => 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($address),
			'Apple Maps' => 'https://maps.apple.com/?daddr=' . rawurlencode($address) . '&dirflg=d',
			'Waze' => 'https://www.waze.com/ul?q=' . rawurlencode($address) . '&navigate=yes',
		];
	}
}
