<?php

namespace App\Ai\DTO;

use InvalidArgumentException;

/**
 * Configuración de un track de interlinking para una categoría.
 */
class InterlinkTrackConfig
{
    public function __construct(
        public int $categoryId,
        public string $trackSlug,
        public string $lang = 'es',
        public ?int $includeTagId = null,
        /** @var array<int,int> */
        public array $excludeTagIds = [],
        public ?int $rootPostId = null,
        public bool $autoApprove = false,
    ) {
        $this->validate();
    }

    /** @var array<int,mixed> */
    public function toArray(): array
    {
        return [
            'categoryId' => $this->categoryId,
            'trackSlug' => $this->trackSlug,
            'lang' => $this->lang,
            'includeTagId' => $this->includeTagId,
            'excludeTagIds' => $this->excludeTagIds,
            'rootPostId' => $this->rootPostId,
            'autoApprove' => $this->autoApprove,
        ];
    }

    /**
     * Crea una instancia desde un array.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            categoryId: (int) $data['categoryId'],
            trackSlug: (string) $data['trackSlug'],
            lang: $data['lang'] ?? 'es',
            includeTagId: isset($data['includeTagId']) ? (int) $data['includeTagId'] : null,
            excludeTagIds: is_array($data['excludeTagIds'] ?? []) ? array_map('intval', $data['excludeTagIds']) : [],
            rootPostId: isset($data['rootPostId']) ? (int) $data['rootPostId'] : null,
            autoApprove: (bool) ($data['autoApprove'] ?? false),
        );
    }

    /**
     * Reconstruye la configuración desde una ejecución registrada.
     */
    public static function fromRun(\App\Models\InterlinkRun $run): self
    {
        return self::fromArray((array) ($run->config ?? []));
    }

    protected function validate(): void
    {
        if (! in_array($this->lang, ['es', 'en'], true)) {
            throw new InvalidArgumentException("El idioma '{$this->lang}' no es válido. Usa 'es' o 'en'.");
        }

        if (trim($this->trackSlug) === '') {
            throw new InvalidArgumentException('track_slug no puede estar vacío.');
        }

        $this->excludeTagIds = array_values(array_unique(array_filter($this->excludeTagIds)));
    }
}
