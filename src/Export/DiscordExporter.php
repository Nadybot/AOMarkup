<?php declare(strict_types=1);

namespace AO\Markup\Export;

use function Safe\json_encode;

use AO\Markup\Context\RenderContext;
use AO\Markup\Document;
use AO\Markup\Export\Discord\{ChoiceRenderer, DiscordRenderer, Limits, SliderRenderer, TimestampRenderer};
use AO\Markup\Metric\{MonospaceMetric, TextMetric};
use AO\Markup\Transform\{Paginator, PlaceholderResolver, WebImageResolver, WidgetExpander};
use AO\Markup\Widget\Builtin\{Date, Datetime, Time};
use AO\Markup\Widget\Widget;

/**
 * JSON of the Discord messages for a document: a list of messages with content, embeds, components
 *
 * Every window is an embed. Messages beyond Discord's limits are split like a paginated
 * window (Limits); field values that are too long continue in further fields.
 * <slider> becomes a code block, <choice> a select menu, <datetime>, <date> and <time>
 * Discord timestamps in the reader's time zone (<t:…:f>, :d, :t), except where Discord
 * does not show them (code blocks, the embed footer); more native renderers can be
 * added with addNativeRenderer().
 */
final class DiscordExporter extends BaseExporter {
	/** @param bool $headings Markdown headings (## for h1, ### for h2 and section titles) instead of bold lines */
	public function __construct(
		private Paginator $paginator=new Paginator(),
		private bool $headings=true,
	) {
		$this->addNativeRenderer(new SliderRenderer());
		$this->addNativeRenderer(new ChoiceRenderer());
		$this->addNativeRenderer(new TimestampRenderer(Datetime::class));
		$this->addNativeRenderer(new TimestampRenderer(Date::class));
		$this->addNativeRenderer(new TimestampRenderer(Time::class));
	}

	public function export(Document $document, RenderContext $context): string {
		return json_encode(
			$this->toMessages($document, $context),
			\JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE
		);
	}

	/**
	 * The messages as arrays, ready for json_encode() or a Discord library
	 *
	 * @return list<array<string,mixed>>
	 */
	public function toMessages(Document $document, RenderContext $context): array {
		$pages = $this->paginator->paginateWith(
			$document,
			$context,
			fn (Document $page, RenderContext $quiet): int => strlen(json_encode($this->message($page, $quiet))),
			fn (Document $page, RenderContext $quiet): bool => Limits::fits($this->message($page, $quiet)),
		);
		return array_map(fn (Document $page): array => $this->message($page, $context), $pages);
	}

	public function getMetric(): TextMetric {
		return new MonospaceMetric();
	}

	public function getFormat(): string {
		return 'discord';
	}

	/** @return array<string,mixed> */
	private function message(Document $document, RenderContext $context): array {
		$document = (new PlaceholderResolver())->transform($document, $context);
		$document = (new WidgetExpander($this->getMetric(), $this->getNativeWidgets()))->transform($document, $context);
		$document = (new WebImageResolver())->transform($document, $context);
		return (new DiscordRenderer($context, fn (Widget $widget): ?NativeRenderer => $this->getNativeRenderer($widget), $this->headings))
			->render($document);
	}
}
