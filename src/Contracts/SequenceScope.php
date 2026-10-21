<?php

namespace RiseTechApps\CodeGenerate\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Separa a sequência de códigos em grupos (ex: por empresa, loja, filial).
 *
 * Cada grupo tem o próprio contador: o grupo 1 e o grupo 2 podem ter CLI0001.
 */
interface SequenceScope
{
    /**
     * Identifica o grupo do registro; vira parte da chave do contador.
     *
     * Deve depender apenas do registro sendo criado (ou do contexto de escrita),
     * nunca de quem está visualizando. Retornar string vazia lança exceção.
     */
    public function key(Model $model): string;

    /**
     * Filtra os registros do mesmo grupo do $model.
     *
     * Usado para achar o maior código já existente (semente do contador e sync).
     * $query não tem global scopes aplicados e inclui registros soft deleted.
     *
     * @param  Builder<Model>  $query
     */
    public function apply(Builder $query, Model $model): void;
}
