<?php
/**
 * Topo_Nas_Client
 *
 * The transport contract the scanner, the file-streaming pages and the upload
 * pipeline speak against the NAS. Two transports implement it:
 * Topo_Filestation_Client and Topo_Webdav_Client.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

interface Topo_Nas_Client {

	/**
	 * Authenticate and open a read session
	 *
	 * @access public
	 * @return string $session_id
	 */
	public function login(): string;

	/**
	 * Close the session
	 *
	 * @access public
	 */
	public function logout(): void;

	/**
	 * List one folder of the NAS tree
	 *
	 * @access public
	 * @param string $path Absolute NAS path in the configured root form
	 * @return array Entries: name, path, is_dir, size, modified
	 * @throws \Exception On transport failure or permission denial
	 */
	public function list_folder(string $path): array;

	/**
	 * Fetch one file to a local destination, streaming
	 *
	 * @access public
	 * @param string $path Absolute NAS path of the file
	 * @param string $destination Local file path to write to
	 * @param ?Topo_Transfer_Guard $guard Transfer limits, default stall-only
	 * @throws \Exception On transport failure or permission denial
	 * @throws Topo_Transfer_Timeout When the guard abandoned the transfer
	 */
	public function fetch_to_file(string $path, string $destination, ?Topo_Transfer_Guard $guard = null): void;

	/**
	 * Create a folder on the NAS recursively, idempotent when it exists
	 *
	 * @access public
	 * @param string $remote_path Absolute target folder path
	 * @throws \Exception On transport failure or permission denial
	 */
	public function create_folder(string $remote_path): void;

	/**
	 * Upload one local file to an exact remote path
	 *
	 * @access public
	 * @param string $local_path Local file to upload
	 * @param string $remote_path Absolute destination file path
	 * @throws \Exception On transport failure or permission denial
	 */
	public function upload_file(string $local_path, string $remote_path): void;

	/**
	 * Rename (publish) one remote file within its folder
	 *
	 * @access public
	 * @param string $from Existing absolute remote path
	 * @param string $to New absolute remote path in the same folder
	 * @throws \Exception On transport failure or permission denial
	 */
	public function rename_file(string $from, string $to): void;

	/**
	 * Delete one remote file (used to clean up temporary upload names)
	 *
	 * @access public
	 * @param string $remote_path Absolute remote file path
	 * @throws \Exception On transport failure
	 */
	public function delete_file(string $remote_path): void;

	/**
	 * The configured NAS root folder
	 *
	 * @access public
	 * @return string $folder_path
	 */
	public function get_folder_path(): string;
}
