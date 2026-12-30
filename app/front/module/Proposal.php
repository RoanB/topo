<?php
/**
 * Front module Proposal
 *
 * Front users (shared password or an anonymous share link) propose changes
 * for a validated cave: a new topo upload or a cave edit. Nothing touches the
 * NAS or the live cave here; proposals are stored locally and wait in the
 * admin Review queue.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Front\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Proposal extends Module {

	/**
	 * Maximum proposal requests per window
	 *
	 * @var int $max_submissions
	 */
	private const MAX_SUBMISSIONS = 20;

	/**
	 * Submission window in seconds (15 minutes)
	 *
	 * @var int $window_seconds
	 */
	private const WINDOW_SECONDS = 900;

	/**
	 * Login required
	 *
	 * @var bool $login_required
	 */
	protected bool $login_required = false;

	/**
	 * Default action redirects to the cave list
	 *
	 * @access public
	 */
	public function display(): void {
		Session::redirect('/cave');
	}

	/**
	 * Store one or more proposed topo uploads for a validated cave
	 *
	 * @access public
	 */
	public function display_submit_upload(): void {
		$cave = $this->get_validated_cave_from_post();
		if ($cave === null) {
			$this->not_found();
		}

		if ($this->is_throttled() === true) {
			Session::set_sticky('proposal_result', [
				'submitted' => 0,
				'errors' => [ \Language::translate('Too many proposals submitted. Wait 15 minutes and try again.') ],
			]);
			Session::redirect($this->redirect_after_submission($cave));
		}
		$this->record_submission();

		$input = [
			'label' => (string) ($_POST['label'] ?? ''),
			'source' => (string) ($_POST['source'] ?? ''),
			'year' => (string) ($_POST['year'] ?? ''),
			'favorite' => isset($_POST['favorite']) === true,
			'submitted_name' => (string) ($_POST['submitted_name'] ?? ''),
			'submitted_contact' => (string) ($_POST['submitted_contact'] ?? ''),
			'note' => (string) ($_POST['note'] ?? ''),
		];

		$files = $this->normalize_uploaded_files('files');
		if (count($files) === 0) {
			Session::set_sticky('proposal_result', [
				'submitted' => 0,
				'errors' => [ \Language::translate('Choose at least one file to propose.') ],
			]);
			Session::redirect($this->redirect_after_submission($cave));
		}

		$submitted = 0;
		$errors = [];
		foreach ($files as $file) {
			try {
				\Topo_Proposal_Service::submit_upload($cave, $file, $input);
				$submitted++;
			} catch (\Throwable $e) {
				$errors[] = (string) $file['name'] . ': ' . \Language::translate($e->getMessage());
			}
		}

		Session::set_sticky('proposal_result', [
			'submitted' => $submitted,
			'errors' => $errors,
		]);
		Session::redirect($this->redirect_after_submission($cave));
	}

	/**
	 * Store a proposed cave edit for a validated cave
	 *
	 * @access public
	 */
	public function display_submit_edit(): void {
		$cave = $this->get_validated_cave_from_post();
		if ($cave === null) {
			$this->not_found();
		}

		if ($this->is_throttled() === true) {
			Session::set_sticky('proposal_result', [
				'submitted' => 0,
				'errors' => [ \Language::translate('Too many proposals submitted. Wait 15 minutes and try again.') ],
			]);
			Session::redirect($this->redirect_after_submission($cave));
		}
		$this->record_submission();

		$input = [
			'submitted_name' => (string) ($_POST['submitted_name'] ?? ''),
			'submitted_contact' => (string) ($_POST['submitted_contact'] ?? ''),
			'note' => (string) ($_POST['note'] ?? ''),
		];
		foreach (\Topo_Proposal_Service::editable_fields() as $field) {
			if (array_key_exists($field, $_POST) === true) {
				$input[$field] = is_scalar($_POST[$field]) === true ? (string) $_POST[$field] : '';
			}
		}

		$submitted = 0;
		$errors = [];
		try {
			\Topo_Proposal_Service::submit_edit($cave, $input);
			$submitted = 1;
		} catch (\Throwable $e) {
			$errors[] = \Language::translate($e->getMessage());
		}

		Session::set_sticky('proposal_result', [
			'submitted' => $submitted,
			'errors' => $errors,
		]);
		Session::redirect($this->redirect_after_submission($cave));
	}

	/**
	 * Normalize $_FILES[field] arrays into a flat list
	 *
	 * @access private
	 * @param string $field
	 * @return array $files
	 */
	private function normalize_uploaded_files(string $field): array {
		if (isset($_FILES[$field]) === false) {
			return [];
		}
		$raw = $_FILES[$field];
		if (is_array($raw['name']) === false) {
			if (trim((string) $raw['name']) === '') {
				return [];
			}

			return [ $raw ];
		}

		$files = [];
		foreach ($raw['name'] as $index => $name) {
			if (trim((string) $name) === '') {
				continue;
			}
			$files[] = [
				'name' => (string) $name,
				'type' => (string) ($raw['type'][$index] ?? ''),
				'tmp_name' => (string) ($raw['tmp_name'][$index] ?? ''),
				'error' => (int) ($raw['error'][$index] ?? UPLOAD_ERR_NO_FILE),
				'size' => (int) ($raw['size'][$index] ?? 0),
			];
		}

		return $files;
	}

	/**
	 * Throttle check for proposal submissions
	 *
	 * @access private
	 * @return bool $throttled
	 */
	private function is_throttled(): bool {
		$times = $this->active_submission_times();
		$_SESSION['proposal_submission_times'] = $times;
		if (count($times) >= self::MAX_SUBMISSIONS) {
			return true;
		}

		$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

		return \Topo_Proposal_Storage::record_rate_limit('proposal-ip-' . $ip, 40, self::WINDOW_SECONDS) === false;
	}

	/**
	 * Record one proposal request in the session window
	 *
	 * @access private
	 * @return void
	 */
	private function record_submission(): void {
		$times = $this->active_submission_times();
		$times[] = time();
		$_SESSION['proposal_submission_times'] = $times;
	}

	/**
	 * Timestamps still inside the throttle window
	 *
	 * @access private
	 * @return array<int>
	 */
	private function active_submission_times(): array {
		$times = (array) ($_SESSION['proposal_submission_times'] ?? []);
		$cutoff = time() - self::WINDOW_SECONDS;
		$active = [];
		foreach ($times as $time) {
			if ((int) $time > $cutoff) {
				$active[] = (int) $time;
			}
		}

		return $active;
	}

	/**
	 * Redirect back to the page the proposal was submitted from
	 *
	 * @access private
	 * @param \Topo_Cave $cave
	 * @return string $uri
	 */
	private function redirect_after_submission(\Topo_Cave $cave): string {
		if ((string) ($_POST['origin'] ?? '') === 'share') {
			return '/share?uuid=' . rawurlencode((string) $cave->uuid);
		}

		return $this->cave_detail_uri($cave);
	}

	/**
	 * Validated cave from the posted uuid
	 *
	 * @access private
	 * @return ?\Topo_Cave $cave
	 */
	private function get_validated_cave_from_post(): ?\Topo_Cave {
		$uuid = trim((string) ($_POST['cave_uuid'] ?? ''));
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
		if ($cave->id === null || (int) $cave->validated !== 1 || $cave->archived !== null) {
			return null;
		}

		return $cave;
	}

	/**
	 * App-relative detail URI for a cave
	 *
	 * @access private
	 * @param \Topo_Cave $cave
	 * @return string $uri
	 */
	private function cave_detail_uri(\Topo_Cave $cave): string {
		return '/cave/' . rawurlencode((string) $cave->uuid);
	}

	/**
	 * Bare echo-then-exit 404
	 *
	 * @access private
	 */
	private function not_found(): void {
		header('HTTP/1.1 404 Not Found');
		header('Content-Type: text/html; charset=utf-8');
		$language = \Language::get()->name_short;
		echo '<!doctype html><html lang="' . $language . '"><head><meta charset="utf-8"><title>' . htmlspecialchars(\Language::translate('Not found'), ENT_QUOTES, 'UTF-8') . '</title></head><body style="font-family: sans-serif; margin: 3rem; color: #444">';
		echo '<h1>' . htmlspecialchars(\Language::translate('This page does not resolve'), ENT_QUOTES, 'UTF-8') . '</h1>';
		echo '<p>' . htmlspecialchars(\Language::translate('The cave page you asked for does not exist.'), ENT_QUOTES, 'UTF-8') . '</p>';
		echo '</body></html>';
		exit;
	}
}
