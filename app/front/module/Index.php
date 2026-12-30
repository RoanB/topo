<?php
/**
 * Front module Index
 *
 * Dashboard of the private grotto index: headline counts, recently updated
 * caves and quick links into the catalogue and the terrain map.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Database\Database;

class Index extends Module {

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
	protected ?string $template = 'index.twig';

	/**
	 * Remember whether the advanced filter sidebar is open for this session
	 *
	 * @access public
	 */
	public function display_set_advanced(): void {
		$advanced = (isset($_POST['advanced']) === true && (string) $_POST['advanced'] === 'true') ? 'true' : 'false';
		$_SESSION['advanced_search'] = $advanced;

		header('Content-Type: application/json; charset=utf-8');
		echo json_encode([ 'advanced_search' => $advanced ]);
		exit;
	}

	/**
	 * Display the dashboard
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$database = Database::get();

		$counts = [
			'caves' => (int) $database->get_one(
				'SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL AND validated = 1'
			),
			'caves_with_files' => (int) $database->get_one(
				'SELECT COUNT(DISTINCT c.id) FROM topo_cave c
				WHERE c.archived IS NULL AND c.validated = 1
				AND (
					EXISTS (SELECT 1 FROM topo_file f WHERE f.archived IS NULL AND f.topo_cave_id = c.id)
					OR EXISTS (
						SELECT 1 FROM topo_file_cave fc
						JOIN topo_file f2 ON f2.id = fc.topo_file_id AND f2.archived IS NULL
						WHERE fc.archived IS NULL AND fc.topo_cave_id = c.id
					)
				)'
			),
			'files' => (int) $database->get_one(
				'SELECT COUNT(DISTINCT f.id) FROM topo_file f
				WHERE f.archived IS NULL
				AND (
					EXISTS (SELECT 1 FROM topo_cave c WHERE c.id = f.topo_cave_id AND c.archived IS NULL AND c.validated = 1)
					OR EXISTS (
						SELECT 1 FROM topo_file_cave fc
						JOIN topo_cave c2 ON c2.id = fc.topo_cave_id AND c2.archived IS NULL AND c2.validated = 1
						WHERE fc.topo_file_id = f.id AND fc.archived IS NULL
					)
				)'
			),
			'countries' => (int) $database->get_one(
				"SELECT COUNT(DISTINCT country) FROM topo_cave
				WHERE archived IS NULL AND validated = 1 AND country <> ''"
			),
		];

		$recent_caves = $database->get_all(
			'SELECT c.id, c.uuid, c.name, c.location, c.country, c.province,
				c.depth_m, c.length_m, c.created, c.updated,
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
			WHERE c.archived IS NULL AND c.validated = 1
			ORDER BY COALESCE(c.updated, c.created) DESC, c.id DESC
			LIMIT 8'
		);

		$countries = $database->get_all(
			"SELECT country, COUNT(*) AS total
			FROM topo_cave
			WHERE archived IS NULL AND validated = 1 AND country <> ''
			GROUP BY country
			ORDER BY total DESC, country
			LIMIT 8"
		);

		$template->assign('counts', $counts);
		$template->assign('recent_caves', $recent_caves);
		$template->assign('countries', $countries);
	}
}
