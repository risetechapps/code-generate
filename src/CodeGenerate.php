<?php

namespace RiseTechApps\CodeGenerate;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RiseTechApps\CodeGenerate\Contracts\EnumerableSequenceScope;
use RiseTechApps\CodeGenerate\Contracts\SequenceScope;
use RiseTechApps\CodeGenerate\Database\SchemaInspector;
use RiseTechApps\CodeGenerate\DTO\CodeConfig;
use RiseTechApps\CodeGenerate\DTO\CodeGenerateResult;
use RiseTechApps\CodeGenerate\DTO\FieldInfo;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;

/**
 * @phpstan-type Target array{db: Connection, model: Model, scope: ?SequenceScope, table: string, field: string, prefix: string, idLength: int, fieldInfo: FieldInfo, key: string}
 */
class CodeGenerate
{
    public const DEFAULT_LENGTH = 4;

    public const DEFAULT_PREFIX = '';

    public const DEFAULT_FIELD = 'code';

    public const SEQUENCES_TABLE = 'code_sequences';

    private ?Repository $cache = null;

    /**
     * Memo em memória das informações de schema (vive enquanto o singleton viver).
     *
     * @var array<string, FieldInfo>
     */
    private array $fieldInfoMemo = [];

    public function __construct()
    {
        if (config('code-generate.cache_schema', false)) {
            $this->cache = Cache::store(config('code-generate.cache_store'));
        }
    }

    /**
     * Gera um código sequencial para o model especificado, consumindo o número.
     *
     * @throws CodeGenerateException
     */
    public static function generate(
        Model|string $class,
        ?CodeConfig $config = null
    ): CodeGenerateResult {
        $instance = app(self::class);
        $model = $instance->resolveModel($class);
        $target = $instance->prepare($model, $config ?? $instance->getConfigFromModel($model));

        $nextId = $instance->nextSequenceValue(
            $target['db'],
            $target['key'],
            fn () => $instance->currentMax($target)
        );

        return CodeGenerateResult::success($instance->format($target, $nextId), $target['field']);
    }

    /**
     * Mostra o próximo código sem consumir o número.
     *
     * Apenas informativo: outro request pode consumir o número antes do save.
     *
     * @throws CodeGenerateException
     */
    public static function peek(
        Model|string $class,
        ?CodeConfig $config = null
    ): CodeGenerateResult {
        $instance = app(self::class);
        $model = $instance->resolveModel($class);
        $target = $instance->prepare($model, $config ?? $instance->getConfigFromModel($model));

        $current = $target['db']->table(self::SEQUENCES_TABLE)->where('key', $target['key'])->value('value');
        $nextId = ($current === null ? $instance->currentMax($target) : (int) $current) + 1;

        return CodeGenerateResult::success($instance->format($target, $nextId), $target['field']);
    }

    /**
     * Recalcula os contadores do model a partir do maior código existente na tabela.
     *
     * Por padrão o contador só avança (nunca reaproveita números já entregues).
     * Com $force, o contador passa a ser exatamente o maior código da tabela.
     *
     * Com scope: passando a classe, sincroniza todos os grupos (se o scope for
     * enumerável, como ColumnScope); passando uma instância, só o grupo dela.
     * Configs com scope não enumerável recebem 'skipped' quando chamadas pela classe.
     *
     * @return array<int, array{key: string, from?: ?int, to?: int, skipped?: string}>
     *
     * @throws CodeGenerateException
     */
    public static function sync(Model|string $class, bool $force = false): array
    {
        $instance = app(self::class);
        $model = $instance->resolveModel($class);
        $results = [];

        foreach ($instance->getConfigsFromModel($model) as $config) {
            $samples = match (true) {
                $config->scope === null, $class instanceof Model => [$model],
                $config->scope instanceof EnumerableSequenceScope => $config->scope->samples($model),
                default => null,
            };

            if ($samples === null) {
                $results[] = [
                    'key' => "{$model->getTable()}:{$config->field}:{$config->getEffectivePrefix()}:*",
                    'skipped' => 'Scope ' . $config->scope::class . ' cannot list its groups; pass a model instance to sync its group',
                ];

                continue;
            }

            foreach ($samples as $sample) {
                $results[] = $instance->syncTarget($instance->prepare($sample, $config), $force);
            }
        }

        return $results;
    }

