<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TranslationsTest extends TestCase {

	public function tearDown(): void {
		Language::set(Language::get_by_name_short('en'));
		$_GET = [];
		$_SESSION = [];
	}

	public function testLanguageRegistry(): void {
		$languages = Language::get_all();
		$this->assertCount(3, $languages);
		$this->assertSame(['en', 'nl', 'fr'], array_map(static function (Language $language): string {
			return $language->name_short;
		}, $languages));

		$this->assertTrue(Language::get_by_name_short('en')->is_base());
		$this->assertFalse(Language::get_by_name_short('nl')->is_base());
		$this->assertFalse(Language::get_by_name_short('fr')->is_base());
		$this->assertSame('Nederlands', Language::get_by_name_short('nl')->name);
	}

	public function testGetByNameShortRejectsUnsupportedLanguage(): void {
		$this->expectException(Exception::class);
		Language::get_by_name_short('de');
	}

	public function testResolveFromRequestUsesQueryThenSession(): void {
		$_GET = ['language' => 'nl'];
		$this->assertSame('nl', Language::resolve_from_request()->name_short);

		$_SESSION = ['language' => Language::get_by_name_short('fr')];
		$_GET = [];
		$this->assertSame('fr', Language::resolve_from_request()->name_short);

		$_GET = ['language' => 'xx'];
		$this->assertSame('fr', Language::resolve_from_request()->name_short);

		$_SESSION = ['content_language' => 'nl'];
		$_GET = [];
		$this->assertSame('nl', Language::resolve_from_request()->name_short);

		$_SESSION = [];
		$this->assertSame('en', Language::resolve_from_request()->name_short);
	}

	public function testPoFilesTranslateUiStrings(): void {
		$expectations = [
			'nl' => [
				'Caves' => 'Grotten',
				'Filters' => 'Filters',
				'The cave page you asked for does not exist.' => 'De grot waar je naar vroeg bestaat niet.',
			],
			'fr' => [
				'Caves' => 'Grottes',
				'Filters' => 'Filtres',
				'The cave page you asked for does not exist.' => 'La page de la grotte demandée n\'existe pas.',
			],
		];

		foreach ($expectations as $language_short => $expected) {
			foreach (['front', 'admin'] as $application) {
				$path = __DIR__ . '/../po/' . $language_short . '/' . $application . '.po';
				$this->assertFileExists($path);
				$entries = \Skeleton\I18n\Util::load($path);
				$this->assertGreaterThan(400, count($entries));

				foreach ($expected as $source => $translation) {
					$this->assertArrayHasKey($source, $entries);
					$this->assertSame($translation, $entries[$source]->get_translation());
				}
			}
		}
	}

	public function testEveryJavascriptSourceHasBothTranslations(): void {
		$reflection = new ReflectionClass(Translations::class);
		$constant = $reflection->getReflectionConstant('JAVASCRIPT_SOURCES');
		$this->assertNotFalse($constant);
		$sources = $constant->getValue();

		foreach (['nl', 'fr'] as $language_short) {
			foreach (['front', 'admin'] as $application) {
				$entries = \Skeleton\I18n\Util::load(__DIR__ . '/../po/' . $language_short . '/' . $application . '.po');
				foreach ($sources as $source) {
					$this->assertArrayHasKey($source, $entries, $language_short . '/' . $application . ': ' . $source);
					$this->assertTrue($entries[$source]->is_translated(), $language_short . '/' . $application . ': ' . $source);
				}
			}
		}
	}
}
