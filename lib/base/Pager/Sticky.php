<?php
/**
 * Pager_Sticky
 *
 * Small helper around the skeleton pager's sticky state: the sticky
 * pager stores a pager's full option set (conditions included) per
 * request url in the session and replays it whenever that same url is
 * requested without the pager's q hash. That is the wanted behaviour
 * for sorting and pagination, but it also replays conditions that were
 * computed from the data at store time — precomputed id IN lists such
 * as the visibility rule or the traversée filter. When the underlying
 * data changes, a resubmission of the identical url would keep showing
 * the stale list.
 *
 * A filter form submission must be authoritative: dropping the stored
 * state for the pager of the current request lets the freshly built
 * conditions apply, and page() stores the fresh state again afterwards.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

class Pager_Sticky {

	/**
	 * Drop the sticky pager state of the current request for one pager
	 *
	 * The session key is derived exactly the way
	 * \Skeleton\Pager\Web\Pager::get_pager_uri_key() does it (that
	 * method is protected): classname + request uri + query string
	 * without the pager's own p/q parameters.
	 *
	 * @access public
	 * @param string $classname Classname the pager paginates
	 */
	public static function forget_current(string $classname): void {
		if (\Skeleton\Pager\Config::$sticky_pager === false) {
			return;
		}

		$query_string = (string) ($_SERVER['QUERY_STRING'] ?? '');
		$request_uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
		if ($query_string !== '') {
			$request_uri = str_replace('?' . $query_string, '', $request_uri);
		}

		parse_str($query_string, $query_parts);
		unset($query_parts['p'], $query_parts['q']);

		$key = base64_encode(
			strtolower($classname) . '/'
			. str_replace('/index', '', $request_uri)
			. '?' . http_build_query($query_parts)
		);

		unset($_SESSION['pager'][$key]);
	}
}
