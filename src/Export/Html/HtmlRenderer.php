<?php declare(strict_types=1);

namespace AO\Markup\Export\Html;

use AO\Markup\Context\{PlaceholderProvider, RenderContext};
use AO\Markup\{Document, Window};
use AO\Markup\Export\{Blocks, CallbackContentRenderer, CommandText, NativeRenderer, TextContent, Unavailable};
use AO\Markup\Node\{
	Align,
	Center,
	CharLink,
	ClientCommandLink,
	Color,
	CommandChannel,
	CommandLink,
	Container,
	Emoji,
	FieldList,
	Footer,
	Fragment,
	Heading,
	HorizontalRule,
	Icon,
	Image,
	Indent,
	ItemLink,
	ItemShow,
	LineBreak,
	ListBlock,
	ListItem,
	NanoLink,
	Node,
	Paragraph,
	Placeholder,
	PopupLink,
	Preformatted,
	Quote,
	Right,
	Section,
	SkillLink,
	Style,
	StyleName,
	Table,
	TableCell,
	Text,
	UrlLink,
	WaypointLink,
};
use AO\Markup\Widget\{Widget, WidgetNode};
use Closure;

/**
 * Renders a document as semantic HTML with aom-* classes and no inline theme colours
 *
 * The message comes first, then every window as a <section>. One instance renders
 * one document; placeholders must be resolved, and widgets without a native
 * renderer expanded.
 */
final class HtmlRenderer {
	/** @param Closure(Widget):?NativeRenderer<Widget> $native */
	public function __construct(
		private RenderContext $context,
		private Closure $native,
	) {
	}

	public function render(Document $document): string {
		$lines = ['<div class="aom-message">' . $this->content($document->body->children) . '</div>'];
		foreach ($document->windows as $window) {
			$lines []= $this->window($window);
		}
		return implode("\n", $lines);
	}

	private function window(Window $window): string {
		$literal = $window->literal ? ' aom-literal' : '';
		return implode("\n", [
			'<section class="aom-window' . $literal . '" id="aom-' . Html::escape($window->id) . '">',
			// A literal window has no title of its own; its first lines are part of the content
			...($window->literal ? [] : ['<h1 class="aom-title">' . Html::escape($window->title) . '</h1>']),
			...$this->blocks($window->children),
			'</section>',
		]);
	}

	/**
	 * Content of a container: a single paragraph is written without <p>
	 *
	 * @param list<Node> $nodes
	 */
	private function content(array $nodes): string {
		$blocks = Blocks::flatten($nodes);
		if (count($blocks) === 1 && $blocks[0] instanceof Paragraph) {
			return $this->inline($blocks[0]->children);
		}
		if (count($blocks) === 0) {
			return '';
		}
		return "\n" . implode("\n", $this->blocks($blocks)) . "\n";
	}

	/**
	 * @param list<Node> $nodes
	 *
	 * @return list<string>
	 */
	private function blocks(array $nodes): array {
		$lines = [];
		foreach (Blocks::flatten($nodes) as $block) {
			$html = $this->block($block);
			if ($html !== '') {
				$lines []= $html;
			}
		}
		return $lines;
	}

	private function block(Node $node): string {
		return match (true) {
			$node instanceof Paragraph => $this->paragraph($node),
			$node instanceof Section => implode("\n", [
				'<section class="aom-section">',
				// The title of a section in a section is an <h3> (the window title is <h1>)
				'<h' . $node->title->level . '>' . $this->inline($node->title->children) . '</h' . $node->title->level . '>',
				...$this->blocks($node->children),
				'</section>',
			]),
			// Below the window title (<h1>) and the section titles (<h2>, <h3>)
			$node instanceof Heading => '<h' . ($node->level + 2) . '>' . $this->inline($node->children) . '</h' . ($node->level + 2) . '>',
			$node instanceof Indent => '<div class="aom-indent">' . $this->content($node->children) . '</div>',
			$node instanceof Quote => '<blockquote class="aom-quote">' . $this->content($node->children) . '</blockquote>',
			$node instanceof Center => '<div class="aom-center">' . $this->content($node->children) . '</div>',
			$node instanceof Right => '<div class="aom-right">' . $this->content($node->children) . '</div>',
			// The stylesheet keeps spaces and line breaks: .aom-pre { white-space: pre-wrap }
			$node instanceof Preformatted => '<div class="aom-pre">' . str_replace("<br>\n", "\n", $this->inline($node->children)) . '</div>',
			$node instanceof Footer => '<footer class="aom-footer">' . $this->content($node->children) . '</footer>',
			$node instanceof HorizontalRule => '<hr>',
			$node instanceof ListBlock => $this->list($node),
			$node instanceof FieldList => $this->fieldList($node),
			$node instanceof Table => $this->table($node),
			$node instanceof WidgetNode => $this->widget($node),
			default => $this->unsupported($node),
		};
	}

