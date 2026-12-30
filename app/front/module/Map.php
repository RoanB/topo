<?php
/**
 * Front module Map
 *
 * Validated-only terrain map page (standard layout). All JSON endpoints live
 * in app/front/module/Map/{Data,Caves,Suggest,Commune_focus}.php.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;

class Map extends Module {

	/**
	 * Login required
	 *
	 * @var bool $login_required
	 */
	protected bool $login_required = true;

	/**
	 * Template
	 *
	 * @access protected
	 * @var string $template
	 */
	protected ?string $template = 'map.twig';

	/**
	 * Display method
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();

		$keys = [
			'name', 'country', 'with_topos', 'traversee',
			'depth_min', 'depth_max', 'length_min', 'length_max',
		];
		$filters = [];
		foreach ($keys as $key) {
			$filters[$key] = trim((string) ($_GET[$key] ?? ''));
		}

		$countries = \Skeleton\Database\Database::get()->get_column(
			"SELECT DISTINCT country FROM topo_cave WHERE archived IS NULL AND validated = 1 AND country <> '' ORDER BY country"
		);

		$template->assign('focus_location', trim((string) ($_GET['location'] ?? '')));
		$template->assign('map_filters', $filters);
		$template->assign('filter_name', $filters['name']);
		$template->assign('countries', array_map('strval', $countries));
	}
}
