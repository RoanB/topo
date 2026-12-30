<?php
/**
 * Topo_Transfer_Timeout
 *
 * One NAS transfer was abandoned because it stopped making progress or
 * ran past its ceiling (Topo_Transfer_Guard). The scanner treats it as
 * a skipped file — the walk moves on, the next scan tries again — which
 * is why it is a distinct type: a failed transfer (permissions, 404,
 * broken reply) is a different problem from a stuck one.
 *
 * @author Roan Buysse <roan@buysse.be>
 */

class Topo_Transfer_Timeout extends \Exception {
}
