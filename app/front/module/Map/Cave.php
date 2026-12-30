<?php
/**
 * Map cave description endpoint
 *
 * GET uuid, optional language=en|nl|fr. Returns the sanitized description HTML
 * for one validated active cave, fetched only when a map popup or detail
 * drawer opens so the map list response stays small and fast.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module\Map;

use Skeleton\Application\Web\Module;
use Skeleton\Database\Database;

class Cave extends Module {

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
		$uuid = trim((string) ($_GET['uuid'] ?? ''));
		$language = (string) ($_GET['language'] ?? 'en');
		if (in_array($language, [ 'en', 'nl', 'fr' ], true) === false) {
			$language = 'en';
		}

		$description = '';
		if ($uuid !== '') {
			$database = Database::get();
			$row = $database->get_all(
				'SELECT description, description_fr, description_nl
				FROM topo_cave
				WHERE uuid = ?
				AND archived IS NULL
				AND validated = 1
				LIMIT 1',
				[ $uuid ]
			);
			if (count($row) > 0) {
				$fields = [ 'en' => 'description', 'nl' => 'description_nl', 'fr' => 'description_fr' ];
				foreach (array_values(array_unique([ $language, 'en', 'nl', 'fr' ])) as $code) {
					$field = $fields[$code];
					$candidate = (string) ($row[0][$field] ?? '');
					if (trim($candidate) !== '') {
						$description = $candidate;
						break;
					}
				}
			}
		}

		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode([ 'description_html' => \Html_Sanitizer::plain_to_html(trim($description)) ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}
}
