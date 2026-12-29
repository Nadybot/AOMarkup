# AOMarkup – Architecture

```
            ┌──────────────┐
 AoXML ────►│ AoXmlParser  │──┐
            └──────────────┘  │
            ┌──────────────┐  │     ┌──────────┐    ┌──────────────┐    ┌───────────┐
 BBML ─────►│ BbmlImporter │──┼────►│ Document │───►│ Transformers │───►│ Exporters │──► string
            │ (+ AOML)     │  │     │  (AST)   │    │ (AST → AST)  │    └───────────┘
            └──────────────┘  │     └──────────┘    └──────────────┘
            ┌──────────────┐  │          ▲
 Markdown ─►│ Markdown-    │──┘          │
            │ Importer     │        Builder API
            └──────────────┘
```

The document tree is the contract. AoXML is just its text form; in code, documents are
built with the builder (`AO\Markup\Build`, `docs/Builder.md`). Nothing in this
library knows about a specific bot: everything bot-specific comes in through the
`RenderContext`.

## Document
`Document` = the message body (a `Fragment`) + its windows (`array<string,Window>`).
Popups in the body are `PopupLink` nodes that reference a window by id. Windows never
contain `PopupLink`s: there is no nesting.

## Nodes (`AO\Markup\Node`)
Every node is an immutable value object. There are three kinds:

- **Block nodes**: `Paragraph`, `Section`, `FieldList`/`Field`/`FieldValue`, `Table`/`TableRow`/`TableCell`,
  `ListBlock`/`ListItem`, `Indent`, `Heading`, `Center`, `HorizontalRule`, `PageBreak`, `Footer`,
  `Keep`, `Repeat`
- **Inline nodes**: `Text`, `LineBreak`, `Style`, `Color`, `Image`, `Placeholder`,
  links (`ItemLink`, `NanoLink`, `SkillLink`, `CharLink`, `CommandLink`, `ClientCommandLink`,
  `WaypointLink`, `UrlLink`, `PopupLink`)
- **Widget nodes**: `WidgetNode`, which wraps a `Widget` instance plus its children

Block containers (the body, `Window`, `Section`, `ListItem`, `TableCell`, `Indent`,
`Center`, `Keep`, `Repeat`) contain block nodes only: inline content in them is always
wrapped in a `Paragraph`. `Field::$name`, `FieldValue` (and its `$note`), `Heading`, `Footer` and all inline nodes contain inline nodes only.
A window's `Footer` is always its last child.

## Importers (`AO\Markup\Import`)
`Importer::import(string): Document`. Importers never produce widgets: guessing a
slider from `|||` text is exactly the heuristic we want to get rid of.

## Transformers (`AO\Markup\Transform`)
Pure `Document → Document` steps, combined per exporter:

| Transformer | Purpose |
|---|---|
| `PlaceholderResolver` | Replaces `<myname/>`, `<symbol/>`, … with text |
| `WidgetExpander` | Replaces widgets without a native renderer by their `fallback()` |
| `Paginator` | Splits a document into several complete messages, measured by rendering in the target format; ends pages only where needed, and only at `<pagebreak/>`s if there are any (`docs/AoXML.md` §2.2). Parts of a split table or field list (`Table::part()`, `FieldList::part()`) are measured on the whole, so columns line up on every page. |

A transformer can give a `Style` node its own per-instance colour with
`Style::withColor()` (`#RRGGBB`, e.g. a tint of the enclosing colour, built with
`Color::mix()`; anything else is ignored), read back with `Style::color()`: the
colour-resolving exporters (game/ANSI/text) use it instead of the theme colour,
while AoXML serialization drops it again.

## Exporters (`AO\Markup\Export`)
`Exporter::export(Document, RenderContext): string`.

