<?php
/**
 * Topo_Proposal
 *
 * One proposed change submitted from the front: a new topo upload or a cave
 * edit. Stays pending until an admin approves or rejects it. The proposal
 * payload is JSON validated by Topo_Proposal_Service; upload bytes live in
 * local proposal storage until the decision.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Topo_Proposal {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;
	use \Skeleton\Pager\Page;

	/**
	 * Type: proposed topo upload
	 *
	 * @var string $type_upload
	 */
	public const TYPE_UPLOAD = 'topo_upload';

	/**
	 * Type: proposed cave edit
	 *
	 * @var string $type_edit
	 */
	public const TYPE_EDIT = 'cave_edit';

	/**
	 * Status: waiting for review
	 *
	 * @var string $status_pending
	 */
	public const STATUS_PENDING = 'pending';

	/**
	 * Status: approved and applied
	 *
	 * @var string $status_approved
	 */
	public const STATUS_APPROVED = 'approved';

	/**
	 * Status: rejected
	 *
	 * @var string $status_rejected
	 */
	public const STATUS_REJECTED = 'rejected';

	/**
	 * Decode the stored JSON payload
	 *
	 * @access public
	 * @return array $payload
	 * @throws \RuntimeException When the stored payload is not valid JSON
	 */
	public function decode_payload(): array {
		try {
			$decoded = json_decode((string) $this->payload, true, 512, JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			throw new \RuntimeException('The proposal payload is unreadable');
		}

		if (is_array($decoded) === false) {
			throw new \RuntimeException('The proposal payload is unreadable');
		}

		return $decoded;
	}

	/**
	 * The target cave of this proposal
	 *
	 * @access public
	 * @return ?Topo_Cave $cave
	 */
	public function get_cave(): ?Topo_Cave {
		try {
			$cave = Topo_Cave::get_by_id((int) $this->topo_cave_id);
		} catch (\Exception $e) {
			return null;
		}
		if ($cave->id === null) {
			return null;
		}

		return $cave;
	}

	/**
	 * The admin user who reviewed the proposal
	 *
	 * @access public
	 * @return ?User $user
	 */
	public function get_reviewer(): ?User {
		if ($this->reviewed_by === null) {
			return null;
		}
		try {
			$user = User::get_by_id((int) $this->reviewed_by);
		} catch (\Exception $e) {
			return null;
		}
		if ($user->id === null) {
			return null;
		}

		return $user;
	}

	/**
	 * Is this proposal still waiting for a decision?
	 *
	 * @access public
	 * @return bool
	 */
	public function is_pending(): bool {
		return $this->archived === null && (string) $this->status === self::STATUS_PENDING;
	}

	/**
	 * Pending proposals count for the review menu badge
	 *
	 * @access public
	 * @return int $count
	 */
	public static function count_pending(): int {
		$database = Database::get();
		$count = $database->get_one(
			'SELECT COUNT(*) FROM topo_proposal WHERE archived IS NULL AND status = ?',
			[ self::STATUS_PENDING ]
		);

		return (int) $count;
	}

	/**
	 * Pending upload proposals for one cave
	 *
	 * @access public
	 * @param int $topo_cave_id
	 * @return int $count
	 */
	public static function count_pending_uploads_for_cave(int $topo_cave_id): int {
		$database = Database::get();
		$count = $database->get_one(
			'SELECT COUNT(*) FROM topo_proposal
			WHERE archived IS NULL
			AND status = ?
			AND type = ?
			AND topo_cave_id = ?',
			[ self::STATUS_PENDING, self::TYPE_UPLOAD, $topo_cave_id ]
		);

		return (int) $count;
	}

	/**
	 * Get an active (non-archived) proposal by id
	 *
	 * @access public
	 * @param int $id
	 * @return ?Topo_Proposal $proposal
	 */
	public static function get_active_by_id(int $id): ?self {
		if ($id <= 0) {
			return null;
		}
		try {
			$proposal = self::get_by_id($id);
		} catch (\Exception $e) {
			return null;
		}
		if ($proposal->id === null || $proposal->archived !== null) {
			return null;
		}

		return $proposal;
	}
}
