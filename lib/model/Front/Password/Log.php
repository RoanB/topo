<?php
/**
 * Front_Password_Log
 *
 * One successful front login event, linked to the active front password that
 * matched. Used by the admin Settings page to show who has been using each
 * password and from where.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

use Skeleton\Database\Database;

class Front_Password_Log {
	use \Skeleton\Object\Model;
	use \Skeleton\Object\Uuid;
	use \Skeleton\Object\Get;
	use \Skeleton\Object\Save;
	use \Skeleton\Object\Delete;
	use \Skeleton\Pager\Page;

	/**
	 * Record a successful login for one front password
	 *
	 * @access public
	 * @param Front_Password $password
	 * @param string $ip_address
	 * @param string $user_agent
	 * @return Front_Password_Log $log
	 */
	public static function record_login(Front_Password $password, string $ip_address = '', string $user_agent = ''): self {
		$user_agent = trim($user_agent);
		if (mb_strlen($user_agent, 'UTF-8') > 255) {
			$user_agent = trim(mb_substr($user_agent, 0, 255, 'UTF-8'));
		}

		$log = new self();
		$log->front_password_id = (int) $password->id;
		$log->action = 'login';
		$log->ip_address = substr(trim($ip_address), 0, 45);
		$log->user_agent = $user_agent;
		$log->save();

		return $log;
	}
}
