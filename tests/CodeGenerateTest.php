<?php

namespace RiseTechApps\CodeGenerate\Tests;

use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RiseTechApps\CodeGenerate\CodeGenerate;
use RiseTechApps\CodeGenerate\DTO\CodeConfig;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;
use RiseTechApps\CodeGenerate\Tests\Models\LegacyOrder;
use RiseTechApps\CodeGenerate\Tests\Models\Order;
use RiseTechApps\CodeGenerate\Tests\Models\Ticket;

class CodeGenerateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => 'PED'];
    }

    public function test_empty_table_starts_at_one(): void
    {
        $this->assertSame('PED0001', Order::create()->code);
        $this->assertSame('PED0002', Order::create()->code);
    }

    public function test_seeds_counter_from_existing_codes(): void
    {
        DB::table('orders')->insert([['code' => 'PED0041'], ['code' => 'PED0007']]);

        $this->assertSame('PED0042', Order::create()->code);
        $this->assertSame(42, (int) DB::table('code_sequences')->where('key', 'orders:code:PED')->value('value'));
    }

    public function test_number_is_not_reused_before_insert(): void
    {
        // Simula dois requests que geram antes de qualquer INSERT acontecer
        $first = CodeGenerate::generate(Order::class)->code;
        $second = CodeGenerate::generate(Order::class)->code;

        $this->assertSame('PED0001', $first);
        $this->assertSame('PED0002', $second);
    }

    public function test_each_prefix_has_its_own_sequence(): void
    {
        Order::create();
        Order::create();

        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => 'ORC'];
        $this->assertSame('ORC0001', Order::create()->code);

        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => 'PED'];
        $this->assertSame('PED0003', Order::create()->code);
    }

    public function test_reset_pattern_starts_new_period_at_one(): void
    {
        DB::table('orders')->insert(['code' => 'P250099']);

        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => 'P', 'resetPattern' => 'y'];

        $this->travelTo('2026-03-10');
        $this->assertSame('P260001', Order::create()->code);
    }

    public function test_reset_pattern_follows_year_turn(): void
    {
        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => 'P', 'resetPattern' => 'y'];

        $this->travelTo('2025-12-31 23:59:59');
        $this->assertSame('P250001', Order::create()->code);
        $this->assertSame('P250002', Order::create()->code);

        $this->travelTo('2026-01-01 00:00:00');
        $this->assertSame('P260001', Order::create()->code);
    }

    public function test_reset_pattern_follows_month_turn(): void
    {
        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => '', 'resetPattern' => 'm'];

        $this->travelTo('2026-01-31');
        $this->assertSame('2026011', Order::create()->code);

        $this->travelTo('2026-02-01');
        $this->assertSame('2026021', Order::create()->code);
    }

    public function test_custom_reset_pattern(): void
    {
        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => '', 'resetPattern' => 'yM'];

        $this->travelTo('2026-10-21');
        $this->assertSame('26Oct01', Order::create()->code);
    }

    #[DataProvider('invalidResetPatterns')]
    public function test_invalid_reset_pattern_throws(string $pattern, string $reason): void
    {
        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage($reason);

        new CodeConfig(resetPattern: $pattern);
    }

    public static function invalidResetPatterns(): array
    {
        return [
            'token repetido' => ['YYYY', 'only once'],
            'token não suportado' => ['Y-H', 'use only'],
            'sem ano' => ['m-d', 'must contain a year'],
            'só separador' => ['-', 'use only'],
        ];
    }

    public function test_like_wildcards_in_prefix_are_escaped(): void
    {
        DB::table('orders')->insert([['code' => 'AB00050'], ['code' => 'A_00005']]);

        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => 'A_'];

        $this->assertSame('A_00006', Order::create()->code);
    }

    public function test_code_grows_past_the_length_instead_of_failing(): void
    {
        // length 6 com prefixo de 3 = 3 dígitos; a coluna (7) cabe mais um
        Order::$config = ['field' => 'code', 'length' => 6, 'prefix' => 'PED'];
        DB::table('orders')->insert(['code' => 'PED999']);

        $this->assertSame('PED1000', Order::create()->code);
        $this->assertSame('PED1001', Order::create()->code);

        // Contador perdido (purge): a semente acha o código mais longo, sem repetir
        DB::table('code_sequences')->delete();
        $this->assertSame('PED1002', Order::create()->code);
    }

    public function test_numeric_column_without_prefix_grows_past_the_length(): void
    {
        DB::table('tickets')->insert(['number' => 9999]);

        $this->assertSame(10000, (int) Ticket::create()->number);

        DB::table('code_sequences')->delete();
        $this->assertSame(10001, (int) Ticket::create()->number);
    }

    public function test_numeric_column_with_prefix_still_overflows(): void
    {
        DB::table('tickets')->insert(['number' => 1999]);

        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('cannot grow');

        CodeGenerate::generate(Ticket::class, new CodeConfig(field: 'number', length: 4, prefix: '1'));
    }

    public function test_overflow_throws_when_the_code_does_not_fit_the_column(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite não guarda tamanho de varchar');
        }

        DB::table('orders')->insert(['code' => 'PED9999']);

        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('exceeds the column max length');

        Order::create();
    }

    public function test_prefix_longer_than_length_throws(): void
    {
        Order::$config = ['field' => 'code', 'length' => 3, 'prefix' => 'PED'];

        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('too long');

        Order::create();
    }

    public function test_numeric_column_is_supported(): void
    {
        DB::table('tickets')->insert(['number' => 15]);

        $this->assertSame(16, (int) Ticket::create()->number);
        $this->assertSame(17, (int) Ticket::create()->number);
    }

    public function test_numeric_column_rejects_prefix_starting_with_zero(): void
    {
        // Gravado como inteiro, '0101' vira 101 e o contador não consegue ser recalculado
        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('starts with zero');

        CodeGenerate::generate(Ticket::class, new CodeConfig(field: 'number', length: 4, prefix: '01'));
    }

    public function test_seed_ignores_text_order_when_length_changed(): void
    {
        // Códigos antigos com length 6 e novos com length 7: em texto 'PED250' > 'PED0252'
        DB::table('orders')->insert([['code' => 'PED249'], ['code' => 'PED250'], ['code' => 'PED0251'], ['code' => 'PED0252']]);

        $this->assertSame('PED0253', Order::create()->code);
    }

    public function test_seed_reads_codes_longer_than_current_length(): void
    {
        // length reduzido de 7 para 6: o número inteiro do código antigo é considerado
        DB::table('orders')->insert(['code' => 'PED0300']);

        Order::$config = ['field' => 'code', 'length' => 6, 'prefix' => 'PED'];

        $this->assertSame('PED301', CodeGenerate::peek(Order::class)->code);
    }

    public function test_rolled_back_transaction_does_not_consume_number(): void
    {
        try {
            DB::transaction(function () {
                Order::create();
                throw new Exception('rollback');
            });
        } catch (Exception) {
        }

        $this->assertSame('PED0001', Order::create()->code);
    }

    public function test_protection_is_restored_when_update_code_fails(): void
    {
        $order = Order::create();

        $failOnce = true;
        Order::updating(function () use (&$failOnce) {
            if ($failOnce) {
                $failOnce = false;
                throw new Exception('update failed');
            }
        });

        try {
            $order->updateCode('code', 'NEW0001');
            $this->fail('Expected exception');
        } catch (Exception $e) {
            $this->assertSame('update failed', $e->getMessage());
        }

        $order->update(['code' => 'HACKED1']);

        $this->assertSame('PED0001', $order->fresh()->code);
    }

    public function test_update_code_changes_code(): void
    {
        $order = Order::create();
        $order->updateCode('code', 'PED0500');

        $this->assertSame('PED0500', $order->fresh()->code);

        // proteção volta a valer depois
        $order->update(['code' => 'HACKED1']);
        $this->assertSame('PED0500', $order->fresh()->code);
    }

    public function test_schema_is_read_only_once_per_process(): void
    {
        Order::create();

        DB::enableQueryLog();
        Order::create();
        $queries = array_column(DB::getQueryLog(), 'query');

        $this->assertEmpty(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, 'pragma') || str_contains($sql, 'information_schema')
        ));
    }

    public function test_legacy_properties_fall_back_to_config_defaults(): void
    {
        config(['code-generate.default_length' => 7, 'code-generate.default_prefix' => 'LEG']);

        $this->assertSame('LEG0001', LegacyOrder::create()->code);
    }

    public function test_protected_legacy_properties_are_read(): void
    {
        $model = new class extends LegacyOrder
        {
            protected $codeLength = 7;

            protected $codePrefix = 'PRT';
        };

        $this->assertSame('PRT0001', $model::create()->code);
    }

    public function test_protected_config_property_is_read(): void
    {
        $model = new class extends LegacyOrder
        {
            protected array $codeGenerateConfig = ['field' => 'code', 'length' => 7, 'prefix' => 'CFG'];
        };

        $this->assertSame('CFG0001', $model::create()->code);
    }

    public function test_property_with_list_of_configs_is_resolved(): void
    {
        $configs = app(CodeGenerate::class)->getConfigsFromModel(new LegacyOrder([]));
        $this->assertCount(1, $configs);

        $model = new class extends LegacyOrder
        {
            public array $codeGenerateConfig = [
                ['field' => 'code', 'length' => 7, 'prefix' => 'AAA'],
                ['field' => 'other', 'length' => 5, 'prefix' => 'B'],
            ];
        };

        $configs = app(CodeGenerate::class)->getConfigsFromModel($model);

        $this->assertSame(['code', 'other'], array_map(fn ($c) => $c->field, $configs));
        $this->assertSame('AAA', app(CodeGenerate::class)->getConfigFromModel($model)->prefix);
    }

    public function test_errors_are_swallowed_when_throw_on_error_is_disabled(): void
    {
        config(['code-generate.throw_on_error' => false]);
        Order::$config = ['field' => 'code', 'length' => 3, 'prefix' => 'PED'];

        // Erro de geração é engolido; o INSERT segue sem código e quem barra é o NOT NULL do banco
        $this->expectException(QueryException::class);

        Order::create(['name' => 'x']);
    }

    public function test_database_errors_are_not_swallowed_when_throw_on_error_is_disabled(): void
    {
        config(['code-generate.throw_on_error' => false]);
        Schema::drop('code_sequences');

        // Sem a tabela de contadores o erro sobe; antes era engolido e só o NOT NULL barrava
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('code_sequences');

        Order::create(['name' => 'x']);
    }

    public function test_code_is_preserved_on_update(): void
    {
        $order = Order::create();
        $order->update(['code' => 'HACKED1', 'name' => 'x']);

        $this->assertSame('PED0001', $order->fresh()->code);
    }

    public function test_null_code_can_be_filled_on_update(): void
    {
        // Tabela que adotou o package com dados: registros antigos sem código
        Schema::create('legacy_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 7)->nullable();
            $table->string('name')->nullable();
        });
        $id = DB::table('legacy_items')->insertGetId(['code' => null, 'name' => 'antigo']);

        $model = new class extends Order
        {
            protected $table = 'legacy_items';
        };
        $item = $model->newQuery()->find($id);
        $item->update(['code' => 'PED0099', 'name' => 'editado']);

        $this->assertSame('PED0099', $item->fresh()->code);

        // Depois de preenchido, volta a ser protegido
        $item->update(['code' => 'HACKED1']);
        $this->assertSame('PED0099', $item->fresh()->code);
    }

    public function test_seed_ignores_longer_codes_that_are_not_numbers(): void
    {
        // Antes: 'CAIXA01' (mais longo) virava 0 e o contador recomeçava em 0001, repetido
        Order::$config = ['field' => 'code', 'length' => 4, 'prefix' => ''];
        DB::table('orders')->insert([['code' => '0003'], ['code' => 'CAIXA01']]);

        $this->assertSame('0004', Order::create()->code);
    }

    public function test_seed_ignores_codes_whose_suffix_is_not_a_number(): void
    {
        DB::table('orders')->insert([['code' => 'PED0005'], ['code' => 'PEDIDOX']]);

        $this->assertSame('PED0006', Order::create()->code);
    }

    public function test_blank_code_is_generated(): void
    {
        $this->assertSame('PED0001', Order::create(['code' => ''])->code);
        $this->assertSame('PED0002', Order::create(['code' => '   '])->code);
    }

    public function test_blank_code_can_be_filled_on_update(): void
    {
        $id = DB::table('orders')->insertGetId(['code' => '']);

        $order = Order::query()->find($id);
        $order->update(['code' => 'PED0077']);

        $this->assertSame('PED0077', $order->fresh()->code);
    }
}
