<?php

namespace RiseTechApps\CodeGenerate\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RiseTechApps\CodeGenerate\CodeGenerate;
use RiseTechApps\CodeGenerate\Database\SchemaInspector;
use RiseTechApps\CodeGenerate\DTO\CodeConfig;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;
use RiseTechApps\CodeGenerate\Tests\Models\Order;

class FeaturesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => 'PED'];
    }

    private function counter(): ?int
    {
        $value = DB::table('code_sequences')->where('key', 'orders:code:PED')->value('value');

        return $value === null ? null : (int) $value;
    }

    // --- Schema ---------------------------------------------------------

    public function test_schema_inspector_reads_varchar_length(): void
    {
        $info = SchemaInspector::getFieldInfo(null, 'orders', 'code');

        $this->assertFalse($info->isNumeric());
        // SQLite não guarda/impõe tamanho de varchar
        $this->assertSame($this->isSqlite() ? PHP_INT_MAX : 7, $info->length);
    }

    private function isSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }

    public function test_schema_inspector_reads_integer_as_safe_digits(): void
    {
        $info = SchemaInspector::getFieldInfo(null, 'tickets', 'number');

        $this->assertTrue($info->isNumeric());
        $this->assertSame(9, $info->length);
    }

    public function test_schema_inspector_treats_unsized_string_as_unbounded(): void
    {
        $this->assertSame(PHP_INT_MAX, SchemaInspector::getFieldInfo(null, 'orders', 'name')->length);
    }

    public function test_config_longer_than_column_throws(): void
    {
        if ($this->isSqlite()) {
            $this->markTestSkipped('SQLite não guarda tamanho de varchar');
        }

        Order::$config = ['field' => 'code', 'length' => 8, 'prefix' => 'PED'];

        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('exceeds field');

        Order::create();
    }

    public function test_unknown_field_throws(): void
    {
        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('not found');

        SchemaInspector::getFieldInfo(null, 'orders', 'missing');
    }

    // --- peek -----------------------------------------------------------

    public function test_schema_cache_is_separated_by_connection(): void
    {
        config(['code-generate.cache_schema' => true, 'code-generate.cache_store' => 'array']);
        $this->app->forgetInstance(CodeGenerate::class);

        // Mesmo banco (:memory:) e mesma tabela nas duas connections; só o tipo da coluna muda
        foreach (['tenant_a' => 'string', 'tenant_b' => 'integer'] as $connection => $type) {
            config(["database.connections.{$connection}" => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);

            Schema::connection($connection)->create('items', fn (Blueprint $table) => $table->{$type}('code'));
            Schema::connection($connection)->create('code_sequences', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->unsignedBigInteger('value')->default(0);
                $table->timestamps();
            });
        }

        $item = fn (string $connection) => (new class extends Model
        {
            protected $table = 'items';
        })->setConnection($connection);
        $config = new CodeConfig(length: 7, prefix: 'PED');

        $this->assertSame('PED0001', CodeGenerate::peek($item('tenant_a'), $config)->code);

        // Com a chave antiga, tenant_b lia do cache a coluna string de tenant_a e aceitava o prefixo
        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('is not numeric');

        CodeGenerate::peek($item('tenant_b'), $config);
    }

    public function test_peek_does_not_consume_number(): void
    {
        $this->assertSame('PED0001', CodeGenerate::peek(Order::class)->code);
        $this->assertSame('PED0001', CodeGenerate::peek(Order::class)->code);
        $this->assertNull($this->counter());

        $this->assertSame('PED0001', Order::create()->code);
        $this->assertSame('PED0002', CodeGenerate::peek(Order::class)->code);
        $this->assertSame(1, $this->counter());
    }

    public function test_peek_considers_existing_codes_before_counter_exists(): void
    {
        DB::table('orders')->insert(['code' => 'PED0010']);

        $this->assertSame('PED0011', CodeGenerate::peek(Order::class)->code);
    }

    // --- sync -----------------------------------------------------------

    public function test_sync_advances_counter_after_import(): void
    {
        Order::create();
        DB::table('orders')->insert(['code' => 'PED0050']); // importação por fora

        $result = CodeGenerate::sync(Order::class);

        $this->assertSame([['key' => 'orders:code:PED', 'from' => 1, 'to' => 50]], $result);
        $this->assertSame('PED0051', Order::create()->code);
    }

    public function test_sync_never_lowers_counter_without_force(): void
    {
        Order::create();
        Order::create();
        Order::query()->where('code', 'PED0002')->delete();

        CodeGenerate::sync(Order::class);

        $this->assertSame(2, $this->counter());
    }

    public function test_sync_force_sets_counter_to_table_max(): void
    {
        Order::create();
        Order::create();
        Order::query()->where('code', 'PED0002')->delete();

        CodeGenerate::sync(Order::class, force: true);

        $this->assertSame(1, $this->counter());
        $this->assertSame('PED0002', Order::create()->code);
    }

    public function test_sync_creates_missing_counter(): void
    {
        DB::table('orders')->insert(['code' => 'PED0007']);

        $this->assertSame([['key' => 'orders:code:PED', 'from' => null, 'to' => 7]], CodeGenerate::sync(Order::class));
    }

    public function test_sync_command(): void
    {
        DB::table('orders')->insert(['code' => 'PED0020']);

        $this->artisan('code-generate:sync', ['models' => [Order::class]])
            ->expectsOutputToContain('orders:code:PED')
            ->assertSuccessful();

        $this->assertSame(20, $this->counter());
    }

    public function test_sync_command_fails_for_invalid_model(): void
    {
        $this->artisan('code-generate:sync', ['models' => ['App\\Nope']])
            ->assertFailed();
    }

    // --- purge ----------------------------------------------------------

    public function test_purge_removes_only_stale_counters(): void
    {
        DB::table('code_sequences')->insert([
            ['key' => 'old', 'value' => 5, 'created_at' => now()->subDays(500), 'updated_at' => now()->subDays(500)],
            ['key' => 'recent', 'value' => 5, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->assertSame(1, CodeGenerate::purge(400));
        $this->assertSame(['recent'], DB::table('code_sequences')->pluck('key')->all());
    }

    public function test_generation_reseeds_after_purge(): void
    {
        Order::create();
        Order::create();
        DB::table('code_sequences')->update(['updated_at' => now()->subDays(500)]);

        $this->artisan('code-generate:purge', ['--days' => 400])->assertSuccessful();
        $this->assertNull($this->counter());

        $this->assertSame('PED0003', Order::create()->code);
    }

    public function test_purge_command_rejects_invalid_days(): void
    {
        $this->artisan('code-generate:purge', ['--days' => 0])->assertFailed();
    }
}
