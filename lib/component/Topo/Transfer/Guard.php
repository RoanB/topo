<?php
/**
 * Topo_Transfer_Guard
 *
 * Watches one NAS transfer and decides when waiting has stopped being
 * worth it. A scan walks the whole library in one process: a dead
 * socket, a hung TLS handshake or a download that trickles a few bytes
 * a second must not hold the walk on a single file forever. Every fetch
 * therefore carries a guard with two limits:
 *
 * - a stall: no new bytes for $stall_seconds. A half-dead connection
 *   typically keeps its TCP window open while nothing arrives, so a
 *   byte counter is the only honest signal that the file is stuck;
 * - a ceiling: $max_seconds for the whole transfer, 0 for none. This
 *   is what stops a transfer that is technically moving but is never
 *   going to finish. The default is 0 because a browser stream on a
 *   slow link is legitimate; the scanner sets a real ceiling.
 *
 * The guard is driven from curl's progress callback: tick() receives
 * the downloaded byte count every few hundred milliseconds and answers
 * whether curl should abort (returning 1 from the callback, which
 * surfaces as CURLE_ABORTED_BY_CALLBACK). The clients turn an aborted
 * transfer into a Topo_Transfer_Timeout, so the scanner can count it as
 * a skipped file rather than a hard failure.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

class Topo_Transfer_Guard {

	/**
	 * Seconds without a single new byte before a transfer counts as stalled
	 *
	 * @var int $default_stall_seconds
	 */
	public const DEFAULT_STALL_SECONDS = 120;

	/**
	 * Seconds without new bytes before aborting
	 *
	 * @var int $stall_seconds
	 */
	private int $stall_seconds;

	/**
	 * Seconds for the whole transfer before aborting, 0 for no ceiling
	 *
	 * @var int $max_seconds
	 */
	private int $max_seconds;

	/**
	 * Unix time the transfer started
	 *
	 * @var int $started
	 */
	private int $started;

	/**
	 * Unix time the byte count last changed
	 *
	 * @var int $last_change
	 */
	private int $last_change;

	/**
	 * Last byte count seen, 0 until the first tick
	 *
	 * @var int $last_downloaded
	 */
	private int $last_downloaded = 0;

	/**
	 * Why the guard aborted, empty while it has not
	 *
	 * @var string $reason
	 */
	private string $reason = '';

	/**
	 * Build a guard
	 *
	 * @access public
	 * @param int $stall_seconds Seconds without new bytes before aborting
	 * @param int $max_seconds Seconds for the whole transfer, 0 = no ceiling
	 */
	public function __construct(int $stall_seconds = self::DEFAULT_STALL_SECONDS, int $max_seconds = 0) {
		$this->stall_seconds = $stall_seconds;
		$this->max_seconds = $max_seconds;
		$this->started = time();
		$this->last_change = $this->started;
	}

	/**
	 * Feed the guard a byte count and ask whether the transfer should abort
	 *
	 * Called from the curl progress callback; it must stay cheap, so it
	 * only compares integers and clocks.
	 *
	 * @access public
	 * @param int $downloaded Bytes received so far
	 * @return bool $abort
	 */
	public function tick(int $downloaded): bool {
		$now = time();

		if ($downloaded !== $this->last_downloaded) {
			$this->last_downloaded = $downloaded;
			$this->last_change = $now;
		}

		if ($this->stall_seconds > 0 && $now - $this->last_change >= $this->stall_seconds) {
			$this->reason = 'no data for ' . $this->stall_seconds . 's';
			return true;
		}

		if ($this->max_seconds > 0 && $now - $this->started >= $this->max_seconds) {
			$this->reason = 'still transferring after ' . $this->max_seconds . 's';
			return true;
		}

		return false;
	}

	/**
	 * Why the guard aborted, for the exception message and the log
	 *
	 * @access public
	 * @return string $reason
	 */
	public function get_reason(): string {
		return $this->reason;
	}
}
