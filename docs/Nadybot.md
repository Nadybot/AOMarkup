# Using AOMarkup in Nadybot (draft)

How Nadybot is going to use the library. The library side is built, with the names of
`docs/Builder.md`; the Nadybot side is not: the `Markup` service and the changed signatures
below do not exist yet.

## Today
```
module ──BBML string──► CmdContext::reply()
           │               └─► CommandReply (tell, priv, org, console, Discord, web, …)
           │                      └─► Nadybot::sendTell(): Blob::render() pages, formats colours
           │                             ├─► aolib (AOML, Latin-1)
           │                             └─► MessageHub::handle(RoutableMessage(string))
           │                                    └─► relays, Discord, web, console: regexes
Text::makeBlob() already splits into pages of max_blob_size, before anyone knows where the
message goes (so Discord gets AO pages, too)
```

The numbers: `->reply()` 1615 times in 160 files, `makeBlob` 452 times in 137 files,
`makeChatcmd` 495 times, `<highlight>` 2163 times, `<tab>` 1201 times. Five places convert BBML
with regexes (`CLAUDE.md`). (User input is HTML-escaped by the game client, so markup in it is
not a real risk; escaping in AoXML is about correct documents, e.g. a `<` in item names.)

## Idea: a Document travels, a string is only made at the end
```
module ──string|Document|Content──► CmdContext::reply()
           └─► CommandReply ─► sink of the channel:
                 game (tell/priv/org)  AomlExporter + Paginator (max_blob_size) ─► aolib
                 console               AnsiExporter (whole output in the theme's windowColor)
                 Discord               DiscordExporter (pages by Discord's limits)
                 web UI                NadyUiExporter (AOMsg)
                 relay NadyNative      BbmlExporter (BBML; peers apply their own theme)
                 relay AOMarkup bots   AoXML (lossless, AoXmlSerializer)
                 relay GrcV2           AomlExporter
```

- Three kinds of message travel; a `list` of them is several messages, one per element:
  - a BBML `string` — today's form, for old code,
  - a `Document` (`B::document(…)`, `$window->asDocument()`),
  - `Content`: any node or builder, e.g. the `FormatBuilder` that `B::format()` returns.
- Nothing is decided at `reply()`: the type travels to the sink. A string is imported there
  with `BbmlImporter` (optionally with `detectTables`/`detectLists` for targets like the web
  UI), `Content` is built and wrapped there with `B::document()` (inline content forms one
  paragraph, the windows of `$window->link()`s are collected). So step 1 changes no module at
  all, and the five regex converters go away. The import loses nothing visible
  (`Fidelity::Exact`, `docs/AoXML.md` §6), so a BBML string looks in the game as it did with
  `Blob`.
- Messages that other bots rendered (relays, chat from the game) are imported with
  `new BbmlImporter(literal: true)`: their popups become literal windows, which are not
  decorated or split again (`docs/AoXML.md` §4). The flag is per window, so such a message can
  be combined with the bot's own content.
- AoXML text is never sent as a string (a string is BBML): AoXML travels as content, through
  `B::format()` and `B::aoxml()`, or as a whole text through `Markup::parse()`.
- A `WindowBuilder` is not `Content`: a window only reaches a document through
  `$window->link()` or `$window->asDocument()`.
- Pagination moves from the module to the sink: every target splits by its own limits.
- `RoutableMessage` carries the `Document`; `getData(): string` stays for old code (BBML).

## Nadybot side: one service
```php
final class Markup {           // Nadybot\Core\Markup, an injectable instance
	/** One message: a string is BBML and imported, Content is built and wrapped */
	public function document(string|Document|Content $message): Document;
	public function parse(string $aoxml): Document;               // AoXML
	/** @return list<string> */
	public function aoml(string|Document|Content $message): array;   // pages for the game
	/** @return list<string> */
	public function bbml(string|Document|Content $message): array;
	public function ansi(string|Document|Content $message): string;
	public function html(string|Document|Content $message): string;
	/** @return list<array<string,mixed>> */
	public function discord(string|Document|Content $message): array;
}
```

It builds the `RenderContext` from Nadybot's settings and config: a `Theme` from the
`default_*_color` settings, the placeholders `myname`, `myguild`, `symbol`, a `LinkResolver`
from the item database setting, and the logger; and a `WidgetRegistry` that modules can add
their own widgets to.

## Module side: how to reply
Modules build documents with the library's builder (`docs/Builder.md`):

```php
$window = B::window("Banlist ({$count})");
foreach ($banlist as $ban) {
	$window->add(B::section($ban->name)->add(
		B::dl()->addField('By', $ban->admin)->addField('Reason', $ban->reason ?: null)
	));
}
$context->reply($window->asDocument());
```

For one-liners, `B::format()` with named `{slots}` is decided (`docs/Builder.md`): arguments
are content and are never parsed, so there is nothing to escape.

```php
$context->reply(B::format('No one matching <strong>{search}</strong> is banned.', search: $search));
```

The same exists for blocks as `B::aoxml($format, ...$args)`. BBML strings work exactly as
today, so existing code needs no change.

## Migration
1. Sinks first, and the whole chain to them: `reply()`, `sendTell()`, `sendPrivate()`,
   `sendGuild()` and `RoutableMessage` take
   `string|Document|Content|list<string|Document|Content>` (each list element is one
   message); strings are BBML and are imported at the sink. No module changes; output should
   look the same (the samples show where it does not). This replaces the five regex
   converters.
2. `Text::makeBlob()` etc. keep working for old code, but return BBML strings; new code uses
   the API above, module by module, starting with the ones that have tables.
3. Relays: AoXML between bots that both have AOMarkup (lossless), BBML/AOML for the others.

## Decided
- Signatures take `string|Document|Content|list<string|Document|Content>`; a string is BBML
  and is imported at the sink, `Content` is built and wrapped there with `B::document()`, a
  `list` is several messages. It is a transition, BBML strings go away.
- One-liners use `B::format()` with named `{slots}` (`docs/Builder.md`); the
  AoXML-with-escaped-arguments variant from earlier drafts of this document is obsolete.
- The web UI gets a converter to its `AOMsg` format (a `NadyUiExporter`); NadyUI may render
  AoXML itself later.
- Modules no longer decide page breaks: only `<pagebreak/>` hints; `makeBlob()`'s
  `$permanentHeader` becomes `<repeat>` or the header row of a table.
