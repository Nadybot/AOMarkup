<?php declare(strict_types=1);

namespace AO\Markup\Builder;

use AO\Markup\InlineContent;
use AO\Markup\Node\{Field, FieldList};
use Stringable;

/** A field list, <dl>; takes only fields */
final class DlBuilder extends BlockBuilder {
	/** @var list<DtBuilder|Field> */
	private array $fields = [];

	private bool $ddFirst = false;

	private bool $horizontal = false;

	private bool $colon = true;

	/** Show the values first, right-aligned, then their terms: "1.63 1h Blunt" (<dl dd-first>) */
	public function ddFirst(bool $ddFirst=true): static {
		$this->ddFirst = $ddFirst;
		return $this;
	}

	/** Show the pairs next to each other: "Shiny: Thigh    Bright: Waist" (<dl flow="horizontal">) */
	public function horizontal(bool $horizontal=true): static {
		$this->horizontal = $horizontal;
		return $this;
	}

	/** Leave out the colon after the terms: "Electrical Engineering  425" (<dl colon="false">) */
	public function withoutColon(bool $withoutColon=true): static {
		$this->colon = !$withoutColon;
		return $this;
	}

	/** Add fields: B::dt() */
	public function add(DtBuilder|Field ...$fields): static {
		array_push($this->fields, ...array_values($fields));
		return $this;
	}

	/**
	 * Add a field with these values
	 *
	 * A DdBuilder is used as it is, anything else is the content of a <dd>. Values that
	 * are null are left out; without values, the whole field is left out.
	 */
	public function addField(
		string|int|float|Stringable|InlineContent $name,
		null|string|int|float|Stringable|InlineContent|DdBuilder ...$values,
	): static {
		$dds = [];
		foreach ($values as $value) {
			if ($value !== null) {
				$dds []= $value instanceof DdBuilder ? $value : (new DdBuilder())->add($value);
			}
		}
		return count($dds) === 0 ? $this : $this->add((new DtBuilder($name))->add(...$dds));
	}

	public function node(BuildContext $context): FieldList {
		$fields = array_map(
			static fn (DtBuilder|Field $field): Field => $field instanceof DtBuilder ? $field->field($context) : $field,
			$this->fields
		);
		return new FieldList($this->ddFirst, $this->horizontal, $this->colon, ...$fields);
	}

	public function build(): FieldList {
		return $this->node(new BuildContext());
	}
}
