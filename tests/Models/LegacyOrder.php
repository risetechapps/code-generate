<?php

namespace RiseTechApps\CodeGenerate\Tests\Models;

use Illuminate\Database\Eloquent\Model;
use RiseTechApps\CodeGenerate\Traits\HasCodeGenerate;

/**
 * Model sem configuração explícita: usa propriedades legadas/defaults da config.
 */
class LegacyOrder extends Model
{
    use HasCodeGenerate;

    public $timestamps = false;

    protected $table = 'orders';

    protected $fillable = ['code', 'name'];
}
