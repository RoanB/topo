<?php
/**
 * Topo_Proposal_Service
 *
 * Front submission and admin review logic for proposed changes: validates
 * uploads and edits, stores staged bytes locally, claims proposal rows before
 * a decision, and runs the existing Topo_Upload pipeline only on approval.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Topo_Proposal_Service {

	/**
	 * Fields a front cave edit proposal may change
	 *
	 * @var array<string,array<string,string>> $editable_fields
	 */
	private const EDITABLE_FIELDS = [
		'name' => [ 'type' => 'text', 'label' => 'Name', 'required' => '1' ],
		'location' => [ 'type' => 'text', 'label' => 'Commune' ],
		'country' => [ 'type' => 'text', 'label' => 'Country' ],
		'province' => [ 'type' => 'text', 'label' => 'Province' ],
		'latitude' => [ 'type' => 'latitude', 'label' => 'Latitude' ],
		'longitude' => [ 'type' => 'longitude', 'label' => 'Longitude' ],
		'depth_m' => [ 'type' => 'integer', 'label' => 'Depth' ],
		'length_m' => [ 'type' => 'integer', 'label' => 'Development' ],
		'description' => [ 'type' => 'description', 'label' => 'Description (English)' ],
		'description_fr' => [ 'type' => 'description', 'label' => 'Description (Français)' ],
		'description_nl' => [ 'type' => 'description', 'label' => 'Description (Nederlands)' ],
		'rigging' => [ 'type' => 'description', 'label' => 'Rigging' ],
	];

	/**
	 * Editable field names
	 *
	 * @access public
	 * @return array<string> $fields
	 */
	public static function editable_fields(): array {
		return array_keys(self::EDITABLE_FIELDS);
	}

	/**
	 * Human label for one editable field
	 *
	 * @access public
	 * @param string $field
	 * @return string $label
	 */
	public static function field_label(string $field): string {
		return (string) (self::EDITABLE_FIELDS[$field]['label'] ?? $field);
	}

	/**
	 * Field metadata for templates
	 *
	 * @access public
	 * @param string $field
	 * @return array $metadata
	 */
	public static function field_metadata(string $field): array {
		return self::EDITABLE_FIELDS[$field] ?? [ 'type' => 'text', 'label' => $field ];
	}

	/**
	 * Whether a field stores rich HTML content
	 *
	 * @access public
	 * @param string $field
	 * @return bool $is_html
	 */
	public static function is_html_field(string $field): bool {
		$metadata = self::field_metadata($field);
		return (string) ($metadata['type'] ?? 'text') === 'description';
	}

	/**
	 * Whether a field is shown for information only and never applied
	 *
	 * @access public
	 * @param string $field
	 * @return bool $is_informational
	 */
	public static function is_informational_field(string $field): bool {
		return $field === 'rigging';
	}

	/**
	 * Destination folder options for a cave, without writing anything
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @return array $options
	 */
	public static function destination_options_for_cave(Topo_Cave $cave): array {
		try {
			$root = Topo_Nas::create()->get_folder_path();
		} catch (\Throwable $e) {
			$settings = Topo_Nas::settings();
			$root = trim((string) ($settings['folder_path'] ?? ''));
		}
		if ($root === '') {
			return [];
		}

		return Topo_Upload::destination_options($cave, $root);
	}

	/**
	 * Submit a front topo upload proposal
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @param array $file Upload entry name, tmp_name, error, size
	 * @param array $input label, source, year, favorite, submitted_name, submitted_contact, note
	 * @return Topo_Proposal $proposal
	 * @throws \Exception On validation, quota or storage failure
	 */
	public static function submit_upload(Topo_Cave $cave, array $file, array $input): Topo_Proposal {
		self::assert_proposable_cave($cave);

		if (Topo_Proposal::count_pending_uploads_for_cave((int) $cave->id) >= Topo_Proposal_Storage::max_pending_per_cave()) {
			throw new \Exception('This cave already has too many pending upload proposals');
		}

		$error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
		if ($error !== UPLOAD_ERR_OK) {
			throw new \Exception('The upload did not complete');
		}

		$tmp_name = (string) ($file['tmp_name'] ?? '');
		$original_filename = basename(str_replace('\\', '/', (string) ($file['name'] ?? '')));
		if ($tmp_name === '' || $original_filename === '' || is_readable($tmp_name) === false) {
			throw new \Exception('The upload file could not be read');
		}

		$validated = Topo_Upload::validate_file($tmp_name, $original_filename, Topo_Upload::max_bytes());
		$size = (int) $validated['size'];
		if (Topo_Proposal_Storage::usage_bytes() + $size > Topo_Proposal_Storage::max_bytes()) {
			throw new \Exception('Proposal storage is full; try again later');
		}

		$sha256 = hash_file('sha256', $tmp_name);
		if ($sha256 === false) {
			throw new \Exception('Could not hash the upload file');
		}

		$label = self::limit_text((string) ($input['label'] ?? ''), 120);
		$source = self::limit_text((string) ($input['source'] ?? ''), 120);
		$year = self::limit_text((string) ($input['year'] ?? ''), 40);

		$payload = [
			'label' => $label,
			'source' => $source,
			'year' => $year,
			'favorite' => !empty($input['favorite']),
			'filename_hint' => $original_filename,
		];

		$uuid = Topo_Proposal_Storage::generate_uuid();
		$relative_path = Topo_Proposal_Storage::store_file($uuid, $tmp_name, (string) $validated['extension']);

		$proposal = new Topo_Proposal();
		$proposal->uuid = $uuid;
		$proposal->topo_cave_id = (int) $cave->id;
		$proposal->type = Topo_Proposal::TYPE_UPLOAD;
		$proposal->status = Topo_Proposal::STATUS_PENDING;
		$proposal->summary = self::limit_text('New topo: ' . $original_filename, 255);
		$proposal->payload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$proposal->local_path = $relative_path;
		$proposal->original_filename = self::limit_text($original_filename, 255);
		$proposal->mime_type = (string) $validated['mime_type'];
		$proposal->size_bytes = $size;
		$proposal->sha256 = $sha256;
		self::assign_submitter($proposal, $input);

		try {
			$proposal->save();
		} catch (\Throwable $e) {
			Topo_Proposal_Storage::delete_bytes($uuid, $relative_path);
			throw $e;
		}

		return $proposal;
	}

	/**
	 * Build the changed-fields payload for a cave edit proposal (DB-free)
	 *
	 * Only non-empty new values that differ from the current cave value are
	 * kept. Invalid input throws instead of storing a broken diff.
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @param array $input Posted field values keyed by field name
	 * @return array $changes field => [old, new]
	 * @throws \InvalidArgumentException On invalid input
	 */
	public static function build_edit_changes(Topo_Cave $cave, array $input): array {
		$changes = [];
		foreach (self::EDITABLE_FIELDS as $field => $metadata) {
			if (array_key_exists($field, $input) === false) {
				continue;
			}

			$normalized = self::normalize_field_value($field, $input[$field]);
			if (self::is_empty_value($normalized) === true) {
				continue;
			}

			$old = self::cave_payload_value($cave, $field);
			$comparison_old = $old;
			if ($metadata['type'] === 'description' && is_string($old) === true && trim($old) !== '') {
				// The editor loads legacy plain text as paragraph HTML.
				$comparison_old = \Html_Sanitizer::plain_to_html($old);
			}
			if (self::values_equal($field, $comparison_old, $normalized) === true) {
				continue;
			}

			$changes[$field] = [
				'old' => $old,
				'new' => $normalized,
			];
		}

		return $changes;
	}

	/**
	 * Submit a front cave edit proposal
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @param array $input Posted field values plus submitted_name, submitted_contact, note
	 * @return Topo_Proposal $proposal
	 * @throws \Exception On validation or save failure
	 */
	public static function submit_edit(Topo_Cave $cave, array $input): Topo_Proposal {
		self::assert_proposable_cave($cave);

		$changes = self::build_edit_changes($cave, $input);
		if (count($changes) === 0) {
			throw new \Exception('No changes were proposed');
		}

		$payload = [ 'changes' => $changes ];
		$proposal = new Topo_Proposal();
		$proposal->uuid = Topo_Proposal_Storage::generate_uuid();
		$proposal->topo_cave_id = (int) $cave->id;
		$proposal->type = Topo_Proposal::TYPE_EDIT;
		$proposal->status = Topo_Proposal::STATUS_PENDING;
		$proposal->summary = self::build_edit_summary($changes);
		$proposal->payload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		self::assign_submitter($proposal, $input);
		$proposal->save();

		return $proposal;
	}

	/**
	 * Update the proposed new values of a pending cave edit (admin review)
	 *
	 * @access public
	 * @param Topo_Proposal $proposal
	 * @param array $posted_new field => raw new value
	 * @return Topo_Proposal $proposal
	 * @throws \Exception When not editable or no valid change remains
	 */
	public static function update_edit_payload(Topo_Proposal $proposal, array $posted_new): Topo_Proposal {
		if ($proposal->is_pending() === false || (string) $proposal->type !== Topo_Proposal::TYPE_EDIT) {
			throw new \Exception('Only pending cave edit proposals can be edited');
		}

		$payload = $proposal->decode_payload();
		$changes = (array) ($payload['changes'] ?? []);
		foreach (array_keys($changes) as $field) {
			if (self::is_editable_field((string) $field) === false) {
				unset($changes[$field]);
				continue;
			}
			if (self::is_informational_field((string) $field) === true) {
				continue;
			}
			if (array_key_exists($field, $posted_new) === false) {
				continue;
			}

			$normalized = self::normalize_field_value((string) $field, $posted_new[$field]);
			if (self::is_empty_value($normalized) === true) {
				unset($changes[$field]);
				continue;
			}
			$changes[$field]['new'] = $normalized;
		}

		if (count($changes) === 0) {
			throw new \Exception('No changes remain in this proposal');
		}

		$payload['changes'] = $changes;
		$proposal->payload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$proposal->summary = self::build_edit_summary($changes);
		$proposal->save();

		return $proposal;
	}

	/**
	 * Validate the staged file of an upload proposal
	 *
	 * @access public
	 * @param Topo_Proposal $proposal
	 * @return array $info absolute_path, size, mime_type, extension
	 * @throws \Exception On missing or tampered staged bytes
	 */
	public static function verify_staged_file(Topo_Proposal $proposal): array {
		if ((string) $proposal->type !== Topo_Proposal::TYPE_UPLOAD || trim((string) $proposal->local_path) === '') {
			throw new \Exception('This proposal has no staged file');
		}

		$absolute = Topo_Proposal_Storage::absolute_path((string) $proposal->local_path);
		if (is_file($absolute) === false || is_readable($absolute) === false) {
			throw new \Exception('The staged upload file is missing');
		}

		$size = filesize($absolute);
		if ($size === false || $size !== (int) $proposal->size_bytes) {
			throw new \Exception('The staged upload file changed since submission');
		}

		$sha256 = hash_file('sha256', $absolute);
		if ($sha256 === false || hash_equals((string) $proposal->sha256, (string) $sha256) === false) {
			throw new \Exception('The staged upload file changed since submission');
		}

		$validated = Topo_Upload::validate_file($absolute, (string) $proposal->original_filename, Topo_Upload::max_bytes());
		if ((string) $validated['mime_type'] !== (string) $proposal->mime_type) {
			throw new \Exception('The staged upload file changed since submission');
		}

		return [
			'absolute_path' => $absolute,
			'size' => (int) $validated['size'],
			'mime_type' => (string) $validated['mime_type'],
			'extension' => (string) $validated['extension'],
		];
	}

	/**
	 * Existing file row with the same content already linked to the cave
	 *
	 * @access public
	 * @param Topo_Proposal $proposal
	 * @return ?Topo_File $file
	 */
	public static function duplicate_for_proposal(Topo_Proposal $proposal): ?Topo_File {
		if ((string) $proposal->type !== Topo_Proposal::TYPE_UPLOAD || $proposal->sha256 === null) {
			return null;
		}
		$cave = $proposal->get_cave();
		if ($cave === null) {
			return null;
		}

		return Topo_Upload::find_duplicate($cave, (string) $proposal->sha256);
	}

	/**
	 * Approve an upload proposal and publish through Topo_Upload
	 *
	 * Returns status duplicate without changing the proposal when the content
	 * already exists for the cave, so the admin can link the existing row or
	 * reject the proposal instead.
	 *
	 * @access public
	 * @param Topo_Proposal $proposal
	 * @param int $reviewer_id
	 * @param string|null $destination_folder Admin-selected folder, null keeps a legacy payload value
	 * @return array status approved|duplicate, file, cave
	 * @throws \Exception On conflict, validation or NAS failure
	 */
	public static function approve_upload(Topo_Proposal $proposal, int $reviewer_id, ?string $destination_folder = null): array {
		if ((string) $proposal->type !== \Topo_Proposal::TYPE_UPLOAD) {
			throw new \Exception('Not an upload proposal');
		}

		$claimed = self::claim((int) $proposal->id, $reviewer_id, \Topo_Proposal::STATUS_APPROVED);
		try {
			$cave = $claimed->get_cave();
			if ($cave === null || $cave->archived !== null || (int) $cave->validated !== 1) {
				throw new \Exception('The target cave is no longer available');
			}

			$staged = self::verify_staged_file($claimed);
			$payload = $claimed->decode_payload();
			if ($destination_folder === null) {
				$destination_folder = (string) ($payload['destination_folder'] ?? '');
			}
			$destination_folder = trim(str_replace('\\', '/', $destination_folder), '/');
			if ($destination_folder !== '') {
				$allowed = false;
				foreach (self::destination_options_for_cave($cave) as $option) {
					if ((string) $option['folder_relative'] === $destination_folder) {
						$allowed = true;
						break;
					}
				}
				if ($allowed === false) {
					throw new \Exception('Destination folder is not allowed for this cave');
				}
			}

			$options = [
				'label' => (string) ($payload['label'] ?? ''),
				'source' => (string) ($payload['source'] ?? ''),
				'year' => (string) ($payload['year'] ?? ''),
				'favorite' => !empty($payload['favorite']),
				'destination_folder' => $destination_folder,
				'uploaded_by' => $reviewer_id > 0 ? $reviewer_id : null,
			];

			$outcome = Topo_Upload::upload($cave, $staged['absolute_path'], (string) $claimed->original_filename, $options);
			if ($outcome['status'] === 'duplicate') {
				self::revert_claim((int) $claimed->id);
				return [
					'status' => 'duplicate',
					'file' => $outcome['file'],
					'cave' => $cave,
				];
			}

			$file = $outcome['file'];
			$payload['destination_folder'] = $destination_folder;
			$database = Database::get();
			$database->query(
				'UPDATE topo_proposal SET resulting_topo_file_id = ?, payload = ? WHERE id = ?',
				[
					(int) $file->id,
					json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
					(int) $claimed->id,
				]
			);
			Topo_Proposal_Storage::delete_bytes((string) $claimed->uuid, $claimed->local_path === null ? null : (string) $claimed->local_path);

			return [
				'status' => 'approved',
				'file' => $file,
				'cave' => $cave,
			];
		} catch (\Throwable $e) {
			self::revert_claim((int) $claimed->id);
			throw $e;
		}
	}

	/**
	 * Approve an upload proposal by linking an existing duplicate file row
	 *
	 * @access public
	 * @param Topo_Proposal $proposal
	 * @param int $reviewer_id
	 * @return Topo_File $file
	 * @throws \Exception On conflict or when no duplicate exists
	 */
	public static function link_existing_upload(Topo_Proposal $proposal, int $reviewer_id): Topo_File {
		if ((string) $proposal->type !== Topo_Proposal::TYPE_UPLOAD) {
			throw new \Exception('Not an upload proposal');
		}

		$claimed = self::claim((int) $proposal->id, $reviewer_id, Topo_Proposal::STATUS_APPROVED);
		try {
			$cave = $claimed->get_cave();
			if ($cave === null || $cave->archived !== null || (int) $cave->validated !== 1) {
				throw new \Exception('The target cave is no longer available');
			}

			$duplicate = Topo_Upload::find_duplicate($cave, (string) $claimed->sha256);
			if ($duplicate === null) {
				throw new \Exception('No duplicate file exists for this cave');
			}

			$file = Topo_Upload::link_existing($cave, (int) $duplicate->id);
			$database = Database::get();
			$database->query(
				'UPDATE topo_proposal SET resulting_topo_file_id = ? WHERE id = ?',
				[ (int) $file->id, (int) $claimed->id ]
			);
			Topo_Proposal_Storage::delete_bytes((string) $claimed->uuid, $claimed->local_path === null ? null : (string) $claimed->local_path);

			return $file;
		} catch (\Throwable $e) {
			self::revert_claim((int) $claimed->id);
			throw $e;
		}
	}

	/**
	 * Conflicts between a stored cave edit proposal and the current cave
	 *
	 * @access public
	 * @param Topo_Proposal $proposal
	 * @return array field => [old, current]
	 */
	public static function edit_conflicts(Topo_Proposal $proposal): array {
		if ((string) $proposal->type !== Topo_Proposal::TYPE_EDIT) {
			return [];
		}
		$cave = $proposal->get_cave();
		if ($cave === null) {
			return [];
		}
		try {
			$payload = $proposal->decode_payload();
		} catch (\Exception $e) {
			return [];
		}

		$conflicts = [];
		$changes = (array) ($payload['changes'] ?? []);
		foreach ($changes as $field => $change) {
			if (self::is_editable_field((string) $field) === false) {
				continue;
			}
			if (self::is_informational_field((string) $field) === true) {
				continue;
			}
			$current = self::cave_payload_value($cave, (string) $field);
			$old = $change['old'] ?? null;
			if (self::values_equal((string) $field, $current, $old) === false) {
				$conflicts[(string) $field] = [
					'old' => $old,
					'current' => $current,
				];
			}
		}

		return $conflicts;
	}

	/**
	 * Approve and apply a cave edit proposal
	 *
	 * @access public
	 * @param Topo_Proposal $proposal
	 * @param int $reviewer_id
	 * @param bool $confirm_conflict Explicit confirmation when live values changed
	 * @return Topo_Cave $cave
	 * @throws \Exception On conflict, validation or save failure
	 */
	public static function approve_edit(Topo_Proposal $proposal, int $reviewer_id, bool $confirm_conflict = false): Topo_Cave {
		if ((string) $proposal->type !== Topo_Proposal::TYPE_EDIT) {
			throw new \Exception('Not a cave edit proposal');
		}

		$claimed = self::claim((int) $proposal->id, $reviewer_id, Topo_Proposal::STATUS_APPROVED);
		try {
			$cave = $claimed->get_cave();
			if ($cave === null || $cave->archived !== null) {
				throw new \Exception('The target cave is no longer available');
			}

			$payload = $claimed->decode_payload();
			$changes = (array) ($payload['changes'] ?? []);
			if (count($changes) === 0) {
				throw new \Exception('The proposal contains no changes');
			}

			$conflicts = self::edit_conflicts($claimed);
			if (count($conflicts) > 0 && $confirm_conflict === false) {
				throw new \Exception('The cave changed since this proposal was submitted. Confirm the conflict to apply the new values.');
			}

			$database = Database::get();
			$database->transaction_begin();
			try {
				foreach ($changes as $field => $change) {
					$field = (string) $field;
					if (self::is_editable_field($field) === false) {
						throw new \Exception('Unknown field in proposal: ' . $field);
					}
					if (self::is_informational_field($field) === true) {
						continue;
					}
					$new = $change['new'] ?? null;
					$normalized = self::normalize_field_value($field, $new);
					if (self::is_empty_value($normalized) === true) {
						continue;
					}
					if ($field === 'name' && trim((string) $normalized) === '') {
						throw new \Exception('The cave name cannot be empty');
					}
					if (in_array($field, [ 'description', 'description_fr', 'description_nl' ], true) === true) {
						$cave->$field = \Html_Sanitizer::sanitize((string) $normalized);
					} else {
						$cave->$field = $normalized;
					}
				}
				$cave->save();
				$database->transaction_commit();
			} catch (\Throwable $e) {
				$database->transaction_rollback();
				throw $e;
			}

			Topo_Proposal_Storage::delete_bytes((string) $claimed->uuid, $claimed->local_path === null ? null : (string) $claimed->local_path);

			return $cave;
		} catch (\Throwable $e) {
			self::revert_claim((int) $claimed->id);
			throw $e;
		}
	}

	/**
	 * Reject a pending proposal and remove its staged bytes
	 *
	 * @access public
	 * @param Topo_Proposal $proposal
	 * @param int $reviewer_id
	 * @param string $decision_note
	 * @return Topo_Proposal $proposal
	 * @throws \Exception On conflict
	 */
	public static function reject(Topo_Proposal $proposal, int $reviewer_id, string $decision_note = ''): Topo_Proposal {
		$note = trim($decision_note);
		$claimed = self::claim((int) $proposal->id, $reviewer_id, Topo_Proposal::STATUS_REJECTED, $note === '' ? null : $note);
		Topo_Proposal_Storage::delete_bytes((string) $claimed->uuid, $claimed->local_path === null ? null : (string) $claimed->local_path);

		return $claimed;
	}

	/**
	 * Normalize one editable field value
	 *
	 * @access public
	 * @param string $field
	 * @param mixed $raw
	 * @return mixed $value
	 * @throws \InvalidArgumentException On invalid input
	 */
	public static function normalize_field_value(string $field, $raw) {
		if (self::is_editable_field($field) === false) {
			throw new \InvalidArgumentException('Unknown field: ' . $field);
		}
		$metadata = self::EDITABLE_FIELDS[$field];
		$raw = is_scalar($raw) || $raw === null ? (string) ($raw ?? '') : '';
		$value = trim($raw);

		if ($metadata['type'] === 'description') {
			return \Html_Sanitizer::sanitize($raw);
		}

		if ($metadata['type'] === 'latitude') {
			if ($value === '') {
				return null;
			}
			if (\Validation::latitude($value) === false) {
				throw new \InvalidArgumentException('Invalid latitude');
			}

			return (float) $value;
		}

		if ($metadata['type'] === 'longitude') {
			if ($value === '') {
				return null;
			}
			if (\Validation::longitude($value) === false) {
				throw new \InvalidArgumentException('Invalid longitude');
			}

			return (float) $value;
		}

		if ($metadata['type'] === 'integer') {
			if ($value === '') {
				return null;
			}
			if (preg_match('/^-?\d+$/', $value) !== 1) {
				throw new \InvalidArgumentException(self::field_label($field) . ' must be a whole number');
			}

			return (int) $value;
		}

		if (isset($metadata['required']) === true && $value === '') {
			throw new \InvalidArgumentException(self::field_label($field) . ' cannot be empty');
		}

		return $value;
	}

	/**
	 * Current cave field value in the payload representation
	 *
	 * @access public
	 * @param Topo_Cave $cave
	 * @param string $field
	 * @return mixed $value
	 */
	public static function cave_payload_value(Topo_Cave $cave, string $field) {
		$value = $cave->$field;
		if ($value === null) {
			return null;
		}
		$type = (string) (self::EDITABLE_FIELDS[$field]['type'] ?? 'text');
		if ($type === 'integer') {
			return (int) $value;
		}
		if ($type === 'latitude' || $type === 'longitude') {
			return (float) $value;
		}

		return (string) $value;
	}

	/**
	 * Is a normalized value empty and therefore skipped on apply?
	 *
	 * @access public
	 * @param mixed $value
	 * @return bool
	 */
	public static function is_empty_value($value): bool {
		if ($value === null) {
			return true;
		}
		if (is_string($value) === true && trim($value) === '') {
			return true;
		}

		return false;
	}

	/**
	 * Compare a cave field value with a stored proposal value
	 *
	 * @access public
	 * @param string $field
	 * @param mixed $left
	 * @param mixed $right
	 * @return bool $equal
	 */
	public static function values_equal(string $field, $left, $right): bool {
		if ($left === null && $right === null) {
			return true;
		}
		if ($left === null || $right === null) {
			return false;
		}
		$type = (string) (self::EDITABLE_FIELDS[$field]['type'] ?? 'text');
		if ($type === 'integer') {
			return (int) $left === (int) $right;
		}
		if ($type === 'latitude' || $type === 'longitude') {
			return abs((float) $left - (float) $right) < 0.0000001;
		}

		return (string) $left === (string) $right;
	}

	/**
	 * Is the field name part of the editable cave fields?
	 *
	 * @access public
	 * @param string $field
	 * @return bool
	 */
	public static function is_editable_field(string $field): bool {
		return isset(self::EDITABLE_FIELDS[$field]) === true;
	}

	/**
	 * Build the short list summary from changes
	 *
	 * @access public
	 * @param array $changes
	 * @return string $summary
	 */
	public static function build_edit_summary(array $changes): string {
		$labels = [];
		foreach (array_keys($changes) as $field) {
			$labels[] = self::field_label((string) $field);
		}

		return self::limit_text('Edit: ' . implode(', ', $labels), 255);
	}

	/**
	 * Assert the cave is active and validated
	 *
	 * @access private
	 * @param Topo_Cave $cave
	 * @return void
	 * @throws \Exception When not proposable
	 */
	private static function assert_proposable_cave(Topo_Cave $cave): void {
		if ($cave->id === null || $cave->archived !== null || (int) $cave->validated !== 1) {
			throw new \Exception('This cave is not available for proposals');
		}
	}

	/**
	 * Fill submitter fields and length limits
	 *
	 * @access private
	 * @param Topo_Proposal $proposal
	 * @param array $input
	 * @return void
	 */
	private static function assign_submitter(Topo_Proposal $proposal, array $input): void {
		$proposal->submitted_name = self::limit_text((string) ($input['submitted_name'] ?? ''), 120);
		$proposal->submitted_contact = self::limit_text((string) ($input['submitted_contact'] ?? ''), 255);
		$note = trim((string) ($input['note'] ?? ''));
		$proposal->note = $note === '' ? null : mb_substr($note, 0, 5000, 'UTF-8');
	}

	/**
	 * Limit a text value to a maximum character length
	 *
	 * @access private
	 * @param string $value
	 * @param int $max_length
	 * @return string $value
	 */
	private static function limit_text(string $value, int $max_length): string {
		$value = trim($value);
		if (mb_strlen($value, 'UTF-8') <= $max_length) {
			return $value;
		}

		return trim(mb_substr($value, 0, $max_length, 'UTF-8'));
	}

	/**
	 * Atomically claim a pending proposal for a decision
	 *
	 * Locks the row and checks it is still pending, then stores the status so
	 * two admins cannot approve the same proposal twice.
	 *
	 * @access private
	 * @param int $proposal_id
	 * @param int $reviewer_id
	 * @param string $status
	 * @param ?string $decision_note
	 * @return Topo_Proposal $proposal
	 * @throws \Exception When the proposal is already reviewed or missing
	 */
	private static function claim(int $proposal_id, int $reviewer_id, string $status, ?string $decision_note = null): Topo_Proposal {
		$database = Database::get();
		$database->transaction_begin();
		try {
			$id = $database->get_one(
				'SELECT id FROM topo_proposal
				WHERE id = ?
				AND archived IS NULL
				AND status = ?
				FOR UPDATE',
				[ $proposal_id, Topo_Proposal::STATUS_PENDING ]
			);
			if ($id === null) {
				$database->transaction_rollback();
				throw new \Exception('This proposal was already reviewed or no longer exists');
			}

			$now = date('Y-m-d H:i:s');
			$database->query(
				'UPDATE topo_proposal
				SET status = ?, reviewed_by = ?, reviewed_at = ?, decision_note = ?, updated = ?
				WHERE id = ? AND status = ?',
				[
					$status,
					$reviewer_id > 0 ? $reviewer_id : null,
					$now,
					$decision_note,
					$now,
					$proposal_id,
					Topo_Proposal::STATUS_PENDING,
				]
			);
			$database->transaction_commit();
		} catch (\Throwable $e) {
			try {
				$database->transaction_rollback();
			} catch (\Throwable $rollback_error) {
				// Transaction may already be closed; the original failure matters.
			}
			throw $e;
		}

		return Topo_Proposal::get_by_id($proposal_id);
	}

	/**
	 * Return a claimed proposal to pending after a failed approval
	 *
	 * @access private
	 * @param int $proposal_id
	 * @return void
	 */
	private static function revert_claim(int $proposal_id): void {
		$database = Database::get();
		$database->query(
			'UPDATE topo_proposal
			SET status = ?, reviewed_by = NULL, reviewed_at = NULL, decision_note = NULL, updated = ?
			WHERE id = ?
			AND status = ?
			AND resulting_topo_file_id IS NULL
			AND archived IS NULL',
			[ Topo_Proposal::STATUS_PENDING, date('Y-m-d H:i:s'), $proposal_id, Topo_Proposal::STATUS_APPROVED ]
		);
	}
}