    /**
     * @param  Target  $target
     * @return array{key: string, from: ?int, to: int}
     */
    private function syncTarget(array $target, bool $force): array
    {
        $db = $target['db'];

        return $db->transaction(function () use ($target, $db, $force) {
            $tableMax = $this->currentMax($target);
            $sequences = fn () => $db->table(self::SEQUENCES_TABLE)->where('key', $target['key']);

            $current = $sequences()->lockForUpdate()->value('value');
            $current = $current === null ? null : (int) $current;
            $value = $force ? $tableMax : max($tableMax, $current ?? 0);

            if ($current === null) {
                $db->table(self::SEQUENCES_TABLE)->insert([
                    'key' => $target['key'],
                    'value' => $value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $sequences()->update(['value' => $value, 'updated_at' => now()]);
            }

            return ['key' => $target['key'], 'from' => $current, 'to' => $value];
        });
    }

    /**
     * Remove contadores sem uso há mais de $days dias (ex: períodos de reset antigos).
     *
     * Se a chave voltar a ser usada, o contador é recriado a partir do maior
     * código existente na tabela. Seguro para períodos de reset passados e
     * registros soft deleted; em sequências sem reset (ou grupos de scope)
     * com hard delete dos maiores códigos, números já entregues podem voltar.
     */
    public static function purge(int $days, ?string $connection = null): int
    {
        return DB::connection($connection)
            ->table(self::SEQUENCES_TABLE)
            ->where('updated_at', '<', now()->subDays($days))
            ->delete();
    }

    /**
     * Remove os contadores POR GRUPO (scope) do model: o próximo código de cada
     * grupo volta a ser semeado pelo maior código do grupo na tabela.
     *
     * Para quando a regra que define os grupos muda por fora (ex: o pacote de
     * multi-tenant troca a política de compartilhamento): o contador antigo de um
     * grupo pode estar atrás de códigos criados enquanto valia outra regra. Os
     * contadores sem scope não são tocados.
     *
     * @throws CodeGenerateException
     */
    public static function forgetScopedCounters(Model|string $class): int
    {
        $instance = app(self::class);
        $model = $instance->resolveModel($class);
        $deleted = 0;

        foreach ($instance->getConfigsFromModel($model) as $config) {
            if ($config->scope === null) {
                continue;
            }

            // Chave com scope: "{tabela}:{campo}:{prefixo}:{grupo}" (a sem scope não tem o 4º pedaço)
            $pattern = str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], "{$model->getTable()}:{$config->field}:");

            $db = DB::connection($model->getConnectionName());
            $column = $db->getQueryGrammar()->wrap('key');

            $deleted += $db->table(self::SEQUENCES_TABLE)
                ->whereRaw("{$column} like ? escape '!'", [$pattern . '%:%'])
                ->delete();
        }

        return $deleted;
    }

    /**
     * Scope padrão dos models que não declaram o seu: o resolvedor recebe o model
     * e devolve o scope (ou null = sequência única). Quem registra é a aplicação
     * ou outro pacote (ex: um multi-tenant que numera por filial) — este pacote
     * não conhece a regra. O model fica de fora com 'scope' => false. Null desliga.
     *
     * @param  (callable(Model): ?SequenceScope)|null  $resolver
     */
    public static function defaultScopeUsing(?callable $resolver): void
    {
        self::$defaultScopeResolver = $resolver === null ? null : Closure::fromCallable($resolver);
    }

    /** @var (Closure(Model): ?SequenceScope)|null */
    private static ?Closure $defaultScopeResolver = null;

    /**
     * Obtém a configuração principal do model (a primeira, se houver várias).
     */
    public function getConfigFromModel(Model $model): CodeConfig
    {
        return $this->getConfigsFromModel($model)[0];
    }

