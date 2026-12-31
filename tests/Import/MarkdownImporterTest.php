<?php declare(strict_types=1);

namespace AO\Markup\Tests\Import;

use function Safe\{file_get_contents, glob};

use AO\Markup\Context\{ArrayPlaceholderProvider, RenderContext};
use AO\Markup\Document;
use AO\Markup\Export\AoXmlSerializer;
use AO\Markup\Import\MarkdownImporter;
use AO\Markup\Parser\AoXmlParser;
use AO\Markup\Tests\Support\TreeDump;
use AO\Markup\Widget\WidgetRegistry;
use Beste\Psr\Log\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * MarkdownImporter; the files in Markdown/ are its specification: NAME.md gives NAME.aoxml,
 * and NAME.sections.aoxml with the sections option
 */
final class MarkdownImporterTest extends TestCase {
	private const DIR = __DIR__ . '/Markdown';

	/** @return iterable<string,array{string,bool}> */
	public static function provideFiles(): iterable {
		foreach (glob(self::DIR . '/*.md') as $file) {
			$name = basename($file, '.md');
			yield $name => [$name, false];
			if (is_file(self::DIR . "/{$name}.sections.aoxml")) {
				yield "{$name} with sections" => [$name, true];
			}
		}
	}

	#[DataProvider('provideFiles')]
	public function testFile(string $name, bool $sections): void {
		$expected = file_get_contents(self::DIR . "/{$name}" . ($sections ? '.sections' : '') . '.aoxml');
		$logger = TestLogger::create();
		$document = (new MarkdownImporter($logger, botName: 'Bot', symbol: '!', sections: $sections))->import(file_get_contents(self::DIR . "/{$name}.md"));
		$this->assertSame($expected, self::serialize($document));
		$this->assertSame([], self::messages($logger));
		$reparsed = (new AoXmlParser(WidgetRegistry::withBuiltins()))->parse($expected);
		$this->assertSame(TreeDump::document($reparsed), TreeDump::document($document));
	}

	/** @return iterable<string,array{string,string}> */
	public static function provideCases(): iterable {
		yield 'a soft break is a space, a hard break a line break' => ["a\nb  \nc\\\nd", "a b\nc\nd\n"];
		yield 'headings below ## are <h2>' => ["# A\n## B\n### C\n###### D", "<h1>A</h1>\n\n<h2>B</h2>\n\n<h2>C</h2>\n\n<h2>D</h2>\n"];
		yield 'an ordered list keeps its start' => ["3. a\n4. b", "<ol start=\"3\">\n\t<li>a</li>\n\t<li>b</li>\n</ol>\n"];
		yield 'an https image is a web image' => ['see ![the map](https://x.org/m.png)', "see <img src=\"https://x.org/m.png\" alt=\"the map\"/>\n"];
		yield 'any other image is its alt text' => ['see ![the map](http://x.org/m.png)', "see the map\n"];
		yield 'an image in a link stays in it' => ['[![i](https://x.org/c.png)](https://x.org/)', "<url href=\"https://x.org/\"><img src=\"https://x.org/c.png\" alt=\"i\"/></url>\n"];
		yield 'markdown inside a game link: code and emojis are restored, a label is plain text' => [
			"<a href='chatcmd:///tell Bot !help `x`'>**help** `x`</a> <a href='itemref://1/2/3'>`I` 🔥</a> 👍",
			"<cmd label=\"help x\">help `x`</cmd> <item id=\"1/2\" ql=\"3\"><code>I</code> <emoji alt=\"\">🔥</emoji></item> <emoji alt=\"\">👍</emoji>\n",
		];
		yield 'a markdown link to a game link' => [
			'[the cloak](itemref://270338/270339/300) and [help](<chatcmd:///tell Bot !help>)',
			"<item id=\"270338/270339\" ql=\"300\">the cloak</item> and <cmd label=\"help\">help</cmd>\n",
		];
		yield 'a chatcmd to another bot or the client' => [
			"<a href='chatcmd:///tell Other !help'>a</a> <a href='chatcmd:///start https://x.org'>b</a>",
			"<client command=\"/tell Other !help\">a</client> <url href=\"https://x.org\">b</url>\n",
		];
		yield 'placeholders' => ['<symbol>help, <myname> and <myguild>', "<symbol/>help, <myname/> and <myguild/>\n"];
		yield 'escaped markup is text' => ['a &lt;b&gt; \\*c\\* <', "a &lt;b&gt; *c* &lt;\n"];
		yield 'emojis, also sequences and flags; text symbols are not' => [
			'a 👍🏽 b 👨‍👩‍👧 c 🇩🇪 d ™ © ❤️ ✓',
			"a <emoji alt=\"\">👍🏽</emoji> b <emoji alt=\"\">👨‍👩‍👧</emoji> c <emoji alt=\"\">🇩🇪</emoji> d ™ © <emoji alt=\"\">❤️</emoji> ✓\n",
		];
		yield 'placeholders in code are placeholders' => [
			"`<symbol>bestql` for <myname>\n\n```\n<SYMBOL/>help <myguild>\n<b>x</b>\n```",
			"<code><symbol/>bestql</code> for <myname/>\n\n<pre>\n<code><symbol/>help <myguild/>\n&lt;b&gt;x&lt;/b&gt;</code>\n</pre>\n",
		];
		yield 'an indented code block' => ["a\n\n    x  y\n    z", "a\n\n<pre>\n<code>x  y\nz</code>\n</pre>\n"];
		yield 'an HTML block' => ["<a href='itemref://1/2/3'>X</a>\n\nb", "<item id=\"1/2\" ql=\"3\">X</item>\n\nb\n"];
		yield 'a table without alignment' => [
			"| a | b |\n|---|---|\n| 1 | |",
			"<table border=\"true\">\n\t<tr><th>a</th><th>b</th></tr>\n\t<tr><td>1</td><td></td></tr>\n</table>\n",
		];
	}

	#[DataProvider('provideCases')]
	public function testCase(string $markdown, string $expected): void {
		$logger = TestLogger::create();
		$this->assertSame($expected, self::serialize((new MarkdownImporter($logger, botName: 'Bot', symbol: '!'))->import($markdown)));
		$this->assertSame([], self::messages($logger));
	}

	public function testUnknownHtmlKeepsItsTextLikeInTheBbmlImporter(): void {
		$logger = TestLogger::create();
		$this->assertSame("a bold c\n", self::serialize((new MarkdownImporter($logger))->import('a <b>bold</b> <span class="x">c</span>')));
		$this->assertSame(['BBML: unknown tag <b>', 'BBML: unknown tag <span>'], self::messages($logger));
	}

	public function testSectionsEndAtTheNextTopHeading(): void {
		$this->assertSame(
			"a\n\n<section title=\"S\">\n\tb\n\n\t<h2>Sub</h2>\n\n\tc\n</section>\n\n<h1>T</h1>\n\nd\n\n<section>\n\t<h2><strong>R</strong></h2>\n</section>\n",
			self::serialize((new MarkdownImporter(sections: true))->import("a\n## S\nb\n### Sub\nc\n# T\nd\n## **R**"))
		);
	}

	private static function serialize(Document $document): string {
		return (new AoXmlSerializer())->export($document, new RenderContext(new ArrayPlaceholderProvider([])));
	}

	/** @return list<string> */
	private static function messages(TestLogger $logger): array {
		return array_map(static fn ($r): string => (string)$r->message, $logger->records->all());
	}
}
