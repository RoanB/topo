<?php
/**
 * Front module Cave
 *
 * Validated-only cave list and cave detail page with file lightbox, links,
 * rigging, files and traversées, plus file streaming. Every query applies the
 * validated gate and hides archived caves/files. Front editing actions are
 * disabled for now (FRONT_EDITING_ENABLED) and internal notes stay admin-only.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Cave extends Module {

	/**
	 * Front editing actions enabled flag
	 *
	 * @var bool $front_editing_enabled
	 */
	private const FRONT_EDITING_ENABLED = false;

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
	protected ?string $template = 'caves.twig';

	/**
	 * Display the validated cave list
	 *
	 * @access public
	 */
	public function display(): void {
		// Route /cave/<uuid> sets $_GET['uuid'] and leaves the default action.
		if (isset($_GET['uuid']) === true && trim((string) $_GET['uuid']) !== '' && isset($_GET['action']) === false) {
			$this->display_detail();
			return;
		}

		$template = Template::get();

		// Public cave overview shows 100 items per page. Clear the sticky state
		// so an older session with the 20-item default does not override it.
		\Skeleton\Pager\Config::$items_per_page = 100;
		\Skeleton\Pager\Config::$per_page_list = [ 100 ];
		\Pager_Sticky::forget_current('Topo_Cave');

		$pager = new \Pager_Web('Topo_Cave');
		$pager->set_per_page(100);

		$filters = [
			'name' => trim((string) ($_GET['name'] ?? '')),
			'location' => trim((string) ($_GET['location'] ?? '')),
			'country' => trim((string) ($_GET['country'] ?? '')),
			'has_files' => (string) ($_GET['has_files'] ?? ''),
			'traversee' => (string) ($_GET['traversee'] ?? ''),
			'depth_min' => trim((string) ($_GET['depth_min'] ?? '')),
			'depth_max' => trim((string) ($_GET['depth_max'] ?? '')),
			'length_min' => trim((string) ($_GET['length_min'] ?? '')),
			'length_max' => trim((string) ($_GET['length_max'] ?? '')),
			'has_coordinates' => (string) ($_GET['has_coordinates'] ?? ''),
		];

		if (!in_array($filters['has_files'], [ '', 'yes', 'no' ], true)) {
			$filters['has_files'] = '';
		}
		if (!in_array($filters['traversee'], [ '', 'yes', 'no' ], true)) {
			$filters['traversee'] = '';
		}
		if (!in_array($filters['has_coordinates'], [ '', 'yes', 'no' ], true)) {
			$filters['has_coordinates'] = '';
		}

		$pager->add_condition('archived', 'IS', null);
		$pager->add_condition('validated', '=', 1);

		if ($filters['name'] !== '') {
			$pager->add_condition('name', 'LIKE', '%' . $filters['name'] . '%');
		}
		if ($filters['location'] !== '') {
			$pager->add_condition('location', 'LIKE', '%' . $filters['location'] . '%');
		}
		if ($filters['country'] !== '') {
			$pager->add_condition('country', '=', $filters['country']);
		}
		if ($filters['has_files'] === 'yes') {
			$pager->add_condition('id', 'IN', \Topo_Cave::get_with_file_ids());
		} elseif ($filters['has_files'] === 'no') {
			$pager->add_condition('id', 'NOT IN', \Topo_Cave::get_with_file_ids());
		}
		if ($filters['traversee'] === 'yes') {
			$pager->add_condition('id', 'IN', \Topo_Traversee::get_caves_with_traversee_ids());
		} elseif ($filters['traversee'] === 'no') {
			$pager->add_condition('id', 'IN', \Topo_Traversee::get_caves_without_traversee_ids());
		}
		foreach ([ 'depth_min' => [ 'depth_m', '>=' ], 'depth_max' => [ 'depth_m', '<=' ], 'length_min' => [ 'length_m', '>=' ], 'length_max' => [ 'length_m', '<=' ] ] as $key => $target) {
			if ($filters[$key] !== '' && ctype_digit(ltrim($filters[$key], '-')) === true) {
				$pager->add_condition($target[0], $target[1], (int) $filters[$key]);
			} else {
				$filters[$key] = '';
			}
		}
		if ($filters['has_coordinates'] === 'yes') {
			$pager->add_condition('latitude', 'IS NOT', null);
		} elseif ($filters['has_coordinates'] === 'no') {
			$pager->add_condition('latitude', 'IS', null);
		}

		$has_filter_params = false;
		foreach (array_keys($filters) as $key) {
			if (isset($_GET[$key]) === true) {
				$has_filter_params = true;
				break;
			}
		}
		if ($has_filter_params === true) {
			\Pager_Sticky::forget_current('Topo_Cave');
		}

		$pager->add_sort_permission('name');
		$pager->add_sort_permission('location');
		$pager->add_sort_permission('country');
		$pager->add_sort_permission('depth_m');
		$pager->add_sort_permission('length_m');
		$pager->set_sort('name');
		$pager->set_direction('asc');
		$pager->page();

		$countries = Database::get()->get_column(
			"SELECT DISTINCT country FROM topo_cave WHERE archived IS NULL AND validated = 1 AND country <> '' ORDER BY country"
		);

		$template->assign('pager', $pager);
		$template->assign('filters', $filters);
		$template->assign('countries', array_map('strval', $countries));
		$template->assign('header_name', $pager->create_header(\Language::translate('Name'), 'name'));
		$template->assign('header_location', $pager->create_header(\Language::translate('Commune'), 'location'));
		$template->assign('header_country', $pager->create_header(\Language::translate('Country'), 'country'));
		$template->assign('header_depth', $pager->create_header(\Language::translate('Depth'), 'depth_m'));
		$template->assign('header_length', $pager->create_header(\Language::translate('Development'), 'length_m'));
		$template->assign('stats', $this->get_stats());
		$template->assign('return_to', (string) ($_SERVER['REQUEST_URI'] ?? '/cave'));
	}

	/**
	 * Display one validated cave (uuid)
	 *
	 * @access public
	 */
	public function display_detail(): void {
		$this->template = 'cave_detail.twig';
		$template = Template::get();

		$cave = $this->get_validated_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$template->assign('cave', $cave);
		$template->assign('files', $cave->get_files());
		$template->assign('file_contexts', $this->get_file_contexts($cave));
		$template->assign('archived_links', $this->get_archived_links($cave));
		$template->assign('rigging_lists', \Topo_Rigging_List::get_all_by_cave((int) $cave->id));
		$template->assign('traversee_caves', $cave->get_traversee_caves());
		$template->assign('navigation_links', \Public_View::navigation_links($cave->latitude, $cave->longitude, ''));
		$template->assign('proposal_allowed_extensions', array_keys(\Topo_Upload::ALLOWED_TYPES));
		$template->assign('proposal_max_bytes', \Topo_Upload::max_bytes());
		$template->assign('proposal_description_html', \Html_Sanitizer::plain_to_html((string) $cave->description));
		$template->assign('proposal_description_fr_html', \Html_Sanitizer::plain_to_html((string) $cave->description_fr));
		$template->assign('proposal_description_nl_html', \Html_Sanitizer::plain_to_html((string) $cave->description_nl));
		$template->assign('proposal_origin', 'cave');
		$template->assign('proposal_rigging_html', \Html_Sanitizer::plain_to_html((string) ($cave->rigging ?? '')));
	}

	/**
	 * Toggle/set favorite flag of a file
	 *
	 * @access public
	 */
	public function display_favorite_toggle(): void {
		$this->require_editing_enabled();
		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		if ($file === null || $file->archived !== null) {
			$this->json_or_redirect([ 'error' => 'not_found' ], '/cave');
		}

		if ($this->file_on_validated_cave($file) === false) {
			$this->json_or_redirect([ 'error' => 'not_found' ], '/cave');
		}

		$favorite = (string) ($_POST['favorite'] ?? '');
		$file->favorite = $favorite === '1' ? 1 : 0;
		$file->save();

		$this->json_or_redirect([ 'favorite' => (int) $file->favorite ], $this->safe_return_to('/cave', [ '/cave' ]));
	}

	/**
	 * Archive the link between a validated cave and a primary file
	 *
	 * @access public
	 */
	public function display_link_archive(): void {
		$this->require_editing_enabled();
		$cave = $this->get_validated_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		if ($file === null || (int) ($file->topo_cave_id ?? 0) !== (int) $cave->id) {
			Session::set_sticky('cave_result', [ 'error' => 'link_not_found' ]);
			Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
		}

		$file->topo_cave_id = null;
		$file->save();
		\Topo_Link_Archive::archive((int) $file->id, (int) $cave->id);

		Session::set_sticky('cave_result', [ 'link_archived' => 1 ]);
		Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
	}

	/**
	 * Restore an archived link
	 *
	 * @access public
	 */
	public function display_link_restore(): void {
		$this->require_editing_enabled();
		$cave = $this->get_validated_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		if ($file === null) {
			Session::set_sticky('cave_result', [ 'error' => 'link_not_found' ]);
			Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
		}

		\Topo_Link_Archive::remove((int) $file->id, (int) $cave->id);
		if ($file->archived === null && $file->topo_cave_id === null) {
			$file->topo_cave_id = $cave->id;
			$file->save();
		}

		Session::set_sticky('cave_result', [ 'link_restored' => 1 ]);
		Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
	}

	/**
	 * Link a file to an additional validated cave
	 *
	 * @access public
	 */
	public function display_cave_link(): void {
		$this->require_editing_enabled();
		$cave = $this->get_validated_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		$link_cave = $this->get_validated_cave_by_id((int) ($_POST['link_cave_id'] ?? 0));

		if ($file === null || $file->archived !== null || $link_cave === null) {
			Session::set_sticky('cave_result', [ 'error' => 'link_not_found' ]);
			Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
		}

		if ((int) ($file->topo_cave_id ?? 0) === (int) $link_cave->id || \Topo_File_Cave::is_linked((int) $file->id, (int) $link_cave->id) === true) {
			Session::set_sticky('cave_result', [ 'error' => 'already_linked' ]);
			Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
		}

		\Topo_File_Cave::link((int) $file->id, (int) $link_cave->id);
		\Topo_Link_Archive::remove((int) $file->id, (int) $link_cave->id);

		Session::set_sticky('cave_result', [ 'additional_linked' => (string) $link_cave->name ]);
		Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
	}

	/**
	 * Unlink an additional cave link
	 *
	 * @access public
	 */
	public function display_cave_unlink(): void {
		$this->require_editing_enabled();
		$cave = $this->get_validated_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		$unlink_cave = $this->get_validated_cave_by_id((int) ($_POST['link_cave_id'] ?? 0));
		if ($file === null || $unlink_cave === null || (int) ($file->topo_cave_id ?? 0) === (int) $unlink_cave->id) {
			Session::set_sticky('cave_result', [ 'error' => 'link_not_found' ]);
			Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
		}

		\Topo_File_Cave::unlink((int) $file->id, (int) $unlink_cave->id);
		Session::set_sticky('cave_result', [ 'additional_unlinked' => (string) $unlink_cave->name ]);
		Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
	}

	/**
	 * Link suggested files to this cave
	 *
	 * @access public
	 */
	public function display_suggest_link(): void {
		$this->require_editing_enabled();
		$cave = $this->get_validated_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$linked = 0;
		foreach ((array) ($_POST['files'] ?? []) as $file_id) {
			$file = $this->get_file_by_id((int) $file_id);
			if ($file === null || $file->archived !== null || $file->topo_cave_id !== null) {
				continue;
			}
			$file->topo_cave_id = $cave->id;
			$file->save();
			\Topo_Link_Archive::remove((int) $file->id, (int) $cave->id);
			$linked++;
		}

		Session::set_sticky('cave_result', [ 'linked' => $linked ]);
		Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
	}

	/**
	 * Link another validated cave as a traversée
	 *
	 * @access public
	 */
	public function display_traversee_link(): void {
		$this->require_editing_enabled();
		$cave = $this->get_validated_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$link_cave = $this->get_validated_cave_by_id((int) ($_POST['link_cave_id'] ?? 0));
		if ($link_cave === null || (int) $link_cave->id === (int) $cave->id) {
			Session::set_sticky('cave_result', [ 'error' => 'traversee_not_found' ]);
			Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
		}

		\Topo_Traversee::link((int) $cave->id, (int) $link_cave->id);
		Session::set_sticky('cave_result', [ 'traversee_linked' => (string) $link_cave->name ]);
		Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
	}

	/**
	 * Unlink a traversée
	 *
	 * @access public
	 */
	public function display_traversee_unlink(): void {
		$this->require_editing_enabled();
		$cave = $this->get_validated_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		\Topo_Traversee::unlink((int) $cave->id, (int) ($_POST['unlink_cave_id'] ?? 0));
		Session::set_sticky('cave_result', [ 'traversee_unlinked' => 1 ]);
		Session::redirect($this->safe_return_to($this->cave_detail_uri($cave), [ '/cave' ]));
	}

	/**
	 * Reject front editing requests while front editing is disabled
	 *
	 * @access private
	 */
	private function require_editing_enabled(): void {
		if (self::FRONT_EDITING_ENABLED === true) {
			return;
		}

		http_response_code(403);
		header('Content-Type: text/plain; charset=utf-8');
		echo \Language::translate('Editing is disabled.');
		exit;
	}

	/**
	 * Stream one file from the NAS (front authenticated user)
	 *
	 * @access public
	 */
	public function display_file(): void {
		$file = $this->get_file_by_id((int) ($_GET['topo_file_id'] ?? 0));
		if ($file === null || $file->archived !== null || $this->file_on_validated_cave($file) === false) {
			$this->not_found();
		}

		$this->stream_file($file);
	}

	/**
	 * Suggest validated caves for the front pickers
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
				AND c.validated = 1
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
	 * Stream a file with the standard headers
	 *
	 * @access protected
	 * @param \Topo_File $file
	 */
	protected function stream_file(\Topo_File $file): void {
		$disposition = 'inline';
		if ((string) ($_GET['download'] ?? '') === '1') {
			$disposition = 'attachment';
		}

		try {
			$client = \Topo_Nas::create();
			$temporary_file = tempnam(sys_get_temp_dir(), 'topo-');
			if ($temporary_file === false) {
				throw new \Exception('Could not create a temporary file');
			}
			$client->fetch_to_file($client->get_folder_path() . '/' . $file->relative_path, $temporary_file);
		} catch (\Topo_File_Missing $e) {
			if (isset($temporary_file) === true && is_string($temporary_file) === true) {
				@unlink($temporary_file);
			}
			header('HTTP/1.1 404 Not Found');
			header('Content-Type: text/plain; charset=utf-8');
			echo \Language::translate('The file is no longer available on the NAS.');
			exit;
		} catch (\Exception $e) {
			if (isset($temporary_file) === true && is_string($temporary_file) === true) {
				@unlink($temporary_file);
			}
			header('HTTP/1.1 503 Service Unavailable');
			header('Content-Type: text/plain; charset=utf-8');
			echo \Language::translate('The file could not be loaded from the NAS.');
			exit;
		}

		header('Content-Type: ' . ($file->mime_type === '' ? 'application/octet-stream' : $file->mime_type));
		header('Content-Length: ' . filesize($temporary_file));
		header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode((string) $file->filename) . '"');
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: public, max-age=3600');
		readfile($temporary_file);
		@unlink($temporary_file);
		exit;
	}

	/**
	 * File contexts for detail badges
	 *
	 * @access private
	 * @param \Topo_Cave $cave
	 * @return array $contexts
	 */
	private function get_file_contexts(\Topo_Cave $cave): array {
		$contexts = [];
		foreach ($cave->get_files() as $file) {
			$context = [ 'primary_cave' => null, 'additional_caves' => [] ];
			$primary = $file->get_cave();
			if ($primary !== null && (int) $primary->id !== (int) $cave->id) {
				$context['primary_cave'] = $primary;
			}
			foreach (\Topo_File_Cave::get_cave_ids_by_file((int) $file->id) as $cave_id) {
				if ((int) $cave_id === (int) $cave->id) {
					continue;
				}
				try {
					$context['additional_caves'][] = \Topo_Cave::get_by_id((int) $cave_id);
				} catch (\Exception $e) {
					continue;
				}
			}
			$contexts[(int) $file->id] = $context;
		}

		return $contexts;
	}

	/**
	 * Archived links for a cave
	 *
	 * @access private
	 * @param \Topo_Cave $cave
	 * @return array $archived_links
	 */
	private function get_archived_links(\Topo_Cave $cave): array {
		$archived_links = [];
		foreach (\Topo_Link_Archive::get_by_cave((int) $cave->id) as $link_archive) {
			$file = $this->get_file_by_id((int) $link_archive->topo_file_id);
			if ($file === null || $file->archived !== null) {
				continue;
			}
			$archived_links[] = [ 'archive' => $link_archive, 'file' => $file ];
		}
		usort($archived_links, function ($left, $right) {
			return strcmp((string) $right['archive']->created, (string) $left['archive']->created);
		});

		return $archived_links;
	}

	/**
	 * Does the file belong to at least one active validated cave?
	 *
	 * @access private
	 * @param \Topo_File $file
	 * @return bool
	 */
	private function file_on_validated_cave(\Topo_File $file): bool {
		$database = Database::get();
		$result = $database->get_one(
			'SELECT 1 FROM topo_cave c
			WHERE c.archived IS NULL
			AND c.validated = 1
			AND (
				c.id = (SELECT f.topo_cave_id FROM topo_file f WHERE f.id = ?)
				OR EXISTS (
					SELECT 1 FROM topo_file_cave fc
					WHERE fc.topo_file_id = ?
					AND fc.topo_cave_id = c.id
					AND fc.archived IS NULL
				)
			)
			LIMIT 1',
			[ (int) $file->id, (int) $file->id ]
		);

		return $result !== null;
	}

	/**
	 * Stats for the cave list header
	 *
	 * @access private
	 * @return array
	 */
	private function get_stats(): array {
		$database = Database::get();
		return [
			'caves' => (int) $database->get_one('SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL AND validated = 1'),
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
			'file_count' => \Topo_File::count_active(),
		];
	}

	/**
	 * Validated cave from request uuid
	 *
	 * @access private
	 * @return ?\Topo_Cave $cave
	 */
	private function get_validated_cave_from_request(): ?\Topo_Cave {
		$uuid = trim((string) ($_GET['uuid'] ?? ''));
		if ($uuid === '') {
			return null;
		}

		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_cave WHERE uuid = ? AND archived IS NULL AND validated = 1',
			[ $uuid ]
		);
		if ($id === null) {
			return null;
		}
		try {
			$cave = \Topo_Cave::get_by_id((int) $id);
		} catch (\Exception $e) {
			return null;
		}
		if ($cave->id === null || (int) $cave->validated !== 1 || $cave->archived !== null) {
			return null;
		}

		return $cave;
	}

	/**
	 * Validated cave by numeric id
	 *
	 * @access private
	 * @param int $cave_id
	 * @return ?\Topo_Cave $cave
	 */
	private function get_validated_cave_by_id(int $cave_id): ?\Topo_Cave {
		if ($cave_id <= 0) {
			return null;
		}
		try {
			$cave = \Topo_Cave::get_by_id($cave_id);
		} catch (\Exception $e) {
			return null;
		}
		if ($cave->id === null || $cave->archived !== null || (int) $cave->validated !== 1) {
			return null;
		}

		return $cave;
	}

	/**
	 * File by id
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

	/**
	 * App-relative detail URI for a cave
	 *
	 * @access private
	 * @param \Topo_Cave $cave
	 * @return string $uri
	 */
	private function cave_detail_uri(\Topo_Cave $cave): string {
		return '/cave/' . rawurlencode((string) $cave->uuid);
	}

	/**
	 * Safe return_to prefix check
	 *
	 * @access private
	 * @param string $default
	 * @param array $allowed_prefixes
	 * @return string $return_to
	 */
	private function safe_return_to(string $default, array $allowed_prefixes): string {
		$return_to = (string) ($_POST['return_to'] ?? '');
		if ($return_to === '' || str_starts_with($return_to, '/') === false || str_starts_with($return_to, '//') === true) {
			return $default;
		}
		foreach ($allowed_prefixes as $prefix) {
			if (str_starts_with($return_to, $prefix) === true) {
				return $return_to;
			}
		}

		return $default;
	}

	/**
	 * Answer JSON for AJAX or redirect otherwise
	 *
	 * @access private
	 * @param array $payload
	 * @param string $redirect
	 */
	private function json_or_redirect(array $payload, string $redirect): void {
		if ((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
			header('Content-Type: application/json');
			echo json_encode($payload);
			exit;
		}

		Session::redirect($redirect);
	}

	/**
	 * Bare echo-then-exit 404
	 *
	 * @access protected
	 */
	protected function not_found(): void {
		header('HTTP/1.1 404 Not Found');
		header('Content-Type: text/html; charset=utf-8');
		$language = \Language::get()->name_short;
		echo '<!doctype html><html lang="' . $language . '"><head><meta charset="utf-8"><title>' . htmlspecialchars(\Language::translate('Not found'), ENT_QUOTES, 'UTF-8') . '</title></head><body style="font-family: sans-serif; margin: 3rem; color: #444">';
		echo '<h1>' . htmlspecialchars(\Language::translate('This page does not resolve'), ENT_QUOTES, 'UTF-8') . '</h1>';
		echo '<p>' . htmlspecialchars(\Language::translate('The cave page you asked for does not exist.'), ENT_QUOTES, 'UTF-8') . '</p>';
		echo '</body></html>';
		exit;
	}
}
