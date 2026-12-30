<?php

declare(strict_types=1);

/**
 * Admin module event
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Event;

use Skeleton\Core\Http\Session;

class Module extends \Skeleton\Application\Web\Event\Module {

	/**
	 * Bootstrap the module
	 *
	 * @access public
	 * @param \Skeleton\Application\Web\Module $module
	 */
	public function bootstrap(\Skeleton\Application\Web\Module $module): void {
		$template = \Skeleton\Application\Web\Template::get();

		$application = \Skeleton\Core\Application::get();
		$base_uri = rtrim((string) $application->config->base_uri, '/');
		$request_uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
		$app_relative_uri = $request_uri;
		if ($base_uri !== '' && str_starts_with($request_uri, $base_uri) === true) {
			$app_relative_uri = substr($request_uri, strlen($base_uri));
			if ($app_relative_uri === '' || $app_relative_uri[0] !== '/') {
				$app_relative_uri = '/' . $app_relative_uri;
			}
		}

		// Check the login first: an expired session leads to the login page,
		// not to a CSRF error.
		if ($module->is_login_required()) {
			if (isset($_SESSION['user']) === false) {
				Session::destroy();
				Session::start();

				$_SESSION['redirect_uri'] = $app_relative_uri;
				Session::redirect('/login');
			}
		}

		// Reject any POST request that does not carry a valid CSRF token.
		if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
			$token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

			if (\Csrf::validate($token) === false) {
				http_response_code(403);
				header('Content-Type: text/plain; charset=utf-8');
				echo \Language::translate('Invalid CSRF token. Reload the page and try again.');
				exit;
			}
		}

		$template->assign('csrf_token', \Csrf::get_token());

		if (isset($_SESSION['user'])) {
			$template->assign('user', $_SESSION['user']);
		}

		if (isset($_GET['action']) === true) {
			$template->assign('action', $_GET['action']);
		}

		$sticky_session = new \Skeleton\Core\Http\Session\Sticky();
		$template->add_environment('sticky_session', $sticky_session);
		$template->assign('environment', \Skeleton\Core\Config::get()->environment);

		$template->assign('base_uri', $base_uri);
		$template->assign('current_uri', $app_relative_uri);
		$template->assign('advanced_search', (string) ($_SESSION['advanced_search'] ?? 'false'));

		$languages = [];
		$language_codes = [];
		foreach (\Language::get_all() as $language) {
			$languages[] = [
				'name_short' => $language->name_short,
				'name' => $language->name,
			];
			$language_codes[] = $language->name_short;
		}
		$current_language = \Language::get()->name_short;
		$_SESSION['content_language'] = $current_language;

		$language_links = [];
		$language_query = $_GET;
		unset($language_query['language']);
		foreach ($language_codes as $language_code) {
			$link_query = $language_query;
			$link_query['language'] = $language_code;
			$language_links[$language_code] = '?' . http_build_query($link_query);
		}

		$template->assign('languages', $languages);
		$template->assign('current_language', $current_language);
		$template->assign('language_links', $language_links);
		$template->assign('js_translations', \Translations::javascript_map());

		if (isset($_SESSION['user']) === true) {
			try {
				$db = \Skeleton\Database\Database::get();
				$unvalidated_count = (int) $db->get_one('SELECT COUNT(*) FROM topo_cave WHERE archived IS NULL AND validated = 0');
				$unassigned_count = (int) $db->get_one('SELECT COUNT(*) FROM topo_file WHERE archived IS NULL AND topo_cave_id IS NULL');
				$proposed_count = (int) $db->get_one("SELECT COUNT(*) FROM topo_proposal WHERE archived IS NULL AND status = 'pending'");
				$template->assign('unvalidated_count', $unvalidated_count);
				$template->assign('unassigned_count', $unassigned_count);
				$template->assign('proposed_count', $proposed_count);
			} catch (\Throwable $e) {
				$template->assign('unvalidated_count', 0);
				$template->assign('unassigned_count', 0);
				$template->assign('proposed_count', 0);
			}
		}
	}
}
