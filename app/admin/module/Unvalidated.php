<?php
/**
 * Admin module Unvalidated
 *
 * Triage page for unvalidated caves: compact table ordered by a sensible
 * priority, filters, quick Approve / Approve & edit / Archive actions,
 * keyboard shortcuts and similar-name hints.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Unvalidated extends Module {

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
	protected ?string $template = 'unvalidated.twig';

	/**
	 * Display the triage list
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$filters = $this->get_filters();

		$pager = new \Pager_Web('Topo_Cave');
		$this->apply_filters($pager, $filters);

		$has_filter_params = false;
		foreach ([ 'q', 'country', 'has_files', 'likely', 'show_archived' ] as $key) {
			if (isset($_GET[$key]) === true) {
				$has_filter_params = true;
				break;
			}
		}
		if ($has_filter_params === true) {
			\Pager_Sticky::forget_current('Topo_Cave');
		}

		$pager->add_sort_permission('name');
		$pager->set_sort('name');
		$pager->set_direction('asc');
		$pager->page();

		// Re-order the current page by triage priority while keeping the
		// pager's count, page and links intact.
		$per_page = (int) $pager->get_per_page();
		$page = max(1, (int) $pager->get_page());
		$priority_ids = $this->get_priority_ids($filters, $per_page, ($page - 1) * $per_page);
		$pager->items = \Topo_Cave::get_by_ids($priority_ids);

		$similar_matches = [];
		foreach ($pager->items as $cave) {
			$similar_matches[(int) $cave->id] = \Topo_Cave::find_similar_in_location(
				(string) $cave->name,
				(string) $cave->location,
				(int) $cave->id
			);
		}

		$archived_condition = $filters['show_archived'] === false ? ' AND archived IS NULL' : '';
		$countries = Database::get()->get_column(
			"SELECT DISTINCT country FROM topo_cave WHERE validated = 0" . $archived_condition . " AND country <> '' ORDER BY country"
		);

		$template->assign('pager', $pager);
		$template->assign('filters', $filters);
		$template->assign('similar_matches', $similar_matches);
		$template->assign('countries', array_map('strval', $countries));
		$template->assign('return_to', (string) ($_SERVER['REQUEST_URI'] ?? '/unvalidated'));
	}

	/**
	 * Read filters from the URL
	 *
	 * @access private
	 * @return array $filters
	 */
	private function get_filters(): array {
		$filters = [
			'q' => trim((string) ($_GET['q'] ?? '')),
			'country' => trim((string) ($_GET['country'] ?? '')),
			'has_files' => (string) ($_GET['has_files'] ?? ''),
			'likely' => (string) ($_GET['likely'] ?? ''),
			'show_archived' => (string) ($_GET['show_archived'] ?? '') === '1',
		];

		if (!in_array($filters['has_files'], [ '', 'yes', 'no' ], true)) {
			$filters['has_files'] = '';
		}
		if (!in_array($filters['likely'], [ '', 'yes', 'no' ], true)) {
			$filters['likely'] = '';
		}

		return $filters;
	}

	/**
	 * Apply filters to the pager (for count and links)
	 *
	 * @access private
	 * @param \Skeleton\Pager\Web\Pager $pager
	 * @param array $filters
	 * @return void
	 */
	private function apply_filters($pager, array $filters): void {
		if ($filters['show_archived'] === false) {
			$pager->add_condition('archived', 'IS', null);
		}
		$pager->add_condition('validated', '=', 0);

		if ($filters['q'] !== '') {
			$pager->set_search($filters['q'], [ 'name', 'location' ]);
		}
		if ($filters['country'] !== '') {
			$pager->add_condition('country', '=', $filters['country']);
		}
		if ($filters['has_files'] === 'yes') {
			$pager->add_condition('id', 'IN', \Topo_Cave::get_with_file_ids());
		} elseif ($filters['has_files'] === 'no') {
			$pager->add_condition('id', 'NOT IN', \Topo_Cave::get_with_file_ids());
		}
		if ($filters['likely'] === 'yes') {
			$pager->add_condition('id', 'IN', \Topo_Cave::get_visible_ids());
		} elseif ($filters['likely'] === 'no') {
			$pager->add_condition('id', 'NOT IN', \Topo_Cave::get_visible_ids());
		}
	}

	/**
	 * Build the WHERE fragment and params of the triage filters
	 *
	 * @access private
	 * @param array $filters
	 * @return array [where, params]
	 */
	private function build_where(array $filters): array {
		$where = '';
		$params = [];

		if ($filters['q'] !== '') {
			$where .= ' AND (c.name LIKE ? OR c.location LIKE ?)';
			$params[] = '%' . $filters['q'] . '%';
			$params[] = '%' . $filters['q'] . '%';
		}
		if ($filters['country'] !== '') {
			$where .= ' AND c.country = ?';
			$params[] = $filters['country'];
		}
		if ($filters['has_files'] === 'yes') {
			$where .= ' AND EXISTS (SELECT 1 FROM topo_file f WHERE f.archived IS NULL AND f.topo_cave_id = c.id)';
		} elseif ($filters['has_files'] === 'no') {
			$where .= ' AND NOT EXISTS (SELECT 1 FROM topo_file f WHERE f.archived IS NULL AND f.topo_cave_id = c.id)';
		}
		if ($filters['likely'] === 'yes') {
			$where .= ' AND ' . \Topo_Cave::get_visible_where('c');
		} elseif ($filters['likely'] === 'no') {
			$where .= ' AND NOT ' . \Topo_Cave::get_visible_where('c');
		}

		return [ $where, $params ];
	}

	/**
	 * Ordered page of ids: has files, likely interesting, then name
	 *
	 * @access private
	 * @param array $filters
	 * @param int $limit
	 * @param int $offset
	 * @return array<int> $ids
	 */
	private function get_priority_ids(array $filters, int $limit, int $offset): array {
		$database = Database::get();
		list($where, $params) = $this->build_where($filters);

		$archived_sql = '';
		if ($filters['show_archived'] === false) {
			$archived_sql = ' AND c.archived IS NULL';
		}

		$sql = 'SELECT c.id FROM topo_cave c
			WHERE c.validated = 0' . $archived_sql . $where . '
			ORDER BY
				(c.archived IS NOT NULL) ASC,
				EXISTS (SELECT 1 FROM topo_file f WHERE f.archived IS NULL AND f.topo_cave_id = c.id) DESC,
				(c.length_m >= 20) DESC,
				c.name ASC,
				c.id ASC
			LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

		return array_map('intval', $database->get_column($sql, $params));
	}

	/**
	 * Autocomplete suggestions for the triage search box
	 *
	 * @access public
	 */
	public function display_suggest(): void {
		$query = trim((string) ($_GET['q'] ?? ''));
		$results = [];
		$seen = [];

		if ($query !== '') {
			$database = Database::get();
			$rows = $database->get_all(
				'SELECT c.name, c.location FROM topo_cave c
				WHERE c.archived IS NULL
				AND c.validated = 0
				AND (c.name LIKE ? OR c.location LIKE ?)
				ORDER BY c.name
				LIMIT 40',
				[ '%' . $query . '%', '%' . $query . '%' ]
			);
			foreach ($rows as $row) {
				$name = (string) $row['name'];
				if ($name !== '' && isset($seen[$name]) === false) {
					$label = $name;
					if ((string) $row['location'] !== '') {
						$label .= ' (' . (string) $row['location'] . ')';
					}
					$results[] = [ 'value' => $name, 'text' => $label ];
					$seen[$name] = true;
				}
				$location = (string) $row['location'];
				if ($location !== '' && isset($seen[$location]) === false) {
					$results[] = [ 'value' => $location, 'text' => $location . ' (commune)' ];
					$seen[$location] = true;
				}
			}
		}

		header('Content-Type: application/json; charset=utf-8');
		echo json_encode([ 'results' => $results ], JSON_UNESCAPED_UNICODE);
		exit;
	}

	/**
	 * Approve one cave and stay on the triage page
	 *
	 * @access public
	 */
	public function display_approve(): void {
		$cave = $this->approve_from_request();
		if ($cave !== null) {
			Session::set_sticky('triage_result', [ 'approved' => (string) $cave->name ]);
		}

		Session::redirect($this->safe_return_to());
	}

	/**
	 * Approve one cave and open the full edit form
	 *
	 * @access public
	 */
	public function display_approve_edit(): void {
		$cave = $this->approve_from_request();
		if ($cave === null) {
			Session::redirect('/unvalidated');
		}

		Session::set_sticky('cave_result', [ 'approved' => 1 ]);
		Session::redirect('/cave?action=edit&topo_cave_id=' . (int) $cave->id);
	}

	/**
	 * Archive one unvalidated cave (soft)
	 *
	 * @access public
	 */
	public function display_archive(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null || $cave->archived !== null) {
			Session::redirect('/unvalidated');
		}

		$cave->archive();
		Session::set_sticky('triage_result', [ 'archived' => (string) $cave->name ]);
		Session::redirect($this->safe_return_to());
	}

	/**
	 * Unarchive one unvalidated cave
	 *
	 * @access public
	 */
	public function display_unarchive(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null || $cave->archived === null) {
			Session::redirect($this->safe_return_to());
		}

		$cave->restore();
		Session::set_sticky('triage_result', [ 'unarchived' => (string) $cave->name ]);
		Session::redirect($this->safe_return_to());
	}

	/**
	 * Approve the cave named by the POST request
	 *
	 * @access private
	 * @return ?\Topo_Cave $cave
	 */
	private function approve_from_request(): ?\Topo_Cave {
		$cave = $this->get_cave_from_request();
		if ($cave === null || $cave->archived !== null) {
			return null;
		}

		$cave->validated = 1;
		$cave->validated_by = (int) ($_SESSION['user']->id ?? 0) ?: null;
		$cave->validated_at = date('Y-m-d H:i:s');
		$cave->save();

		return $cave;
	}

	/**
	 * Get a cave by request id
	 *
	 * @access private
	 * @return ?\Topo_Cave $cave
	 */
	private function get_cave_from_request(): ?\Topo_Cave {
		$cave_id = (int) ($_POST['topo_cave_id'] ?? $_GET['topo_cave_id'] ?? 0);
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
	 * Safe return_to prefix check
	 *
	 * @access private
	 * @return string $return_to
	 */
	private function safe_return_to(): string {
		$return_to = (string) ($_POST['return_to'] ?? '');
		if ($return_to === '' || str_starts_with($return_to, '/unvalidated') === false || str_starts_with($return_to, '//') === true) {
			return '/unvalidated';
		}

		return $return_to;
	}
}
