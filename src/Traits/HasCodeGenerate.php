<?php

namespace RiseTechApps\CodeGenerate\Traits;

use Illuminate\Database\Eloquent\Model;
use RiseTechApps\CodeGenerate\CodeGenerate;
use RiseTechApps\CodeGenerate\DTO\CodeConfig;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;

trait HasCodeGenerate
{
    protected static bool $ignoreCodeGenerateUpdating = false;

    public static function bootHasCodeGenerate(): void
    {
        static::creating(function (Model $model) {
            $configs = static::getCodeGenerateConfigs($model);

            foreach ($configs as $config) {
                // Vazio conta como sem código: '' vindo de formulário ou importação gravava vazio
                if (self::codeIsBlank($model->{$config->field})) {
                    try {
                        $result = CodeGenerate::generate($model, $config);
                        if ($result->success) {
                            $model->{$config->field} = $result->code;
                        }
                    } catch (CodeGenerateException $e) {
                        // Só erros de geração/config são engolidos; erros de banco
                        // (tabela code_sequences ausente, deadlock...) sempre sobem
                        if (config('code-generate.throw_on_error', true)) {
                            throw $e;
                        }
                        logger()->warning('CodeGenerate failed: ' . $e->getMessage(), [
                            'model' => $model::class,
                            'field' => $config->field,
                        ]);
                    }
                }
            }
        });

        static::updating(function (Model $model) {
            if (!self::$ignoreCodeGenerateUpdating) {
                $configs = static::getCodeGenerateConfigs($model);

                foreach ($configs as $config) {
                    // Só protege código já emitido: registro sem código (coluna nullable) pode receber um
                    if (!self::codeIsBlank($model->getOriginal($config->field))) {
                        $model->{$config->field} = $model->getOriginal($config->field);
                    }
                }
            }
        });
    }

    /** Null ou texto vazio (só espaços também): o registro ainda não tem código. */
    protected static function codeIsBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /**
     * Obtém todas as configurações de geração de código para o model.
     *
     * @return array<CodeConfig>
     */
    protected static function getCodeGenerateConfigs(Model $model): array
    {
        return app(CodeGenerate::class)->getConfigsFromModel($model);
    }

    /**
     * Ativa/desativa a proteção de código em updates.
     */
    public static function ignoreCodeGenerateUpdating(bool $ignore = true): void
    {
        self::$ignoreCodeGenerateUpdating = $ignore;
    }

    /**
     * Permite atualizar o código manualmente.
     */
    public function updateCode(string $field = 'code', ?string $newCode = null): void
    {
        $configs = static::getCodeGenerateConfigs($this);

        foreach ($configs as $config) {
            if ($config->field === $field) {
                $this->withoutCodeProtection(
                    fn () => $this->update([$field => $newCode ?? CodeGenerate::generate($this, $config)->code])
                );

                return;
            }
        }

        throw new CodeGenerateException("Field '{$field}' not found in code generate configuration");
    }

    /**
     * Regenera todos os códigos do model.
     *
     * @throws CodeGenerateException
     */
    public function regenerateCodes(): void
    {
        $configs = static::getCodeGenerateConfigs($this);
        $updates = [];

        foreach ($configs as $config) {
            $result = CodeGenerate::generate($this, $config);
            if ($result->success) {
                $updates[$config->field] = $result->code;
            }
        }

        if (!empty($updates)) {
            $this->withoutCodeProtection(fn () => $this->update($updates));
        }
    }

    /**
     * Executa o callback com a proteção de código desativada,
     * restaurando o estado anterior mesmo se houver exceção.
     */
    protected function withoutCodeProtection(callable $callback): mixed
    {
        $previous = self::$ignoreCodeGenerateUpdating;
        self::$ignoreCodeGenerateUpdating = true;

        try {
            return $callback();
        } finally {
            self::$ignoreCodeGenerateUpdating = $previous;
        }
    }

    /**
     * Obtém a configuração para um campo específico.
     */
    public function getCodeConfig(string $field = 'code'): ?CodeConfig
    {
        $configs = static::getCodeGenerateConfigs($this);

        foreach ($configs as $config) {
            if ($config->field === $field) {
                return $config;
            }
        }

        return null;
    }
}
