<?php
/**
 * Map suggest endpoint for cave name and commune autocomplete
 *
 * Validated caves only, up to 50 rows. Results include a plain value (what
 * the free-text filter input should contain) and a label, plus coordinates
 * when available so the map can centre on a picked suggestion.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module\Map;

use Skeleton\Application\Web\Module;
use Skeleton\Database\Database;

class Suggest extends Module {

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
		$field = (string) ($_GET['field'] ?? '');
		$query = trim((string) ($_GET['q'] ?? ''));
		$results = [];

		if ($query !== '' && in_array($field, [ 'name', 'location' ], true) === true) {
			$database = Database::get();
			if ($field === 'name') {
				$rows = $database->get_all(
					'SELECT c.name, c.location, c.latitude, c.longitude FROM topo_cave c
					WHERE c.archived IS NULL
					AND c.validated = 1
					AND c.name LIKE ?
					ORDER BY c.name
					LIMIT 50',
					[ '%' . $query . '%' ]
				);
				foreach ($rows as $row) {
					$label = (string) $row['name'];
					if ((string) $row['location'] !== '') {
						$label .= ' (' . (string) $row['location'] . ')';
					}
					$result = [
						'id' => (string) $row['name'],
						'value' => (string) $row['name'],
						'text' => $label,
					];
					if ($row['latitude'] !== null && $row['longitude'] !== null) {
						$result['lat'] = (float) $row['latitude'];
						$result['lng'] = (float) $row['longitude'];
					}
					$results[] = $result;
				}
			} else {
				$rows = $database->get_all(
					'SELECT c.location, AVG(c.latitude) AS lat, AVG(c.longitude) AS lng
					FROM topo_cave c
					WHERE c.archived IS NULL
					AND c.validated = 1
					AND c.location IS NOT NULL
					AND c.location <> ?
					AND c.location LIKE ?
					GROUP BY c.location
					ORDER BY c.location
					LIMIT 50',
					[ '', '%' . $query . '%' ]
				);
				foreach ($rows as $row) {
					$result = [
						'id' => (string) $row['location'],
						'value' => (string) $row['location'],
						'text' => (string) $row['location'],
					];
					if ($row['lat'] !== null && $row['lng'] !== null) {
						$result['lat'] = (float) $row['lat'];
						$result['lng'] = (float) $row['lng'];
					}
					$results[] = $result;
				}
			}
		}

		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode([ 'results' => $results ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}
}
