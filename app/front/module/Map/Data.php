<?php
/**
 * Map data endpoint
 *
 * Returns every validated cave with coordinates as JSON. Echo-then-exit.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module\Map;

use Skeleton\Application\Web\Module;
use Skeleton\Database\Database;

class Data extends Module {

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
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');

		$database = Database::get();
		$rows = $database->get_all(
			'SELECT c.id, c.uuid, c.name, c.location, c.country, c.province,
				c.latitude, c.longitude, c.depth_m, c.length_m,
				(SELECT COUNT(*) FROM topo_file f
					WHERE f.archived IS NULL
					AND (
						f.topo_cave_id = c.id
						OR EXISTS (
							SELECT 1 FROM topo_file_cave fc
							WHERE fc.topo_file_id = f.id
							AND fc.topo_cave_id = c.id
							AND fc.archived IS NULL
						)
					)
				) AS file_count
			FROM topo_cave c
			WHERE c.archived IS NULL
			AND c.validated = 1
			AND c.latitude IS NOT NULL
			AND c.longitude IS NOT NULL
			ORDER BY c.name, c.id'
		);

		$caves = [];
		foreach ($rows as $row) {
			if (is_numeric($row['latitude']) === false || is_numeric($row['longitude']) === false) {
				continue;
			}

			$caves[] = [
				'id' => (int) $row['id'],
				'uuid' => (string) $row['uuid'],
				'name' => (string) $row['name'],
				'location' => (string) $row['location'],
				'country' => (string) $row['country'],
				'province' => $row['province'] === null ? '' : (string) $row['province'],
				'latitude' => (float) $row['latitude'],
				'longitude' => (float) $row['longitude'],
				'depth_m' => $row['depth_m'] === null ? null : (int) $row['depth_m'],
				'length_m' => $row['length_m'] === null ? null : (int) $row['length_m'],
				'file_count' => (int) $row['file_count'],
				'navigation' => \Public_View::navigation_links((float) $row['latitude'], (float) $row['longitude'], ''),
				'url' => '/cave/' . rawurlencode((string) $row['uuid']),
				'share_url' => '/share?uuid=' . rawurlencode((string) $row['uuid']),
			];
		}

		echo json_encode([ 'caves' => $caves ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}
}
