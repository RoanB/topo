<?php
/**
 * Admin module Settings
 *
 * Admin settings area. Currently manages the multiple passwords that grant
 * access to the private front interface, each with its own description.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Settings extends Module {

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
	protected ?string $template = 'settings.twig';

	/**
	 * Display the settings page
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$database = Database::get();
		$passwords = $database->get_all(
			'SELECT p.id, p.description, p.created, p.updated, p.created_by, p.last_used_at, u.email AS created_by_email
			FROM front_password p
			LEFT JOIN user u ON u.id = p.created_by
			WHERE p.archived IS NULL
			ORDER BY p.created DESC, p.id DESC'
		);
		$recent_logins = $database->get_all(
			'SELECT l.id, l.created, l.action, l.ip_address, l.user_agent, l.front_password_id, p.description AS password_description
			FROM front_password_log l
			LEFT JOIN front_password p ON p.id = l.front_password_id
			WHERE l.archived IS NULL
			ORDER BY l.created DESC, l.id DESC
			LIMIT 100'
		);
		$active_count = count($passwords);
		$legacy_hash = \Front_Password::get_legacy_config_hash();

		$template->assign('passwords', $passwords);
		$template->assign('recent_logins', $recent_logins);
		$template->assign('active_count', $active_count);
		$template->assign('legacy_fallback_active', $active_count === 0 && $legacy_hash !== '');
		$template->assign('password_configured', $active_count > 0 || $legacy_hash !== '');
		$template->assign('min_password_length', \Front_Password::MIN_LENGTH);
	}

	/**
	 * Add a new front password
	 *
	 * @access public
	 */
	public function display_add_password(): void {
		$description = $this->normalize_description((string) ($_POST['description'] ?? ''));
		$password = (string) ($_POST['password'] ?? '');

		if ($description === '') {
			Session::set_sticky('settings_result', [ 'error' => 'description_required' ]);
			Session::redirect('/settings');
		}
		if (mb_strlen($password, 'UTF-8') < \Front_Password::MIN_LENGTH) {
			Session::set_sticky('settings_result', [ 'error' => 'password_too_short' ]);
			Session::redirect('/settings');
		}

		try {
			$row = new \Front_Password();
			$row->description = $description;
			$row->created_by = (int) ($_SESSION['user']->id ?? 0) ?: null;
			$row->set_password($password);
			$row->save();
		} catch (\Throwable $e) {
			Session::set_sticky('settings_result', [ 'error' => 'failed', 'message' => $e->getMessage() ]);
			Session::redirect('/settings');
		}

		Session::set_sticky('settings_result', [ 'added' => 1 ]);
		Session::redirect('/settings');
	}

	/**
	 * Update the description and optionally the password of one row
	 *
	 * @access public
	 */
	public function display_update_password(): void {
		$row = $this->get_active_password((int) ($_POST['password_id'] ?? 0));
		if ($row === null) {
			Session::set_sticky('settings_result', [ 'error' => 'not_found' ]);
			Session::redirect('/settings');
		}

		$description = $this->normalize_description((string) ($_POST['description'] ?? ''));
		if ($description === '') {
			Session::set_sticky('settings_result', [ 'error' => 'description_required' ]);
			Session::redirect('/settings');
		}

		$new_password = (string) ($_POST['new_password'] ?? '');
		if ($new_password !== '' && mb_strlen($new_password, 'UTF-8') < \Front_Password::MIN_LENGTH) {
			Session::set_sticky('settings_result', [ 'error' => 'password_too_short' ]);
			Session::redirect('/settings');
		}

		try {
			$row->description = $description;
			if ($new_password !== '') {
				$row->set_password($new_password);
			}
			$row->save();
		} catch (\Throwable $e) {
			Session::set_sticky('settings_result', [ 'error' => 'failed', 'message' => $e->getMessage() ]);
			Session::redirect('/settings');
		}

		Session::set_sticky('settings_result', [ 'updated' => 1 ]);
		Session::redirect('/settings');
	}

	/**
	 * Archive one front password
	 *
	 * @access public
	 */
	public function display_delete_password(): void {
		$row = $this->get_active_password((int) ($_POST['password_id'] ?? 0));
		if ($row === null) {
			Session::set_sticky('settings_result', [ 'error' => 'not_found' ]);
			Session::redirect('/settings');
		}

		if (\Front_Password::count_active() <= 1) {
			Session::set_sticky('settings_result', [ 'error' => 'last_password' ]);
			Session::redirect('/settings');
		}

		$row->archive();
		Session::set_sticky('settings_result', [ 'deleted' => 1 ]);
		Session::redirect('/settings');
	}

	/**
	 * Trim and limit a password description
	 *
	 * @access private
	 * @param string $description
	 * @return string $description
	 */
	private function normalize_description(string $description): string {
		$description = trim($description);
		if (mb_strlen($description, 'UTF-8') > 255) {
			$description = trim(mb_substr($description, 0, 255, 'UTF-8'));
		}

		return $description;
	}

	/**
	 * Get an active front password row by id
	 *
	 * @access private
	 * @param int $password_id
	 * @return ?Front_Password $row
	 */
	private function get_active_password(int $password_id): ?\Front_Password {
		if ($password_id <= 0) {
			return null;
		}
		try {
			$row = \Front_Password::get_by_id($password_id);
		} catch (\Exception $e) {
			return null;
		}
		if ($row->id === null || $row->archived !== null) {
			return null;
		}

		return $row;
	}
}
