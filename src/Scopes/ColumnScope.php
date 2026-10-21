<?php

namespace RiseTechApps\CodeGenerate\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RiseTechApps\CodeGenerate\Contracts\EnumerableSequenceScope;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;

/**
 * Separa a sequência pelos valores de uma ou mais colunas do próprio model.
 *
 * Config: 'scope' => ['company_id'] ou 'scope' => ['company_id', 'store_id'].
 */
readonly class ColumnScope implements EnumerableSequenceScope
{
    /** @var array<int, string> */
    public array $columns;

    /**
     * @param  array<int, string>  $columns
     */
    public function __construct(array $columns)
    {
        if ($columns === []) {
            throw new CodeGenerateException('ColumnScope requires at least one column');
        }

        $this->columns = array_values($columns);
    }

    /**
     * @throws CodeGenerateException
     */
    public function key(Model $model): string
    {
        $parts = [];

        foreach ($this->columns as $column) {
            $value = $model->getAttribute($column);

            if ($value === null || $value === '') {
                throw new CodeGenerateException(
                    "Scope column '{$column}' is empty on " . $model::class . '; cannot choose the code sequence'
                );
            }

            $parts[] = "{$column}={$value}";
        }

        return implode(',', $parts);
    }

    /**
     * @param  Builder<Model>  $query
     */
    public function apply(Builder $query, Model $model): void
    {
        foreach ($this->columns as $column) {
            $query->where($model->qualifyColumn($column), $model->getAttribute($column));
        }
    }

    public function samples(Model $model): iterable
    {
        $rows = $model->newQueryWithoutScopes()
            ->toBase()
            ->select($this->columns)
            ->distinct()
            ->get();

        foreach ($rows as $row) {
            $values = (array) $row;

            // Grupos com coluna nula nunca recebem código; não há o que sincronizar
            if (in_array(null, $values, true)) {
                continue;
            }

            yield $model->newInstance()->forceFill($values);
        }
    }
}
