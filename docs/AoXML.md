# AoXML – Language Reference (draft)

AoXML is the canonical source markup of AOMarkup. It is XML-shaped, strict about
nesting and closing, and describes **meaning**, not presentation. Every exporter
(AOML, lepanel, ANSI, plain text, HTML, Discord) decides on its own how to show it.

Status: **draft**. Everything in here is up for discussion until the first release.

## 1. General rules

### 1.1 Syntax
- Elements must be closed: `<green>…</green>`, `<tr>…</tr>`, `<li>…</li>`.
  Nothing is closed implicitly.
- Void elements are written as `<slider … />`. Known void elements
  (`<br>`, `<hr>`, `<pagebreak>`, `<img>`, `<icon>`, `<myname>`, `<myguild>`, `<symbol>`, `<var>`)
  may omit the slash. Any other element may be written self-closing when it is empty.
- Comments (`<!-- … -->`) are dropped.
- Attribute values are quoted with `"` or `'`. Boolean attributes may be written without a
  value: `<table border>` is the same as `<table border="true">`. `"true"` and `"false"`
  are the canonical values; the serializer always writes them. An unquoted value
  (`border=true`) is accepted with a warning.
- `<`, `>` and `&` in text are written as `&lt;`, `&gt;` and `&amp;`. A bare `&` that
  does not start an entity is accepted as text, with a warning.
- Unknown elements are kept as text and logged as a warning; the parser never throws
  on bad input but recovers and reports through PSR-3.

### 1.2 Whitespace
- A line break in the source is a line break in the output.
- An empty line separates paragraphs.
- Leading whitespace on a line is **not significant**. Indent the source as you like.
- Runs of spaces collapse into a single space. Spaces are never a layout tool;
  use tables, field lists (`<dl>`), lists or `<indent>` instead.
- Line breaks directly after an opening or before/after a closing **block** element
  are not significant. Inside element-only containers (`<table>`, `<tr>`, `<ul>`, `<ol>`, `<dl>`)
  all whitespace is ignored.
- Inside an inline element, an empty line is just two line breaks; paragraphs can only
  be separated at the block level.
- The one exception is `<pre>` (§2): inside it, whitespace is content.

## 2. Block elements