	private function paragraph(Paragraph $node): string {
		$html = $this->inline($node->children);
		return $html === '' ? '' : "<p>{$html}</p>";
	}

	private function unsupported(Node $node): string {
		$this->context->logger->warning('Cannot render {class} as HTML', ['class' => $node::class]);
		return $node instanceof Container ? implode("\n", $this->blocks($node->children)) : '';
	}

	private function widget(WidgetNode $node): string {
		$renderer = ($this->native)($node->widget);
		if ($renderer === null) {
			return $this->unsupported($node);
		}
		return $renderer->render($node, $this->context, new CallbackContentRenderer(
			fn (array $nodes): string => $this->inline($nodes),
			fn (array $nodes): string => implode("\n", $this->blocks($nodes)),
		));
	}

	private function list(ListBlock $list): string {
		$open = $list->ordered
			? '<ol' . ($list->start !== 1 ? " start=\"{$list->start}\"" : '') . '>'
			: '<ul>';
		$lines = [$open];
		foreach ($list->items as $item) {
			$lines []= '<li>' . $this->icon($item) . $this->content($item->children) . '</li>';
		}
		$lines []= $list->ordered ? '</ol>' : '</ul>';
		return implode("\n", $lines);
	}

	private function icon(ListItem $item): string {
		return isset($item->icon) ? $this->inlineNode($item->icon) . ' ' : '';
	}

	private function fieldList(FieldList $list): string {
		// A horizontal list has no column layout, so its values are never numeric-aligned
		$numeric = count($list->fields) > 0 && !$list->horizontal;
		foreach ($list->fields as $field) {
			foreach ($field->values as $value) {
				$numeric = $numeric && TextContent::isNumeric(...$value->children);
			}
		}
		$lines = ['<dl class="aom-fields' . ($numeric ? ' aom-numeric' : '') . ($list->ddFirst ? ' aom-dd-first' : '') . ($list->horizontal ? ' aom-flow' : '')
			. ($list->colon || $list->ddFirst ? '' : ' aom-no-colon') . '">'];
		foreach ($list->fields as $field) {
			$line = '<dt>' . $this->inline($field->name) . '</dt>';
			foreach ($field->values as $value) {
				$unit = isset($value->unit) ? ' <span class="aom-unit">' . Html::escape($value->unit) . '</span>' : '';
				$note = $value->note === [] ? '' : ' <i class="aom-note">' . $this->inline($value->note) . '</i>';
				$line .= '<dd' . ($value->emphasised ? '' : ' class="aom-plain"') . '>' . $this->inline($value->children) . "{$unit}{$note}</dd>";
			}
			$lines []= $line;
		}
		$lines []= '</dl>';
		return implode("\n", $lines);
	}

	private function table(Table $table): string {
		$head = [];
		$body = [];
		$inHead = true;
		foreach ($table->rows as $r => $row) {
			$inHead = $inHead && $row->isHeader();
			$cells = '';
			foreach ($row->cells as $c => $cell) {
				$cells .= $this->cell($cell, $table->alignmentOf($r, $c));
			}
			if ($inHead) {
				$head []= "<tr>{$cells}</tr>";
			} else {
				$body []= "<tr>{$cells}</tr>";
			}
		}
		$lines = ['<table class="aom-table' . ($table->border ? ' aom-border' : '')
			. ($table->spacing === 0 ? '' : " aom-spacing-{$table->spacing}") . '">'];
		if (count($head) > 0) {
			array_push($lines, '<thead>', ...$head);
			$lines []= '</thead>';
		}
		if (count($body) > 0) {
			array_push($lines, '<tbody>', ...$body);
			$lines []= '</tbody>';
		}
		$lines []= '</table>';
		return implode("\n", $lines);
	}