    /**
     * Obtém todas as configurações de geração de código do model, com o scope
     * padrão (defaultScopeUsing) nas que não declaram scope.
     *
     * @return array<CodeConfig>
     */
    public function getConfigsFromModel(Model $model): array
    {
        $configs = $this->declaredConfigs($model);

        if (self::$defaultScopeResolver === null) {
            return $configs;
        }

        return array_map(function (CodeConfig $config) use ($model) {
            if ($config->scope !== null || !$config->usesDefaultScope) {
                return $config;
            }

            $scope = (self::$defaultScopeResolver)($model);

            return $scope === null ? $config : $config->withScope($scope);
        }, $configs);
    }

    /**
     * Configurações declaradas no model. Ordem de resolução: codeGenerateConfigs(),
     * codeGenerateConfig(), propriedade $codeGenerateConfig (única ou lista) e
     * propriedades simples ($codeField, $codeLength, $codePrefix).
     *
     * @return array<CodeConfig>
     */
    private function declaredConfigs(Model $model): array
    {
        if (method_exists($model, 'codeGenerateConfigs')) {
            return array_map(CodeConfig::fromArray(...), $model->codeGenerateConfigs());
        }

        if (method_exists($model, 'codeGenerateConfig')) {
            return [CodeConfig::fromArray($model->codeGenerateConfig())];
        }

        // Lido no escopo do model: as propriedades costumam ser protected
        $properties = (fn () => [
            'config' => property_exists($this, 'codeGenerateConfig') ? $this->codeGenerateConfig : null,
            'field' => property_exists($this, 'codeField') ? $this->codeField : null,
            'length' => property_exists($this, 'codeLength') ? $this->codeLength : null,
            'prefix' => property_exists($this, 'codePrefix') ? $this->codePrefix : null,
        ])->call($model);

        if (is_array($configArray = $properties['config'])) {
            // Lista de configurações ou configuração única
            if (isset($configArray[0]) && is_array($configArray[0])) {
                return array_map(CodeConfig::fromArray(...), $configArray);
            }

            return [CodeConfig::fromArray($configArray)];
        }

        // Propriedades simples
        return [CodeConfig::fromArray([
            'field' => $properties['field'],
            'length' => $properties['length'],
            'prefix' => $properties['prefix'],
        ])];
    }

    /**
     * @throws CodeGenerateException
     */
    private function resolveModel(Model|string $class): Model
    {
        if ($class instanceof Model) {
            return $class;
        }

        if (!is_subclass_of($class, Model::class)) {
            throw new CodeGenerateException('Provided class must extend ' . Model::class);
        }

        return new $class;
    }

    /**
     * Resolve e valida tudo que a geração precisa para um model + config.
     *
     * @return Target
     *
     * @throws CodeGenerateException
     */
    private function prepare(Model $model, CodeConfig $config): array
    {
        $table = $model->getTable();
        $connectionName = $model->getConnectionName();
        $field = $config->field;
        $prefix = $config->getEffectivePrefix();
        $idLength = $config->length - strlen($prefix);

        if ($idLength <= 0) {
            throw new CodeGenerateException("Prefix '{$prefix}' is too long for length {$config->length}");
        }

        $db = DB::connection($connectionName);
        $fieldInfo = $this->getFieldInfo($db, $connectionName, $table, $field);

        // Validações
        $this->validatePrefixCompatibility($fieldInfo, $prefix, $field);
        $this->validateLength($config->length, $fieldInfo->length, $field);

        $key = "{$table}:{$field}:{$prefix}";

        if ($config->scope !== null) {
            $group = $config->scope->key($model);

            if ($group === '') {
                throw new CodeGenerateException(
                    'Scope ' . $config->scope::class . " returned an empty group for field '{$field}'"
                );
            }

            // Mantém a chave dentro da coluna (string 255) mesmo com grupos longos (ex: vários UUIDs)
            $key .= ':' . (strlen($group) > 100 ? 'sha1=' . sha1($group) : $group);
        }

        return [
            'db' => $db,
            'model' => $model,
            'scope' => $config->scope,
            'table' => $table,
            'field' => $field,
            'prefix' => $prefix,
            'idLength' => $idLength,
            'fieldInfo' => $fieldInfo,
            'key' => $key,
        ];
    }

