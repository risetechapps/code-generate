<?php

namespace RiseTechApps\CodeGenerate\Tests\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use RiseTechApps\CodeGenerate\Traits\HasCodeGenerate;

class Client extends Model
{
    use HasCodeGenerate;
    use SoftDeletes;

    public $timestamps = false;

    protected $table = 'clients';

    protected $fillable = ['code', 'company_id'];

    /** Scope configurado no teste: lista de colunas, classe ou instância. */
    public static mixed $scope = ['company_id'];

    /** Simula um global scope de visibilidade que esconde tudo. */
    public static bool $hideEverything = false;

    protected static function booted(): void
    {
        static::addGlobalScope('visibility', function (Builder $query) {
            if (static::$hideEverything) {
                $query->whereRaw('1 = 0');
            }
        });
    }

    /** @return array<string, mixed> */
    public function codeGenerateConfig(): array
    {
        return ['field' => 'code', 'length' => 7, 'prefix' => 'CLI', 'scope' => static::$scope];
    }
}
