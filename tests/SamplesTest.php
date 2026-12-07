<?php declare(strict_types=1);

namespace AO\Markup\Tests;

use function Safe\{file_get_contents, glob, preg_replace};

use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Exceptions\NotImplementedException;
use AO\Markup\Export\{AnsiExporter, AomlExporter, BbmlExporter, DiscordExporter, Exporter, HtmlExporter, LePanelExporter, PlainExporter};
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Export\AoXmlSerializer;
use AO\Markup\Import\{BbmlImporter, Fidelity, MarkdownImporter};
use AO\Markup\Tests\Support\{AnsiNotation, TreeDump};
use Beste\Psr\Log\TestLogger;
use AO\Markup\Transform\Paginator;
use AO\Markup\Widget\WidgetRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Golden tests: every sample's input.aoxml must render exactly as its expected.* files */
final class SamplesTest extends TestCase {
	private const SAMPLE_DIR = __DIR__ . '/Samples';

	/** Page size of the formats that are paginated, like Nadybot's default max_blob_size */
	public const PAGE_SIZE = 7_500;

	/** Formats that are split into pages */
	public const PAGINATED = ['aoml', 'bbml'];

	/** Formats whose expected file may be missing until their exporter is built */
	public const OPTIONAL = ['lepanel'];

	/** Line between two pages (messages) in an expected file */
	public const PAGE_SEPARATOR = "\n----- next message -----\n";

	/** @return iterable<string,array{string,string}> */
	public static function provideSamples(): iterable {
		$samples = glob(self::SAMPLE_DIR . '/*', GLOB_ONLYDIR);
		foreach ($samples as $dir) {
			foreach (array_keys(self::exporters()) as $extension) {
				yield basename($dir) . " → {$extension}" => [basename($dir), $extension];
			}
		}
	}

	/** @return array<string,Exporter> */
	public static function exporters(): array {
		return [
			'aoml' => new AomlExporter(),
			'bbml' => new BbmlExporter(),
			'lepanel' => new LePanelExporter(),
			'ansi' => new AnsiExporter(),
			'txt' => new PlainExporter(),
			'html' => new HtmlExporter(),
			'discord.json' => new DiscordExporter(),
		];
	}

	public static function context(): RenderContext {
		return new RenderContext(new ArrayPlaceholderProvider([
			'myname' => 'Nadybot',
			'symbol' => '!',
			'myguild' => 'Troet',
		]));
	}

