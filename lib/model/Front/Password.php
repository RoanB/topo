<?php
/**
 * Front_Password
 *
 * One admin-managed password that grants access to the private front
 * interface. Multiple active passwords can exist at once, each with a
 * description so the admin knows who or what it is for. Only the hash is
 * stored; plaintext passwords never leave the form or CLI.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Front_Password {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;
	use \Skeleton\Pager\Page;

	/**
	 * Minimum length of a front password
	 *
	 * @var int $min_length
	 */
	public const MIN_LENGTH = 8;

	/**
	 * Hash and set a new password
	 *
	 * @access public
	 * @param string $password Plaintext password
	 * @return void
	 */
	public function set_password(string $password): void {
		$hash = password_hash($password, PASSWORD_DEFAULT);
		if ($hash === false) {
			throw new \Exception('Could not hash the password');
		}
		$this->password_hash = $hash;
	}

	/**
	 * Verify a plaintext password against this row
	 *
	 * @access public
	 * @param string $password
	 * @return bool $valid
	 */
	public function verify(string $password): bool {
		return password_verify($password, (string) $this->password_hash);
	}

	/**
	 * Archive this front password (soft delete)
	 *
	 * @access public
	 */
	public function archive(): void {
		$this->archived = date('Y-m-d H:i:s');
		$this->save();
	}

	/**
	 * Mark this front password as just used
	 *
	 * @access public
	 * @return void
	 */
	public function mark_used(): void {
		$this->last_used_at = date('Y-m-d H:i:s');
		$this->save();
	}

	/**
	 * All active front passwords, newest first
	 *
	 * @access public
	 * @return array<Front_Password> $passwords
	 */
	public static function get_all_active(): array {
		$database = Database::get();
		$ids = $database->get_column(
			'SELECT id FROM front_password
			WHERE archived IS NULL
			ORDER BY created DESC, id DESC'
		);

		return self::get_by_ids($ids);
	}

	/**
	 * Count active front passwords
	 *
	 * @access public
	 * @return int $count
	 */
	public static function count_active(): int {
		$database = Database::get();
		$count = $database->get_one(
			'SELECT COUNT(*) FROM front_password WHERE archived IS NULL'
		);

		return (int) $count;
	}

	/**
	 * Find the active password matching a login attempt
	 *
	 * @access public
	 * @param string $password
	 * @return ?Front_Password $password_row
	 */
	public static function authenticate(string $password): ?self {
		foreach (self::get_all_active() as $row) {
			if ($row->verify($password) === true) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Legacy single password hash from config/environment.php
	 *
	 * Used only as a bootstrap fallback when no database password exists yet.
	 *
	 * @access public
	 * @return string $hash
	 */
	public static function get_legacy_config_hash(): string {
		try {
			$config = \Skeleton\Core\Config::get();
		} catch (\Throwable $e) {
			return '';
		}
		if (isset($config->front_password_hash) === false) {
			return '';
		}

		return trim((string) $config->front_password_hash);
	}

	/**
	 * Is any front password configured (database rows or legacy fallback)?
	 *
	 * @access public
	 * @return bool
	 */
	public static function is_configured(): bool {
		if (self::count_active() > 0) {
			return true;
		}

		return self::get_legacy_config_hash() !== '';
	}
}
