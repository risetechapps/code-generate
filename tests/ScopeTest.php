<?php

namespace RiseTechApps\CodeGenerate\Tests;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RiseTechApps\CodeGenerate\CodeGenerate;
use RiseTechApps\CodeGenerate\Contracts\SequenceScope;
use RiseTechApps\CodeGenerate\DTO\CodeConfig;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;
use RiseTechApps\CodeGenerate\Scopes\ColumnScope;
use RiseTechApps\CodeGenerate\Tests\Models\Client;
use RiseTechApps\CodeGenerate\Tests\Scopes\ContextCompanyScope;

class ScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Client::$scope = ['company_id'];
        Client::$hideEverything = false;
        ContextCompanyScope::$currentCompany = null;
    }

    // --- ColumnScope ----------------------------------------------------

    public function test_each_group_has_its_own_sequence(): void
    {
        $this->assertSame('CLI0001', Client::create(['company_id' => 1])->code);
        $this->assertSame('CLI0001', Client::create(['company_id' => 2])->code);
        $this->assertSame('CLI0002', Client::create(['company_id' => 1])->code);
        $this->assertSame('CLI0002', Client::create(['company_id' => 2])->code);

        $this->assertSame(
            ['clients:code:CLI:company_id=1', 'clients:code:CLI:company_id=2'],
            DB::table('code_sequences')->orderBy('key')->pluck('key')->all()
        );
    }

    public function test_empty_scope_column_throws(): void
    {
        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage("Scope column 'company_id' is empty");

        Client::create(['company_id' => null]);
    }

    public function test_seed_only_considers_the_same_group(): void
    {
        DB::table('clients')->insert([
            ['company_id' => 1, 'code' => 'CLI0040'],
            ['company_id' => 2, 'code' => 'CLI0090'],
        ]);

        $this->assertSame('CLI0041', Client::create(['company_id' => 1])->code);
        $this->assertSame('CLI0091', Client::create(['company_id' => 2])->code);
        $this->assertSame('CLI0001', Client::create(['company_id' => 3])->code);
    }

    public function test_seed_ignores_global_scopes_and_counts_soft_deleted(): void
    {
        DB::table('clients')->insert([
            ['company_id' => 1, 'code' => 'CLI0010', 'deleted_at' => null],
            ['company_id' => 1, 'code' => 'CLI0020', 'deleted_at' => now()],
        ]);

        Client::$hideEverything = true; // visibilidade de quem está logado não pode zerar a contagem

        $this->assertSame('CLI0021', Client::create(['company_id' => 1])->code);
    }

    public function test_multiple_columns(): void
    {
        $scope = new ColumnScope(['company_id', 'id']);

        $this->assertSame('company_id=1,id=7', $scope->key(new Client(['company_id' => 1])->forceFill(['id' => 7])));
    }

    public function test_long_group_key_is_hashed(): void
    {
        $scope = new class implements SequenceScope
        {
            public function key(Model $model): string
            {
                return str_repeat('x', 150);
            }

            public function apply(Builder $query, Model $model): void {}
        };

        Client::$scope = $scope;
        Client::create();

        $this->assertSame(
            'clients:code:CLI:sha1=' . sha1(str_repeat('x', 150)),
            DB::table('code_sequences')->value('key')
        );
    }

    public function test_invalid_scope_config_throws(): void
    {
        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('Invalid scope');

        CodeConfig::fromArray(['scope' => \stdClass::class]);
    }

    // --- Scope customizado (classe) --------------------------------------

    public function test_custom_scope_class_uses_write_context(): void
    {
        Client::$scope = ContextCompanyScope::class;

        ContextCompanyScope::$currentCompany = 1;
        $this->assertSame('CLI0001', Client::create(['company_id' => 1])->code);
        $this->assertSame('CLI0002', Client::create(['company_id' => 1])->code);

        ContextCompanyScope::$currentCompany = 2;
        $this->assertSame('CLI0001', Client::create(['company_id' => 2])->code);
    }

    public function test_custom_scope_seeds_from_its_query(): void
    {
        DB::table('clients')->insert([
            ['company_id' => 5, 'code' => 'CLI0033'],
            ['company_id' => 6, 'code' => 'CLI0099'],
        ]);

        Client::$scope = ContextCompanyScope::class;
        ContextCompanyScope::$currentCompany = 5;

        $this->assertSame('CLI0034', Client::create(['company_id' => 5])->code);
    }

    public function test_custom_scope_without_context_throws(): void
    {
        Client::$scope = ContextCompanyScope::class;

        $this->expectException(CodeGenerateException::class);
        $this->expectExceptionMessage('empty group');

        Client::create(['company_id' => 1]);
    }

    // --- peek / sync ----------------------------------------------------

    public function test_peek_respects_group(): void
    {
        Client::create(['company_id' => 1]);
        Client::create(['company_id' => 1]);

        $this->assertSame('CLI0003', CodeGenerate::peek(new Client(['company_id' => 1]))->code);
        $this->assertSame('CLI0001', CodeGenerate::peek(new Client(['company_id' => 2]))->code);
    }

    public function test_sync_by_class_covers_every_group_of_column_scope(): void
    {
        DB::table('clients')->insert([
            ['company_id' => 1, 'code' => 'CLI0005'],
            ['company_id' => 2, 'code' => 'CLI0008'],
            ['company_id' => null, 'code' => 'CLI0009'],
        ]);

        $results = collect(CodeGenerate::sync(Client::class))->sortBy('key')->values()->all();

        $this->assertSame([
            ['key' => 'clients:code:CLI:company_id=1', 'from' => null, 'to' => 5],
            ['key' => 'clients:code:CLI:company_id=2', 'from' => null, 'to' => 8],
        ], $results);
    }

    public function test_sync_by_class_skips_non_enumerable_scope(): void
    {
        Client::$scope = ContextCompanyScope::class;

        $results = CodeGenerate::sync(Client::class);

        $this->assertCount(1, $results);
        $this->assertArrayHasKey('skipped', $results[0]);

        $this->artisan('code-generate:sync', ['models' => [Client::class]])
            ->expectsOutputToContain('skipped')
            ->assertSuccessful();
    }

    public function test_sync_by_instance_uses_its_group(): void
    {
        DB::table('clients')->insert(['company_id' => 7, 'code' => 'CLI0012']);

        Client::$scope = ContextCompanyScope::class;
        ContextCompanyScope::$currentCompany = 7;

        $this->assertSame(
            [['key' => 'clients:code:CLI:company=7', 'from' => null, 'to' => 12]],
            CodeGenerate::sync(new Client)
        );
    }

    // --- Macro ----------------------------------------------------------

    public function test_macro_creates_composite_unique_index(): void
    {
        $unique = collect(Schema::getIndexes('clients'))->firstWhere('unique', true);

        $this->assertSame(['company_id', 'code'], $unique['columns']);
    }
}
