<?php

namespace RiseTechApps\CodeGenerate;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\ServiceProvider;
use RiseTechApps\CodeGenerate\Console\PurgeCommand;
use RiseTechApps\CodeGenerate\Console\SyncCommand;

class CodeGenerateServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the application services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->offerPublishing();
        $this->registerBlueprintMacros();
    }

    /**
     * Register the application services.
     */
    #[\Override]
    public function register(): void
    {
        $this->mergeConfig();

        $this->app->singleton(CodeGenerate::class, fn () => new CodeGenerate);

        $this->app->alias(CodeGenerate::class, 'code-generate');
    }

    /**
     * Registra os macros do Blueprint.
     */
    protected function registerBlueprintMacros(): void
    {
        // Macro codeGenerate para coluna única
        if (!Blueprint::hasMacro('codeGenerate')) {
            Blueprint::macro('codeGenerate', function (
                ?string $column = null,
                ?int $length = null,
                bool $unique = true,
                string $type = 'string',
                array $scope = []
            ) {
                /** @var Blueprint $this */
                return CodeGenerateServiceProvider::addCodeColumn($this, $column, $length, $unique, $type, $scope);
            });
        }

        // Macro codeGenerates para múltiplas colunas
        if (!Blueprint::hasMacro('codeGenerates')) {
            Blueprint::macro('codeGenerates', function (array $columns) {
                /** @var Blueprint $this */
                $definitions = [];

                foreach ($columns as $config) {
                    $definitions[] = CodeGenerateServiceProvider::addCodeColumn(
                        $this,
                        $config['column'] ?? null,
                        $config['length'] ?? null,
                        $config['unique'] ?? true,
                        $config['type'] ?? 'string',
                        $config['scope'] ?? [],
                    );
                }

                return $definitions;
            });
        }
    }

    /**
     * Cria a coluna de código (usado pelos macros codeGenerate e codeGenerates).
     *
     * @param  array<int, string>  $scope
     */
    public static function addCodeColumn(
        Blueprint $table,
        ?string $column,
        ?int $length,
        bool $unique,
        string $type,
        array $scope
    ): ColumnDefinition {
        $columnName = $column ?? config('code-generate.default_field', CodeGenerate::DEFAULT_FIELD);
        $columnLength = $length ?? config('code-generate.default_length', CodeGenerate::DEFAULT_LENGTH);

        $definition = match ($type) {
            'string', 'varchar' => $table->string($columnName, $columnLength),
            'char' => $table->char($columnName, $columnLength),
            'integer', 'int' => $table->integer($columnName),
            'bigint' => $table->bigInteger($columnName),
            'smallint' => $table->smallInteger($columnName),
            default => throw new \InvalidArgumentException("Unsupported column type: {$type}"),
        };

        // Com scope o código se repete entre grupos: unicidade é por (scope..., código)
        if ($unique) {
            $table->unique([...$scope, $columnName]);
        }

        return $definition;
    }

    /**
     * Mescla a configuração do package.
     */
    protected function mergeConfig(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/config.php',
            'code-generate'
        );
    }

    /**
     * Oferece publicação de arquivos.
     */
    protected function offerPublishing(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/config.php' => config_path('code-generate.php'),
            ], 'code-generate-config');

            $this->commands([
                SyncCommand::class,
                PurgeCommand::class,
            ]);
        }
    }
}
