# AOMarkup – notes for Claude

AOMarkup (`nadybot/aomarkup`, namespace `AO\Markup`, AGPL-3.0-or-later) is a bot-agnostic
library: it parses **AoXML** into a document tree and exports it to AOML (official client),
lepanel (Lost Eden), ANSI, plain text, HTML and Discord. Its first consumer is Nadybot
(`~/bot/Nadybot`), which today converts its BBML with regexes in five places
(`Core/Text.php`, `Core/Blob.php`, `CONSOLE/ConsoleCommandReply.php`,
`WEBSERVER_MODULE/WebChatConverter.php`, `DISCORD/DiscordController.php`).
Sister package: `nadybot/aolib` (namespace `AO\`, the chat client).

Read first: `docs/AoXML.md`, `docs/Architecture.md`, `tests/Samples/README.md`, `docs/Builder.md`
(building documents in code), `docs/Nadybot.md` (how Nadybot will use the library),
`docs/LePanel.md` (Lost Eden).

## Ground rules (decided)
- The document tree is the contract; AoXML is only its text form. The library knows
  nothing about a specific bot; bot-specific things come in through `RenderContext`
  (Theme, PlaceholderProvider, LinkResolver, PSR-3 logger).
- AoXML is our own format, tailored to our needs (e.g. pagination hints: `<pagebreak>`,
  `<keep>`, `<repeat>`), not a copy of any target format.
- Strict closing: `</green>` instead of `<end>`; `<tr>`, `<td>`, `<th>`, `<li>` are always closed.
  Only known void tags may omit the slash.
- No `<tab>`, no `<black>` padding, no layout with spaces in AoXML. Use `<section>`, `<dl>`,
  `<table>`, `<ul>`/`<ol>`, `<indent>`. Leading whitespace in the source is not significant.
  The exception is `<pre>` (node `Preformatted`, `docs/AoXML.md` §2.3): text that is already laid
  out (imported BBML, other bots' popups) with every space, line break and `<black>` kept. It is
  not a layout tool for new content.
- Alignment: `<center>` and `<right>`; `BbmlImporter` reads `<div align=right|center>`.
- A window rendered by someone else (another bot) is literal: `<window literal="true">`, no title,
  no window colour added, never split by the `Paginator`. `new BbmlImporter(literal: true)` makes
  every window it creates literal, with its content as one `<pre>`; the flag is per window.
- Game objects are semantic elements (`<item>`, `<nano>`, `<skill>`, `<char>`, `<waypoint>`,
  `<cmd>`, `<client>`, `<url>`). AoXML has no `<a>`.
- Emphasis is `<strong>`, not `<highlight>` (the theme colour is still called highlight).
  `<code>` (Markdown's code) looks exactly like `<strong>` everywhere.
- `<header>`/`<header2>`/`<header3>` are colour styles only (the theme's header colours, or for
  `header3` the Strong colour from a theme that gives it none), like `<neutral>`;
  structure is `<h1>`, `<h2>`, `<h3>`, `<section title>`, `<window title>`. An `<h2>` is a heading
  shown in the header2 colour, so a line that is only `<header2>…<end>` imports as `<h2>`
  (same for h1).
- A `<section>`'s title is a heading of its nesting level: an `<h2>` at the top, an `<h3>` in a
  section in a section — the deepest; a section in that (and `<h4>`+ headings) warns and shows
  as `<h3>`. The leading heading is the title if it is a heading of exactly the section's own
  level; `title="T"` is the equivalent if the title is only text. Both together are a semantic
  error (attribute wins, warning). `B::section(title: $inline)` is the title line's *content*,
  never an `<h3>` builder; a heading among the content is a heading of its own. `B::document()`
  re-derives every section title's level from its nesting (`AO\Markup\Transform\Sections`).
  `indent="false"` / `B::section()->indent(false)` opts the section out of its own indent
  level; a section in it still indents its own one.
- Attribute values are always plain text; placeholders only exist as elements in content.
  Bot commands through a channel use `<cmd via="priv|org">`.
- `<cmd>`: the content is the command, text and `<item>`s (an item is dragged into the chat,
  never typed); `label` is the link text, plain text. In game links the command text is escaped
  like typed text (a link sends its href exactly as written), an item stays an item link.
- Windows are defined at the top level (`<window id title>`) and opened with
  `<popup window="id">link text</popup>` from the message only. No nesting, no window names.
  In the tree they are `Document::$windows`, like the format Nadybot sends to its web client.
- BBML (Budabot markup: `<highlight>`, `<end>`, `<tab>`, …) is not AOML. Funcom AOML is a
  subset of BBML; both are read by `BbmlImporter`, not by `AoXmlParser`. Colours are never
  guessed back into semantic styles.
- Export targets for the game: `AomlExporter` (colours resolved; client and foreign relays such as
  GrcV2) and `BbmlExporter` (named styles kept, placeholders resolved; relays to bots that
  apply their own theme, e.g. NadyNative to older Nadybots).
- Relays never carry lepanel markup.
- Importers never produce widgets, and never guess structure: `BbmlImporter` translates literally
  but cleanly (`docs/AoXML.md` §6); each sample's `expected-import.aoxml` is its spec. Guessing is
  only allowed as an explicit option (`detectTables`, `detectLists`, §6.1/§6.2, spec:
  `expected-detected.aoxml`); with them, samples without tables or lists must still give
  `expected-import.aoxml`.
- Importing BBML loses nothing visible (`Fidelity::Exact`, default): Nadybot's old `Blob` output is
  the reference. Per container, structure is used only if its AOML looks exactly like the lines,
  then structure with heading lines kept as styled lines, otherwise one `<pre>`.
  `Fidelity::Structured` is the old lossy import (spec: `expected-structured.aoxml`), to see how
  far structure goes.
- Closing notes of a window (credits, legends, sources) are `<footer>`, never a guessed
  "last paragraph".
- `<choice command>` with `<option value selected?>` is a widget (fallback: list with `[select]`
  links; native: HTML `<select>`, Discord select menu). `<match>`/`<selected>` stay inline styles.
- `<pagebreak/>` is a possible break, never a forced one: if a window has any, pages end only
  there, and only where needed (`docs/AoXML.md` §2.2).
- Boolean attributes: `<table border>` is allowed as input; canonical form is `border="true"`.
- Table alignment: `<th align>` is the default for its column, `<td align>` overrides it.
  No `columns` attribute. Details in `docs/AoXML.md` §2.1.
- AOML/BBML exporters pad numeric cells and field values (only digits, `.`, `,`) with black `0`s
  (8 px, like every digit), the rest with spaces; detected when rendering, not marked in AoXML.
- The list bullet is an exporter option (`-` for AOML, `•` for ANSI/plain text).
- The slider bar uses the narrowest of `|` and `l` in the target metric: `l` in the AO font
  (4 px, looks much better than `|`), `|` in monospace.
- A command that is not available in the current state (`[ON]` when already on) is
  `<cmd unavailable="true" label="[ON]"/>` (command optional): no link, rendered like `<black>`
  (invisible, keeps its width). `BbmlImporter` recognises it as a black run of exactly one
  bracketed label (`<black>[ON]<end>`); other black text is padding, kept as `<black>` in a
  `<pre>` (dropped by `Fidelity::Structured`).
- Items: `<item id="low/high" ql="…">` (or `id="low"` if low = high). No `ref` short form;
  AoXML is mostly generated by code, so explicit beats short.
- **No exceptions in renderers:** even one-off things like the agg/def bar are widgets.
  A widget is one class with constructor parameters as attributes and a mandatory
  `fallback()` that returns core nodes only; native renderers per exporter are optional.
- The `expected.*` files in `tests/Samples` are the specification. Change them first,
  then make the code follow.
- PHP `>=8.3` (Nadybot will move to 8.3 as well), no I/O, errors as PSR-3 warnings instead of exceptions.
- Exporters return UTF-8. The game client shows Latin-1 only; converting is the job of the
  transport (e.g. aolib), not of the markup. Only layout cares: `TextMetric::canDisplay()` lets
  widgets avoid characters a target cannot show (the slider uses `|` instead of `│` in AOML).
- Text is aligned in popups only; the chat font (a different size) is not measured.

## Status
- Built: AoXML parser and serializer, the builder (`AO\Markup\Build`, `docs/Builder.md`, with
  `B::format()`/`B::aoxml()` for AoXML with `{name}` slots; documents are content and merge,
  `B::prepend()`/`B::append()` put inline content on the first/last line, `B::tint()` gives
  the body a default text colour), widgets
  (slider, choice, unavailable, param, datetime/date/time, duration), placeholder resolver,
  widget expander, paginator (also by Discord's limits), exporters for AOML, BBML, ANSI, plain
  text, HTML and Discord, `BbmlImporter` (exact by default with `<pre>`, literal windows for
  other bots' popups, optional table and list detection), `MarkdownImporter` (AI answers,
  `docs/AoXML.md` §7, spec: `tests/Import/Markdown`), font metric
  (measured, `docs/FontCalibration.md`).
- Not built, on purpose for now: `LePanelExporter` (waits for Lost Eden), a stub that still
  throws `NotImplementedException`.
- Next: integrating the library into Nadybot (`docs/Nadybot.md`). README and the first release
  only after that, when the interface has proven itself.
- Open: a `<cmd>` with its own link text
  shows no command outside the game (accepted for now).

## Open questions
- lepanel: the Lost Eden developers described their tags on 2026-11-27 (`docs/LePanel.md`).
  There are no tables and no inline formatting (bold, colours, links in text) yet; the
  `expected.lepanel` files predate this and must be rewritten with the real tags before
  `LePanelExporter` is built. Open questions for them are listed in `docs/LePanel.md`.

## Conventions
- Code, comments, docs and commit messages in English.
- Never add a `Co-Authored-By` trailer to commit messages.
- Checks: `composer tests` (PHPUnit, PHPStan level 8, phpcs, mago if installed);
  style via `vendor/bin/php-cs-fixer.phar fix`.
- `bin/show-sample <sample> [ansi|txt|aoml|bbml|lepanel|html|discord.json|aoxml|legacy]` shows a sample.
- `bin/font-calibration` prints test popups to measure the client font (`docs/FontCalibration.md`).
