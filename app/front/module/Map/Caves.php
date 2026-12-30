<?php
/**
 * Map caves endpoint
 *
 * GET bounds north, south, east, west plus optional filters: name, country,
 * with_topos, traversee, depth_min/max, length_min/max (development).
 * `all=1` ignores the bounding box so the map filter and Show all actions can
 * fit every matching cave. Validated caves only, ordered by name, max 1000 rows. Descriptions
 * are fetched lazily per cave through /map/cave when a detail drawer or popup
 * opens.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module\Map;

use Skeleton\Application\Web\Module;
use Skeleton\Database\Database;

class Caves extends Module {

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
		$north = isset($_GET['north']) && is_numeric($_GET['north']) === true ? (float) $_GET['north'] : 51.6;
		$south = isset($_GET['south']) && is_numeric($_GET['south']) === true ? (float) $_GET['south'] : 49.4;
		$east = isset($_GET['east']) && is_numeric($_GET['east']) === true ? (float) $_GET['east'] : 6.6;
		$west = isset($_GET['west']) && is_numeric($_GET['west']) === true ? (float) $_GET['west'] : 2.4;

		$north = max(-90.0, min(90.0, $north));
		$south = max(-90.0, min(90.0, $south));
		if ($south > $north) {
			$swap = $south;
			$south = $north;
			$north = $swap;
		}
		if ($west > $east) {
			$swap = $west;
			$west = $east;
			$east = $swap;
		}

		$with_topos = trim((string) ($_GET['with_topos'] ?? '')) === '1';
		$name = trim((string) ($_GET['name'] ?? ''));
		$country = trim((string) ($_GET['country'] ?? ''));
		$traversee = (string) ($_GET['traversee'] ?? '');
		$all = trim((string) ($_GET['all'] ?? '')) === '1';

		$database = Database::get();
		$sql = 'SELECT c.id, c.uuid, c.name, c.location, c.country, c.province,
				c.latitude, c.longitude, c.depth_m, c.length_m
			FROM topo_cave c
			WHERE c.archived IS NULL
			AND c.validated = 1
			AND c.latitude IS NOT NULL
			AND c.longitude IS NOT NULL';
		$params = [];

		if ($all === false) {
			$sql .= ' AND c.latitude BETWEEN ? AND ?
				AND c.longitude BETWEEN ? AND ?';
			$params = [
				(string) $south,
				(string) $north,
				(string) $west,
				(string) $east,
			];
		}

		if ($with_topos === true) {
			$with_file_ids = \Topo_Cave::get_with_file_ids();
			if (count($with_file_ids) === 0) {
				$sql .= ' AND 1 = 0';
			} else {
				$sql .= ' AND c.id IN (' . implode(',', array_fill(0, count($with_file_ids), '?')) . ')';
				$params = array_merge($params, array_map('strval', $with_file_ids));
			}
		}
		if ($name !== '') {
			$sql .= ' AND c.name LIKE ?';
			$params[] = '%' . $name . '%';
		}
		if ($country !== '') {
			$sql .= ' AND c.country = ?';
			$params[] = $country;
		}
		if ($traversee === 'yes') {
			$sql .= ' AND EXISTS (SELECT 1 FROM topo_traversee t WHERE t.archived IS NULL AND (t.cave_a_id = c.id OR t.cave_b_id = c.id))';
		} elseif ($traversee === 'no') {
			$sql .= ' AND NOT EXISTS (SELECT 1 FROM topo_traversee t WHERE t.archived IS NULL AND (t.cave_a_id = c.id OR t.cave_b_id = c.id))';
		}

		$numeric_filters = [
			'depth_min' => [ 'depth_m', '>=' ],
			'depth_max' => [ 'depth_m', '<=' ],
			'length_min' => [ 'length_m', '>=' ],
			'length_max' => [ 'length_m', '<=' ],
		];
		foreach ($numeric_filters as $key => $target) {
			$value = trim((string) ($_GET[$key] ?? ''));
			if ($value !== '' && is_numeric($value) === true) {
				$sql .= ' AND c.' . $target[0] . ' ' . $target[1] . ' ?';
				$params[] = (string) (int) $value;
			}
		}

		$sql .= ' ORDER BY c.name ASC, c.id ASC LIMIT 1000';

		$rows = $database->get_all($sql, $params);
		$file_counts = [];
		if (count($rows) > 0) {
			$ids = array_map(function ($row) {
				return (int) $row['id'];
			}, $rows);
			$placeholders = implode(',', array_fill(0, count($ids), '?'));
			$count_rows = $database->get_all(
				'SELECT cave_id, COUNT(DISTINCT file_id) AS total FROM (
					SELECT f.topo_cave_id AS cave_id, f.id AS file_id
					FROM topo_file f
					WHERE f.archived IS NULL
					AND f.topo_cave_id IN (' . $placeholders . ')
					UNION
					SELECT fc.topo_cave_id AS cave_id, fc.topo_file_id AS file_id
					FROM topo_file_cave fc
					JOIN topo_file f2 ON f2.id = fc.topo_file_id AND f2.archived IS NULL
					WHERE fc.archived IS NULL
					AND fc.topo_cave_id IN (' . $placeholders . ')
				) answer_counts
				GROUP BY cave_id',
				array_merge($ids, $ids)
			);
			foreach ($count_rows as $count_row) {
				$file_counts[(int) $count_row['cave_id']] = (int) $count_row['total'];
			}
		}

		$results = [];
		foreach ($rows as $row) {
			$results[] = [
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
				'file_count' => $file_counts[(int) $row['id']] ?? 0,
				'navigation' => \Public_View::navigation_links((float) $row['latitude'], (float) $row['longitude'], ''),
				'url' => '/cave/' . rawurlencode((string) $row['uuid']),
				'share_url' => '/share?uuid=' . rawurlencode((string) $row['uuid']),
			];
		}

		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode([ 'results' => $results ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}
}
