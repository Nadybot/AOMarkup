<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A list of key/value fields that are aligned together (<dl>)
 *
 * Normally shown as "term: value"; a dd-first list (ddFirst()) shows the values first,
 * right-aligned, followed by their term ("1.63 1h Blunt"). A horizontal list (horizontal())
 * shows the pairs next to each other instead of below each other; Discord keeps the vertical
 * layout.
 */
final class FieldList implements BlockNode {
	/** @var list<Field> */
	public readonly array $fields;

	/** The whole list, if this is a part of it on one page */
	private ?FieldList $whole = null;

	private bool $ddFirst = false;

	private bool $horizontal = false;

	public function __construct(Field ...$fields) {
		$this->fields = array_values($fields);
	}

	/** A list shown value first: "1.63 1h Blunt" instead of "1h Blunt: 1.63" */
	public static function ddFirst(Field ...$fields): self {
		$list = new self(...$fields);
		$list->ddFirst = true;
		return $list;
	}

	/** A list with the pairs next to each other: "Shiny: Thigh    Bright: Waist" */
	public static function horizontal(Field ...$fields): self {
		$list = new self(...$fields);
		$list->horizontal = true;
		return $list;
	}

	/** Are the values shown before their terms? */
	public function isDdFirst(): bool {
		return $this->ddFirst;
	}

	/** Are the key/value pairs shown next to each other? */
	public function isHorizontal(): bool {
		return $this->horizontal;
	}

	/** The same list, with its pairs next to each other (flow="horizontal") */
	public function withFlow(bool $horizontal=true): self {
		$list = clone $this;
		$list->horizontal = $horizontal;
		return $list;
	}

	/** A list with other fields, shown like this one (not a part of it) */
	public function withFields(Field ...$fields): self {
		$list = $this->ddFirst ? self::ddFirst(...$fields) : new self(...$fields);
		$list->horizontal = $this->horizontal;
		return $list;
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
