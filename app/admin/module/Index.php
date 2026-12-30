<?php
/**
 * Admin module Index
 *
 * Dashboard: validated catalogue overview, triage shortcut with live count,
 * files and unassigned queue counters, recent validated caves and NAS status.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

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
	 * Display method
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$db = Database::get();

		$counts = [
			'validated_caves' => (int) $db->get_one('SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL AND validated = 1'),
			'unvalidated_caves' => (int) $db->get_one('SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL AND validated = 0'),
			'total_caves' => (int) $db->get_one('SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL'),
			'files' => (int) $db->get_one('SELECT COUNT(*) FROM topo_file WHERE archived IS NULL'),
			'unassigned_files' => (int) $db->get_one('SELECT COUNT(*) FROM topo_file WHERE archived IS NULL AND topo_cave_id IS NULL'),
			'uploaded_files' => (int) $db->get_one("SELECT COUNT(*) FROM topo_file WHERE archived IS NULL AND source = 'upload'"),
			'caves_with_files' => (int) $db->get_one('SELECT COUNT(DISTINCT topo_cave_id) FROM topo_file WHERE archived IS NULL AND topo_cave_id IS NOT NULL'),
		];

		$template->assign('counts', $counts);
		$template->assign('nas_configured', \Topo_Nas::is_configured());
		$template->assign('recent_caves', $db->get_all(
			'SELECT id, uuid, name, location, country, depth_m, length_m, validated, updated, created
			FROM topo_cave
			WHERE archived IS NULL AND validated = 1
			ORDER BY COALESCE(updated, created) DESC, id DESC
			LIMIT 8'
		));
		$template->assign('countries', $db->get_all(
			"SELECT country, COUNT(*) AS total
			FROM topo_cave
			WHERE archived IS NULL AND validated = 1 AND country <> ''
			GROUP BY country
			ORDER BY total DESC, country
			LIMIT 8"
		));
	}
}
