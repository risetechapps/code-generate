<?php

namespace RiseTechApps\CodeGenerate;

use Illuminate\Support\Facades\Facade;
use RiseTechApps\CodeGenerate\DTO\CodeConfig;
use RiseTechApps\CodeGenerate\DTO\CodeGenerateResult;

/**
 * @method static CodeGenerateResult generate(\Illuminate\Database\Eloquent\Model|string $class, ?CodeConfig $config = null)
 * @method static CodeGenerateResult peek(\Illuminate\Database\Eloquent\Model|string $class, ?CodeConfig $config = null)
 * @method static array<int, array{key: string, from?: ?int, to?: int, skipped?: string}> sync(\Illuminate\Database\Eloquent\Model|string $class, bool $force = false)
 * @method static int purge(int $days, ?string $connection = null)
 * @method static CodeConfig getConfigFromModel(\Illuminate\Database\Eloquent\Model $model)
 * @method static array<CodeConfig> getConfigsFromModel(\Illuminate\Database\Eloquent\Model $model)
 * @method static void clearSchemaCache(string $table, string $field = 'code', ?string $connection = null)
 *
 * @see CodeGenerate
 */
class CodeGenerateFacade extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return 'code-generate';
    }
}
