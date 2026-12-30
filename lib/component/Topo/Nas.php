<?php
/**
 * Topo_Nas
 *
 * Factory for the NAS transport of the topos area: reads the config's
 * 'nas' block once and builds the chosen client. The config block holds
 * the transport switch:
 *
 * 'nas' => [
 *     'transport'      => 'webdav' | 'filestation',
 *     'base_url'       => 'https://ds.buysse.io',
 *     'webdav_base_url'=> 'https://dav.buysse.io',
 *     'account'        => '…',
 *     'password'       => '…',
 *     'folder_path'    => '/volume1/homes/roanb/…',
 * ]
 *
 * Config reads are resilient: the web dispatcher carries the
 * application config while a CLI bootstrap carries the global config,
 * and both paths answer gracefully when one is absent.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

class Topo_Nas {

	/**
	 * Build the configured client
	 *
	 * @access public
	 * @return Topo_Nas_Client $client
	 * @throws \Exception When the transport is unknown or its config incomplete
	 */
	public static function create(): Topo_Nas_Client {
		$settings = self::settings();
		$transport = $settings['transport'] ?? 'filestation';

		if ($transport === 'webdav') {
			return new Topo_Webdav_Client($settings);
		}

		if ($transport === 'filestation') {
			return new Topo_Filestation_Client($settings);
		}

		throw new \Exception('Unknown NAS transport ' . $transport);
	}

	/**
	 * Is the transport configured well enough to build a client
	 *
	 * Cheap check without contacting the NAS: the chosen transport's
	 * required keys are non-empty.
	 *
	 * @access public
	 * @return bool $configured
	 */
	public static function is_configured(): bool {
		$settings = self::settings();

		if (isset($settings['transport']) === false && count($settings) === 0) {
			return false;
		}

		try {
			self::create();

			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * The raw nas settings from whatever config is available
	 *
	 * The web dispatcher carries the application config (Application::
	 * get()->config); a CLI process booted via Bootstrap carries the
	 * global config (Skeleton\Core\Config::get()). Both reads answer
	 * gracefully: no application in context falls back to the global
	 * config, an unknown nas key becomes an empty array.
	 *
	 * @access public
	 * @return array $nas
	 */
	public static function settings(): array {
		$config = null;

		try {
			$config = \Skeleton\Core\Application::get()->config;
		} catch (\Throwable $e) {
			// No application in this context (CLI bootstrap): the
			// global config below is the source
		}

		if ($config === null) {
			try {
				$config = \Skeleton\Core\Config::get();
			} catch (\Throwable $e) {
				return [];
			}
		}

		if ($config === null || isset($config->nas) === false) {
			return [];
		}

		$nas = $config->nas;
		if (is_array($nas) === false) {
			return [];
		}

		return $nas;
	}
}