| Exporter | Target |
|---|---|
| `AomlExporter` | AOML for the official (Funcom) client; tables and fields are aligned with spaces using `AoFontMetric`; `emoji: true` for clients that show emojis (Lost Eden), otherwise `<emoji>` shows its `alt` text |
| `BbmlExporter` | BBML for relays: like AOML, but named styles stay (`<highlight>…<end>`) so the receiver applies its theme |
| `LePanelExporter` | `lepanel://v1/` panels for Lost Eden (not built yet; tags in `docs/LePanel.md`) |
| `AnsiExporter` | Terminals: opt. 24-bit colours and black background on/off, OSC 8 hyperlinks, monospace tables; the whole output is coloured with the theme's `windowColor()`. Window layout for consoles (all off by default): `windowSeparator` (the empty line before the windows without the black background), `windowIndent` (prefix of every window line), `windowDivider` (a line between windows) |
| `PlainExporter` | Plain UTF-8 text, monospace tables |
| `HtmlExporter` | Semantic HTML with `aom-*` CSS classes |
| `DiscordExporter` | JSON for a Discord message: content + one embed per window. `<h1>` and a line that is only `<header>` become `##`, `<h2>`, section titles (outside embed fields) and a line that is only `<header2>` become `###` (also in `<pre>`; the embed title is the top level); Empty lines directly before and after a heading are dropped (Discord spaces headings itself; not in code blocks). `headings: false` makes them bold lines, with the empty lines as before. A message that is only a popup link has no content; a one-line message ending in a link whose text is the window title (a routed `[Org] Nady: [title]`) drops that link |
| `AoXmlSerializer` | Canonical AoXML |

## Widgets
A widget is one class:

```php
#[AsWidget('slider')]
final class Slider implements Widget {
	public function __construct(
		public readonly float $pos,
		public readonly float $min = 0,
		public readonly float $max = 100,
		public readonly ?string $left = null,
		public readonly ?string $right = null,
		public readonly ?string $marker = null,
	) {}

	public function fallback(ExpansionContext $ctx, Node ...$children): Node {
		// return core nodes only
	}
}
```

- **Parsing** is generic: the `WidgetRegistry` maps the element name to the class and
  hydrates the constructor parameters from the attributes (types, required, defaults).
  `#[AsWidget('name', void: …, block: …)]` says whether the widget has content and whether
  it stands on its own like a paragraph (`<slider>`) or flows within a line (`<unavailable/>`).
- **Serialising** is generic as well.
- **`fallback()` is mandatory** and returns core nodes only. With it, every widget works in
  every exporter right away. The `ExpansionContext` provides the target's `TextMetric`, so a
  fallback can align things (e.g. the slider marker).
- **Native renderers are optional**: `NativeRenderer` implementations registered on an
  exporter, e.g. HTML `<meter>` for the slider or lepanel `<choice>` + `<button>` for a choice.
  `render()` gets a `ContentRenderer` that renders the widget's children (`inline()`, `blocks()`)
  in the exporter's format, so links and styles inside a widget come out as everywhere else.
- Bots can register their own widgets without a library release.

## RenderContext
Everything bot-specific:

| Part | Purpose |
|---|---|
| `Theme` | Maps style names (`strong`, `header`, `clan`, …) to colours |
| `PlaceholderProvider` | Values for `myname`, `symbol`, `myguild`, `var` |
| `LinkResolver` | URLs for items, nanos and item icons (`iconUrl()`, null: no icons) outside the game; `TemplateLinkResolver` has a template for each, the icon one (`{icon}`) is null by default |
| `LoggerInterface` | Warnings |
| `TimeFormatter` | Time zone and formats for `<datetime>`, `<date>`, `<time>`, `<duration>` (`DefaultTimeFormatter`: UTC, durations like Nadybot) |

## Metrics (`AO\Markup\Metric`)
`TextMetric::width(string): int` and `spaceWidth(): int`.
`AoFontMetric` measures pixels in the default AO font; `MonospaceMetric` measures
terminal cells (`mb_strwidth`).
