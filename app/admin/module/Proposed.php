<?php
/**
 * Admin module Proposed
 *
 * Review queue for front proposals (topo uploads and cave edits): paged list,
 * detail view with preview and diff, approve, reject, link existing duplicate
 * and admin edit-before-apply, plus authenticated staged-file streaming.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Proposed extends Module {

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
	protected ?string $template = 'proposed.twig';

	/**
	 * Display the proposed changes queue
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();

		$filters = [
			'status' => (string) ($_GET['status'] ?? 'pending'),
			'type' => (string) ($_GET['type'] ?? ''),
			'q' => trim((string) ($_GET['q'] ?? '')),
			'from' => trim((string) ($_GET['from'] ?? '')),
			'to' => trim((string) ($_GET['to'] ?? '')),
		];
		if (!in_array($filters['status'], [ 'pending', 'approved', 'rejected', 'all' ], true)) {
			$filters['status'] = 'pending';
		}
		if (!in_array($filters['type'], [ '', 'topo_upload', 'cave_edit' ], true)) {
			$filters['type'] = '';
		}
		foreach ([ 'from', 'to' ] as $date_key) {
			if ($filters[$date_key] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$date_key]) !== 1) {
				$filters[$date_key] = '';
			}
		}

		$pager = new \Pager_Web('Topo_Proposal');
		$pager->add_join('topo_cave', 'id', 'topo_proposal.topo_cave_id');
		$pager->add_condition('archived', 'IS', null);
		if ($filters['status'] !== 'all') {
			$pager->add_condition('status', '=', $filters['status']);
		}
		if ($filters['type'] !== '') {
			$pager->add_condition('type', '=', $filters['type']);
		}
		if ($filters['from'] !== '') {
			$pager->add_condition('created', '>=', $filters['from'] . ' 00:00:00');
		}
		if ($filters['to'] !== '') {
			$pager->add_condition('created', '<=', $filters['to'] . ' 23:59:59');
		}
		if ($filters['q'] !== '') {
			$pager->set_search($filters['q'], [
				'topo_proposal.summary',
				'topo_proposal.submitted_name',
				'topo_proposal.submitted_contact',
				'topo_proposal.note',
				'topo_cave.name',
				'topo_cave.location',
			]);
		}

		$has_filter_params = false;
		foreach ([ 'status', 'type', 'q', 'from', 'to' ] as $key) {
			if (isset($_GET[$key]) === true) {
				$has_filter_params = true;
				break;
			}
		}
		if ($has_filter_params === true) {
			\Pager_Sticky::forget_current('Topo_Proposal');
		}

		$pager->add_sort_permission('created');
		$pager->add_sort_permission('status');
		$pager->add_sort_permission('type');
		$pager->set_sort('created');
		$pager->set_direction('desc');
		$pager->page();

		$template->assign('pager', $pager);
		$template->assign('filters', $filters);
		$template->assign('header_created', $pager->create_header(\Language::translate('Created'), 'created'));
		$template->assign('header_status', $pager->create_header(\Language::translate('Status'), 'status'));
		$template->assign('header_type', $pager->create_header(\Language::translate('Type'), 'type'));
		$template->assign('return_to', (string) ($_SERVER['REQUEST_URI'] ?? '/proposed'));
	}

	/**
	 * Show one proposal with preview, diff and decision actions
	 *
	 * @access public
	 */
	public function display_detail(): void {
		$this->template = 'proposed_detail.twig';
		$template = Template::get();

		$proposal = \Topo_Proposal::get_active_by_id((int) ($_GET['proposal_id'] ?? 0));
		if ($proposal === null) {
			Session::set_sticky('proposed_result', [ 'error' => 'not_found' ]);
			Session::redirect('/proposed');
		}

		$cave = $proposal->get_cave();
		$payload = [];
		$payload_error = '';
		try {
			$payload = $proposal->decode_payload();
		} catch (\Exception $e) {
			$payload_error = $e->getMessage();
		}

		$staged_exists = false;
		$staged_viewable = false;
		if ((string) $proposal->type === \Topo_Proposal::TYPE_UPLOAD && $proposal->local_path !== null && trim((string) $proposal->local_path) !== '') {
			try {
				$staged_exists = is_file(\Topo_Proposal_Storage::absolute_path((string) $proposal->local_path));
			} catch (\InvalidArgumentException $e) {
				$staged_exists = false;
			}
			$mime_type = strtolower(trim((string) $proposal->mime_type));
			$staged_viewable = str_starts_with($mime_type, 'image/') === true || str_starts_with($mime_type, 'application/pdf') === true;
		}

		$duplicate_file = null;
		$destination_options = [];
		$destination_selected = '';
		if ((string) $proposal->type === \Topo_Proposal::TYPE_UPLOAD) {
			$duplicate_file = \Topo_Proposal_Service::duplicate_for_proposal($proposal);
			$destination_selected = trim((string) ($payload['destination_folder'] ?? ''));
			if ($proposal->is_pending() === true && $cave !== null) {
				$destination_options = \Topo_Proposal_Service::destination_options_for_cave($cave);
				$selected_allowed = false;
				foreach ($destination_options as $option) {
					if ((string) $option['folder_relative'] === $destination_selected) {
						$selected_allowed = true;
						break;
					}
				}
				if ($selected_allowed === false) {
					$destination_selected = '';
					foreach ($destination_options as $option) {
						if (empty($option['is_suggested']) === false) {
							$destination_selected = (string) $option['folder_relative'];
							break;
						}
					}
					if ($destination_selected === '' && count($destination_options) > 0) {
						$destination_selected = (string) $destination_options[0]['folder_relative'];
					}
				}
			}
		}
		$conflicts = [];
		$changes = [];
		if ((string) $proposal->type === \Topo_Proposal::TYPE_EDIT) {
			$conflicts = \Topo_Proposal_Service::edit_conflicts($proposal);
			$changes = (array) ($payload['changes'] ?? []);
			foreach ($changes as $field => &$change) {
				if (\Topo_Proposal_Service::is_html_field((string) $field) === false) {
					continue;
				}
				$change['is_html'] = true;
				$change['old_html'] = \Html_Sanitizer::plain_to_html((string) ($change['old'] ?? ''));
				$change['new_html'] = \Html_Sanitizer::plain_to_html((string) ($change['new'] ?? ''));
			}
			unset($change);
			foreach ($conflicts as $field => &$conflict) {
				if (\Topo_Proposal_Service::is_html_field((string) $field) === false) {
					continue;
				}
				$conflict['current_html'] = \Html_Sanitizer::plain_to_html((string) ($conflict['current'] ?? ''));
			}
			unset($conflict);
		}

		$field_labels = [];
		$field_types = [];
		$field_informational = [];
		foreach (\Topo_Proposal_Service::editable_fields() as $field) {
			$field_labels[$field] = \Topo_Proposal_Service::field_label($field);
			$field_metadata = \Topo_Proposal_Service::field_metadata($field);
			$field_types[$field] = (string) ($field_metadata['type'] ?? 'text');
			$field_informational[$field] = \Topo_Proposal_Service::is_informational_field($field);
		}
		$has_applicable_changes = false;
		foreach (array_keys($changes) as $field) {
			if (\Topo_Proposal_Service::is_informational_field((string) $field) === false) {
				$has_applicable_changes = true;
				break;
			}
		}

		$back = $this->safe_back((string) ($_GET['back'] ?? ''), '/proposed');
		$template->assign('proposal', $proposal);
		$template->assign('cave', $cave);
		$template->assign('payload', $payload);
		$template->assign('payload_error', $payload_error);
		$template->assign('staged_exists', $staged_exists);
		$template->assign('staged_viewable', $staged_viewable);
		$template->assign('duplicate_file', $duplicate_file);
		$template->assign('destination_options', $destination_options);
		$template->assign('destination_selected', $destination_selected);
		$template->assign('conflicts', $conflicts);
		$template->assign('changes', $changes);
		$template->assign('field_labels', $field_labels);
		$template->assign('field_types', $field_types);
		$template->assign('field_informational', $field_informational);
		$template->assign('has_applicable_changes', $has_applicable_changes);
		$template->assign('back', $back);
		$template->assign('return_to', (string) ($_SERVER['REQUEST_URI'] ?? '/proposed'));
	}

	/**
	 * Approve a pending proposal
	 *
	 * @access public
	 */
	public function display_approve(): void {
		$proposal = $this->get_pending_proposal_from_post();
		$return_to = $this->safe_return_to('/proposed', [ '/proposed' ]);
		if ($proposal === null) {
			Session::set_sticky('proposed_result', [ 'error' => 'already_reviewed' ]);
			Session::redirect($return_to);
		}

		$reviewer_id = (int) ($_SESSION['user']->id ?? 0);
		try {
			if ((string) $proposal->type === \Topo_Proposal::TYPE_UPLOAD) {
				$destination_folder = null;
				if (array_key_exists('destination_folder', $_POST) === true && is_scalar($_POST['destination_folder']) === true) {
					$destination_folder = (string) $_POST['destination_folder'];
				}
				$result = \Topo_Proposal_Service::approve_upload($proposal, $reviewer_id, $destination_folder);
				if ($result['status'] === 'duplicate') {
					Session::set_sticky('proposed_result', [
						'error' => 'duplicate',
						'duplicate_file_id' => (int) $result['file']->id,
						'duplicate_name' => (string) $result['file']->filename,
					]);
					Session::redirect('/proposed?action=detail&proposal_id=' . (int) $proposal->id);
				}

				Session::set_sticky('proposed_result', [
					'approved_upload' => 1,
					'file_id' => (int) $result['file']->id,
					'cave_id' => (int) $result['cave']->id,
					'cave_name' => (string) $result['cave']->name,
					'relative_path' => (string) $result['file']->relative_path,
				]);
				Session::redirect('/proposed?action=detail&proposal_id=' . (int) $proposal->id . '&back=' . rawurlencode($return_to));
			}

			$confirm_conflict = isset($_POST['confirm_conflict']) === true;
			$cave = \Topo_Proposal_Service::approve_edit($proposal, $reviewer_id, $confirm_conflict);
			Session::set_sticky('proposed_result', [
				'approved_edit' => 1,
				'cave_id' => (int) $cave->id,
				'cave_name' => (string) $cave->name,
			]);
		} catch (\Throwable $e) {
			Session::set_sticky('proposed_result', [
				'error' => 'failed',
				'message' => \Language::translate($e->getMessage()),
			]);
		}

		Session::redirect($return_to);
	}

	/**
	 * Reject a pending proposal with an optional reason
	 *
	 * @access public
	 */
	public function display_reject(): void {
		$proposal = $this->get_pending_proposal_from_post();
		$return_to = $this->safe_return_to('/proposed', [ '/proposed' ]);
		if ($proposal === null) {
			Session::set_sticky('proposed_result', [ 'error' => 'already_reviewed' ]);
			Session::redirect($return_to);
		}

		$reviewer_id = (int) ($_SESSION['user']->id ?? 0);
		try {
			\Topo_Proposal_Service::reject($proposal, $reviewer_id, (string) ($_POST['decision_note'] ?? ''));
			Session::set_sticky('proposed_result', [ 'rejected' => 1 ]);
		} catch (\Throwable $e) {
			Session::set_sticky('proposed_result', [
				'error' => 'failed',
				'message' => \Language::translate($e->getMessage()),
			]);
		}

		Session::redirect($return_to);
	}

	/**
	 * Link the existing duplicate file row instead of a duplicate upload
	 *
	 * @access public
	 */
	public function display_link_existing(): void {
		$proposal = $this->get_pending_proposal_from_post();
		$return_to = $this->safe_return_to('/proposed', [ '/proposed' ]);
		if ($proposal === null) {
			Session::set_sticky('proposed_result', [ 'error' => 'already_reviewed' ]);
			Session::redirect($return_to);
		}

		$reviewer_id = (int) ($_SESSION['user']->id ?? 0);
		try {
			$file = \Topo_Proposal_Service::link_existing_upload($proposal, $reviewer_id);
			$cave = $proposal->get_cave();
			Session::set_sticky('proposed_result', [
				'linked_existing' => 1,
				'file_id' => (int) $file->id,
				'cave_id' => $cave === null ? 0 : (int) $cave->id,
				'cave_name' => $cave === null ? '' : (string) $cave->name,
			]);
		} catch (\Throwable $e) {
			Session::set_sticky('proposed_result', [
				'error' => 'failed',
				'message' => \Language::translate($e->getMessage()),
			]);
		}

		Session::redirect($return_to);
	}

	/**
	 * Update the proposed new values of a cave edit before approval
	 *
	 * @access public
	 */
	public function display_update_payload(): void {
		$proposal = $this->get_pending_proposal_from_post();
		$return_to = $this->safe_return_to('/proposed', [ '/proposed' ]);
		if ($proposal === null) {
			Session::set_sticky('proposed_result', [ 'error' => 'already_reviewed' ]);
			Session::redirect($return_to);
		}

		try {
			$new_fields = (array) ($_POST['new_fields'] ?? []);
			\Topo_Proposal_Service::update_edit_payload($proposal, $new_fields);
			Session::set_sticky('proposed_result', [ 'payload_updated' => 1 ]);
		} catch (\Throwable $e) {
			Session::set_sticky('proposed_result', [
				'error' => 'failed',
				'message' => \Language::translate($e->getMessage()),
			]);
		}

		Session::redirect($return_to);
	}

	/**
	 * Stream the staged file of an upload proposal (admin only)
	 *
	 * @access public
	 */
	public function display_file(): void {
		$proposal = \Topo_Proposal::get_active_by_id((int) ($_GET['proposal_id'] ?? 0));
		if ($proposal === null || (string) $proposal->type !== \Topo_Proposal::TYPE_UPLOAD || $proposal->local_path === null || trim((string) $proposal->local_path) === '') {
			$this->plain_error(404, 'Proposal file not found.');
		}

		try {
			$path = \Topo_Proposal_Storage::absolute_path((string) $proposal->local_path);
		} catch (\InvalidArgumentException $e) {
			$this->plain_error(404, 'Proposal file not found.');
		}
		if (is_file($path) === false || is_readable($path) === false) {
			$this->plain_error(404, 'The staged proposal file is missing.');
		}

		$mime_type = strtolower(trim((string) $proposal->mime_type));
		if ($mime_type === '') {
			$mime_type = 'application/octet-stream';
		}
		$viewable = str_starts_with($mime_type, 'image/') === true || str_starts_with($mime_type, 'application/pdf') === true;
		$disposition = 'attachment';
		if ($viewable === true && (string) ($_GET['download'] ?? '') !== '1') {
			$disposition = 'inline';
		}
		$filename = (string) $proposal->original_filename;

		header('Content-Type: ' . $mime_type);
		header('Content-Length: ' . filesize($path));
		header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($filename) . '"');
		header('X-Content-Type-Options: nosniff');
		header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex, notranslate, noai, noimageai');
		header('Cache-Control: private, no-store');
		readfile($path);
		exit;
	}

	/**
	 * Pending proposal from the posted id, or null when gone/reviewed
	 *
	 * @access private
	 * @return ?\Topo_Proposal $proposal
	 */
	private function get_pending_proposal_from_post(): ?\Topo_Proposal {
		$proposal = \Topo_Proposal::get_active_by_id((int) ($_POST['proposal_id'] ?? 0));
		if ($proposal === null || $proposal->is_pending() === false) {
			return null;
		}

		return $proposal;
	}

	/**
	 * Check a return_to value against allowed app-relative prefixes
	 *
	 * @access private
	 * @param string $default
	 * @param array $allowed_prefixes
	 * @return string $return_to
	 */
	private function safe_return_to(string $default, array $allowed_prefixes): string {
		$return_to = (string) ($_POST['return_to'] ?? '');
		if ($return_to === '' || str_starts_with($return_to, '/') === false || str_starts_with($return_to, '//') === true) {
			return $default;
		}
		foreach ($allowed_prefixes as $prefix) {
			if (str_starts_with($return_to, $prefix) === true) {
				return $return_to;
			}
		}

		return $default;
	}

	/**
	 * Check a GET back value against allowed app-relative prefixes
	 *
	 * @access private
	 * @param string $back
	 * @param string $default
	 * @return string $back
	 */
	private function safe_back(string $back, string $default): string {
		if ($back === '' || str_starts_with($back, '/') === false || str_starts_with($back, '//') === true) {
			return $default;
		}
		if (str_starts_with($back, '/proposed') === false) {
			return $default;
		}

		return $back;
	}

	/**
	 * Plain-text error response with echo-then-exit
	 *
	 * @access private
	 * @param int $status_code
	 * @param string $message
	 */
	private function plain_error(int $status_code, string $message): void {
		http_response_code($status_code);
		header('Content-Type: text/plain; charset=utf-8');
		header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex, notranslate, noai, noimageai');
		echo $message;
		exit;
	}
}
