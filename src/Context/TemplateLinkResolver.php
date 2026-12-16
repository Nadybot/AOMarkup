<?php declare(strict_types=1);

namespace AO\Markup\Context;

/** Builds URLs from templates with {id} and {ql}, and {icon} for icons */
final class TemplateLinkResolver implements LinkResolver {
	/** @param ?string $iconTemplate E.g. `https://example.org/icons/{icon}.png`; null: no icons */
	public function __construct(
		private string $itemTemplate='https://auno.org/ao/db.php?id={id}&ql={ql}',
		private string $nanoTemplate='https://auno.org/ao/db.php?id={id}',
		private ?string $iconTemplate=null,
	) {
	}

	public function itemUrl(int $lowId, int $highId, int $ql): string {
		return str_replace(['{id}', '{ql}'], [(string)$lowId, (string)$ql], $this->itemTemplate);
	}

	public function nanoUrl(int $id): string {
		return str_replace('{id}', (string)$id, $this->nanoTemplate);
	}

	public function iconUrl(int $icon): ?string {
		return $this->iconTemplate === null ? null : str_replace('{icon}', (string)$icon, $this->iconTemplate);
	}
}
