<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * Inline content whose whitespace is kept exactly: every LineBreak is a line, spaces
 * are never collapsed or trimmed
 *
 * For text that is already laid out, mostly imported BBML; new content uses tables,
 * field lists and <indent> instead.
 */
final class Preformatted extends Container implements BlockNode {
}
