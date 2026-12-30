<?php
/**
 * Translations
 *
 * Collects the source strings used by the frontend JavaScript so layouts can
 * expose the active language's translations to base.js and map.js.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Translations {

	/**
	 * Source strings used from JavaScript (passed through topo_t())
	 *
	 * @var array<string> $javascript_sources
	 */
	private const JAVASCRIPT_SOURCES = [
		'File',
		'The file could not be loaded.',
		'Loading…',
		'File preview',
		'Open file',
		'Remove the star',
		'Star as favorite',
		'Search…',
		'Search options',
		'Please enter %n% or more characters',
		'No results found',
		'Searching…',
		'Loading more results…',
		'You can only select %n% item',
		'You can only select %n% items',
		'OpenFreeMap vector map with hillshade and contour lines from Mapterhorn, plus optional 3D terrain.',
		'OpenTopoMap topographic raster with contour lines and hillshade from OpenStreetMap and SRTM data.',
		'OpenStreetMap standard street map, useful as a simple reference background.',
		'− %depth% m deep',
		'0 m deep',
		'Development: %length% m',
		'%count% file',
		'%count% files',
		'%count% document',
		'%count% documents',
		'Loading description…',
		'Open cave detail',
		'Share page',
		'%length% m development',
		'Depth',
		'Development',
		'Coordinates',
		'Navigate',
		'Description',
		'Previous',
		'Next',
		'No description available yet.',
		'Showing caves in the current map view.',
		'Centered on %label%.',
		'No commune found.',
		'Position: %latitude%, %longitude%',
		'(±%accuracy% m)',
		'%count% cave entrance in view',
		'%count% cave entrances in view',
		'(capped)',
		'Loading caves in view…',
		'Loading all caves…',
		'The caves could not be loaded.',
		'No caves match the current filters.',
		'My position',
		'Your position is unavailable. Allow location access (https only) and try again.',
		'The browser reports an accuracy of ±%accuracy% m (more than 100 m). Use this point anyway?',
		'The new point is %distance% m from the current entrance point (more than 1 km). Use this point anyway?',
		'Geolocation is not available in this browser.',
		'Your position is unavailable.',
		'Choose a cave and files to preview the destination path(s).',
		'Destination folder',
		'Suggested',
		'Existing folder',
		'Could not resolve the preview path.',
		'Archive this cave?',
		'Upload failed: %message%',
		'unknown error',
		'Upload failed',
	];

	/**
	 * Get the translation map for frontend JavaScript
	 *
	 * @access public
	 * @return array<string, string>
	 */
	public static function javascript_map(): array {
		$translations = [];
		foreach (self::JAVASCRIPT_SOURCES as $source) {
			$translations[$source] = \Language::translate($source);
		}

		return $translations;
	}
}
