<?php

namespace RiseTechApps\CodeGenerate\Tests\Models;

use Illuminate\Database\Eloquent\Model;
use RiseTechApps\CodeGenerate\Traits\HasCodeGenerate;

class Ticket extends Model
{
    use HasCodeGenerate;

    public $timestamps = false;

    protected $table = 'tickets';

    protected $fillable = ['number'];

    /** @return array<string, mixed> */
    public function codeGenerateConfig(): array
    {
        return ['field' => 'number', 'length' => 4, 'prefix' => ''];
    }
}
