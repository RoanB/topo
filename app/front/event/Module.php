<?php

declare(strict_types=1);

/**
 * Front module event
 *
 * Enforces the shared front password, the CSRF token on POSTs and the
 * template context for every front module.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Event;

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

		// Shared front password gate: every front module requires an
		// authenticated session unless it opts out (Login and the public Share
		// link).
		if ($module->is_login_required()) {
			if (($_SESSION['front_authenticated'] ?? false) !== true) {
				$target = (string) ($_SERVER['REQUEST_URI'] ?? '/');
				Session::redirect('/login?redirect_uri=' . rawurlencode($target));
			}
		}

		// CSRF on every front POST.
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

		if (isset($_GET['action']) === true) {
			$template->assign('action', $_GET['action']);
		}

		$sticky_session = new \Skeleton\Core\Http\Session\Sticky();
		$template->add_environment('sticky_session', $sticky_session);
		$template->assign('environment', \Skeleton\Core\Config::get()->environment);

		$application = \Skeleton\Core\Application::get();
		$base_uri = rtrim((string) $application->config->base_uri, '/');
		$template->assign('base_uri', $base_uri);
		$template->assign('current_uri', (string) ($_SERVER['REQUEST_URI'] ?? '/'));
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

		if (isset($_SESSION['front_authenticated']) === true && $_SESSION['front_authenticated'] === true) {
			$template->assign('front_authenticated', true);
		}
	}
}
