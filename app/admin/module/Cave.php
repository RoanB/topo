<?php
/**
 * Admin module Cave
 *
 * Validated cave catalogue list, cave create/edit form (trilingual
 * descriptions, coordinates, rigging, file links, suggested files,
 * archived links, traversées), file streaming and all cave actions.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Cave extends Module {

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
	protected ?string $template = 'cave.twig';

	/**
	 * Display the validated cave list
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$pager = new \Pager_Web('Topo_Cave');

		$filters = [
			'name' => trim((string) ($_GET['name'] ?? '')),
			'location' => trim((string) ($_GET['location'] ?? '')),
			'country' => trim((string) ($_GET['country'] ?? '')),
			'validated' => (string) ($_GET['validated'] ?? '1'),
			'traversee' => (string) ($_GET['traversee'] ?? ''),
			'has_files' => (string) ($_GET['has_files'] ?? ''),
			'archived' => (string) ($_GET['archived'] ?? 'active'),
		];

		if (!in_array($filters['validated'], [ '', '1', '0' ], true)) {
			$filters['validated'] = '1';
		}
		if (!in_array($filters['traversee'], [ '', 'yes', 'no' ], true)) {
			$filters['traversee'] = '';
		}
		if (!in_array($filters['has_files'], [ '', 'yes', 'no' ], true)) {
			$filters['has_files'] = '';
		}
		if (!in_array($filters['archived'], [ 'active', 'archived', 'all' ], true)) {
			$filters['archived'] = 'active';
		}

		$this->apply_filters($pager, $filters);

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
		$pager->add_sort_permission('validated');
		$pager->add_sort_permission('created');
		$pager->set_sort('name');
		$pager->set_direction('asc');
		$pager->page();

		$countries = Database::get()->get_column(
			"SELECT DISTINCT country FROM topo_cave WHERE archived IS NULL AND country <> '' ORDER BY country"
		);

		$template->assign('pager', $pager);
		$template->assign('filters', $filters);
		$template->assign('countries', array_map('strval', $countries));
		$template->assign('header_name', $pager->create_header(\Language::translate('Name'), 'name'));
		$template->assign('header_location', $pager->create_header(\Language::translate('Commune'), 'location'));
		$template->assign('header_country', $pager->create_header(\Language::translate('Country'), 'country'));
		$template->assign('header_depth', $pager->create_header(\Language::translate('Depth'), 'depth_m'));
		$template->assign('header_length', $pager->create_header(\Language::translate('Development'), 'length_m'));
		$template->assign('header_validated', $pager->create_header(\Language::translate('Validated'), 'validated'));
		$template->assign('return_to', (string) ($_SERVER['REQUEST_URI'] ?? '/cave'));
	}

	/**
	 * Apply the cave list filters to a pager
	 *
	 * @access private
	 * @param \Skeleton\Pager\Web\Pager $pager
	 * @param array $filters
	 * @return void
	 */
	private function apply_filters($pager, array $filters): void {
		if ($filters['archived'] === 'archived') {
			$pager->add_condition('archived', 'IS NOT', null);
		} elseif ($filters['archived'] === 'active') {
			$pager->add_condition('archived', 'IS', null);
		}

		if ($filters['validated'] === '1') {
			$pager->add_condition('validated', '=', 1);
		} elseif ($filters['validated'] === '0') {
			$pager->add_condition('validated', '=', 0);
		}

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
	}

	/**
	 * Create a new cave form
	 *
	 * @access public
	 */
	public function display_new(): void {
		$this->display_cave_form(null);
	}

	/**
	 * Edit an existing cave
	 *
	 * @access public
	 */
	public function display_edit(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		$this->display_cave_form($cave);
	}

	/**
	 * Show or process the cave add/edit form
	 *
	 * @access private
	 * @param ?\Topo_Cave $cave
	 */
	private function display_cave_form(?\Topo_Cave $cave): void {
		$this->template = 'cave_form.twig';
		$template = Template::get();

		if (isset($_POST['cave_save']) === true) {
			$is_new = $cave === null;
			if ($is_new === true) {
				$cave = new \Topo_Cave();
			} else {
				$cave = \Topo_Cave::get_by_id((int) $cave->id);
			}

			$cave->name = trim((string) ($_POST['name'] ?? ''));
			$cave->location = trim((string) ($_POST['location'] ?? ''));
			$cave->country = trim((string) ($_POST['country'] ?? ''));
			$province = trim((string) ($_POST['province'] ?? ''));
			$cave->province = $province === '' ? null : $province;
			$cave->notes = \Html_Sanitizer::sanitize((string) ($_POST['notes'] ?? ''));
			$cave->description = \Html_Sanitizer::sanitize((string) ($_POST['description'] ?? ''));
			$cave->description_fr = \Html_Sanitizer::sanitize((string) ($_POST['description_fr'] ?? ''));
			$cave->description_nl = \Html_Sanitizer::sanitize((string) ($_POST['description_nl'] ?? ''));
			if (array_key_exists('rigging', $_POST) === true) {
				$cave->rigging = \Html_Sanitizer::sanitize((string) ($_POST['rigging'] ?? ''));
			}

			$was_validated = (int) ($cave->validated ?? 0) === 1;
			$cave->validated = isset($_POST['validated']) === true ? 1 : 0;
			if ($cave->validated === 1 && $was_validated === false) {
				$cave->validated_by = (int) ($_SESSION['user']->id ?? 0) ?: null;
				$cave->validated_at = date('Y-m-d H:i:s');
			} elseif ($cave->validated === 0) {
				$cave->validated_by = null;
				$cave->validated_at = null;
			}

			foreach ([ 'latitude', 'longitude' ] as $field) {
				if (array_key_exists($field, $_POST) === true) {
					$value = trim((string) ($_POST[$field] ?? ''));
					$cave->$field = $value === '' ? null : (float) $value;
				}
			}

			foreach ([ 'depth_m', 'length_m', 'data_quality' ] as $field) {
				$value = trim((string) ($_POST[$field] ?? ''));
				$cave->$field = $value === '' ? null : (int) $value;
			}

			if ($cave->name === '') {
				Session::set_sticky('cave_result', [ 'error' => 'name_required' ]);
				$target = $is_new === true ? '/cave?action=new' : '/cave?action=edit&topo_cave_id=' . (int) $cave->id;
				Session::redirect($target);
			}

			$cave->save();

			Session::set_sticky('cave_result', [ 'saved' => $is_new === true ? 'new' : 'edited' ]);
			Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
		}

		if ($cave === null) {
			$template->assign('description_html', '');
			$template->assign('description_fr_html', '');
			$template->assign('description_nl_html', '');
			$template->assign('rigging_html', '');
			$template->assign('approved_proposals', []);
			$template->assign('notes_html', '');
			$template->assign('files', []);
			$template->assign('file_contexts', []);
			$template->assign('suggestions', []);
			$template->assign('archived_links', []);
			$template->assign('traversee_caves', []);
			$template->assign('rigging_lists', []);
			$template->assign('rigging_list', null);
			$template->assign('rigging_items', []);
		} else {
			$template->assign('description_html', \Html_Sanitizer::plain_to_html((string) $cave->description));
			$template->assign('description_fr_html', \Html_Sanitizer::plain_to_html((string) $cave->description_fr));
			$template->assign('description_nl_html', \Html_Sanitizer::plain_to_html((string) $cave->description_nl));
			$template->assign('rigging_html', \Html_Sanitizer::plain_to_html((string) ($cave->rigging ?? '')));
			$template->assign('approved_proposals', $this->get_approved_proposals((int) $cave->id));
			$template->assign('notes_html', \Html_Sanitizer::plain_to_html((string) $cave->notes));
			$template->assign('files', $cave->get_files());
			$template->assign('file_contexts', $this->get_file_contexts($cave));
			$template->assign('suggestions', \Topo_Suggest::suggest_for($cave));
			$template->assign('archived_links', $this->get_archived_links($cave));
			$template->assign('traversee_caves', $cave->get_traversee_caves());

			$rigging_lists = \Topo_Rigging_List::get_all_by_cave((int) $cave->id);
			$rigging_list = null;
			$requested_list = (int) ($_GET['rigging_list'] ?? 0);
			if ($requested_list > 0) {
				$rigging_list = \Topo_Rigging_List::get_by_cave_and_id((int) $cave->id, $requested_list);
			}
			if ($rigging_list === null && count($rigging_lists) > 0) {
				$rigging_list = $rigging_lists[0];
			}
			$rigging_items = $rigging_list === null ? [] : $rigging_list->get_items();

			$template->assign('rigging_lists', $rigging_lists);
			$template->assign('rigging_list', $rigging_list);
			$template->assign('rigging_items', $rigging_items);
		}

		$template->assign('cave', $cave);
		$template->assign('country_options', \Topo_Country::grouped_options($cave === null ? '' : (string) $cave->country));
		$template->assign('return_to', (string) ($_SERVER['REQUEST_URI'] ?? '/cave'));
	}

	/**
	 * Save only the entrance coordinates of a cave
	 *
	 * @access public
	 */
	public function display_coordinates(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		$latitude = trim((string) ($_POST['latitude'] ?? ''));
		$longitude = trim((string) ($_POST['longitude'] ?? ''));

		if (\Validation::latitude($latitude) === false || \Validation::longitude($longitude) === false) {
			Session::set_sticky('cave_result', [ 'error' => 'invalid_coordinates' ]);
			Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
		}

		$cave->latitude = $latitude === '' ? null : (float) $latitude;
		$cave->longitude = $longitude === '' ? null : (float) $longitude;
		$cave->save();

		Session::set_sticky('cave_result', [ 'coordinates_saved' => 1 ]);
		Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
	}

	/**
	 * Toggle the validated flag of one cave
	 *
	 * @access public
	 */
	public function display_validated_toggle(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null || $cave->archived !== null) {
			Session::redirect('/cave');
		}

		$validated = isset($_POST['validated']) === true ? 1 : 0;
		$cave->validated = $validated;
		if ($validated === 1) {
			$cave->validated_by = (int) ($_SESSION['user']->id ?? 0) ?: null;
			$cave->validated_at = date('Y-m-d H:i:s');
		} else {
			$cave->validated_by = null;
			$cave->validated_at = null;
		}
		$cave->save();

		Session::redirect($this->safe_return_to('/cave', [ '/cave', '/unvalidated' ]));
	}

	/**
	 * Archive a cave (soft delete)
	 *
	 * @access public
	 */
	public function display_archive(): void {
		$cave = $this->get_cave_from_request();
		if ($cave !== null && $cave->archived === null) {
			$cave->archive();
			Session::set_sticky('cave_result', [ 'archived' => 1 ]);
		}

		Session::redirect($this->safe_return_to('/cave', [ '/cave', '/unvalidated' ]));
	}

	/**
	 * Restore an archived cave
	 *
	 * @access public
	 */
	public function display_restore(): void {
		$cave = $this->get_cave_from_request();
		if ($cave !== null && $cave->archived !== null) {
			$cave->restore();
			Session::set_sticky('cave_result', [ 'restored' => 1 ]);
		}

		Session::redirect($this->safe_return_to('/cave', [ '/cave' ]));
	}

	/**
	 * Toggle the favorite flag of one file
	 *
	 * @access public
	 */
	public function display_favorite_toggle(): void {
		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		if ($file === null || $file->archived !== null) {
			if ($this->is_ajax_request() === true) {
				header('Content-Type: application/json');
				echo json_encode([ 'error' => 'not_found' ]);
				exit;
			}
			Session::redirect('/cave');
		}

		$favorite = (string) ($_POST['favorite'] ?? '');
		$file->favorite = $favorite === '1' ? 1 : 0;
		$file->save();

		if ($this->is_ajax_request() === true) {
			header('Content-Type: application/json');
			echo json_encode([ 'favorite' => (int) $file->favorite ]);
			exit;
		}

		Session::redirect($this->safe_return_to('/cave', [ '/cave' ]));
	}

	/**
	 * Archive the link between a cave and one of its primary files
	 *
	 * @access public
	 */
	public function display_link_archive(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		if ($file === null || (int) ($file->topo_cave_id ?? 0) !== (int) $cave->id) {
			Session::set_sticky('cave_result', [ 'error' => 'link_not_found' ]);
			Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
		}

		$file->topo_cave_id = null;
		$file->save();
		\Topo_Link_Archive::archive((int) $file->id, (int) $cave->id);

		Session::set_sticky('cave_result', [ 'link_archived' => 1 ]);
		Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
	}

	/**
	 * Restore an archived link to a cave
	 *
	 * @access public
	 */
	public function display_link_restore(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		if ($file === null) {
			Session::set_sticky('cave_result', [ 'error' => 'link_not_found' ]);
			Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
		}

		\Topo_Link_Archive::remove((int) $file->id, (int) $cave->id);
		if ($file->archived === null && $file->topo_cave_id === null) {
			$file->topo_cave_id = $cave->id;
			$file->save();
		}

		Session::set_sticky('cave_result', [ 'link_restored' => 1 ]);
		Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
	}

	/**
	 * Link a file to an additional cave
	 *
	 * @access public
	 */
	public function display_cave_link(): void {
		$cave = $this->get_cave_from_request();
		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		$link_cave = $this->get_cave_by_id((int) ($_POST['link_cave_id'] ?? 0));

		if ($cave === null || $file === null || $file->archived !== null || $link_cave === null || $link_cave->archived !== null) {
			Session::set_sticky('cave_result', [ 'error' => 'link_not_found' ]);
			Session::redirect($this->safe_return_to('/cave', [ '/cave' ]));
		}

		if ((int) ($file->topo_cave_id ?? 0) === (int) $link_cave->id || \Topo_File_Cave::is_linked((int) $file->id, (int) $link_cave->id) === true) {
			Session::set_sticky('cave_result', [ 'error' => 'already_linked' ]);
			Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
		}

		\Topo_File_Cave::link((int) $file->id, (int) $link_cave->id);
		\Topo_Link_Archive::remove((int) $file->id, (int) $link_cave->id);

		Session::set_sticky('cave_result', [ 'additional_linked' => (string) $link_cave->name ]);
		Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
	}

	/**
	 * Unlink a file from an additional cave
	 *
	 * @access public
	 */
	public function display_cave_unlink(): void {
		$cave = $this->get_cave_from_request();
		$file = $this->get_file_by_id((int) ($_POST['topo_file_id'] ?? 0));
		$unlink_cave = $this->get_cave_by_id((int) ($_POST['link_cave_id'] ?? 0));

		if ($cave === null || $file === null || $unlink_cave === null || (int) ($file->topo_cave_id ?? 0) === (int) $unlink_cave->id) {
			Session::set_sticky('cave_result', [ 'error' => 'link_not_found' ]);
			Session::redirect($this->safe_return_to('/cave', [ '/cave' ]));
		}

		\Topo_File_Cave::unlink((int) $file->id, (int) $unlink_cave->id);
		Session::set_sticky('cave_result', [ 'additional_unlinked' => (string) $unlink_cave->name ]);
		Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
	}

	/**
	 * Link proposed files to this cave
	 *
	 * @access public
	 */
	public function display_suggest_link(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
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
		Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
	}

	/**
	 * Link another cave as a traversée
	 *
	 * @access public
	 */
	public function display_traversee_link(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		$link_cave = $this->get_cave_by_id((int) ($_POST['link_cave_id'] ?? 0));
		if ($link_cave === null || $link_cave->archived !== null || (int) $link_cave->id === (int) $cave->id) {
			Session::set_sticky('cave_result', [ 'error' => 'traversee_not_found' ]);
			Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
		}

		\Topo_Traversee::link((int) $cave->id, (int) $link_cave->id);
		Session::set_sticky('cave_result', [ 'traversee_linked' => (string) $link_cave->name ]);
		Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
	}

	/**
	 * Unlink a cave from this traversée
	 *
	 * @access public
	 */
	public function display_traversee_unlink(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		\Topo_Traversee::unlink((int) $cave->id, (int) ($_POST['unlink_cave_id'] ?? 0));
		Session::set_sticky('cave_result', [ 'traversee_unlinked' => 1 ]);
		Session::redirect($this->safe_return_to('/cave?action=edit&topo_cave_id=' . (int) $cave->id, [ '/cave' ]));
	}

	/**
	 * Save the free-form rich text rigging field only
	 *
	 * @access public
	 */
	public function display_rigging_rich_save(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null || $cave->archived !== null) {
			Session::redirect('/cave');
		}

		$cave->rigging = \Html_Sanitizer::sanitize((string) ($_POST['rigging'] ?? ''));
		$cave->save();

		Session::set_sticky('cave_result', [ 'rigging_rich_saved' => 1 ]);
		Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
	}

	/**
	 * Approved proposals for the cave attribution history card
	 *
	 * @access private
	 * @param int $cave_id
	 * @return array $rows
	 */
	private function get_approved_proposals(int $cave_id): array {
		$database = Database::get();

		return $database->get_all(
			'SELECT p.id, p.type, p.summary, p.submitted_name, p.submitted_contact, p.reviewed_at, u.email AS reviewer_email
			FROM topo_proposal p
			LEFT JOIN user u ON u.id = p.reviewed_by
			WHERE p.topo_cave_id = ?
			AND p.archived IS NULL
			AND p.status = ?
			ORDER BY p.reviewed_at DESC, p.id DESC
			LIMIT 20',
			[ $cave_id, \Topo_Proposal::STATUS_APPROVED ]
		);
	}

	/**
	 * Save the posted rigging rows into the selected list
	 *
	 * @access public
	 */
	public function display_rigging_save(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		$list = \Topo_Rigging_List::get_by_cave_and_id((int) $cave->id, (int) ($_POST['list_id'] ?? 0));
		if ($list === null) {
			Session::set_sticky('cave_result', [ 'error' => 'rigging_list_not_found' ]);
			Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
		}

		$rows = [];
		foreach ((array) ($_POST['rigging'] ?? []) as $row) {
			$row = (array) $row;
			$all_blank = true;
			foreach ([ 'section', 'section_fr', 'section_nl', 'title', 'title_fr', 'title_nl', 'rope_length', 'material', 'material_fr', 'material_nl', 'note', 'note_fr', 'note_nl' ] as $field) {
				if (trim((string) ($row[$field] ?? '')) !== '') {
					$all_blank = false;
					break;
				}
			}
			if ($all_blank === true) {
				continue;
			}
			$rows[] = $row;
		}

		$list->auto_generated = isset($_POST['auto_generated']) === true ? 1 : 0;
		$list->save();

		$saved = $list->set_items($rows);
		Session::set_sticky('cave_result', [ 'rigging_saved' => $saved ]);
		Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id . '&rigging_list=' . (int) $list->id);
	}

	/**
	 * Create a new named rigging list for this cave
	 *
	 * @access public
	 */
	public function display_rigging_new_list(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		$name = trim((string) ($_POST['name'] ?? ''));
		if ($name === '') {
			Session::set_sticky('cave_result', [ 'error' => 'rigging_name_required' ]);
			Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
		}

		$source_list = null;
		if ((string) ($_POST['copy'] ?? '') === '1') {
			$source_list = \Topo_Rigging_List::get_by_cave_and_id((int) $cave->id, (int) ($_POST['list_id'] ?? 0));
		}

		try {
			if ($source_list === null) {
				$new_list = new \Topo_Rigging_List();
				$new_list->topo_cave_id = $cave->id;
				$new_list->name = $name;
				$new_list->save();
			} else {
				$new_list = $source_list->duplicate($name);
			}
		} catch (\Exception $e) {
			Session::set_sticky('cave_result', [ 'error' => 'rigging_name_taken' ]);
			Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
		}

		Session::set_sticky('cave_result', [ 'rigging_list_created' => 1 ]);
		Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id . '&rigging_list=' . (int) $new_list->id);
	}

	/**
	 * Archive a rigging list of this cave
	 *
	 * @access public
	 */
	public function display_rigging_delete_list(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			Session::redirect('/cave');
		}

		$list = \Topo_Rigging_List::get_by_cave_and_id((int) $cave->id, (int) ($_POST['list_id'] ?? 0));
		if ($list !== null) {
			$list->archive();
			Session::set_sticky('cave_result', [ 'rigging_list_deleted' => 1 ]);
		}

		Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
	}

	/**
	 * Stream one file from the NAS
	 *
	 * @access public
	 */
	public function display_file(): void {
		$file = $this->get_file_by_id((int) ($_GET['topo_file_id'] ?? 0));
		if ($file === null || $file->archived !== null) {
			$this->stream_error(404, 'The file is no longer available on the NAS.');
		}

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
			$this->stream_error(404, 'The file is no longer available on the NAS.');
		} catch (\Exception $e) {
			if (isset($temporary_file) === true && is_string($temporary_file) === true) {
				@unlink($temporary_file);
			}
			$this->stream_error(503, 'The file could not be loaded from the NAS.');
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
	 * Answer a plain-text stream error and exit
	 *
	 * @access private
	 * @param int $status HTTP status code
	 * @param string $message Translation source string
	 */
	private function stream_error(int $status, string $message): void {
		$reason = $status === 404 ? 'Not Found' : 'Service Unavailable';
		header('HTTP/1.1 ' . $status . ' ' . $reason);
		header('Content-Type: text/plain; charset=utf-8');
		echo \Language::translate($message);
		exit;
	}

	/**
	 * Autocomplete suggestions for the cave list filters
	 *
	 * GET field=name|location, q. Results carry a plain value and label so a
	 * free-text input can accept either a suggestion or arbitrary typed text.
	 *
	 * @access public
	 */
	public function display_suggest(): void {
		$field = (string) ($_GET['field'] ?? 'name');
		if ($field !== 'location') {
			$field = 'name';
		}
		$query = trim((string) ($_GET['q'] ?? ''));
		$results = [];

		if ($query !== '') {
			$database = Database::get();
			if ($field === 'name') {
				$rows = $database->get_all(
					'SELECT c.name, c.location FROM topo_cave c
					WHERE c.archived IS NULL
					AND c.name LIKE ?
					ORDER BY c.name
					LIMIT 30',
					[ '%' . $query . '%' ]
				);
				foreach ($rows as $row) {
					$label = (string) $row['name'];
					if ((string) $row['location'] !== '') {
						$label .= ' (' . (string) $row['location'] . ')';
					}
					$results[] = [ 'value' => (string) $row['name'], 'text' => $label ];
				}
			} else {
				$rows = $database->get_column(
					"SELECT DISTINCT location FROM topo_cave
					WHERE archived IS NULL AND location <> '' AND location LIKE ?
					ORDER BY location
					LIMIT 30",
					[ '%' . $query . '%' ]
				);
				foreach ($rows as $location) {
					$results[] = [ 'value' => (string) $location, 'text' => (string) $location ];
				}
			}
		}

		header('Content-Type: application/json; charset=utf-8');
		echo json_encode([ 'results' => $results ], JSON_UNESCAPED_UNICODE);
		exit;
	}

	/**
	 * Suggest caves for select2 pickers (admin)
	 *
	 * @access public
	 */
	public function display_suggest_caves(): void {
		$query = trim((string) ($_GET['q'] ?? ''));
		$exclude = (int) ($_GET['exclude'] ?? 0);
		$validated = (string) ($_GET['validated'] ?? '');
		$results = [];

		if ($query !== '') {
			$database = Database::get();
			$extra = '';
			if ($validated === '1') {
				$extra = ' AND c.validated = 1';
			}
			$rows = $database->get_all(
				'SELECT c.id, c.name, c.location, c.validated FROM topo_cave c
				WHERE c.archived IS NULL
				AND (c.name LIKE ? OR c.location LIKE ?)
				AND (? = 0 OR c.id <> ?)' . $extra . '
				ORDER BY c.name
				LIMIT 50',
				[ '%' . $query . '%', '%' . $query . '%', $exclude, $exclude ]
			);

			foreach ($rows as $row) {
				$label = (string) $row['name'];
				if ((string) $row['location'] !== '') {
					$label .= ' (' . (string) $row['location'] . ')';
				}
				if ((int) $row['validated'] !== 1) {
					$label .= ' [' . \Language::translate('unvalidated') . ']';
				}
				$results[] = [ 'id' => (string) $row['id'], 'text' => $label ];
			}
		}

		header('Content-Type: application/json');
		echo json_encode([ 'results' => $results ]);
		exit;
	}

	/**
	 * The display context of every file on a cave's page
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
	 * Archived links of a cave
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
	 * Get the cave from the request id
	 *
	 * @access private
	 * @return ?\Topo_Cave $cave
	 */
	private function get_cave_from_request(): ?\Topo_Cave {
		return $this->get_cave_by_id((int) ($_GET['topo_cave_id'] ?? 0));
	}

	/**
	 * Get a cave by id, null when unknown
	 *
	 * @access private
	 * @param int $cave_id
	 * @return ?\Topo_Cave $cave
	 */
	private function get_cave_by_id(int $cave_id): ?\Topo_Cave {
		if ($cave_id <= 0) {
			return null;
		}
		try {
			$cave = \Topo_Cave::get_by_id($cave_id);
		} catch (\Exception $e) {
			return null;
		}
		if ($cave->id === null) {
			return null;
		}

		return $cave;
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
	 * Whether the request is AJAX
	 *
	 * @access private
	 * @return bool
	 */
	private function is_ajax_request(): bool {
		return (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
	}
}