    /**
     * Monta o código final.
     *
     * Passou dos dígitos configurados, o código cresce (PED9999 → PED10000) em vez
     * de travar o cadastro: o length é o tamanho mínimo, com zeros à esquerda. Os
     * códigos já gravados não mudam, e o currentMax acha o maior pelo tamanho.
     * Só dá erro quando o código não cabe na coluna, ou em coluna numérica com
     * prefixo (crescer confundiria os prefixos: '1' + '1000' = 11000 = '11' + '000').
     *
     * @param  Target  $target
     *
     * @throws CodeGenerateException
     */
    private function format(array $target, int $nextId): string
    {
        $number = str_pad((string) $nextId, $target['idLength'], '0', STR_PAD_LEFT);
        $code = $target['prefix'] . $number;

        if (strlen($number) > $target['idLength']) {
            $fieldInfo = $target['fieldInfo'];

            if ($fieldInfo->isNumeric() && $target['prefix'] !== '') {
                throw new CodeGenerateException(
                    "Sequence overflow for field '{$target['field']}': {$nextId} exceeds {$target['idLength']} digits " .
                    "and a numeric column with prefix '{$target['prefix']}' cannot grow. Consider increasing the code length."
                );
            }

            if (strlen($code) > $fieldInfo->length) {
                throw new CodeGenerateException(
                    "Sequence overflow for field '{$target['field']}': code '{$code}' exceeds the column max length " .
                    "({$fieldInfo->length}). Consider a wider column."
                );
            }
        }

        return $code;
    }

    /**
     * Incrementa atomicamente o contador da chave e retorna o novo valor.
     *
     * Sem linha do contador, um upsert cria a linha (semeada com o maior código
     * existente) ou incrementa a criada por outro processo. Um INSERT comum
     * deadlockava no MySQL: quem perdia a corrida ficava com lock compartilhado
     * na chave duplicada e todos travavam ao pedir o FOR UPDATE.
     *
     * @param  callable(): int  $seed
     */
    private function nextSequenceValue(Connection $db, string $key, callable $seed): int
    {
        return $db->transaction(function () use ($db, $key, $seed) {
            $sequences = fn () => $db->table(self::SEQUENCES_TABLE)->where('key', $key);

            if (!$sequences()->exists()) {
                $grammar = $db->getQueryGrammar();
                $increment = $grammar->wrapTable(self::SEQUENCES_TABLE) . '.' . $grammar->wrap('value') . ' + 1';

                try {
                    // Savepoint: no PostgreSQL um erro aborta a transação inteira
                    $db->transaction(fn () => $db->table(self::SEQUENCES_TABLE)->upsert(
                        [['key' => $key, 'value' => $seed() + 1, 'created_at' => now(), 'updated_at' => now()]],
                        ['key'],
                        ['value' => $db->raw($increment), 'updated_at' => now()]
                    ));

                    // A linha já está travada por este upsert até o fim da transação
                    return (int) $sequences()->lockForUpdate()->value('value');
                } catch (UniqueConstraintViolationException) {
                    // SQL Server: o MERGE do upsert não é atômico; segue para o lock
                }
            }

            $current = (int) $sequences()->lockForUpdate()->value('value');
            $next = $current + 1;

            $sequences()->update(['value' => $next, 'updated_at' => now()]);

            return $next;
        });
    }

    /**
     * Obtém o maior ID já usado na tabela para o prefixo (semente do contador).
     *
     * @param  Target  $target
     */
    private function currentMax(array $target): int
    {
        ['db' => $db, 'model' => $model, 'field' => $field, 'prefix' => $prefix, 'idLength' => $idLength] = $target;

        // Sem global scopes: a visibilidade de quem está logado não pode afetar a contagem
        $query = $model->newQueryWithoutScopes();
        $target['scope']?->apply($query, $model);

        $column = $model->qualifyColumn($field);

        if ($target['fieldInfo']->isNumeric()) {
            // Sem prefixo o número cresce além do length (format): o maior é o MAX.
            // Com prefixo, coluna numérica não suporta LIKE no PostgreSQL: faixa de valores.
            $latest = $prefix === ''
                ? $query->max($column)
                : $query->whereBetween($column, [
                    (int) ($prefix . str_repeat('0', $idLength)),
                    (int) ($prefix . str_repeat('9', $idLength)),
                ])->max($column);

            return $latest === null ? 0 : (int) substr((string) $latest, strlen($prefix));
        }

        // ESCAPE explícito: SQLite e SQL Server não têm caractere de escape padrão
        $escaped = str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $prefix);
        $wrapped = $db->getQueryGrammar()->wrap($column);
        $lengthFunction = $db->getDriverName() === 'sqlsrv' ? 'len' : 'length';