	#[DataProvider('provideSamples')]
	public function testSample(string $sample, string $extension): void {
		$dir = self::SAMPLE_DIR . "/{$sample}";
		$input = file_get_contents("{$dir}/input.aoxml");
		if (in_array($extension, self::OPTIONAL, true) && !file_exists("{$dir}/expected.{$extension}")) {
			$this->markTestIncomplete("{$sample} has no expected.{$extension} yet");
		}
		$expected = file_get_contents("{$dir}/expected.{$extension}");
		if ($extension === 'ansi') {
			$expected = AnsiNotation::toEscapes($expected);
		}

		$exporter = self::exporters()[$extension];
		try {
			$document = (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse($input);
			$actual = self::render($document, $exporter, $extension);
		} catch (NotImplementedException $e) {
			$this->markTestIncomplete($e->getMessage());
		}
		if ($extension === 'discord.json') {
			$this->assertJsonStringEqualsJsonString($expected, $actual);
			return;
		}
		$this->assertSame(rtrim($expected, "\n"), rtrim($actual, "\n"));
	}

	/** @return iterable<string,array{string}> */
	public static function provideSampleDirs(): iterable {
		foreach (glob(self::SAMPLE_DIR . '/*', GLOB_ONLYDIR) as $dir) {
			yield basename($dir) => [basename($dir)];
		}
	}

	/**
	 * Importing legacy.bbml gives expected-import.aoxml: a literal, clean translation that guesses
	 * nothing and loses nothing visible
	 *
	 * The expected file is canonical AoXML, so it also parses back into the imported tree, and
	 * that renders as the same AOML as the imported tree.
	 */
	#[DataProvider('provideSampleDirs')]
	public function testImport(string $sample): void {
		$dir = self::SAMPLE_DIR . "/{$sample}";
		$expected = file_get_contents("{$dir}/expected-import.aoxml");
		$logger = TestLogger::create();
		$document = (new BbmlImporter($logger))->import(file_get_contents("{$dir}/legacy.bbml"));
		$this->assertSame($expected, (new AoXmlSerializer())->export($document, self::context()));
		$this->assertSame([], array_map(static fn ($r): string => (string)$r->message, $logger->records->all()));
		$reparsed = (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse($expected);
		$this->assertSame(TreeDump::document($document), TreeDump::document($reparsed));
	}

	/**
	 * A sample with an input.md (the answer of an AI): MarkdownImporter gives expected-markdown.aoxml
	 *
	 * input.aoxml shows that content in a window, as the bot sends it.
	 */
	#[DataProvider('provideSampleDirs')]
	public function testMarkdownImport(string $sample): void {
		$dir = self::SAMPLE_DIR . "/{$sample}";
		if (!is_file("{$dir}/input.md")) {
			$this->assertFileDoesNotExist("{$dir}/expected-markdown.aoxml");
			return;
		}
		$expected = file_get_contents("{$dir}/expected-markdown.aoxml");
		$logger = TestLogger::create();
		$document = (new MarkdownImporter($logger, botName: 'Nadybot', symbol: '!', sections: true))->import(file_get_contents("{$dir}/input.md"));
		$this->assertSame($expected, (new AoXmlSerializer())->export($document, self::context()));
		$this->assertSame([], array_map(static fn ($r): string => (string)$r->message, $logger->records->all()));
		$reparsed = (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse($expected);
		$this->assertSame(TreeDump::document($document), TreeDump::document($reparsed));
	}

	/**
	 * With Fidelity::Structured, legacy.bbml gives expected-structured.aoxml, or expected-import.aoxml
	 * if the structure loses nothing anyway
	 */
	#[DataProvider('provideSampleDirs')]
	public function testStructuredImport(string $sample): void {
		$dir = self::SAMPLE_DIR . "/{$sample}";
		$file = is_file("{$dir}/expected-structured.aoxml") ? "{$dir}/expected-structured.aoxml" : "{$dir}/expected-import.aoxml";
		$logger = TestLogger::create();
		$document = (new BbmlImporter($logger, fidelity: Fidelity::Structured))->import(file_get_contents("{$dir}/legacy.bbml"));
		$this->assertSame(file_get_contents($file), (new AoXmlSerializer())->export($document, self::context()));
		$this->assertSame([], array_map(static fn ($r): string => (string)$r->message, $logger->records->all()));
	}

	/**
	 * With all detectors, samples with tables or lists give expected-detected.aoxml, all others expected-import.aoxml
	 *
	 * The second half guards against tables and lists found where there are none.
	 */
	#[DataProvider('provideSampleDirs')]
	public function testImportWithDetection(string $sample): void {
		$dir = self::SAMPLE_DIR . "/{$sample}";
		$file = is_file("{$dir}/expected-detected.aoxml") ? "{$dir}/expected-detected.aoxml" : "{$dir}/expected-import.aoxml";
		$logger = TestLogger::create();
		$document = (new BbmlImporter($logger, detectTables: true, detectLists: true))->import(file_get_contents("{$dir}/legacy.bbml"));
		$this->assertSame(file_get_contents($file), (new AoXmlSerializer())->export($document, self::context()));
		$this->assertSame([], array_map(static fn ($r): string => (string)$r->message, $logger->records->all()));
	}

	/** Render a document; paginated formats give all pages, separated by PAGE_SEPARATOR */
	public static function render(Document $document, Exporter $exporter, string $extension): string {
		if (!in_array($extension, self::PAGINATED, true)) {
			return $exporter->export($document, self::context());
		}
		$pages = (new Paginator())->paginate($document, $exporter, self::context(), self::PAGE_SIZE);
		return implode(self::PAGE_SEPARATOR, array_map(static fn (Document $page): string => $exporter->export($page, self::context()), $pages));
	}

	/** The expected files themselves must be well-formed */
	public function testExpectedFilesAreValid(): void {
		$samples = glob(self::SAMPLE_DIR . '/*', GLOB_ONLYDIR);
		$this->assertNotEmpty($samples);
		foreach ($samples as $dir) {
			$required = array_diff(array_keys(self::exporters()), self::OPTIONAL);
			foreach (['legacy.bbml', 'input.aoxml', 'expected-import.aoxml', ...array_map(static fn (string $e): string => "expected.{$e}", $required)] as $file) {
				$this->assertFileExists("{$dir}/{$file}");
			}
			$this->assertJson(file_get_contents("{$dir}/expected.discord.json"));
			$ansi = file_get_contents("{$dir}/expected.ansi");
			AnsiNotation::toEscapes($ansi);

			// Plain text and ANSI must show the same text
			$plain = file_get_contents("{$dir}/expected.txt");
			$stripped = preg_replace(["/\e\\]8;;[^\e]*\e\\\\/", "/\e\\[[0-9;]*m/"], '', AnsiNotation::toEscapes($ansi));
			$this->assertSame($plain, $stripped, basename($dir) . ': ANSI and plain text differ');
		}
	}
}