	private function cell(TableCell $cell, Align $align): string {
		$tag = $cell->header ? 'th' : 'td';
		$attributes = match ($align) {
			Align::Left => '',
			Align::Right => ' class="aom-right"',
			Align::Center => ' class="aom-center"',
		};
		if ($cell->colspan > 1) {
			$attributes .= " colspan=\"{$cell->colspan}\"";
		}
		return "<{$tag}{$attributes}>" . $this->content($cell->children) . "</{$tag}>";
	}

	/** @param list<Node> $nodes */
	private function inline(array $nodes): string {
		$result = '';
		foreach ($nodes as $node) {
			$result .= $this->inlineNode($node);
		}
		return $result;
	}

	private function inlineNode(Node $node): string {
		$links = $this->context->links;
		$children = fn (Container $node, string $default=''): string => count($node->children) > 0
			? $this->inline($node->children)
			: Html::escape($default);
		return match (true) {
			$node instanceof Text => Html::escape($node->text),
			$node instanceof LineBreak => "<br>\n",
			$node instanceof Fragment => $this->inline($node->children),
			$node instanceof Style => $this->style($node),
			$node instanceof Color => '<span class="aom-color" style="color:' . Html::escape($node->hex) . '">'
				. $this->inline($node->children) . '</span>',
			$node instanceof ItemLink => self::link(
				'aom-item',
				$links->itemUrl($node->lowId, $node->highId, $node->ql),
				$this->itemContent($node, $children($node, "QL {$node->ql}"))
			),
			$node instanceof NanoLink => self::link('aom-nano', $links->nanoUrl($node->id), $children($node)),
			$node instanceof SkillLink => '<span class="aom-skill" data-skill="' . $node->id . '">' . $children($node) . '</span>',
			$node instanceof CharLink => '<span class="aom-char" data-char="' . Html::escape($node->name) . '">'
				. $children($node, $node->name) . '</span>',
			$node instanceof CommandLink && $node->unavailable => $this->style(Unavailable::of($this->commandText($node))),
			$node instanceof CommandLink => $this->command($node),
			$node instanceof ClientCommandLink => '<span class="aom-client" data-cmd="' . Html::escape($node->command) . '">'
				. $children($node, $node->command) . '</span>',
			$node instanceof WaypointLink => "<span class=\"aom-waypoint\" data-x=\"{$node->x}\" data-y=\"{$node->y}\" data-pf=\"{$node->playfield}\">"
				. $children($node, "{$node->x}x{$node->y}") . '</span>',
			$node instanceof UrlLink => self::link('aom-url', $node->href, $children($node, $node->href)),
			$node instanceof PopupLink => '<a class="aom-popup" href="#aom-' . Html::escape($node->window) . '">'
				. $this->inline($node->children) . '</a>',
			$node instanceof Icon => $this->itemIcon($node->id, ''),
			$node instanceof Image => $this->image($node),
			$node instanceof Placeholder => Html::escape($this->placeholder($node->name)),
			// An empty alt is decoration, like <img alt="">: screen readers skip it
			$node instanceof Emoji => '<span class="aom-emoji" ' . ($node->alt === '' ? 'aria-hidden="true"' : 'role="img" aria-label="' . Html::escape($node->alt) . '"') . '>'
				. Html::escape($node->emoji) . '</span>',
			$node instanceof WidgetNode => $this->widget($node),
			default => $this->unsupportedInline($node),
		};
	}

