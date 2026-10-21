<?php

namespace RiseTechApps\CodeGenerate\Tests\Models;

use Illuminate\Database\Eloquent\Model;
use RiseTechApps\CodeGenerate\Traits\HasCodeGenerate;

class Order extends Model
{
    use HasCodeGenerate;

    public $timestamps = false;

    protected $table = 'orders';

    protected $fillable = ['code', 'name'];

    /** @var array<string, mixed> */
    public static array $config = ['field' => 'code', 'length' => 7, 'prefix' => 'PED'];

    /** @return array<string, mixed> */
    public function codeGenerateConfig(): array
    {
        return static::$config;
    }
}
