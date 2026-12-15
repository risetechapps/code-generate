<?php

namespace RiseTechApps\CodeGenerate\DTO;

use RiseTechApps\CodeGenerate\Contracts\SequenceScope;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;
use RiseTechApps\CodeGenerate\Scopes\ColumnScope;

readonly class CodeConfig
{
    /** Atalhos de resetPattern e o formato de data correspondente. */
    private const RESET_SHORTCUTS = [
        'Y' => 'Y',
        'y' => 'y',
        'M' => 'Y-m',
        'm' => 'Ym',
        'D' => 'Y-m-d',
        'd' => 'Ymd',
    ];

    /**
     * @throws CodeGenerateException
     */
    public function __construct(
        public string $field = 'code',
        public int $length = 4,
        public string $prefix = '',
        public ?string $resetPattern = null,
        public ?SequenceScope $scope = null,
        // false = 'scope' => false na config: o model recusa o scope padrão (CodeGenerate::defaultScopeUsing)
        public bool $usesDefaultScope = true,
    ) {
        if ($resetPattern !== null && !isset(self::RESET_SHORTCUTS[$resetPattern])) {
            self::validateResetPattern($resetPattern);
        }
    }

    /** A mesma config com o scope informado (o scope padrão, quando o model não declara o seu). */
    public function withScope(SequenceScope $scope): self
    {
        return new self($this->field, $this->length, $this->prefix, $this->resetPattern, $scope, $this->usesDefaultScope);
    }

    /**
     * Formato customizado: só tokens de tamanho fixo (Y y o m M d W) e separadores (- / . _),
     * cada token uma vez e com o ano presente; sem o ano a sequência nunca reinicia.
     *
     * @throws CodeGenerateException
     */
    private static function validateResetPattern(string $pattern): void
    {
        $tokens = preg_replace('/[-\/._]/', '', $pattern);

        $invalid = match (true) {
            $tokens === '' || preg_match('/[^YyomMdW]/', $tokens) => 'use only Y, y, o, m, M, d, W and the separators - / . _',
            count(array_unique(str_split($tokens))) !== strlen($tokens) => 'each token may appear only once',
            !preg_match('/[Yyo]/', $tokens) => 'it must contain a year (Y, y or o)',
            default => null,
        };

        if ($invalid !== null) {
            throw new CodeGenerateException("Invalid resetPattern '{$pattern}': {$invalid}");
        }
    }

    /**
     * Chaves desconhecidas são ignoradas (ex: 'unique' e 'type', usadas pelos macros do Blueprint).
     *
     * @param  array<string, mixed>  $config
     *
     * @throws CodeGenerateException
     */
    public static function fromArray(array $config): self
    {
        return new self(
            field: $config['field'] ?? config('code-generate.default_field', 'code'),
            length: (int) ($config['length'] ?? config('code-generate.default_length', 4)),
            prefix: $config['prefix'] ?? config('code-generate.default_prefix', ''),
            resetPattern: $config['resetPattern'] ?? null,
            scope: ($config['scope'] ?? null) === false ? null : self::resolveScope($config['scope'] ?? null),
            usesDefaultScope: ($config['scope'] ?? null) !== false,
        );
    }

    /**
     * Aceita: lista de colunas, nome de classe ou instância de SequenceScope.
     *
     * @throws CodeGenerateException
     */
    private static function resolveScope(mixed $scope): ?SequenceScope
    {
        return match (true) {
            $scope === null => null,
            $scope instanceof SequenceScope => $scope,
            is_array($scope) => new ColumnScope($scope),
            is_string($scope) && is_subclass_of($scope, SequenceScope::class) => app($scope),
            default => throw new CodeGenerateException(
                'Invalid scope: expected column list or class implementing ' . SequenceScope::class
            ),
        };
    }

    public function getEffectivePrefix(): string
    {
        if ($this->resetPattern === null) {
            return $this->prefix;
        }

        // now() em vez de date(): respeita Carbon::setTestNow() e o travel dos testes
        return $this->prefix . now()->format(self::RESET_SHORTCUTS[$this->resetPattern] ?? $this->resetPattern);
    }

    /**
     * @return array{field: string, length: int, prefix: string, resetPattern: ?string, scope: array<int, string>|string|false|null}
     */
    public function toArray(): array
    {
        return [
            'field' => $this->field,
            'length' => $this->length,
            'prefix' => $this->prefix,
            'resetPattern' => $this->resetPattern,
            'scope' => match (true) {
                $this->scope instanceof ColumnScope => $this->scope->columns,
                $this->scope !== null => $this->scope::class,
                !$this->usesDefaultScope => false,
                default => null,
            },
        ];
    }
}
