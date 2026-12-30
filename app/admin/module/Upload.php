<?php
/**
 * Admin module Upload
 *
 * Upload topos for a cave: choose the cave via select2 ajax, upload one or
 * more files, preview the resolved NAS destinations, commit, and handle
 * duplicate content by linking the existing row instead.
 *
 * @author Roan Buysse <roan@buysse.io>
 */

namespace App\Admin\Module;

use Skeleton\Application\Web\Module;
use Skeleton\Application\Web\Template;
use Skeleton\Core\Http\Session;
use Skeleton\Database\Database;

class Upload extends Module {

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
	protected ?string $template = 'upload.twig';

	/**
	 * Display the upload form
	 *
	 * @access public
	 */
	public function display(): void {
		$template = Template::get();
		$cave_id = (int) ($_GET['cave_id'] ?? 0);
		$cave = null;
		if ($cave_id > 0) {
			try {
				$cave = \Topo_Cave::get_by_id($cave_id);
			} catch (\Exception $e) {
				$cave = null;
			}
		}

		$allowed_extensions = array_keys(\Topo_Upload::ALLOWED_TYPES);
		$template->assign('cave', $cave);
		$template->assign('allowed_extensions', $allowed_extensions);
		$template->assign('max_upload_bytes', \Topo_Upload::max_bytes());
		$template->assign('nas_configured', \Topo_Nas::is_configured());
		$template->assign('unsorted_folder', \Topo_Upload::unsorted_folder());
	}

	/**
	 * Suggest caves for the upload picker
	 *
	 * @access public
	 */
	public function display_suggest_caves(): void {
		$query = trim((string) ($_GET['q'] ?? ''));
		$results = [];

		if ($query !== '') {
			$database = Database::get();
			$rows = $database->get_all(
				'SELECT c.id, c.name, c.location, c.country, c.province, c.validated FROM topo_cave c
				WHERE c.archived IS NULL
				AND (c.name LIKE ? OR c.location LIKE ?)
				ORDER BY c.name
				LIMIT 50',
				[ '%' . $query . '%', '%' . $query . '%' ]
			);

			foreach ($rows as $row) {
				$label = (string) $row['name'];
				if ((string) $row['location'] !== '') {
					$label .= ' (' . (string) $row['location'] . ')';
				}
				if ((int) $row['validated'] !== 1) {
					$label .= ' [' . \Language::translate('unvalidated') . ']';
				}
				$results[] = [ 'id' => (string) $row['id'], 'text' => $label ];
			}
		}

		header('Content-Type: application/json');
		echo json_encode([ 'results' => $results ]);
		exit;
	}

	/**
	 * Preview the resolved destination paths without writing anything
	 *
	 * @access public
	 */
	public function display_preview(): void {
		$cave = $this->get_cave_by_id((int) ($_GET['cave_id'] ?? $_POST['cave_id'] ?? 0));
		$filenames = $_POST['filenames'] ?? $_GET['filenames'] ?? [];
		if (is_string($filenames) === true) {
			$decoded = json_decode($filenames, true);
			$filenames = is_array($decoded) === true ? $decoded : [ $filenames ];
		}
		$options = [
			'label' => trim((string) ($_POST['label'] ?? $_GET['label'] ?? '')),
			'source' => trim((string) ($_POST['source'] ?? $_GET['source'] ?? '')),
			'year' => trim((string) ($_POST['year'] ?? $_GET['year'] ?? '')),
		];

		$paths = [];
		$errors = [];
		$destination_options = [];
		$selected_folder = '';
		if ($cave === null) {
			$errors[] = \Language::translate('Choose a cave first');
		} else {
			$unsorted = \Topo_Upload::unsorted_folder();
			try {
				$root = \Topo_Nas::create()->get_folder_path();
			} catch (\Exception $e) {
				$settings = \Topo_Nas::settings();
				$root = (string) ($settings['folder_path'] ?? '');
			}

			$destination_options = \Topo_Upload::destination_options($cave, $root);
			$selected_folder = (string) $destination_options[0]['folder_relative'];
			$requested_folder = trim((string) ($_POST['destination_folder'] ?? $_GET['destination_folder'] ?? ''));
			foreach ($destination_options as $option) {
				if ((string) $option['folder_relative'] === $requested_folder) {
					$selected_folder = $requested_folder;
					break;
				}
			}

			if (is_array($filenames) === true) {
				foreach ($filenames as $filename) {
					$filename = trim((string) $filename);
					if ($filename === '') {
						continue;
					}
					try {
						$built = \Topo_Upload_Path::build_filename($filename, (string) $cave->name, $options);
						$resolved = \Topo_Upload_Path::resolve_in_folder($root, $selected_folder, $built);
						$paths[] = $resolved['remote_path'];
					} catch (\Exception $e) {
						$errors[] = $filename . ': ' . $e->getMessage();
					}
				}
			}
		}

		header('Content-Type: application/json');
		echo json_encode([
			'paths' => $paths,
			'errors' => $errors,
			'destination' => [
				'selected' => $selected_folder,
				'options' => $destination_options,
			],
		]);
		exit;
	}

