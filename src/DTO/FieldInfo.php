<?php

namespace RiseTechApps\CodeGenerate\DTO;

readonly class FieldInfo
{
    public function __construct(
        public string $type,
        public int $length,
        public bool $numeric = false
    ) {}

    /**
     * @param  array{type: string, length: int|string, numeric?: bool}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            type: $data['type'],
            length: (int) $data['length'],
            numeric: (bool) ($data['numeric'] ?? false)
        );
    }

    /**
     * @return array{type: string, length: int, numeric: bool}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'length' => $this->length,
            'numeric' => $this->numeric,
        ];
    }

    public function isNumeric(): bool
    {
        return $this->numeric;
    }
}
