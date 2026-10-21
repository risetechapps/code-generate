<?php

namespace RiseTechApps\CodeGenerate\Console;

use Illuminate\Console\Command;
use RiseTechApps\CodeGenerate\CodeGenerate;

class PurgeCommand extends Command
{
    protected $signature = 'code-generate:purge
                            {--days= : Remove contadores sem uso há mais de N dias (padrão: config code-generate.purge_after_days)}
                            {--connection= : Connection do banco (padrão: default)}';

    protected $description = 'Remove contadores de código sem uso (ex: períodos de reset antigos)';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('code-generate.purge_after_days', 400));

        if ($days < 1) {
            $this->error('--days must be at least 1');

            return self::FAILURE;
        }

        $deleted = CodeGenerate::purge($days, $this->option('connection'));

        $this->info("{$deleted} counter(s) removed (unused for more than {$days} days).");

        return self::SUCCESS;
    }
}
