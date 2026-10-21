<?php

namespace RiseTechApps\CodeGenerate\Tests\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RiseTechApps\CodeGenerate\Contracts\SequenceScope;

/**
 * Scope customizado cujo grupo vem de um "contexto de escrita" externo ao model
 * (simula, por exemplo, a empresa ativa da request).
 */
class ContextCompanyScope implements SequenceScope
{
    public static ?int $currentCompany = null;

    public function key(Model $model): string
    {
        return static::$currentCompany === null ? '' : 'company=' . static::$currentCompany;
    }

    public function apply(Builder $query, Model $model): void
    {
        $query->where('company_id', static::$currentCompany);
    }
}
