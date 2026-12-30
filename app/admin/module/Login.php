<?php
/**
 * Admin module Login
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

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
	 * Display method
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$errors = [];

		if (empty($_POST) === false) {
			$mandatory_fields = ['login', 'password'];

			foreach ($mandatory_fields as $mandatory_field) {
				if (empty($_POST[$mandatory_field]) === true) {
					$errors[$mandatory_field] = 'mandatory';
				}
			}

			if (empty($errors) === false) {
				$template->assign('errors', $errors);
				return;
			}

			try {
				$user = \User::authenticate((string) $_POST['login'], (string) $_POST['password']);
			} catch (\Exception $e) {
				$errors['login'] = 'invalid';
				$errors['password'] = 'invalid';
				$template->assign('errors', $errors);
				return;
			}

			if (empty($user->admin)) {
				Session::set_sticky('message', 'no_access');
				Session::redirect('/login');
			}

			// Rotate the session id on login to prevent session fixation and
			// rotate the CSRF token with it.
			session_regenerate_id(true);
			unset($_SESSION['csrf_token']);

			$_SESSION['user'] = $user;

			$redirect_uri = (string) ($_SESSION['redirect_uri'] ?? '');
			unset($_SESSION['redirect_uri']);
			if ($redirect_uri === '' || str_starts_with($redirect_uri, '/') === false || str_starts_with($redirect_uri, '//') === true) {
				$redirect_uri = '/';
			}

			Session::redirect($redirect_uri);
		}
	}

	/**
	 * Logout
	 *
	 * @access public
	 */
	public function display_logout(): void {
		Session::destroy();
		Session::start();
		Session::redirect('/login');
	}

	/**
	 * Forgot password: request a reset link by e-mail address
	 *
	 * @access public
	 */
	public function display_forgot_password(): void {
		$this->template = 'login/forgot_password.twig';
		$template = Template::get();
		$errors = [];

		if (isset($_POST['email'])) {
			if (\Validation::email((string) $_POST['email']) === false) {
				$errors['email'] = 'invalid';
			} else {
				try {
					$user = \User::get_by_email((string) $_POST['email']);
					$token = $user->set_reset_token();

					$application = \Skeleton\Core\Application::get();
					$reset_url = 'https://' . $application->hostname . '/admin/login?action=reset_password&token=' . $token;
					$user->send_password_reset_email($reset_url);
				} catch (\Exception $e) {
					// Unknown e-mail address: do not reveal whether the account exists.
				}

				Session::set_sticky('message', 'password_reset_sent');
				Session::redirect('/login');
			}
		}

		$template->assign('errors', $errors);
	}

	/**
	 * Reset password: choose a new password with a valid reset token
	 *
	 * @access public
	 */
	public function display_reset_password(): void {
		$this->template = 'login/reset_password.twig';
		$template = Template::get();
		$errors = [];

		$user = \User::get_by_reset_token((string) ($_GET['token'] ?? ''));

		if ($user === null) {
			Session::set_sticky('message', 'password_reset_invalid');
			Session::redirect('/login');
		}

		if (isset($_POST['password'])) {
			if ($_POST['password'] === '') {
				$errors['password'] = 'mandatory';
			} elseif (strlen((string) $_POST['password']) < 8) {
				$errors['password'] = 'too_short';
			} elseif ($_POST['password'] !== ($_POST['confirmation'] ?? '')) {
				$errors['confirmation'] = 'no_match';
			}

			if (empty($errors)) {
				$user->set_password((string) $_POST['password']);
				$user->clear_reset_token();

				Session::set_sticky('message', 'password_reset_success');
				Session::redirect('/login');
			}
		}

		$template->assign('errors', $errors);
	}
}
