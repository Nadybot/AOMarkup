<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A list of key/value fields that are aligned together (<dl>)
 *
 * Normally shown as "term: value"; a dd-first list (ddFirst()) shows the values first,
 * right-aligned, followed by their term ("1.63 1h Blunt").
 */
final class FieldList implements BlockNode {
	/** @var list<Field> */
	public readonly array $fields;

	/** The whole list, if this is a part of it on one page */
	private ?FieldList $whole = null;

	private bool $ddFirst = false;

	public function __construct(Field ...$fields) {
		$this->fields = array_values($fields);
	}

	/** A list shown value first: "1.63 1h Blunt" instead of "1h Blunt: 1.63" */
	public static function ddFirst(Field ...$fields): self {
		$list = new self(...$fields);
		$list->ddFirst = true;
		return $list;
	}

	/** Are the values shown before their terms? */
	public function isDdFirst(): bool {
		return $this->ddFirst;
	}

	/** A list with other fields, shown like this one (not a part of it) */
	public function withFields(Field ...$fields): self {
		return $this->ddFirst ? self::ddFirst(...$fields) : new self(...$fields);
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
