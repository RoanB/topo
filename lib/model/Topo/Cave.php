<?php
/**
 * Topo_Cave
 *
 * One physical cave or cave system: the unit the cave topos are
 * organised by. The catalogue is seeded from Grottocenter search
 * exports — coordinates, depth, length and the Grottocenter entrance
 * id/url are kept so a re-import updates rows in place instead of
 * duplicating them. Manually created caves carry no Grottocenter link.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

use Skeleton\Database\Database;

class Topo_Cave {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;
	use \Skeleton\Pager\Page;

	/**
	 * Archive a cave (soft delete)
	 *
	 * Archived caves disappear from the list and the catalogue but
	 * keep their id. Their files follow them out of every cave list:
	 * the primary link is removed so the rows return to the review
	 * queue for re-assignment (the re-link button or a manual pick),
	 * and the additional links (topo_file_cave, REQ-508) are archived
	 * so no other cave keeps listing a file "of" an archived cave.
	 * Restoring the cave does not bring the links back — primary files
	 * re-queue, additional links are re-linked by hand. Keeping the
	 * links would poison the cave-with-topos numbers with a cave no
	 * list will ever show again.
	 *
	 * @access public
	 */
	public function archive(): void {
		$database = Database::get();

		$database->transaction_begin();
		try {
			$this->archived = date('Y-m-d H:i:s');
			$this->save();

			$database->query(
				'UPDATE topo_file
				SET topo_cave_id = NULL
				WHERE topo_cave_id = ?
				AND archived IS NULL',
				[ $this->id ]
			);

			$database->query(
				'UPDATE topo_file_cave
				SET archived = ?
				WHERE topo_cave_id = ?
				AND archived IS NULL',
				[ date('Y-m-d H:i:s'), $this->id ]
			);

			$database->query(
				'UPDATE topo_traversee
				SET archived = ?
				WHERE (cave_a_id = ? OR cave_b_id = ?)
				AND archived IS NULL',
				[ date('Y-m-d H:i:s'), $this->id, $this->id ]
			);
		} catch (\Exception $e) {
			$database->transaction_rollback();
			throw $e;
		}

		$database->transaction_commit();
	}

	/**
	 * Restore an archived cave
	 *
	 * @access public
	 */
	public function restore(): void {
		$this->archived = null;
		$this->save();
	}

	/**
	 * The SQL fragment matching the validated caves (the public gate)
	 *
	 * Only a cave with validated = 1 is visible on the front and on the main
	 * admin overview. Unvalidated caves live on the triage page.
	 *
	 * @access public
	 * @param string $alias Alias of the topo_cave table in the query
	 * @return string $where SQL fragment (no parameters)
	 */
	public static function get_validated_where(string $alias = 'topo_cave'): string {
		return $alias . '.validated = 1';
	}

	/**
	 * The ids of the validated caves
	 *
	 * @access public
	 * @return array<int> $ids
	 */
	public static function get_validated_ids(): array {
		$database = Database::get();

		return array_map('intval', $database->get_column(
			'SELECT c.id FROM topo_cave c
			WHERE c.archived IS NULL
			AND ' . self::get_validated_where('c')
		));
	}

	/**
	 * The SQL fragment matching the visible caves of the catalogue
	 *
	 * The catalogue is seeded wholesale from Grottocenter and holds
	 * thousands of unsurveyed mini-holes; lists hide them by default.
	 * A cave is visible when its development is 20 m or more, when it
	 * has at least one active file, or when its Grottocenter data
	 * quality is above 35 — a hidden cave that receives a file from a
	 * scan (or a manual assignment) comes back on its own. Unknown
	 * developments (NULL, or Grottocenter's -1) count as small: they
	 * are hidden too, unless the file or quality exception applies.
	 *
	 * Display rule only: the scanner, the matcher and the review queue
	 * never apply it, so files keep linking to hidden caves.
	 *
	 * @access public
	 * @param string $alias Alias of the topo_cave table in the query
	 * @return string $where SQL fragment (no parameters)
	 */
	public static function get_visible_where(string $alias = 'topo_cave'): string {
		return '(' . $alias . '.length_m >= 20
			OR EXISTS (
				SELECT 1 FROM topo_file f
				WHERE f.archived IS NULL
				AND f.topo_cave_id = ' . $alias . '.id
		))';
	}

	/**
	 * The ids of the visible caves, per get_visible_where()
	 *
	 * The web pager can only AND its conditions, so the settings cave
	 * list filters on these ids with an IN condition instead.
	 *
	 * @access public
	 * @return array<int> $ids
	 */
	public static function get_visible_ids(): array {
		$database = Database::get();

		return array_map('intval', $database->get_column(
			'SELECT c.id FROM topo_cave c
			WHERE c.archived IS NULL
			AND ' . self::get_visible_where('c')
		));
	}

	/**
	 * Get the cave depth formatted for display
	 *
	 * Depth is stored as a positive number of metres below the entrance;
	 * zero and unknown values must not render as "−0 m" or "−-1 m".
	 *
	 * @access public
	 * @return string $display
	 */
	public function get_depth_display(): string {
		if ($this->depth_m === null || (int) $this->depth_m < 0) {
			return '—';
		}

		$depth = (int) $this->depth_m;
		if ($depth === 0) {
			return '0 m';
		}

		return '−' . $depth . ' m';
	}

	/**
	 * Get the cave development (passage length) formatted for display
	 *
	 * Grottocenter uses -1 for an unknown length, which is shown as a dash.
	 *
	 * @access public
	 * @return string $display
	 */
	public function get_development_display(): string {
		if ($this->length_m === null || (int) $this->length_m < 0) {
			return '—';
		}

		return (int) $this->length_m . ' m';
	}

	/**
	 * The ids of the caves that hold at least one active file
	 *
	 * Primary links (topo_file.topo_cave_id) and additional links
	 * (topo_file_cave, REQ-508) both count: a cave whose topos live on
	 * other caves' sheets as additional links is a cave with topos.
	 * The web pager can only AND its conditions, so the "with topos"
	 * rule enters the overview list as a precomputed IN list, exactly
	 * like get_visible_ids() does for the visibility rule.
	 *
	 * @access public
	 * @return array<int> $ids
	 */
	public static function get_with_file_ids(): array {
		$database = Database::get();

		return array_map('intval', array_unique(array_merge(
			$database->get_column(
				'SELECT topo_cave_id FROM topo_file
				WHERE archived IS NULL
				AND topo_cave_id IS NOT NULL
				GROUP BY topo_cave_id'
			),
			$database->get_column(
				'SELECT fc.topo_cave_id FROM topo_file_cave fc
				JOIN topo_file f ON f.id = fc.topo_file_id
				WHERE fc.archived IS NULL
				AND f.archived IS NULL
				GROUP BY fc.topo_cave_id'
			)
		)));
	}

	/**
	 * Get a cave by its Grottocenter entrance id
	 *
	 * @access public
	 * @param int $grottocenter_id
	 * @return ?Topo_Cave $cave
	 */
	public static function get_by_grottocenter_id(int $grottocenter_id): ?self {		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_cave WHERE grottocenter_id = ?',
			[ $grottocenter_id ]
		);

		if ($id === null) {
			return null;
		}

		return self::get_by_id((int) $id);
	}

	/**
	 * Get a cave by name and location
	 *
	 * Exact, case-insensitive match on both fields. Used by the
	 * Grottocenter import as fallback for CSV-only rows that carry no
	 * entrance url, and by file matching as strong name signal.
	 *
	 * @access public
	 * @param string $name
	 * @param string $location
	 * @return ?Topo_Cave $cave
	 */
	public static function get_by_name_location(string $name, string $location): ?self {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT id FROM topo_cave WHERE name = ? AND location = ? AND archived IS NULL',
			[ $name, $location ]
		);

		if (count($ids) !== 1) {
			return null;
		}

		return self::get_by_id((int) $ids[0]);
	}

	/**
	 * Get the active (non-archived) files of this cave, favorites first
	 *
	 * The merged list: the cave's primary files (topo_file.topo_cave_id)
	 * plus the files additionally linked to it (topo_file_cave, REQ-508)
	 * — a fiche or synthesis plan that documents a system spanning
	 * several caves appears on every one of them. The starred file
	 * (topo_file.favorite, REQ-507) leads the list, then filename order.
	 *
	 * @access public
	 * @return array<Topo_File> $files
	 */
	public function get_files(): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT f.id FROM topo_file f
			WHERE f.archived IS NULL
			AND (
				f.topo_cave_id = ?
				OR EXISTS (
					SELECT 1 FROM topo_file_cave fc
					WHERE fc.topo_file_id = f.id
					AND fc.topo_cave_id = ?
					AND fc.archived IS NULL
				)
			)
			ORDER BY f.favorite DESC, f.filename',
			[ $this->id, $this->id ]
		);

		return Topo_File::get_by_ids($ids);
	}

	/**
	 * The number of active (non-archived) files of this cave
	 *
	 * Primary and additional links both count (see get_files()).
	 *
	 * @access public
	 * @return int $count
	 */
	public function get_file_count(): int {
		$database = Database::get();
		$count = $database->get_one(
			'SELECT COUNT(*) FROM topo_file f
			WHERE f.archived IS NULL
			AND (
				f.topo_cave_id = ?
				OR EXISTS (
					SELECT 1 FROM topo_file_cave fc
					WHERE fc.topo_file_id = f.id
					AND fc.topo_cave_id = ?
					AND fc.archived IS NULL
				)
			)',
			[ $this->id, $this->id ]
		);

		return (int) $count;
	}

	/**
	 * The caves linked to this cave as a traversée (through-trip)
	 *
	 * @access public
	 * @return array<Topo_Cave> $caves
	 */
	public function get_traversee_caves(): array {
		$caves = [];
		foreach (\Topo_Traversee::get_linked_cave_ids((int) $this->id) as $cave_id) {
			try {
				$linked = self::get_by_id($cave_id);
			} catch (\Exception $e) {
				continue;
			}
			if ($linked->id !== null && $linked->archived === null) {
				$caves[] = $linked;
			}
		}

		return $caves;
	}

	/**
	 * Find caves with the same or a similar name in the same commune
	 *
	 * Used by the triage page to warn about possible duplicates: only
	 * active caves in the same location are compared, ignoring generic
	 * placeholder names such as "Grotte" or "Résurgence".
	 *
	 * @access public
	 * @param string $name
	 * @param string $location
	 * @param int $exclude_id
	 * @param int $limit
	 * @return array<int, array{id: int, name: string, location: string, same: bool}>
	 */
	public static function find_similar_in_location(string $name, string $location, int $exclude_id = 0, int $limit = 4): array {
		$location = trim($location);
		if ($location === '') {
			return [];
		}

		$normalized = Topo_Match::normalize($name);
		if ($normalized === '' || in_array($normalized, [ 'grotte', 'caverne', 'perte', 'gouffre', 'trou', 'resurgence', 'aven', 'abime', 'siphon', 'source' ], true) === true) {
			return [];
		}

		$database = Database::get();
		$rows = $database->get_all(
			'SELECT id, name, location FROM topo_cave
			WHERE archived IS NULL
			AND id <> ?
			AND location <> \'\'
			AND LOWER(TRIM(location)) = LOWER(TRIM(?))
			ORDER BY name ASC, id ASC',
			[ $exclude_id, $location ]
		);

		$matches = [];
		foreach ($rows as $row) {
			$other = Topo_Match::normalize((string) $row['name']);
			if ($other === '' || in_array($other, [ 'grotte', 'caverne', 'perte', 'gouffre', 'trou', 'resurgence', 'aven', 'abime', 'siphon', 'source' ], true) === true) {
				continue;
			}

			$same = $normalized === $other;
			$similar = false;
			if ($same === false) {
				$minimum_length = min(strlen($normalized), strlen($other));
				if ($minimum_length >= 4 && (str_contains($other, $normalized) === true || str_contains($normalized, $other) === true)) {
					$similar = true;
				} else {
					$maximum_length = max(strlen($normalized), strlen($other));
					if ($maximum_length >= 6) {
						$allowed_distance = $maximum_length >= 12 ? 2 : 1;
						if (levenshtein($normalized, $other) <= $allowed_distance) {
							$similar = true;
						} else {
							similar_text($normalized, $other, $percentage);
							if ($percentage >= 84.0) {
								$similar = true;
							}
						}
					}
				}
			}

			if ($same === false && $similar === false) {
				continue;
			}

			$matches[] = [
				'id' => (int) $row['id'],
				'name' => (string) $row['name'],
				'location' => (string) $row['location'],
				'same' => $same,
			];
			if (count($matches) >= $limit) {
				break;
			}
		}

		return $matches;
	}


	/**
	 * Description for the requested content language with fallback
	 *
	 * Falls back to English, then Dutch, then French so a cave always shows
	 * whatever description exists.
	 *
	 * @access public
	 * @param string $language en|nl|fr
	 * @return string $description
	 */
	public function get_description_for_language(string $language = 'en'): string {
		$fields = [ 'en' => 'description', 'nl' => 'description_nl', 'fr' => 'description_fr' ];
		if (isset($fields[$language]) === false) {
			$language = 'en';
		}
		$order = array_values(array_unique([ $language, 'en', 'nl', 'fr' ]));
		foreach ($order as $code) {
			$field = $fields[$code];
			$value = $this->$field;
			if ($value !== null && trim((string) $value) !== '') {
				return (string) $value;
			}
		}

		return '';
	}

}
