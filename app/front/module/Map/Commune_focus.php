<?php
/**
 * Map commune focus endpoint
 *
 * GET location: average coordinates of validated coordinate-bearing caves in
 * the commune, plus the count. Echo-then-exit JSON.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module\Map;

use Skeleton\Application\Web\Module;
use Skeleton\Database\Database;

class Commune_focus extends Module {

	/**
	 * Login required
	 *
	 * @var bool $login_required
	 */
	protected bool $login_required = true;

	/**
	 * No template
	 *
	 * @access protected
	 * @var ?string $template
	 */
	protected ?string $template = null;

	/**
	 * Display method
	 *
	 * @access public
	 */
	public function display(): void {
		$location = trim((string) ($_GET['location'] ?? ''));
		$centre = null;
		$count = 0;
		$matched_location = null;

		if ($location !== '') {
			$database = Database::get();
			$latitudes = [];
			$longitudes = [];
			foreach ($database->get_all(
				'SELECT c.location, c.latitude, c.longitude FROM topo_cave c
				WHERE c.archived IS NULL
				AND c.validated = 1
				AND c.location = ?
				AND c.latitude IS NOT NULL
				AND c.longitude IS NOT NULL',
				[ $location ]
			) as $row) {
				if ($matched_location === null) {
					$matched_location = (string) $row['location'];
				}
				$latitudes[] = (float) $row['latitude'];
				$longitudes[] = (float) $row['longitude'];
			}
			$count = count($latitudes);
			if ($count > 0) {
				$centre = [
					'lat' => array_sum($latitudes) / $count,
					'lng' => array_sum($longitudes) / $count,
				];
			}
		}

		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode([ 'centre' => $centre, 'count' => $count, 'location' => $matched_location ]);
		exit;
	}
}
