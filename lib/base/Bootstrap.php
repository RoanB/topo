<?php
/**
 * Bootstrap Class
 *
 * Initializes the Skeleton framework.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Bootstrap {

	/**
	 * Bootstrap
	 *
	 * @access public
	 */
	public static function boot() {
		$root_path = realpath(dirname(__FILE__) . '/../..');

		require_once $root_path . '/lib/external/packages/autoload.php';

		\Skeleton\Core\Config::include_directory($root_path . '/config');
		$config = \Skeleton\Core\Config::get();

		$autoloader = new \Skeleton\Core\Autoloader();
		$autoloader->add_include_path($root_path . '/lib/model/');
		$autoloader->add_include_path($root_path . '/lib/base/');
		$autoloader->add_include_path($root_path . '/lib/component/');
		$autoloader->register();

		// Keep every response out of search engines and AI crawlers.
		\Robots::deny();

		\Skeleton\Database\Config::$auto_null = false;
		\Skeleton\Database\Config::$auto_trim = false;
		\Skeleton\Database\Config::$auto_discard = false;
		\Skeleton\Database\Config::$charset = 'utf8mb4';
		$database = \Skeleton\Database\Database::get($config->database, true);

		\Skeleton\File\Config::$file_dir = $root_path . '/store/file';
		\Skeleton\File\Config::$file_interface = '\File';

		\Skeleton\Database\Migration\Config::$migration_directory = $root_path . '/migration/';
		\Skeleton\Database\Migration\Config::$version_storage = 'database';
		\Skeleton\Database\Migration\Config::$database_table = 'db_version';

		\Skeleton\Transaction\Config::$monitor_file = $root_path . '/tmp/skeleton.status';
		\Skeleton\Transaction\Config::$monitor_authentication = 'thie7Eej7poh7Aic';

		\Skeleton\Error\Config::$debug = $config->debug;
		\Skeleton\Error\Config::$environment = $config->environment;
		\Skeleton\Error\Config::$sentry_dsn = $config->sentry_dsn ?? null;
		\Skeleton\Error\Handler::enable();

		\Skeleton\Template\Twig\Config::$cache_directory = $config->tmp_path . 'twig/';
		\Skeleton\Template\Twig\Config::$debug = $config->debug;

		\Skeleton\File\Config::$file_path = $config->file_path;
		\Skeleton\File\Config::$file_interface = 'File';

		// Trilingual UI (EN/NL/FR): in-memory language registry, po/ files.
		\Skeleton\I18n\Config::$language_interface = '\Language';
		\Skeleton\I18n\Config::$cache_path = $root_path . '/tmp/languages/';
		\Skeleton\I18n\Translator\Storage\Po::set_default_configuration([
			'storage_path' => $root_path . '/po',
		]);

		\Skeleton\Pager\Config::$sticky_pager = true;
		\Skeleton\Pager\Config::$jump_to = false;
		\Skeleton\Pager\Config::$links_template = '@skeleton-pager\bootstrap5-tabler\links.twig';
		\Skeleton\Pager\Config::$header_template = '@skeleton-pager\bootstrap5-tabler\header.twig';
		\Skeleton\Pager\Config::$per_page_template = '@skeleton-pager\bootstrap5-tabler\per_page.twig';
	}
}
