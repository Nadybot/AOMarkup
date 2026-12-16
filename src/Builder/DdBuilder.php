<?php declare(strict_types=1);

namespace AO\Markup\Builder;

use AO\Markup\InlineContent;
use AO\Markup\Node\FieldValue;
use Stringable;

/** A value of a field, <dd>; inline content, with an optional unit and note after it */
final class DdBuilder implements Builder {
	use HasInline;

	public function __construct(
		public readonly ?string $unit=null,
		private readonly null|string|int|float|Stringable|InlineContent $note=null,
	) {
	}

	public function build(): FieldValue {
		return $this->value(new BuildContext());
	}

	/** @internal */
	public function value(BuildContext $context): FieldValue {
		$note = $this->note === null || $this->note === '' ? [] : ContentConverter::inline([$this->note], $context);
		return new FieldValue($this->unit, $note, ...$this->inline($context));
	}
}
