<?php declare(strict_types=1);

namespace AO\Markup\Tests\Node;

use AO\Markup\Node\Color;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Color::mix(): mixing a colour toward another one */
final class ColorTest extends TestCase {
	/** @return iterable<string,array{string,string,int,string}> */
	public static function mixes(): iterable {
		yield '50% white: error red becomes light red' => ['#FF0000', '#FFFFFF', 50, '#FF8080'];
		yield '50% white: a channel at half a step rounds half up' => ['#00DE42', '#FFFFFF', 50, '#80EFA1'];
		yield '0% keeps the original' => ['#123456', '#ABCDEF', 0, '#123456'];
		yield '100% is the other colour' => ['#123456', '#ABCDEF', 100, '#ABCDEF'];
		yield 'a lower-case input comes out upper-case' => ['#ff0000', '#ffffff', 50, '#FF8080'];
		yield 'each channel rounds half up on its own' => ['#010101', '#020202', 50, '#020202'];
	}

	#[DataProvider('mixes')]
	public function testMix(string $from, string $to, int $percent, string $expected): void {
		$this->assertSame($expected, Color::mix($from, $to, $percent));
	}

	public function testMixRoundsHalfUp(): void {
		// 195 (C3) + 1% of 60 = 195.6 -> 196 (C4)
		$this->assertSame('#C4C4C4', Color::mix('#C3C3C3', '#FFFFFF', 1));
	}

	public function testMixClampsEachChannel(): void {
		// 200% white would overflow the red channel
		$this->assertSame('#FFFFFF', Color::mix('#FF0000', '#FFFFFF', 200));
		$this->assertSame('#000000', Color::mix('#00FF00', '#000000', 300));
	}
}
