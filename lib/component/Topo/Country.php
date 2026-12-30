<?php
/**
 * Topo_Country
 *
 * Country selector options built from the imported country table. Existing
 * catalogue values ("BE - België") are preserved for countries already in
 * use; other countries use the ISO code and English name from the table.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Topo_Country {

	/**
	 * Country values currently used by active caves, keyed by ISO code
	 *
	 * @access private
	 * @return array<string, string> $by_code
	 */
	private static function existing_by_code(): array {
		$database = Database::get();
		$rows = $database->get_column(
			"SELECT DISTINCT country FROM topo_cave WHERE archived IS NULL AND country <> '' ORDER BY country"
		);
		$by_code = [];
		foreach ($rows as $country) {
			$country = (string) $country;
			$code = strtoupper(trim(explode('-', $country, 2)[0]));
			if (preg_match('/^[A-Z]{2}$/', $code) === 1 && isset($by_code[$code]) === false) {
				$by_code[$code] = $country;
			}
		}

		return $by_code;
	}

	/**
	 * Grouped selector options (European first, then rest of world)
	 *
	 * Every option has a value (the stored country string) and a label.
	 * A current value that is not in the country table is appended so an
	 * edit never silently drops legacy data.
	 *
	 * @access public
	 * @param string $current
	 * @return array{european: array<int, array{value: string, label: string}>, rest: array<int, array{value: string, label: string}>} $groups
	 */
	public static function grouped_options(string $current = ''): array {
		$existing = self::existing_by_code();
		$groups = [ 'european' => [], 'rest' => [] ];
		$known_values = [];

		try {
			$database = Database::get();
			$rows = $database->get_all(
				'SELECT code, name, european FROM country WHERE archived IS NULL ORDER BY name'
			);
		} catch (\Throwable $e) {
			$rows = [];
		}

		foreach ($rows as $row) {
			$code = strtoupper(trim((string) $row['code']));
			if ($code === '') {
				continue;
			}
			$value = $existing[$code] ?? ($code . ' - ' . (string) $row['name']);
			$group = (int) $row['european'] === 1 ? 'european' : 'rest';
			$groups[$group][] = [ 'value' => $value, 'label' => $value ];
			$known_values[$value] = true;
		}

		foreach ($existing as $value) {
			if (isset($known_values[$value]) === true) {
				continue;
			}
			$groups['rest'][] = [ 'value' => $value, 'label' => $value ];
			$known_values[$value] = true;
		}

		$current = trim($current);
		if ($current !== '' && isset($known_values[$current]) === false) {
			$groups['rest'][] = [ 'value' => $current, 'label' => $current . ' (current)' ];
		}

		if (count($groups['european']) === 0 && count($groups['rest']) === 0) {
			$groups['european'][] = [ 'value' => 'BE - België', 'label' => 'BE - België' ];
		}

		return $groups;
	}

	/**
	 * All option values as a flat list
	 *
	 * @access public
	 * @param string $current
	 * @return array<int, string> $values
	 */
	public static function values(string $current = ''): array {
		$groups = self::grouped_options($current);
		$values = [];
		foreach ($groups['european'] as $option) {
			$values[] = $option['value'];
		}
		foreach ($groups['rest'] as $option) {
			$values[] = $option['value'];
		}

		return array_values(array_unique($values));
	}
}
