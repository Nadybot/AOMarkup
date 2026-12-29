<?php declare(strict_types=1);

namespace AO\Markup\Tests\Node;

use AO\Markup\Node\{Node, Style, StyleName, Text};
use AO\Markup\Transform\Tree;
use PHPUnit\Framework\TestCase;

/** Style::withColor(): the own colour of a style, set by a transformer */
final class StyleTest extends TestCase {
	public function testAStyleHasNoColourOfItsOwn(): void {
		$this->assertNull((new Style(StyleName::Kbd, new Text('t')))->color());
	}

	public function testWithColorKeepsTheChildren(): void {
		$text = new Text('t');
		$style = new Style(StyleName::Kbd, $text);
		$coloured = $style->withColor('#ff8080');
		$this->assertSame('#FF8080', $coloured->color());
		$this->assertSame([$text], $coloured->children);
		$this->assertNull($style->color(), 'the original is unchanged');
		$this->assertNull($coloured->withColor(null)->color());
	}

	public function testTheSameColourGivesTheSameNode(): void {
		$coloured = (new Style(StyleName::Kbd, new Text('t')))->withColor('#FF8080');
		$this->assertSame($coloured, $coloured->withColor('#ff8080'));
	}

	public function testAnythingButRrggbbIsIgnored(): void {
		$style = new Style(StyleName::Kbd, new Text('t'));
		foreach (['red', 'FF8080', '#F80', 'x onmouseover', '#FF8080>'] as $color) {
			$this->assertSame($style, $style->withColor($color), $color);
		}
	}

	public function testTheColourSurvivesMappingTheChildren(): void {
		$style = (new Style(StyleName::Kbd, new Text('t')))->withColor('#FF8080');
		$mapped = Tree::mapChildren($style, static fn (Node $node): Node => new Text('u'));
		$this->assertInstanceOf(Style::class, $mapped);
		$this->assertNotSame($style, $mapped);
		$this->assertSame('#FF8080', $mapped->color());
	}
}