        // MAX() de texto erra com tamanhos diferentes ('PED250' > 'PED0252'): com o
        // mesmo prefixo, o código mais longo é o maior número. Mas só conta código
        // cujo resto depois do prefixo é só dígito: um código manual mais longo
        // ('CAIXA' contra '0003', ou 'PEDIDO-X' com prefixo 'PED') virava 0 e o
        // contador recomeçava, repetindo códigos. Lido em sequência (cursor) até o
        // primeiro numérico, em qualquer banco, sem expressão regular.
        $latest = $query
            ->whereRaw("{$wrapped} like ? escape '!'", [$escaped . '%'])
            ->orderByRaw("{$lengthFunction}({$wrapped}) desc")
            ->orderBy($column, 'desc')
            ->toBase()
            ->select($column)
            ->cursor()
            ->map(fn (object $row) => substr((string) $row->{$field}, strlen($prefix)))
            ->first(fn (string $suffix) => $suffix !== '' && ctype_digit($suffix));

        // Sem limitar a $idLength: códigos antigos podem ser mais longos que o length atual
        return $latest === null ? 0 : (int) $latest;
    }

    /**
     * Obtém informações do campo: memo em memória, depois cache (se habilitado), depois banco.
     *
     * @throws CodeGenerateException
     */
    private function getFieldInfo(
        Connection $db,
        ?string $connectionName,
        string $table,
        string $field
    ): FieldInfo {
        $key = self::schemaCacheKey($db, $table, $field);

        return $this->fieldInfoMemo[$key] ??= $this->cache !== null
            ? $this->cache->remember(
                $key,
                config('code-generate.cache_ttl', 3600),
                fn () => SchemaInspector::getFieldInfo($connectionName, $table, $field)
            )
            : SchemaInspector::getFieldInfo($connectionName, $table, $field);
    }

    /**
     * Connection e banco na chave: em multi-tenant (ou com várias connections)
     * a mesma tabela pode ter colunas diferentes em cada banco.
     */
    private static function schemaCacheKey(Connection $db, string $table, string $field): string
    {
        return "codegenerate_schema_{$db->getName()}_{$db->getDatabaseName()}_{$table}_{$field}";
    }

    /**
     * Valida compatibilidade entre tipo do campo e prefixo.
     *
     * @throws CodeGenerateException
     */
    private function validatePrefixCompatibility(
        FieldInfo $fieldInfo,
        string $prefix,
        string $field
    ): void {
        if ($fieldInfo->isNumeric() && !is_numeric($prefix) && $prefix !== '') {
            throw new CodeGenerateException(
                "Field '{$field}' type is '{$fieldInfo->type}' but prefix '{$prefix}' is not numeric"
            );
        }

        // Coluna inteira descarta o zero à esquerda: '0101' vira 101 e o prefixo se perde
        if ($fieldInfo->isNumeric() && str_starts_with($prefix, '0')) {
            throw new CodeGenerateException(
                "Field '{$field}' type is '{$fieldInfo->type}' but prefix '{$prefix}' starts with zero; use a string column"
            );
        }
    }

    /**
     * Valida se o comprimento gerado cabe no campo.
     *
     * @throws CodeGenerateException
     */
    private function validateLength(int $configLength, int $fieldLength, string $field): void
    {
        if ($configLength > $fieldLength) {
            throw new CodeGenerateException(
                "Generated code length ({$configLength}) exceeds field '{$field}' max length ({$fieldLength})"
            );
        }
    }

    /**
     * Limpa o cache de schema de uma tabela na connection informada (padrão: default).
     */
    public function clearSchemaCache(string $table, string $field = 'code', ?string $connection = null): void
    {
        $key = self::schemaCacheKey(DB::connection($connection), $table, $field);

        unset($this->fieldInfoMemo[$key]);
        $this->cache?->forget($key);
    }
}
