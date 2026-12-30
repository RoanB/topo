<?php
/**
 * Front module Login
 *
 * Front password gate: one session flag, multiple admin-managed passwords,
 * throttled failed attempts and session rotation on success. No user accounts.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;

class Login extends Module {

	/**
	 * Login required
	 *
	 * @var bool $login_required
	 */
	protected bool $login_required = false;

	/**
	 * Template
	 *
	 * @access protected
	 * @var string $template
	 */
	protected ?string $template = 'login.twig';

	/**
	 * Maximum failed attempts per window
	 *
	 * @var int $max_attempts
	 */
	private const MAX_ATTEMPTS = 5;

	/**
	 * Failure window in seconds (15 minutes)
	 *
	 * @var int $window_seconds
	 */
	private const WINDOW_SECONDS = 900;

	/**
	 * Display the shared password form or process a submission
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$redirect_uri = $this->safe_redirect_uri((string) ($_GET['redirect_uri'] ?? $_POST['redirect_uri'] ?? '/'));

		if (($_SESSION['front_authenticated'] ?? false) === true) {
			Session::redirect($redirect_uri);
		}

		$errors = [];
		if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['password']) === true) {
			if ($this->is_throttled() === true) {
				$errors['password'] = 'throttled';
			} else {
				$auth_result = $this->authenticate_front_password((string) $_POST['password']);
				if ($auth_result['valid'] === true) {
					$matched_password = $auth_result['password'];
					if ($matched_password !== null) {
						$matched_password->mark_used();
						\Front_Password_Log::record_login(
							$matched_password,
							(string) ($_SERVER['REMOTE_ADDR'] ?? ''),
							(string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
						);
					}
					unset($_SESSION['front_login_failures']);

					session_regenerate_id(true);
					unset($_SESSION['csrf_token']);
					$_SESSION['front_authenticated'] = true;

					Session::redirect($redirect_uri);
				}

				$this->record_failure();
				$errors['password'] = 'invalid';
			}
		}

		$template->assign('errors', $errors);
		$template->assign('redirect_uri', $redirect_uri);
		$template->assign('password_configured', \Front_Password::is_configured());
	}

	/**
	 * Log out of the front session
	 *
	 * @access public
	 */
	public function display_logout(): void {
		Session::destroy();
		Session::start();
		Session::redirect('/login');
	}

	/**
	 * Match a password against the active front passwords
	 *
	 * Falls back to the legacy config hash only while no database password
	 * rows exist (fresh deployment before migration import). The legacy
	 * fallback has no database row, so it cannot be logged per password.
	 *
	 * @access private
	 * @param string $password
	 * @return array valid: bool, password: ?Front_Password
	 */
	private function authenticate_front_password(string $password): array {
		if (\Front_Password::count_active() > 0) {
			$matched = \Front_Password::authenticate($password);

			return [
				'valid' => $matched !== null,
				'password' => $matched,
			];
		}

		$hash = \Front_Password::get_legacy_config_hash();
		$valid = $hash !== '' && password_verify($password, $hash) === true;

		return [
			'valid' => $valid,
			'password' => null,
		];
	}

	/**
	 * Validate the post-login redirect target
	 *
	 * @access private
	 * @param string $redirect_uri
	 * @return string $redirect_uri
	 */
	private function safe_redirect_uri(string $redirect_uri): string {
		if (
			$redirect_uri === ''
			|| str_starts_with($redirect_uri, '/') === false
			|| str_starts_with($redirect_uri, '//') === true
			|| str_contains($redirect_uri, "\r")
			|| str_contains($redirect_uri, "\n")
		) {
			return '/';
		}

		return $redirect_uri;
	}

	/**
	 * Pruned list of failure timestamps for this session/IP
	 *
	 * @access private
	 * @return array<int> $timestamps
	 */
	private function get_failures(): array {
		$key = 'front_login_failures_' . substr(hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli')), 0, 16);
		$now = time();
		$values = (array) ($_SESSION[$key] ?? []);
		$pruned = [];
		foreach ($values as $timestamp) {
			if (is_int($timestamp) === true && ($now - $timestamp) < self::WINDOW_SECONDS) {
				$pruned[] = $timestamp;
			}
		}
		$_SESSION[$key] = $pruned;

		return $pruned;
	}

	/**
	 * Is the current client throttled?
	 *
	 * @access private
	 * @return bool $throttled
	 */
	private function is_throttled(): bool {
		return count($this->get_failures()) >= self::MAX_ATTEMPTS;
	}

	/**
	 * Record one failed attempt
	 *
	 * @access private
	 */
	private function record_failure(): void {
		$key = 'front_login_failures_' . substr(hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli')), 0, 16);
		$failures = $this->get_failures();
		$failures[] = time();
		$_SESSION[$key] = $failures;
	}
}
