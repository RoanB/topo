<?php
/**
 * Test bootstrap
 *
 * Registers the Composer autoloader (framework packages), the project's own
 * base/component classes and the model classes, which are not covered by a
 * PSR-4 mapping.
 */

$composer_autoloader = __DIR__ . '/../lib/external/packages/autoload.php';
if (file_exists($composer_autoloader) === true) {
	require_once $composer_autoloader;
}

$project_classes = [
	'Language' => '/../lib/base/Language.php',
	'Translations' => '/../lib/base/Translations.php',
	'Validation' => '/../lib/base/Validation.php',
	'Csrf' => '/../lib/base/Csrf.php',
	'Util' => '/../lib/base/Util.php',
	'List_Filter' => '/../lib/base/List/Filter.php',
	'Public_View' => '/../lib/base/Public/View.php',
	'Html_Sanitizer' => '/../lib/component/Html/Sanitizer.php',
	'Topo_Match' => '/../lib/component/Topo/Match.php',
	'Topo_Suggest' => '/../lib/component/Topo/Suggest.php',
	'Topo_Nas' => '/../lib/component/Topo/Nas.php',
	'Topo_Nas_Client' => '/../lib/component/Topo/Nas/Client.php',
	'Topo_Transfer_Guard' => '/../lib/component/Topo/Transfer/Guard.php',
	'Topo_Transfer_Timeout' => '/../lib/component/Topo/Transfer/Timeout.php',
	'Topo_Upload_Path' => '/../lib/component/Topo/Upload/Path.php',
	'Topo_Upload' => '/../lib/component/Topo/Upload.php',
	'Topo_Cave' => '/../lib/model/Topo/Cave.php',
	'Topo_File' => '/../lib/model/Topo/File.php',
	'Topo_Proposal' => '/../lib/model/Topo/Proposal.php',
	'Front_Password' => '/../lib/model/Front/Password.php',
	'Front_Password_Log' => '/../lib/model/Front/Password/Log.php',
	'Topo_Proposal_Storage' => '/../lib/component/Topo/Proposal/Storage.php',
	'Topo_Proposal_Service' => '/../lib/component/Topo/Proposal/Service.php',
];

spl_autoload_register(function (string $classname) use ($project_classes) {
	if (isset($project_classes[$classname]) === true) {
		require_once __DIR__ . $project_classes[$classname];
		return;
	}

	$parts = explode('_', $classname);
	$model_file = __DIR__ . '/../lib/model/' . implode('/', $parts) . '.php';
	if (file_exists($model_file) === true) {
		require_once $model_file;
	}
});
