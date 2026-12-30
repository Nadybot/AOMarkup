<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A list of key/value fields that are aligned together (<dl>)
 *
 * Normally shown as "term: value"; a dd-first list ($ddFirst) shows the values first,
 * right-aligned, followed by their term ("1.63 1h Blunt"). A horizontal list ($horizontal,
 * `flow="horizontal"`) shows the pairs next to each other instead of below each other;
 * Discord keeps the vertical layout. Without the colon ($colon false, `colon="false"`),
 * a term is followed only by space: "Electrical Engineering  425".
 */
final class FieldList implements BlockNode {
	/** @var list<Field> */
	public readonly array $fields;

	/** The whole list, if this is a part of it on one page */
	private ?FieldList $whole = null;

	/**
	 * @param bool $ddFirst    Show the values first: "1.63 1h Blunt" instead of "1h Blunt: 1.63"
	 * @param bool $horizontal Show the pairs next to each other: "Shiny: Thigh    Bright: Waist"
	 * @param bool $colon      Show a colon after each term: "Wire: 425"; no effect on a dd-first list
	 */
	public function __construct(
		public readonly bool $ddFirst=false,
		public readonly bool $horizontal=false,
		public readonly bool $colon=true,
		Field ...$fields,
	) {
		$this->fields = array_values($fields);
	}

	/** A list with other fields, shown like this one (not a part of it) */
	public function withFields(Field ...$fields): self {
		return new self($this->ddFirst, $this->horizontal, $this->colon, ...$fields);
	}

	/**
	 * A part of this list with some of its fields, e.g. for one page
	 *
	 * The part is aligned like the whole list, so the values line up on every page.
	 */
	public function part(Field ...$fields): self {
		$part = $this->withFields(...$fields);
		$part->whole = $this->layout();
		return $part;
	}

	/** The list to align the fields on: the whole list this is a part of, or itself */
	public function layout(): self {
		return $this->whole ?? $this;
	}
}