| Element | Attributes | Meaning |
|---|---|---|
| `<section>` | `title`?, `indent`? | A titled block. The title is a heading of the section's nesting level: an `<h2>` at the top level, an `<h3>` in a section in a section (see below); `title="T"` is the short form if the title is only text. `indent="false"` leaves out the section's own indent level (see below). Replaces `<header2>` + `<tab>`-indented lines. Preferred page-break position if the window has no `<pagebreak/>`; kept together when possible. |
| `<dl>` | `dd-first`?, `flow`?, `colon`? | A list of key/value fields, aligned together. Contains `<dt>` and `<dd>` only. If all values of a list are numeric, they are right-aligned. `dd-first="true"` shows each value first, then its key (see below). `flow="horizontal"` shows the key/value pairs next to each other (see below). `colon="false"` leaves out the colon after the keys (see below). |
| `<dt>` | | A key. Starts a new field; every field has one key. |
| `<dd>` | `unit`?, `note`?, `emphasised`? | A value of the key before it. The value is emphasised, unless one colour already spans all of it (`<dd><off>Offline</off></dd>`) or `emphasised="false"` makes it plain; `unit` follows it unemphasised, then the note (see below). A key may have several values: the first is next to the key, the others below it in the same column. |
| `<note>` | | Inside `<dd>`, at its end: the note of the value, see below. |
| `<table>` | `border`?, `spacing`?=0 | A table. Without `border` it is a pure layout table. `spacing` is the space between rows and columns, a level from 0 to 2, see [2.1](#21-table-alignment-and-spacing). |
| `<tr>` | | A row. |
| `<th>`, `<td>` | `align`?, `colspan`? | Header and data cells. `align` is `left`, `right` or `center`, see [2.1](#21-table-alignment-and-spacing). Rows made only of `<th>` are repeated on every page. |
| `<ul>`, `<ol>` | `start`? (ol) | Unordered and ordered lists. Lists can be nested. |
| `<li>` | `icon`? | A list item. `icon` is a game image reference (`rdb:12345`, `tdb:GFX_…`); a web image is no bullet (warning, no icon). |
| `<indent>` | | Indent its content by one level. |
| `<quote>` | | A set-off quote or sample (e.g. a preview of a window), not just layout: every target marks each line of it. Game (AOML/BBML): a bar `\|` and a space in front of every rendered line, empty lines included (just the bar); nested content keeps its indentation after the bar. The bar has the theme's `quoteColor()` in AOML (default grey `#C3C3C3`) and `<grey>` in BBML. Plain text: `\| `, ANSI the same in `quoteColor()`. Discord: `> ` in front of every line (Discord does not nest quotes, so a quote in a quote is one level there; elsewhere it gets two bars). HTML: `<blockquote class="aom-quote">`. The `Paginator` splits it between its lines like `<indent>`; every part keeps its bars. |
| `<h1>`, `<h2>`, `<h3>` | | Headings. An `<h3>` is the heading of a section title's deepest level or an explicit heading for it; deeper levels do not exist (a `<h4>`–`<h6>` warns and shows as `<h3>`). |
| `<center>` | | Centered content. |
| `<right>` | | Right-aligned content. |
| `<pre>` | | Text whose whitespace is kept exactly, see [2.3](#23-preformatted-text). Inline content. |
| `<hr/>` | | A horizontal separator. |
| `<pagebreak/>` | | A *possible* page break, never a forced one. See [2.2](#22-pagination). |
| `<keep>` | | Never split this content across pages. |
| `<repeat>` | | Repeat this content at the top of every page of the current popup. |
| `<footer>` | | A closing note of a window: credits ("History provided by …"), legends, sources. Only inside a `<window>`; always shown at the end of the window, wherever it is in the source. Several footers are joined in order. Inline content. Shown in italics: `<i>…</i>` in AOML and BBML, italics in ANSI, `*…*` in Discord outside the embed footer (which shows no Markdown); plain text has none; HTML writes `<footer class="aom-footer">` and leaves the italics to the CSS. |

The title of a `<section>` is a heading of its nesting level, one above that of the section
around it: at the top level it is an **`<h2>`**, in a section in a section an `<h3>`; that is
the deepest title. The title is the section's first child *if that is a heading of exactly
this level*; then the heading is not part of the content, it is the title. A title that is
only text can (and canonically is) written as the attribute, which always has this level:
`<section title="T">…` is equivalent to `<section><h2>T</h2>…` at the top level and to
`<section><h3>T</h3>…` in a section in a section. A rich title shows the title line like
everywhere else, links included:

```xml
<section>
	<h2>Upcoming <cmd label="Sign up">raid signup</cmd></h2>
	<dl>
		<dt>Date</dt><dd>2026-12-20 20:30</dd>
	</dl>
	<section>
		<h3>Sign-ups</h3>
		- Foobar
	</section>
</section>
```

- The `title` attribute is the *content* of the implicit heading of the section's own level, so
  `<section title="T">` needs the plain text and nothing else.
- A `<section>` with **both** a `title` attribute and a leading heading of its level is a
  semantic error (they cannot both be the title): warning, the attribute is the title, and the
  heading is a normal heading inside.
- A heading later in a section is a normal heading; only the leading one of the section's own
  level is the title. A leading `<h1>` is never a title; so is a leading `<h2>` in a nested
  section — it warns (no title), stays where it is and the section keeps an empty title.
- `<section>`s nest at most 2 levels deep: a section in a section in a section is a semantic
  error — warning, and its title is shown as the deepest one, an `<h3>`.
- `<h4>`, `<h5>` and `<h6>` do not exist: warning, the heading shows as `<h3>`.
- A section without a title (`title=""`, no heading of its level) shows no title line, just its
  content.
- `indent="false"`: the section does not indent its content on its own level; a section in it
  still counts its own one. So an `indent="false"` section with a section in it indents the
  content inside once, not twice. The flag says nothing about the levels around it.
- Where the title line cannot show inline content (e.g. the field name of a Discord embed), the
  plain text of the title stands in for it; nothing extra is kept in the tree for that.
- In the game, the title of the outer section is in the theme's `header2` colour and the one
  of a nested section in `header3`: the theme's colour for it, or, from a theme without one,
  the Strong colour (§3.1). BBML has no tag for it, so relays get `<highlight>`. Nested content
  is indented as usual, additively: a section in a section is indented by two levels.

### 2.1 Table alignment and spacing
The `align` of a `<th>` is the default alignment of the cells below it in the same
column; a `<td align>` overrides it for that cell.

```xml
<table border>
	<tr><th>Date</th><th align="right">Level</th></tr>
	<tr><td>2010-02-24</td><td>195</td></tr>               <!-- 195 is right-aligned -->
	<tr><td>2010-02-25</td><td align="left">n/a</td></tr>  <!-- n/a is left-aligned -->
</table>
```

- Only a `<th>` without `colspan` sets a column default. A `<th colspan>` only aligns itself.
- With several header rows, a column takes the `align` of the last `<th>` above the cell
  that has one.
- A cell with `colspan` does not inherit; it is `left` unless it has its own `align`.
- Everything else is `left`, in particular every cell of a table without `<th>`.

`spacing` gives a table with cells of several lines (an icon, a name below it, a note) room
between its rows and columns. It is a level, not a size: every target translates it. One value
for both directions; separate attributes for rows and columns could be added later without
changing `spacing`.

| Level | Between rows | Between columns | With `border` |
|---|---|---|---|
| `0` (default) | nothing | 2 spaces | `' \| '` |
| `1` | 1 empty line | 6 spaces | `'   \|   '` |
| `2` | 2 empty lines | 10 spaces | `'     \|     '` |

That is for AOML, BBML (spaces of the AO font, measured like every gap), plain text, ANSI and
Discord's code block. HTML adds the class `aom-spacing-1` or `aom-spacing-2` to the
`<table>`; the padding is up to the CSS.

- Space is only *between* rows: none before the first row, none after the last one, and none
  after a header row, so it stays with its data (also a header row repeated on a later page).
  A page never starts or ends with it; the `Paginator` measures the space like any other line.
- With `border`, the vertical lines go on through the empty lines, and the space between the
  columns is split evenly around the line.
- Any other value is a warning and the nearest level: `5` becomes `2`, `-1` becomes `0`; a value
  that is not a whole number becomes `0`. The serializer writes the attribute only if it is not `0`.

```xml
<table spacing="1">
	<tr><th>Boss</th><th>Loot</th></tr>
	<tr><td>A</td><td>B</td></tr>
	<tr><td>C</td><td>D</td></tr>
</table>
```
```
Boss      Loot
A         B

C         D
```

```xml
<dl>
	<dt>Attack</dt><dd unit="second(s)">1.2</dd>
	<dt>Alts</dt><dd>Nadyita</dd><dd>Nadybot</dd>
</dl>
```

A `<dd>` before the first `<dt>`, a `<dt>` without `<dd>` and text outside of `<dt>`/`<dd>`
are reported as warnings.

A **note** explains a value, e.g. the rule it was computed from. It follows the value and its
unit after a space, always in italics and never emphasised, also where the value is. The
alignment of numeric values looks at the value only. `note="…"` is the short form of a
text-only note; `<note>` at the end of the `<dd>` takes inline content:

```xml
<dl>
	<dt>Mechanical Engineering</dt><dd note="(4.25 × the QL of the target)">719</dd>
	<dt>Weaponsmithing</dt><dd>1,200<note>(3 × the QL of <item id="1/2" ql="3">X</item>)</note></dd>
</dl>
```
```
Mechanical Engineering:   719 (4.25 × the QL of the target)
Weaponsmithing:         1,200 (3 × the QL of X)
```

AOML and BBML show it as `<i>…</i>`, Discord as `*…*`, HTML as `<i class="aom-note">`, ANSI in
italics. With `dd-first` it follows the key, so the keys stay aligned. Warnings: a `<note>`
elsewhere in the `<dd>` (shown at the end anyway), several `<note>`s (joined with a space),
`note` together with `<note>` (the attribute is used), `<note>` outside of `<dd>` (its content in
italics).

A value that is `emphasised="false"` is shown plain, like its key, instead of wrapped in the
exporters' emphasis. That is for a **mixed** value whose emphasis should not cover all of it,
e.g. a range where only the numbers are emphasised. There is no value default on the `<dl>`,
because every value is built on its own. Alignment, `unit` and `note` are unaffected. The
boolean attribute has no effect on a plain-text target, which does not emphasise values; there
it only says what would be emphasised where emphasis exists. HTML marks such a `<dd>` with the
class `aom-plain`, so its CSS can skip the emphasis.

```xml
<dl dd-first="true">
	<dt><cmd label="Shiny">npreq shiny 300</cmd></dt>
	<dd emphasised="false"><strong><number width="4">1200</number></strong>-<strong><number width="4">1800</number></strong> NP</dd>
</dl>
```

`<dl dd-first="true">` has the same content, only the display changes: the value comes first,
right-aligned to the widest value of the list (numbers with black `0`s in AOML/BBML, so the
decimal points line up), its `unit` after it, then a space and the key, without a colon. Further
values of a key are on their own lines below, without the key. Discord: `**1.63** 1h Blunt`
lines; HTML keeps `<dt><dd>` and adds the class `aom-dd-first`, whose order is up to the CSS, e.g.
`.aom-dd-first { display: grid; grid-template-columns: auto 1fr; grid-auto-flow: row dense }`,
`.aom-dd-first dd { grid-column: 1; text-align: right }`, `.aom-dd-first dt { grid-column: 2 }`.

```xml
<dl dd-first="true">
	<dt><skill id="101">1h Blunt</skill></dt><dd>1.63</dd>
	<dt><skill id="102">1h Edged</skill></dt><dd>12.50</dd>
</dl>
```
```
 1.63 1h Blunt
12.50 1h Edged
```

`<dl flow="horizontal">` has the same content, only the display changes: the key/value pairs
stand next to each other instead of below each other, separated by four spaces (spaces of the
font that renders them), e.g. `Shiny: Thigh [add]    Bright: Waist [add]    Faded: Feet [add]`.
The display of a pair is exactly like the first value of the vertical list: key, colon, value,
unit, note — but without any padding or alignment: the column layout and the black-`0` padding
of numeric values are vertical-list rules and do not apply. Nothing wraps: a flow that is too
wide for the window simply runs over, like any too-long line. The unit of the flow is one pair;
further values of a key are stacked on their own lines after their pair, and the next pair starts
on a new line. `dd-first="true"` combines with it and only flips the order within a pair
(`1h Blunt: …` becomes `… 1h Blunt`, without the colon). Discord renders `flow="horizontal"` like
`vertical`; HTML keeps `<dt><dd>` and adds the class `aom-flow`, layout is up to the CSS, e.g.
`.aom-flow { display: inline }`, `.aom-flow dt, .aom-flow dd { display: inline-block;
margin-right: 4ch }`. Any other value of `flow` is reported as a warning and rendered like
`vertical`.

```xml
<dl flow="horizontal">
	<dt>Shiny</dt><dd><item id="266754" ql="300">Thigh</item> <cmd label="[add]">add shiny 300</cmd></dd>
	<dt>Bright</dt><dd><item id="266755" ql="300">Waist</item> <cmd label="[add]">add bright 300</cmd></dd>
	<dt>Faded</dt><dd><item id="266756" ql="300">Feet</item> <cmd label="[add]">add faded 300</cmd></dd>
</dl>
```
```
Shiny: Thigh [add]    Bright: Waist [add]    Faded: Feet [add]
```

`<dl colon="false">` leaves out the colon after each key (the boolean attribute defaults to
`true`); nothing else changes: keys and values stay aligned, numbers keep their black `0`s in
AOML/BBML, units, notes and emphasis stay. Where the colon and its space stood, there are two
spaces between the widest key and its value, like between the columns of a table. It is for
keys that read as a name rather than a label, e.g. the skills of a recipe. Discord shows
`Electrical Engineering **425**` lines; HTML keeps `<dt><dd>` and adds the class `aom-no-colon`
(for CSS that adds the colon itself, e.g. `.aom-fields:not(.aom-no-colon) dt::after { content: ":" }`).
With `flow="horizontal"` the pairs are `Shiny Thigh    Bright Waist`. A `dd-first` list has no
colon anyway, so the attribute has no effect there (and HTML adds no class). The serializer
writes it only as `colon="false"`.

```xml
<dl colon="false">
	<dt>Electrical Engineering</dt><dd>425</dd>
	<dt>Mechanical Engineering</dt><dd note="(5 × the QL of the target)">1000</dd>
</dl>
```
```
Electrical Engineering   425
Mechanical Engineering  1000 (5 × the QL of the target)
```

### 2.2 Pagination
Targets with a size limit (AOML, BBML, lepanel) split a window into several pages. The source
can only give hints; it never decides where a page ends.

- `<pagebreak/>` marks a position where a page *may* end. It is not a forced break: pages are
  filled as far as possible and end at the last `<pagebreak/>` that still fits. A window that
  fits on one page is not split at all.
- If a window contains at least one `<pagebreak/>`, pages end **only** there. Only if the content
  between two of them does not fit on a page on its own, that part is split by the rules below.
- Without `<pagebreak/>`, pages end between blocks. A `<section>` that does not fit on the
  current page starts a new one; it is only split if it does not fit on a page on its own, and
  then continues on the next page without its title (indented as before).
- Tables are split between rows, lists between items, field lists between fields, paragraphs
  between lines. A split table or field list keeps the column widths of the whole, so it looks
  the same on every page.
- `<keep>` is never split, unless it does not fit on a page on its own. A `<footer>` is only on
  the last page. `<repeat>` and the header rows at the top of a table are repeated at the top of
  every page.
- Every page is a complete message. The link to the window and its title get the page number,
  `History of Orana (Page 1 / 3)` by default (the format is a parameter of the `Paginator`).
- A `<pagebreak/>` where no page ends renders nothing at all, in targets without pagination
  and on a page alike, so a page looks like the same content without pagination. The blocks
  around it continue where it stood, without an empty line in between: two paragraphs joined
  this way become one paragraph with a line break. Next to blocks that are not paragraphs
  (headings, sections, tables, lists, …) nothing merges, so their normal block separation
  stays.
- How much whitespace surrounded a legacy `<pagebreak>` is not kept: `a\n<pagebreak>b`
  and `a\n\n<pagebreak>\n\nb` are one tree and both render `a\nb`, and
  `a<pagebreak>b<pagebreak>c` renders `a\nb\nc`, not `abc`.

### 2.3 Preformatted text
`<pre>` keeps text that is already laid out with spaces, mostly what `BbmlImporter` cannot
express as structure (§6) and messages other bots rendered (literal windows, §4). It is not a
layout tool for new content; use `<table>`, `<dl>`, lists and `<indent>` there.

- Every line break in it is a line break, every space is kept, also at the start of a line;
  several empty lines stay several empty lines. Inline markup works as everywhere
  (`<strong>`, links, placeholders, `<black>` padding).
- A line break right after `<pre>` and the last line break before `</pre>` (with the
  indentation after it) are not content, so it can be written on lines of its own:

  ```xml
  <window id="w" title="Aggdef">
  	<pre>
  Attack:    <strong>1.2</strong> second(s).
  Init Skill:   <strong>300</strong>.
  	</pre>
  </window>
  ```
- AOML and BBML write it as it is. HTML writes `<div class="aom-pre">` with real line breaks;
  the stylesheet keeps the spaces (`.aom-pre { white-space: pre-wrap }`), without a monospace
  font, since the game font is not one either. Discord would collapse the spaces, so runs of
  spaces and spaces at the start of a line become no-break spaces. Plain text and ANSI write it
  as it is.
- Pages are split between its lines, like a paragraph. A dropped `<pagebreak/>` joins it with
  the paragraph or `<pre>` next to it (§2.2).

## 3. Inline elements

### 3.1 Semantic styles
| Element | Meaning |
|---|---|
| `<strong>` | Emphasis, e.g. a value. Each target decides how to show it: highlight colour in the game, bold in Discord, `<strong>` in HTML. |
| `<code>` | Code: a command, a formula, the lines of a code block (`<pre><code>…</code></pre>`). Looks exactly like `<strong>` in every target (HTML: `<strong class="aom-code">`); the `MarkdownImporter` gives it for `` `…` `` and code blocks. |
| `<on>`, `<off>` | Enabled / disabled state |
| `<neutral>`, `<omni>`, `<clan>`, `<unknown>` | Faction |
| `<aicolor>`, `<slcolor>` | Expansion of a perk or item: AI (Alien Invasion) content / SL (Shadowlands) content, including base-game content that used this convention. Colours come from the theme (`#00DE42`, the green / `#FF6666`, Light Red in the default theme); AOML resolves them, BBML keeps the tag names (`<aicolor>…<end>`), HTML: `<span class="aom-aicolor">`/`aom-slcolor`; Discord and plain text show just the text. `<font color=…>` is never read back into them. |
| `<match>` | Part matching a search |
| `<selected>` | The currently selected choice |
| `<syntax>` | Command syntax; the content is a bot command without prefix |
| `<kbd>` | What the user typed, echoed back: a search term, a character or formula name, an unknown parameter (`No formula <kbd>{name}</kbd> found.`). The exporter decides how it looks, so never write quotes around it: `'…'` in the highlight colour in the game (AOML/BBML) and in ANSI, `'…'` in plain text, inline code in Discord (mentions and Markdown in it stay text; in a code block `'…'`), `<kbd class="aom-kbd">` in HTML. Quotes in the content stay as they are. The theme colour is its own style (`kbd`), the default theme uses the highlight colour; BBML has no tag for it and gets `<highlight>`. |
| `<error>`, `<success>` | What a message is: an error message (or part of one), or the confirmation that something was changed (not the result of a query): `<error>No theme <kbd>{t}</kbd> found.</error>`. Every exporter shows just their content, with no colour and no prefix (HTML: `<span class="aom-error">`/`aom-success`); a bot styles them itself with a `Transformer` that replaces `Style(StyleName::Error/Success)` by its own content (e.g. `<red>✗ …</red>`). The theme gives them no colour (`null`). |
| `<u>`, `<i>` | Underline, italic |
| `<header>`, `<header2>`, `<header3>` | Only the colour of the window title / of section titles / of the title of a section in a section (the deepest heading level, §2; the theme's header colours, or, from a theme that gives `<header3>` none, the Strong colour). No structure: headings are `<h1>`, `<h2>`, `<h3>` and `<section title>`, the window title is `<window title>`. In the game, `<h1>`/`<h2>` are a line in these colours; so `BbmlImporter` turns a line that is only `<header>…<end>`/`<header2>…<end>` back into `<h1>`/`<h2>`. BBML has no tag for `<header3>`; the exporter writes `<highlight>` (the Strong look). The title of a `<section>` is structurally the same heading of its level, attribute if plain text (§2 above), its leading heading of that level if not. |

### 3.2 Raw colours
`<black>`, `<white>`, `<yellow>`, `<blue>`, `<green>`, `<red>`, `<orange>`, `<grey>`,
`<cyan>`, `<violet>` and `<color value="#RRGGBB">`. Prefer semantic styles where possible.

`<black>` is invisible content that keeps its space: in the game it is only used as padding
of the width of some text. In the game it is black text (`<font color=#000000>`, in BBML the
named `<black>`), in plain text and ANSI it renders as spaces of its width, in HTML the
`aom-black` class (hide it with CSS; it keeps its layout width), and Discord leaves it out.
A `<color value="#000000">` is a raw colour like any other and stays visible. A command that
is not available in the current state is `<cmd unavailable="true">` (§3.3), not `<black>`.

### 3.3 Game objects and links
| Element | Attributes | Meaning |
|---|---|---|
| `<item>` | `id`, `ql`, `icon`?, `show`? | An item. `id` is `lowid/highid`, or just `id` if both are the same. `ql` is required; if it is missing or invalid, a warning is logged and QL 1 is used. Content = link text, the item's name. `icon` is the rdb id of the item's icon (a positive number, as `icon` in the item database; otherwise a warning and no icon). Where the target can show images, the icon is part of the link: `show="both"` (default) shows the icon, then the name, `show="icon"` only the icon, `show="text"` only the name. AOML and BBML: `<a href=itemref://…><img src=rdb://41157> Screwdriver</a>`; HTML: `<img class="aom-icon" alt="">` before the name, or with the name as `alt` and `title` instead of it, if `LinkResolver::iconUrl()` gives a URL, otherwise the name; Discord, ANSI and plain text always show the name. `show` without `icon` gives a warning and is ignored. |
| `<nano>` | `id` | A nano program. |
| `<skill>` | `id` | A skill. |
| `<char>` | `name`? | A character. Without `name`, the content is the name; with `name`, the content is the link text. |
| `<cmd>` | `label`?, `show`?, `via`?, `unavailable`? | A command for this bot, without prefix. The content is the command: text and `<item>`s (`<cmd>help syntax</cmd>`); any other markup in it is kept as its text only, with a warning. An item in a command is one dragged into the chat, never typed: `<cmd label="ask">wish from Nady <item id="160656/160657" ql="250">Turquoise Organic Combat Suit</item> from Bag</cmd>`. `label` is the link text, plain text like every attribute (links look the same in every client): `<cmd label="Help">help</cmd>`. Without `label`, `show` decides the link text: `command` (default, `!help syntax`) or `tell` (`/tell Botname !help syntax`); `show` next to `label` gives a warning and is ignored. An item shows its name there. `via` is how the command reaches the bot: `tell` (default, `/tell <myname> !…`), `priv` (the bot's private channel, `/g <myname> !…`) or `org` (the org channel, `/o !…`). The exporter adds all of this. In the game (AOML, BBML) a link sends its command exactly as written, so the text of the command is escaped like the client escapes typed text (`&` `<` `>` `"` `'` as `&amp;` `&lt;` `&gt;` `&quot;` `&#39;`): the bot gets the same command whether it was typed or clicked. An item is written as an item link without quotes, as it fits into the link, with its name escaped the same way: `!wish from Nady <a href=itemref://160656/160657/250>Turquoise Organic Combat Suit</a> from Bag`. `<client>` and `<url>` are not escaped. `unavailable="true"`: the command is not available in the current state (`[ON]` when the module is already on); it is no link, its label renders exactly like `<black>` (invisible, keeping its width), so the columns around it stay aligned. Then the command may be empty: `<cmd unavailable="true" label="[ON]"/>`. The old form `<cmd command="help">Help</cmd>` is still read, with a warning: the attribute is the command, the text of the content the label. |
| `<client>` | `command`? | A command for the game client, e.g. `/assist Nady` or `/macro …`. Without `command`, the content is the command; with `command`, the content is the link text. Targets outside the game show it as code. |
| `<waypoint>` | `x`, `y`, `pf` | A waypoint at the given coordinates of playfield `pf` (numeric id). Content = link text. |
| `<url>` | `href` | An external link. AoXML has no `<a>`: links are always one of the elements above. |
| `<img>` | `src` = `rdb:ID`, `tdb:NAME` or an `https://` URL, `alt`? | An inline image. A **game image** (`rdb:`, `tdb:`) is dropped by targets without images (plain text, ANSI, Discord); a line of only game images is dropped with its line break. A **web image** (`https://…`) is shown only by HTML: `<img class="aom-web-image" src alt loading="lazy" referrerpolicy="no-referrer">`, its size is up to the CSS. Every other target shows its link instead, `[` label `]`, exactly like `[<url href="…">label</url>]`: AOML/BBML and Discord as a link, ANSI and plain text as `[label (https://…)]`; so a line of only web images stays. Inside a link (`<url>`, `<popup>`, `<cmd>`, `<item>`, …) only the text `[label]` is shown, as part of the outer link, never a link in a link; HTML shows the image inside the link, so it is clickable. `alt` is the text instead of the image: for a web image the label of its link (empty or missing: `Image`) and the `alt` of its `<img>`; for a game image only HTML uses it, as `role="img" aria-label`. Any other `src` (`http:`, `data:`, `javascript:`, …) is invalid: a warning, and no image. The transformer `WebImageResolver` replaces web images by their links, as these targets do; a bot uses it to keep web images from foreign sources (relays, imported text) out of a web page, whose readers' addresses the image host would see. |
| `<icon>` | `id` | An item icon, the rdb image with this id (a positive number), always 48×48 pixels, so the game exporters can align by it (an `<img src="rdb:…">` is measured as 48 pixels wide too). Not a link: `<item icon show="icon">` is the clickable icon. AOML and BBML: `<img src=rdb://ID>`; HTML: `<img class="aom-icon" alt="">` if `LinkResolver::iconUrl()` gives a URL, otherwise nothing; Discord, ANSI and plain text drop it like `<img>`. |
| `<emoji>` | `alt` | A symbol some clients cannot show: `<emoji alt="x">❌</emoji>`. The content is the emoji (any Unicode sequence: variation selectors, ZWJ sequences, skin tones, flags; no elements), `alt` the plain text where it cannot be shown. AOML shows `alt` unless `new AomlExporter(emoji: true)` (the client of the classic servers shows most of Unicode but no emojis, Lost Eden's shows them); BBML always shows `alt` (the receiving bot is unknown); Discord, HTML (`<span class="aom-emoji" role="img" aria-label="alt">`, with an empty `alt` `aria-hidden="true"`: decoration screen readers skip), ANSI and plain text show the emoji, also in code blocks. Whitespace at the edges of the content belongs to the emoji (each run is one space): it is shown with the emoji and dropped with it where `alt` is shown, so `<emoji alt="">🌈 </emoji>Text` is `🌈 Text` in Discord and `Text` in the game, without a stray space; `alt` is shown exactly as written. Styles around it apply as to text. Without `alt` the emoji is used (warning), without content the `alt` text. |

### 3.4 Placeholders
`<myname/>`, `<myguild/>`, `<symbol/>` and the generic `<var name="…"/>`.
They are resolved at export time by a `PlaceholderProvider`.

Placeholders are elements, so they only exist in content. **Attribute values are always plain
text**: `command="/g &lt;myname&gt; hi"` is the literal text `/g <myname> hi`, nothing is
replaced. Where a command needs the bot's name or prefix, the element provides it
(`<cmd via="priv">`).

## 4. Windows and popups
A **window** is defined once, at the top level of the message, and opened by **popup** links
in the message:

```xml
There are <popup window="bans"><strong>2</strong> bans</popup> on this bot.
<window id="bans" title="Banlist (2)">…window content…</window>
```

| Element | Attributes | Meaning |
|---|---|---|
| `<window>` | `id`, `title`, `literal`? | A window. Only allowed at the top level, never inside another element. Its position in the source does not matter. `literal="true"`: see below; a literal window has no `title`. |
| `<popup>` | `window` | A link that opens the window with this id. The content is the link text and may contain markup. Only allowed in the message, not inside a window. |

- Windows are never nested: a window cannot contain popups. This is what the official client
  can show (`text://` cannot contain `text://`), and it keeps every target simple.
- One window may be opened by several popups.
- A popup to a window that does not exist, a window without `id` or `title`, a duplicate `id`
  and a popup inside a window are reported as warnings. A popup inside a window keeps its
  link text as plain text; a `<window>` inside another element is still used, with a warning.
- Code usually does not write ids by hand: the library's builder returns a window object,
  and the popup is created from it.

A **literal** window was rendered by someone else, e.g. a popup relayed from another bot: it
is already sized, and its colours and title are part of its content. It has no title of its
own (a `title` is ignored with a warning), AOML and BBML add neither the window colour nor a
title, plain text, HTML and Discord show no title either (any title would be a guess; the first
lines of the content are there anyway), and the `Paginator` never splits it: a message that is
too long only because of literal windows is sent as it is, with a warning, like Nadybot's `Blob`
did. Its content is usually one `<pre>` (§6).

```xml
<window id="window1" literal="true">
	<pre>
<color value="#FFFF00">Online (2)</color>

Nady   <strong>220</strong>
	</pre>
</window>
```

## 5. Widgets
Widgets are registered elements with a mandatory fallback to core elements, see
[Architecture](Architecture.md#widgets). Built-in widgets:

| Widget | Attributes | Meaning |
|---|---|---|
| `<slider/>` | `pos`, `min`=0, `max`=100, `left`?, `right`?, `marker`? | A horizontal scale with a marker, e.g. the agg/def slider. |
| `<unavailable/>` | | Marks something as not available in game. |
| `<param>` | | A command parameter inside `<syntax>`, e.g. `<param>attack time</param>`, shown as `<attack time>`. |
| `<optional>` | | An optional part inside `<syntax>`: a parameter, a literal word or a choice, and it may be nested: `alts <optional><param>name</param></optional>`, `raid <optional>all</optional>`, `tell <optional><param>arg</param>\|all</optional>`. Shown in brackets: `!alts [<name>]`. |
| `<choice>` | `command`, `via`?, `inline`? | A choice between values. Choosing an option runs the bot command `command` followed by a space and the option's `value`; `via` works like on `<cmd>`. Contains `<option>`s only. Targets with dropdowns (web UI, Discord select menus, maybe lepanel) show one; the fallback lists the options one per line, or next to each other with `inline`. |
| `<option>` | `value`, `selected`? | An option of a `<choice>`. The content is the label and may contain markup. `selected` marks the current value. |
| `<datetime/>`, `<date/>`, `<time/>` | `value` | A point in time, ISO 8601 with time zone (`2026-11-20T14:02:00Z`). Shown in the bot's time zone and format (`RenderContext`); Discord (`<t:…:f>`, `:d`, `:t`) and the web UI (`<time datetime>`) show it in the reader's own time zone. |
| `<duration/>` | `seconds` | A length of time, e.g. until a ban ends: `6 days 3 hrs` in the bot's format. Rendered as it is: no target updates it live. |
| `<number>` | `width`?, `align`?=right | An inline number padded to at least `width` digits, so numbers in running text align across rows without a shared layout: it carries its own width, as Nadybot's old `Text::alignNumber()` did. The content must be a number (`98`, `1,200`, only digits, `.` and `,`): it pads with black zeros, like table cells and field values; content that already fills the width is kept as it is. Anything else (`98-103`) is not padded and gives a warning. `align="right"` (the default) pads on the left, `left` on the right, `center` on both. HTML aligns it in a `min-width` box (ch); in a proportional font the padding is dropped. |

```xml
<choice command="settings save online_show_relay">
	<option value="0" selected>No</option>
	<option value="1">Always</option>
</choice>

Banned until <datetime value="2026-11-26T17:02:00Z"/>, that is in <duration seconds="529200"/>.

Shiny: 29 (QL <number width="3">98</number> - QL <number width="3">103</number>) -> 202 / 474
Bright: 28 (QL <number width="3">190</number> - QL <number width="3">203</number>) -> 202 / 474
```

How dates, times and durations look in the fallback is up to the bot: the `RenderContext` gets
a formatter with its time zone and formats, like Nadybot's `Util::date()` and
`Util::unixtimeToReadable()` today.

## 6. BBML
BBML, the Budabot markup language (`<highlight>…<end>`, `<tab>`, `<header2>`, `<myname>`,
`<a href="text://…">`, `itemref://`, `chatcmd://`, …), is what Budabot and Nadybot write today.
It is **not** AoXML, and it is not Funcom AOML either: AOML only knows tags like `<font>`,
`<a>`, `<u>`, `<i>` and `<img>`, and is a subset of BBML.

- BBML's `<a href="…">` is the link for everything (`text://`, `chatcmd://`, `itemref://`, …).
  In AoXML, every kind of link has its own element instead.
- **Import:** `BbmlImporter` reads BBML and therefore plain AOML too. The translation is literal
  but clean, and it never guesses: colours stay colours, text aligned with spaces or `|` stays
  text (no tables), and nothing becomes a `<section>`, `<footer>`, `<dl>` or widget. The
  `expected-import.aoxml` files in `tests/Samples` show the result for each `legacy.bbml`.
- **Nothing visible is lost** (`Fidelity::Exact`, the default). The reference is what Nadybot's
  `Blob` sent: BBML tags replaced, every space and line break as it was. So the importer decides
  for the lines of each container (the message, every window, `<center>`, `<permheader>`, an
  aligned `<div>`), separately for the lines between two blocks (`<pagebreak>`, `<center>`, …):
  1. the structure below (paragraphs, `<h1>`/`<h2>`, `<indent>`), if its AOML looks exactly like
     the lines (spaces at the end of a line are invisible and do not count);
  2. otherwise the same with the heading lines kept as lines in their colour
     (`<header2>Foo</header2>`): an `<h2>` is separated from the lines after it by an empty
     line, a heading line directly followed by `<tab>`-indented lines is not;
  3. otherwise one `<pre>` (§2.3) with the lines as they are: runs of spaces, `<tab>`s inside a
     line (4 spaces, like `Blob`), leading spaces that are no indentation, several empty lines
     and black padding (as `<black>`).

  Empty lines at the start and end of a container are not kept. Tables and lists found by
  `detectTables`/`detectLists` (§6.1, §6.2) were asked for and always stay. The separation
  of the blocks around `<center>`, `<div align>` and `<permheader>` is that of AoXML (an empty
  line), which may differ from the BBML by one empty line.
- `new BbmlImporter(fidelity: Fidelity::Structured)` is the import without the checks: always
  structure, runs of spaces collapse, leading and trailing spaces, extra empty lines and black
  padding are dropped. It shows how far structure goes on real messages, but it changes how
  they look (spec: `expected-structured.aoxml`, where it differs from `expected-import.aoxml`).
- `new BbmlImporter(literal: true)` imports messages that other bots rendered: every window it
  creates is literal (§4), without title detection and without dropping the window colour, and
  its content is always one `<pre>`, so `AomlExporter` gives back the AOML that came in (up to
  quoting and escaping). BBML tags in it are still interpreted (`<highlight>`, `<tab>`, colours,
  placeholders); `<permheader>` and `<pagebreak>` are dropped, their content stays, as `Blob`
  did. Only the windows are literal: the text around them is imported as usual. Since the flag is
  per window, a message can combine its own content with a foreign popup.

  | BBML / AOML | AoXML |
  |---|---|
  | `<a href="text://…">label</a>` | `<popup window="window1">label</popup>` + `<window id="window1">` (ids in order) |
  | window colour `<font color=…>` at the start of a popup | dropped |
  | `<header>T<end>` + empty line at the start of a popup, or a first line that is the link text | the window title (not for `literal`) |
  | `<permheader>…</permheader>`, `<pagebreak>`, `<center>` | `<repeat>`, `<pagebreak/>`, `<center>` |
  | `<div align=right>`, `<div align=center>`, `<div align=left>` | `<right>`, `<center>`, the lines without alignment |
  | a line that is only `<header>…<end>` / `<header2>…<end>` | `<h1>` / `<h2>`, if that looks the same (see above) |
  | leading `<tab>`s, or 4 leading spaces each | `<indent>`, nested by level, if that looks the same; `<tab>` inside a line is 4 spaces (`<pre>`) |
  | lines, empty lines | line breaks, paragraphs; runs of spaces and several empty lines make a `<pre>` |
  | `<highlight>` | `<strong>` |
  | `<green>`, `<red>`, `<neutral>`, `<header>`/`<header2>` inside a line, … | the style of the same name |
  | `<font color=#…>` | `<color value="#…">` |
  | `<black>…<end>`, `<font color=#000000>` | invisible padding: `<black>` in a `<pre>` (dropped by `Structured`); a run that is exactly one bracketed, non-empty label (`<black>[ON]<end>`) becomes `<cmd unavailable="true" label="[ON]"/>`, the command that is not available (§3.3) |
  | `<u>`, `<i>`, `<img src=rdb://…>`, `<img src=tdb://id:…>` | `<u>`, `<i>`, `<img>` |
  | `itemref://`, `itemid://53019/`, `skillid://`, `user://` | `<item>`, `<nano>`, `<skill>`, `<char>`; an rdb image at the start of an item link is the item's icon: `<a href=itemref://1/2/3><img src=rdb://41157> Name</a>` is `<item id="1/2" ql="3" icon="41157">Name</item>`, with only the image `show="icon"` and no name |
  | `chatcmd:///tell <myname> …`, `/g <myname> …`, `/o <symbol>…` | `<cmd>`, `via="priv"`, `via="org"`; no `label` if the link text is what `<cmd>` shows anyway, otherwise the text of the link as `label`. An item link in the command (`<a href="itemref://…">`, also with `'`, `&#39;` or no quotes) becomes an `<item>` in it |
  | `chatcmd:///start URL`, `chatcmd:///waypoint x y pf`, other `chatcmd://`, `http(s)://` | `<url>`, `<waypoint>`, `<client>`, `<url>` |
  | `<myname>`, `<myguild>`, `<symbol>` | the placeholders |

  Plain AOML has the bot's name and command prefix instead of `<myname>` and `<symbol>`;
  give them to the importer (`botName`, `symbol`) to get `<cmd>` instead of `<client>`.
  Spaces at the edges of styles and link texts move outside. Unknown tags and link targets
  are logged and dropped, their text is kept. Popups inside popups keep only their link text.

### 6.1 Table detection
Alignment with spaces only works in fonts we know; Lost Eden lets every window have its own
font size. `new BbmlImporter(detectTables: true)` therefore turns tables in BBML into real
`<table>`s. This **guesses**, so it is off by default, and only one, unambiguous pattern is
recognised so far (the samples `02-history`, `07-history-pages` and `10-ai-answer`, `expected-detected.aoxml`):

- Columns are separated by `|`: a single `|`, plain or in a colour of its own
  (`<highlight>|<end>`); `||` is not a separator (bars, `||` as text). A style around a
  separator (`<highlight>QL | Skill<end>`, as Nadybot's Botml writes table headers) applies to
  both cells.
- A table is a run of at least two consecutive lines on the same indentation level with
  separators, at least two of them with the most columns, and at least two columns.
  Separators at the start or end of a line are ignored (`| a | b |`).
- A line with fewer columns spans the rest with its last cell (`colspan`).
- The header row is a line whose columns are separated by two or more spaces, followed by a line
  of `_`, `-`, `=` or `─` (in a `<permheader>`, or as two lines) right before the rows; the
  `<permheader>` is dropped, a table repeats its header on every page anyway. A first row that is
  underlined as a whole (`<u>…</u>`, as `AomlExporter` writes it) is a header row, too.
- Columns whose cells are all numbers are right-aligned. Tables get `border="true"`.

Columns aligned with spaces only (`Text::alignNumber()`, black zeros) are not recognised yet;
that needs real messages to tune and measure against.

### 6.2 List detection
`new BbmlImporter(detectLists: true)` turns lists into `<ul>`/`<ol>`, like Nadybot's
`WebChatConverter` does for the web UI. It guesses as well, so it is off by default.

- A list is a run of at least two consecutive lines on the same indentation level that start with
  the same bullet and a space (`- `, `* `, `• `), or with numbers that count up without gaps
  (`1. `, `2. `, …; the first number is the `start` of the `<ol>`). `-5 degrees` is no item.
- Deeper indented lines (a `<tab>` or 4 spaces) right after an item belong to it: continuation
  lines and nested lists. Lines indented by less are not part of the item.
- Both detectors can be combined; tables are found first.
- **Export:** `BbmlExporter` writes BBML for relays: named styles stay named, so the receiving
  bot applies its own theme, while placeholders are resolved, since the receiver would fill in
  its own name. `AomlExporter` writes Funcom AOML with all colours resolved.

## 7. Markdown
`MarkdownImporter` reads Markdown, e.g. the answer of an AI: CommonMark with GitHub tables
and strikethrough, parsed by `league/commonmark` (a suggested dependency; without it, a warning
and the text as paragraphs). Like every importer it guesses nothing, and it gives a `Document`.

| Markdown | AoXML |
|---|---|
| `# H` | `<h1>` |
| `##` … `######` | `<h2>`; with `sections: true`, a `## Title` starts a `<section>` with it as title, up to the next `#` or `##` heading (deeper headings stay `<h2>` in it) |
| paragraph | paragraph; a soft line break is a space, a hard one (two spaces or `\` at the end of the line) `<br/>` |
| `*x*`, `**x**`, `~~x~~` | `<i>`, `<strong>`, the text only |
| `` `x` `` | `<code>` |
| code block (fenced or indented) | `<pre><code>…</code></pre>`, its lines as they are |
| `<symbol>`, `<myname>`, `<myguild>` in code | placeholders, as everywhere: a command in backticks is where an AI shows a command (`` `<symbol>bestql` `` is `<code><symbol/>bestql</code>`); all other markup in code is text |
| bullet and numbered lists, nested | `<ul>`, `<ol start>` |
| `> …` | `<quote>` |
| `---` | `<hr/>` |
| table | `<table border="true">`, the header row as `<th>` with its column alignment |
| `[t](https://…)`, `<https://…>` | `<url href>` |
| `[t](itemref://…)`, `[t](<chatcmd:///…>)` | like raw HTML, see below |
| `![alt](src)` | an https `src`: `<img src alt>`, a web image (HTML shows it, other targets its link); any other `src`: the alt text. Text from others (an AI, Discord) can bring web images this way: pass it through `WebImageResolver` before showing it on a web page |
| an emoji | `<emoji alt="">`: shown where emojis can be shown, nothing in AOML and BBML. Text symbols such as `™` or `✓` stay text |

Raw HTML is read by the `BbmlImporter` (with the importer's `botName` and `symbol`), from an
opening tag to its closing one, with the Markdown inside it written as BBML: so game links and
placeholders give the same elements as everywhere (`<a href='itemref://…'>` is an `<item>`, a
`chatcmd` to this bot a `<cmd>`, `<symbol>` is `<symbol/>`), and other tags keep their text with
a warning. Code and emojis inside raw HTML stay `<code>` and `<emoji>`; where only text is
allowed (the command and `label` of a `<cmd>`), code is its text.

## 8. Canonical form
`AoXmlSerializer` writes every document the same way, and parsing that gives the same tree:
the message first, then the windows; sibling blocks separated by an empty line; one tab of
indentation per level, except for the content of `<pre>`, which starts on the line after
`<pre>` and is never indented; literal windows with `literal="true"` and without `title`; a note as `note="…"` if it is only text, otherwise as `<note>` at the end of the `<dd>`; list items, table rows and fields on one line each unless their content
has line breaks; boolean attributes as `"true"`; attributes with their default value left out.
The `input.aoxml` files of the samples are in canonical form.