	/**
	 * Process the uploaded files
	 *
	 * @access public
	 */
	public function display_commit(): void {
		$cave = $this->get_cave_by_id((int) ($_POST['cave_id'] ?? 0));
		if ($cave === null) {
			Session::set_sticky('upload_result', [ 'error' => 'cave_required' ]);
			Session::redirect('/upload');
		}

		$options = [
			'label' => trim((string) ($_POST['label'] ?? '')),
			'source' => trim((string) ($_POST['source'] ?? '')),
			'year' => trim((string) ($_POST['year'] ?? '')),
			'destination_folder' => trim((string) ($_POST['destination_folder'] ?? '')),
			'favorite' => !empty($_POST['favorite']),
			'uploaded_by' => (int) ($_SESSION['user']->id ?? 0) ?: null,
		];

		$files = $this->normalize_uploaded_files('files');
		$results = [];

		if (count($files) === 0) {
			Session::set_sticky('upload_result', [ 'error' => 'no_files', 'cave_id' => (int) $cave->id ]);
			Session::redirect('/upload?cave_id=' . (int) $cave->id);
		}

		foreach ($files as $file) {
			$entry = [ 'filename' => (string) $file['name'] ];
			if ((int) $file['error'] !== UPLOAD_ERR_OK) {
				$entry['status'] = 'error';
				$entry['message'] = \Language::translate('Upload failed (error %code%)');
				$entry['message'] = str_replace('%code%', (string) (int) $file['error'], $entry['message']);
				$results[] = $entry;
				continue;
			}

			try {
				$outcome = \Topo_Upload::upload($cave, (string) $file['tmp_name'], (string) $file['name'], $options);
				if ($outcome['status'] === 'duplicate') {
					$entry['status'] = 'duplicate';
					$entry['file_id'] = (int) $outcome['file']->id;
					$entry['existing_name'] = (string) $outcome['file']->filename;
				} else {
					$entry['status'] = 'uploaded';
					$entry['file_id'] = (int) $outcome['file']->id;
					$entry['relative_path'] = (string) $outcome['relative_path'];
					$entry['remote_path'] = (string) $outcome['remote_path'];
				}
			} catch (\Exception $e) {
				$entry['status'] = 'error';
				$entry['message'] = $e->getMessage();
			}
			$results[] = $entry;
		}

		Session::set_sticky('upload_result', [
			'cave_id' => (int) $cave->id,
			'cave_name' => (string) $cave->name,
			'results' => $results,
		]);
		Session::redirect('/upload?cave_id=' . (int) $cave->id);
	}

	/**
	 * Link an existing file row instead of uploading duplicate content
	 *
	 * @access public
	 */
	public function display_link_existing(): void {
		$cave = $this->get_cave_by_id((int) ($_POST['cave_id'] ?? 0));
		$file_id = (int) ($_POST['file_id'] ?? 0);
		if ($cave === null) {
			Session::set_sticky('upload_result', [ 'error' => 'cave_required' ]);
			Session::redirect('/upload');
		}

		try {
			\Topo_Upload::link_existing($cave, $file_id);
			Session::set_sticky('upload_result', [
				'cave_id' => (int) $cave->id,
				'cave_name' => (string) $cave->name,
				'linked' => true,
				'results' => [],
			]);
		} catch (\Exception $e) {
			Session::set_sticky('upload_result', [
				'cave_id' => (int) $cave->id,
				'cave_name' => (string) $cave->name,
				'error' => 'link_failed',
				'message' => $e->getMessage(),
			]);
		}

		Session::redirect('/upload?cave_id=' . (int) $cave->id);
	}

	/**
	 * Normalize $_FILES[field] arrays into a flat list of upload entries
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
	 * Get a cave by id
	 *
	 * @access private
	 * @param int $cave_id
	 * @return ?\Topo_Cave $cave
	 */
	private function get_cave_by_id(int $cave_id): ?\Topo_Cave {
		if ($cave_id <= 0) {
			return null;
		}
		try {
			$cave = \Topo_Cave::get_by_id($cave_id);
		} catch (\Exception $e) {
			return null;
		}
		if ($cave->id === null) {
			return null;
		}

		return $cave;
	}
}
