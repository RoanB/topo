<?php
/**
 * Admin module Import
 *
 * Grottocenter GeoJSON/CSV upload import, NAS configuration status and the
 * pure-database rematch sweep (no web scan button).
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Import extends Module {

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
	protected ?string $template = 'import.twig';

	/**
	 * Display import form and NAS status
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$db = Database::get();

		$template->assign('nas_configured', \Topo_Nas::is_configured());
		$nas_settings = \Topo_Nas::settings();
		$template->assign('nas_transport', (string) ($nas_settings['transport'] ?? 'filestation'));
		$template->assign('nas_folder_path', (string) ($nas_settings['folder_path'] ?? ''));
		$template->assign('stats', [
			'caves' => (int) $db->get_one('SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL'),
			'validated' => (int) $db->get_one('SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL AND validated = 1'),
			'unvalidated' => (int) $db->get_one('SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL AND validated = 0'),
			'files' => (int) $db->get_one('SELECT COUNT(*) FROM topo_file WHERE archived IS NULL'),
			'unassigned' => (int) $db->get_one('SELECT COUNT(*) FROM topo_file WHERE archived IS NULL AND topo_cave_id IS NULL'),
			'uploaded' => (int) $db->get_one("SELECT COUNT(*) FROM topo_file WHERE archived IS NULL AND source = 'upload'"),
		]);
	}

	/**
	 * Process the Grottocenter upload
	 *
	 * @access public
	 */
	public function display_grottocenter(): void {
		$geojson_path = $this->get_upload_path('geojson_file');
		$csv_path = $this->get_upload_path('csv_file');

		if ($geojson_path === null && $csv_path === null) {
			Session::set_sticky('import_result', [ 'error' => 'no_import_file' ]);
			Session::redirect('/import');
		}

		try {
			$result = \Topo_Grottocenter_Import::run($geojson_path ?? '', $csv_path);
		} catch (\Exception $e) {
			error_log('Grottocenter import failed: ' . $e->getMessage());
			Session::set_sticky('import_result', [ 'error' => 'import_failed', 'message' => $e->getMessage() ]);
			Session::redirect('/import');
		}

		Session::set_sticky('import_result', [ 'imported' => $result ]);
		Session::redirect('/import');
	}

	/**
	 * Re-run the matcher over unassigned indexed files
	 *
	 * @access public
	 */
	public function display_rematch(): void {
		try {
			if (\Topo_Nas::is_configured() === false) {
				Session::set_sticky('import_result', [ 'error' => 'nas_not_configured' ]);
				Session::redirect('/import');
			}

			$scanner = new \Topo_Scanner(\Topo_Nas::create());
			$stats = $scanner->rematch();
		} catch (\Exception $e) {
			Session::set_sticky('import_result', [ 'error' => 'rematch_failed', 'message' => $e->getMessage() ]);
			Session::redirect('/import');
		}

		Session::set_sticky('import_result', [ 'rematch' => $stats ]);
		Session::redirect('/import');
	}

	/**
	 * Get an uploaded file's temporary path when it uploaded cleanly
	 *
	 * @access private
	 * @param string $field
	 * @return ?string $path
	 */
	private function get_upload_path(string $field): ?string {
		if (isset($_FILES[$field]) === false || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
			return null;
		}

		return (string) $_FILES[$field]['tmp_name'];
	}
}
