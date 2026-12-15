<?php

namespace RiseTechApps\CodeGenerate\Tests;

use Illuminate\Support\Facades\DB;
use RiseTechApps\CodeGenerate\CodeGenerate;
use RiseTechApps\CodeGenerate\DTO\CodeConfig;
use RiseTechApps\CodeGenerate\Scopes\ColumnScope;
use RiseTechApps\CodeGenerate\Tests\Models\Client;
use RiseTechApps\CodeGenerate\Tests\Models\Order;

/**
 * Scope padrão registrado por fora (CodeGenerate::defaultScopeUsing): quem conhece
 * a regra dos grupos (ex: um multi-tenant que numera por filial) decide, o pacote
 * só aplica nos models que não declaram scope.
 */
class DefaultScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Client::$scope = null;
        Client::$hideEverything = false;
        Order::$config = ['field' => 'code', 'length' => 7, 'prefix' => 'PED'];
    }

    protected function tearDown(): void
    {
        CodeGenerate::defaultScopeUsing(null);

        parent::tearDown();
    }

    public function test_model_without_scope_uses_the_default_one(): void
    {
        CodeGenerate::defaultScopeUsing(fn () => new ColumnScope(['company_id']));

        $this->assertSame('CLI0001', Client::create(['company_id' => 1])->code);
        $this->assertSame('CLI0001', Client::create(['company_id' => 2])->code);
        $this->assertSame('CLI0002', Client::create(['company_id' => 1])->code);
    }

    public function test_resolver_returning_null_keeps_a_single_sequence(): void
    {
        CodeGenerate::defaultScopeUsing(fn () => null);

        $this->assertSame('CLI0001', Client::create(['company_id' => 1])->code);
        $this->assertSame('CLI0002', Client::create(['company_id' => 2])->code);
    }

    public function test_declared_scope_wins_over_the_default(): void
    {
        Client::$scope = ['company_id'];
        CodeGenerate::defaultScopeUsing(fn () => throw new \LogicException('default scope must not be resolved'));

        $this->assertSame('CLI0001', Client::create(['company_id' => 1])->code);
    }

    public function test_scope_false_opts_out_of_the_default(): void
    {
        Client::$scope = false;
        CodeGenerate::defaultScopeUsing(fn () => new ColumnScope(['company_id']));

        $this->assertSame('CLI0001', Client::create(['company_id' => 1])->code);
        $this->assertSame('CLI0002', Client::create(['company_id' => 2])->code);
        $this->assertFalse(CodeConfig::fromArray(['scope' => false])->toArray()['scope']);
    }

    public function test_without_resolver_nothing_changes(): void
    {
        $this->assertSame('CLI0001', Client::create(['company_id' => 1])->code);
        $this->assertSame('CLI0002', Client::create(['company_id' => 2])->code);
    }

    public function test_forget_scoped_counters_reseeds_each_group_from_the_table(): void
    {
        CodeGenerate::defaultScopeUsing(fn ($model) => $model instanceof Client ? new ColumnScope(['company_id']) : null);
        Client::create(['company_id' => 1]);
        Order::create();

        // Código criado por fora do contador (ex: enquanto valia outra regra de grupos)
        DB::table('clients')->insert(['company_id' => 1, 'code' => 'CLI0050']);

        $this->assertSame(1, CodeGenerate::forgetScopedCounters(Client::class));
        $this->assertSame(['orders:code:PED'], DB::table('code_sequences')->pluck('key')->all(), 'unscoped counters stay');
        $this->assertSame('CLI0051', Client::create(['company_id' => 1])->code);
    }

    public function test_forget_scoped_counters_ignores_models_without_scope(): void
    {
        Order::create();

        $this->assertSame(0, CodeGenerate::forgetScopedCounters(Order::class));
        $this->assertSame(1, DB::table('code_sequences')->count());
    }
}
