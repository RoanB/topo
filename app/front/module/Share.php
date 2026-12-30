<?php
/**
 * Front module Share
 *
 * Read-only share page accessible without the shared front password:
 * validated cave only, description, rigging, terrain entrance map, coordinate
 * links and streamed files. Notes are never shown. Unknown, archived or
 * unvalidated caves and foreign file ids answer a bare echo-then-exit 404.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Database\Database;

class Share extends Module {

	/**
	 * Login required (shared front password)
	 *
	 * The share page and its file stream are the only front routes that can be
	 * opened without the shared password, so a shared link is immediately
	 * usable by its recipient.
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
	protected ?string $template = 'share.twig';

	/**
	 * Display the share page
	 *
	 * @access public
	 */
	public function display(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$template = Template::get();
		$template->assign('cave', $cave);
		$template->assign('files', $cave->get_files());
		$template->assign('rigging_lists', \Topo_Rigging_List::get_all_by_cave((int) $cave->id));
		$template->assign('traversee_caves', $cave->get_traversee_caves());
		$template->assign('navigation_links', \Public_View::navigation_links($cave->latitude, $cave->longitude, ''));
		$template->assign('proposal_origin', 'share');
		$template->assign('proposal_allowed_extensions', array_keys(\Topo_Upload::ALLOWED_TYPES));
		$template->assign('proposal_max_bytes', \Topo_Upload::max_bytes());
		$template->assign('proposal_description_html', \Html_Sanitizer::plain_to_html((string) $cave->description));
		$template->assign('proposal_description_fr_html', \Html_Sanitizer::plain_to_html((string) $cave->description_fr));
		$template->assign('proposal_description_nl_html', \Html_Sanitizer::plain_to_html((string) $cave->description_nl));
		$template->assign('proposal_rigging_html', \Html_Sanitizer::plain_to_html((string) ($cave->rigging ?? '')));
	}

	/**
	 * Stream one file of the shared cave (ownership on primary or additional)
	 *
	 * @access public
	 */
	public function display_file(): void {
		$cave = $this->get_cave_from_request();
		if ($cave === null) {
			$this->not_found();
		}

		$file = $this->get_file_from_request();
		if ($file === null || $file->archived !== null) {
			$this->not_found();
		}

		if ($this->file_belongs_to_cave($file, $cave) === false) {
			$this->not_found();
		}

		$disposition = 'inline';
		if ((string) ($_GET['download'] ?? '') === '1') {
			$disposition = 'attachment';
		}

		try {
			$client = \Topo_Nas::create();
			$temporary_file = tempnam(sys_get_temp_dir(), 'topo-');
			if ($temporary_file === false) {
				throw new \Exception('Could not create a temporary file');
			}
			$client->fetch_to_file($client->get_folder_path() . '/' . $file->relative_path, $temporary_file);
		} catch (\Topo_File_Missing $e) {
			if (isset($temporary_file) === true && is_string($temporary_file) === true) {
				@unlink($temporary_file);
			}
			header('HTTP/1.1 404 Not Found');
			header('Content-Type: text/plain; charset=utf-8');
			echo \Language::translate('The file is no longer available on the NAS.');
			exit;
		} catch (\Exception $e) {
			if (isset($temporary_file) === true && is_string($temporary_file) === true) {
				@unlink($temporary_file);
			}
			header('HTTP/1.1 503 Service Unavailable');
			header('Content-Type: text/plain; charset=utf-8');
			echo \Language::translate('The file could not be loaded from the NAS.');
			exit;
		}

		header('Content-Type: ' . ($file->mime_type === '' ? 'application/octet-stream' : $file->mime_type));
		header('Content-Length: ' . filesize($temporary_file));
		header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode((string) $file->filename) . '"');
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: public, max-age=3600');
		readfile($temporary_file);
		@unlink($temporary_file);
		exit;
	}

	/**
	 * Is the file linked to this cave (primary or additional)?
	 *
	 * @access private
	 * @param \Topo_File $file
	 * @param \Topo_Cave $cave
	 * @return bool
	 */
	private function file_belongs_to_cave(\Topo_File $file, \Topo_Cave $cave): bool {
		if ((int) ($file->topo_cave_id ?? 0) === (int) $cave->id) {
			return true;
		}

		$database = Database::get();
		$result = $database->get_one(
			'SELECT 1 FROM topo_file_cave
			WHERE topo_file_id = ?
			AND topo_cave_id = ?
			AND archived IS NULL
			LIMIT 1',
			[ (int) $file->id, (int) $cave->id ]
		);

		return $result !== null;
	}

	/**
	 * Validated cave from request uuid
	 *
	 * @access private
	 * @return ?\Topo_Cave $cave
	 */
	private function get_cave_from_request(): ?\Topo_Cave {
		$uuid = trim((string) ($_GET['uuid'] ?? ''));
		if ($uuid === '') {
			return null;
		}

		$database = Database::get();
		$id = $database->get_one(
			'SELECT id FROM topo_cave WHERE uuid = ? AND archived IS NULL AND validated = 1',
			[ $uuid ]
		);
		if ($id === null) {
			return null;
		}

		try {
			$cave = \Topo_Cave::get_by_id((int) $id);
		} catch (\Exception $e) {
			return null;
		}
		if ($cave->id === null || $cave->archived !== null || (int) $cave->validated !== 1) {
			return null;
		}

		return $cave;
	}

	/**
	 * File from request id
	 *
	 * @access private
	 * @return ?\Topo_File $file
	 */
	private function get_file_from_request(): ?\Topo_File {
		$file_id = (int) ($_GET['topo_file_id'] ?? 0);
		if ($file_id <= 0) {
			return null;
		}
		try {
			$file = \Topo_File::get_by_id($file_id);
		} catch (\Exception $e) {
			return null;
		}
		if ($file->id === null) {
			return null;
		}

		return $file;
	}

	/**
	 * Bare echo-then-exit 404
	 *
	 * @access protected
	 */
	protected function not_found(): void {
		header('HTTP/1.1 404 Not Found');
		header('Content-Type: text/html; charset=utf-8');
		$language = \Language::get()->name_short;
		echo '<!doctype html><html lang="' . $language . '"><head><meta charset="utf-8"><title>' . htmlspecialchars(\Language::translate('Not found'), ENT_QUOTES, 'UTF-8') . '</title></head><body style="font-family: sans-serif; margin: 3rem; color: #444">';
		echo '<h1>' . htmlspecialchars(\Language::translate('This link does not resolve'), ENT_QUOTES, 'UTF-8') . '</h1>';
		echo '<p>' . htmlspecialchars(\Language::translate('The cave page you asked for does not exist, is archived, or has not been validated.'), ENT_QUOTES, 'UTF-8') . '</p>';
		echo '</body></html>';
		exit;
	}
}
