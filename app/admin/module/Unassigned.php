<?php
/**
 * Admin module Unassigned
 *
 * Review queue for active files without a cave link: paged list, country
 * folder filter, select2 ajax cave assignment per row and apply action.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Unassigned extends Module {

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
	protected ?string $template = 'unassigned.twig';

	/**
	 * Display the unassigned file queue
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();

		$pager = new \Pager_Web('Topo_File');
		$pager->add_condition('archived', 'IS', null);
		$pager->add_condition('topo_cave_id', 'IS', null);

		$folders = \Topo_File::get_folder_counts();
		$folder_names = array_map(function ($row) {
			return (string) $row['folder'];
		}, $folders);
		$filter_country = (string) ($_GET['country'] ?? '');
		if ($filter_country !== '' && in_array($filter_country, $folder_names, true)) {
			$root_folder = \Topo_File::get_root_folder();
			if ($root_folder !== null) {
				$pager->add_condition('relative_path', 'LIKE', $root_folder . '/' . $filter_country . '/%');
			} else {
				$pager->add_condition('relative_path', 'LIKE', '%/' . $filter_country . '/%');
			}
		} else {
			$filter_country = '';
		}

		if (isset($_GET['q']) === true || isset($_GET['country']) === true) {
			\Pager_Sticky::forget_current('Topo_File');
		}
		$search = trim((string) ($_GET['q'] ?? ''));
		if ($search !== '') {
			$pager->set_search($search, [ 'filename', 'relative_path' ]);
		}

		$pager->add_sort_permission('id');
		$pager->add_sort_permission('filename');
		$pager->add_sort_permission('relative_path');
		$pager->set_sort('id');
		$pager->set_direction('asc');
		$pager->page();

		$template->assign('pager', $pager);
		$template->assign('header_filename', $pager->create_header(\Language::translate('File'), 'filename'));
		$template->assign('header_folder', $pager->create_header(\Language::translate('Folder'), 'relative_path'));
		$template->assign('folders', $folders);
		$template->assign('filter_country', $filter_country);
		$template->assign('filter_search', $search);
		$template->assign('return_to', (string) ($_SERVER['REQUEST_URI'] ?? '/unassigned'));
	}

	/**
	 * Suggest caves for the review-queue pickers
	 *
	 * @access public
	 */
	public function display_suggest_caves(): void {
		$query = trim((string) ($_GET['q'] ?? ''));
		$exclude = (int) ($_GET['exclude'] ?? 0);
		$results = [];

		if ($query !== '') {
			$database = Database::get();
			$rows = $database->get_all(
				'SELECT c.id, c.name, c.location FROM topo_cave c
				WHERE c.archived IS NULL
				AND (c.name LIKE ? OR c.location LIKE ?)
				AND (? = 0 OR c.id <> ?)
				ORDER BY c.name
				LIMIT 50',
				[ '%' . $query . '%', '%' . $query . '%', $exclude, $exclude ]
			);

			foreach ($rows as $row) {
				$label = (string) $row['name'];
				if ((string) $row['location'] !== '') {
					$label .= ' (' . (string) $row['location'] . ')';
				}
				$results[] = [ 'id' => (string) $row['id'], 'text' => $label ];
			}
		}

		header('Content-Type: application/json');
		echo json_encode([ 'results' => $results ]);
		exit;
	}

	/**
	 * Assign caves from the review queue
	 *
	 * @access public
	 */
	public function display_save(): void {
		$assignments = (array) ($_POST['assignments'] ?? []);
		$applied = 0;

		foreach ($assignments as $file_id => $cave_id) {
			$file = $this->get_file_by_id((int) $file_id);
			if ($file === null || $file->topo_cave_id !== null || $file->archived !== null) {
				continue;
			}

			$cave_id = (int) $cave_id;
			if ($cave_id === 0) {
				continue;
			}

			try {
				$cave = \Topo_Cave::get_by_id($cave_id);
			} catch (\Exception $e) {
				continue;
			}
			if ($cave->id === null || $cave->archived !== null) {
				continue;
			}

			$file->topo_cave_id = $cave->id;
			$file->save();
			\Topo_Link_Archive::remove((int) $file->id, (int) $cave->id);
			$applied++;
		}

		Session::set_sticky('unassigned_result', [ 'assigned' => $applied ]);

		$return_to = (string) ($_POST['return_to'] ?? '');
		if (str_starts_with($return_to, '/unassigned') === false || str_starts_with($return_to, '//') === true) {
			$return_to = '/unassigned';
		}
		Session::redirect($return_to);
	}

	/**
	 * Get a file row by id
	 *
	 * @access private
	 * @param int $file_id
	 * @return ?\Topo_File $file
	 */
	private function get_file_by_id(int $file_id): ?\Topo_File {
		if ($file_id <= 0) {
			return null;
		}
		try {
			$file = \Topo_File::get_by_id($file_id);
		} catch (\Exception $e) {
			return null;
		}
		if ($file->id === null) {
			return null;
		}

		return $file;
	}
}
