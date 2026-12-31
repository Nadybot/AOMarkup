<?php declare(strict_types=1);

namespace AO\Markup\Node;

/**
 * An image: from the game (rdb:, tdb:) or from the web (an https URL)
 *
 * Only HTML shows a web image; every other target shows its link(), "[" label "]" with the
 * label linking to the URL (see WebImageResolver). The alt text is the label of that link,
 * and the alt text in HTML; a game image's alt text is only used by HTML.
 */
final class Image implements InlineNode {
	/** The label of a web image's link if it has no alt text */
	public const DEFAULT_LABEL = 'Image';

	/**
	 * @param string  $id  The rdb number, the tdb name, or the whole https URL of a web image
	 * @param ?string $alt A text instead of the image
	 */
	public function __construct(
		public readonly ImageSource $source,
		public readonly string $id,
		public readonly ?string $alt=null,
	) {
	}

	/**
	 * An image by its reference (rdb:12345, tdb:GFX_…, https://…); null if it is invalid
	 *
	 * Web images must be https; anything else (http:, data:, javascript:, …) is invalid.
	 */
	public static function fromSource(string $src, ?string $alt=null): ?self {
		if (\Safe\preg_match('/^(rdb|tdb):(.+)$/', $src, $m) === 1 && isset($m[1], $m[2])) {
			return $m[1] === 'rdb' && !ctype_digit($m[2]) ? null : new self(ImageSource::from($m[1]), $m[2], $alt);
		}
		if (\Safe\preg_match('#^https://[^/?\#\s@]+(?:[/?\#]\S*)?$#i', $src) === 1) {
			return new self(ImageSource::Web, $src, $alt);
		}
		return null;
	}

	/** Is this an image from the web, which only HTML shows? */
	public function isWeb(): bool {
		return $this->source === ImageSource::Web;
	}

	/** The reference as written in AoXML: rdb:12345, tdb:GFX_…, or the URL */
	public function src(): string {
		return $this->isWeb() ? $this->id : "{$this->source->value}:{$this->id}";
	}

	/** The alt text, or "Image" if it has none: the label of a web image's link */
	public function label(): string {
		return ($this->alt ?? '') === '' ? self::DEFAULT_LABEL : $this->alt;
	}

	/**
	 * What targets that cannot show a web image show instead: "[" label "]", the label linking to the URL
	 *
	 * Not for game images, which are shown or dropped by each target.
	 */
	public function link(): Fragment {
		return new Fragment(new Text('['), new UrlLink($this->id, new Text($this->label())), new Text(']'));
	}
}
