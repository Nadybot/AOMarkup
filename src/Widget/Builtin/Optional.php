<?php declare(strict_types=1);

namespace AO\Markup\Widget\Builtin;

use AO\Markup\Node\{Fragment, Node, Text};
use AO\Markup\Widget\{AsWidget, ExpansionContext, Widget};

/**
 * An optional part of a command syntax inside <syntax>: a parameter, a literal, a choice,
 * e.g. <optional><param>name</param></optional> or <optional>all</optional>
 */
#[AsWidget('optional', void: false)]
final class Optional implements Widget {
	public function fallback(ExpansionContext $ctx, Node ...$children): Node {
		return new Fragment(new Text('['), ...[...$children, new Text(']')]);
	}
}
