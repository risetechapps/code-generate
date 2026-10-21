<?php

namespace RiseTechApps\CodeGenerate\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use RiseTechApps\CodeGenerate\CodeGenerateServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [CodeGenerateServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', self::databaseConnection());
    }

    /**
     * DB_CONNECTION=pgsql, mysql ou sqlsrv roda a suíte contra um banco real.
     * Também usada pelos processos do teste de concorrência.
     *
     * @return array<string, mixed>
     */
    public static function databaseConnection(): array
    {
        $driver = getenv('DB_CONNECTION') ?: 'sqlite';

        if ($driver === 'sqlite') {
            return ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''];
        }

        return [
            'driver' => $driver,
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'port' => getenv('DB_PORT') ?: match ($driver) {
                'pgsql' => 5432,
                'sqlsrv' => 1433,
                default => 3306,
            },
            'database' => getenv('DB_DATABASE') ?: 'code_generate_test',
            'username' => getenv('DB_USERNAME') ?: 'root',
            'password' => getenv('DB_PASSWORD') ?: '',
            'prefix' => '',
            // Container de CI usa certificado autoassinado (ODBC Driver 18 exige confiança explícita)
            'trust_server_certificate' => true,
        ];
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('legacy_items');
        Schema::dropIfExists('code_sequences');
        Schema::dropIfExists('migrations');

        $this->artisan('migrate')->run();

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->codeGenerate('code', 7);
            $table->text('name')->nullable(); // sem tamanho: cobre o caso de string ilimitada
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->nullable();
            $table->codeGenerate('code', 7, scope: ['company_id']);
            $table->softDeletes();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->codeGenerate('number', 4, type: 'integer');
        });
    }
}