	/**
	 * The content of an item link: its icon (if there is an icon URL), the name, or both
	 *
	 * Without the name, the icon has the name as alt text and tooltip.
	 */
	private function itemContent(ItemLink $node, string $name): string {
		if ($node->icon === null || $node->show === ItemShow::Text || $this->context->links->iconUrl($node->icon) === null) {
			return $name;
		}
		if ($node->show === ItemShow::Icon) {
			$text = count($node->children) > 0 ? TextContent::of(...$node->children) : "QL {$node->ql}";
			return $this->itemIcon($node->icon, $text);
		}
		return $this->itemIcon($node->icon, '') . " {$name}";
	}

	/** An item icon as <img>; nothing if there is no URL for it */
	private function itemIcon(int $id, string $text): string {
		$url = $this->context->links->iconUrl($id);
		if ($url === null) {
			return '';
		}
		$title = $text === '' ? '' : ' title="' . Html::escape($text) . '"';
		return '<img class="aom-icon" src="' . Html::escape($url) . '" alt="' . Html::escape($text) . "\"{$title}>";
	}

	private function style(Style $node): string {
		$inner = $this->inline($node->children);
		return match ($node->style) {
			StyleName::Strong => "<strong class=\"aom-strong\">{$inner}</strong>",
			StyleName::Code => "<strong class=\"aom-code\">{$inner}</strong>",
			StyleName::Selected => "<strong class=\"aom-selected\">{$inner}</strong>",
			StyleName::Match => "<mark class=\"aom-match\">{$inner}</mark>",
			StyleName::Syntax => '<code class="aom-syntax">'
				. Html::escape($this->placeholder(PlaceholderProvider::SYMBOL)) . "{$inner}</code>",
			StyleName::Kbd => "<kbd class=\"aom-kbd\">{$inner}</kbd>",
			StyleName::Italic => "<i>{$inner}</i>",
			StyleName::Underline => "<u>{$inner}</u>",
			default => "<span class=\"aom-{$node->style->value}\">{$inner}</span>",
		};
	}

	/**
	 * A bot command; data-cmd is the command as the web UI sends it, an item in it as an
	 * AOML item link, the way the game client sends a dragged item
	 */
	private function command(CommandLink $node): string {
		$via = $node->via === CommandChannel::Tell ? '' : " data-via=\"{$node->via->value}\"";
		$command = '';
		foreach ($node->command as $part) {
			$command .= $part instanceof ItemLink
				? "<a href=\"itemref://{$part->lowId}/{$part->highId}/{$part->ql}\">" . htmlspecialchars(CommandLink::itemName($part), \ENT_NOQUOTES | \ENT_HTML5, 'UTF-8') . '</a>'
				: $part->text;
		}
		return '<a class="aom-cmd" data-cmd="' . Html::escape($command) . "\"{$via}>" . Html::escape($this->commandText($node)) . '</a>';
	}

	/** The link text of a command */
	private function commandText(CommandLink $node): string {
		return CommandText::label($node, $this->placeholder(...));
	}

	/**
	 * A web image as <img>, loaded only when seen and without telling its host the page;
	 * a game image as a placeholder for the page's script, its alt text like an emoji's
	 */
	private function image(Image $image): string {
		if ($image->isWeb()) {
			return '<img class="aom-web-image" src="' . Html::escape($image->id) . '" alt="' . Html::escape($image->label())
				. '" loading="lazy" referrerpolicy="no-referrer">';
		}
		$alt = ($image->alt ?? '') === '' ? '' : ' role="img" aria-label="' . Html::escape($image->alt ?? '') . '"';
		return '<span class="aom-image" data-src="' . Html::escape($image->src()) . '"' . $alt . '></span>';
	}

	private static function link(string $class, ?string $url, string $text): string {
		if ($url === null) {
			return "<span class=\"{$class}\">{$text}</span>";
		}
		return "<a class=\"{$class}\" href=\"" . Html::escape($url) . "\">{$text}</a>";
	}

	private function placeholder(string $name): string {
		$value = $this->context->placeholders->get($name);
		if ($value === null) {
			$this->context->logger->warning('No value for the placeholder "{name}"', ['name' => $name]);
		}
		return $value ?? '';
	}

	private function unsupportedInline(Node $node): string {
		$this->context->logger->warning('Cannot render {class} as HTML', ['class' => $node::class]);
		return $node instanceof Container ? $this->inline($node->children) : '';
	}
}
