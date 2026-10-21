<?php

namespace RiseTechApps\CodeGenerate\Console;

use Illuminate\Console\Command;
use RiseTechApps\CodeGenerate\CodeGenerate;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;

class SyncCommand extends Command
{
    protected $signature = 'code-generate:sync
                            {models* : Classes dos models (ex: "App\Models\Order")}
                            {--force : Define o contador exatamente como o maior código da tabela, mesmo que seja menor}';

    protected $description = 'Recalcula os contadores de código a partir do maior código existente na tabela';

    public function handle(): int
    {
        $failed = false;

        foreach ($this->argument('models') as $model) {
            try {
                foreach (CodeGenerate::sync($model, (bool) $this->option('force')) as $result) {
                    if (isset($result['skipped'])) {
                        $this->warn("{$result['key']}: skipped. {$result['skipped']}");

                        continue;
                    }

                    $from = $result['from'] ?? '-';
                    $this->line("<info>{$result['key']}</info>: {$from} → {$result['to']}");
                }
            } catch (CodeGenerateException $e) {
                $this->error("{$model}: {$e->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
