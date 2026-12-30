<?php
/**
 * Topo_File_Missing
 *
 * Raised when the NAS reports that an indexed file no longer exists at its
 * recorded path. Callers turn this into a 404 so a missing file never looks
 * like a generic NAS outage or a valid download.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

class Topo_File_Missing extends \Exception {
}
