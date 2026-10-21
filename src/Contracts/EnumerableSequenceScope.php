<?php

namespace RiseTechApps\CodeGenerate\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Scope capaz de listar os grupos existentes na tabela.
 *
 * Permite que code-generate:sync sincronize todos os grupos a partir da classe
 * do model. Scopes que não implementam esta interface só podem ser sincronizados
 * passando uma instância do model (o grupo é derivado dela).
 */
interface EnumerableSequenceScope extends SequenceScope
{
    /**
     * Retorna um model de exemplo para cada grupo existente na tabela.
     *
     * @return iterable<Model>
     */
    public function samples(Model $model): iterable;
}
