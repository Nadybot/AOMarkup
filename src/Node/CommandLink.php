<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * A command for this bot, without command prefix
 *
 * An unavailable command is not a link: its text is invisible and keeps its
 * width, like <black>, so state items such as [ON] next to [OFF] stay aligned.
 * Only an unavailable command may have no command.
 */
final class CommandLink extends Container implements InlineNode {
	public function __construct(
		public readonly ?string $command,
		public readonly CommandDisplay $show=CommandDisplay::Command,
		public readonly CommandChannel $via=CommandChannel::Tell,
		public readonly bool $unavailable=false,
		Node ...$children,
	) {
		parent::__construct(...$children);
	}
}
