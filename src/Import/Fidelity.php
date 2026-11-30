<?php declare(strict_types=1);

namespace AO\Markup\Import;

/** How BbmlImporter treats whitespace it cannot express as structure, see docs/AoXML.md §6 */
enum Fidelity {
	/**
	 * Nothing visible is lost: a container whose structure would not look exactly
	 * the same in AOML becomes one Preformatted block
	 */
	case Exact;

	/**
	 * Always structure: runs of spaces collapse, black padding and extra empty
	 * lines are dropped
	 */
	case Structured;
}
