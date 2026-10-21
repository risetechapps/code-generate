<?php

namespace RiseTechApps\CodeGenerate\Tests;

use Illuminate\Support\Facades\DB;

/**
 * Vários processos gerando códigos ao mesmo tempo, começando com o contador
 * inexistente (cobre também a corrida na criação da linha em code_sequences).
 */
class ConcurrencyTest extends TestCase
{
    private const PROCESSES = 8;

    private const PER_PROCESS = 25;

    public function test_parallel_processes_never_generate_duplicate_codes(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite em memória não é compartilhado entre processos');
        }

        $startAt = microtime(true) + 2;
        $processes = [];

        for ($i = 0; $i < self::PROCESSES; $i++) {
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/Concurrency/worker.php', (string) self::PER_PROCESS, (string) $startAt],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            $processes[] = [$process, $pipes];
        }

        $codes = [];
        $errors = [];

        foreach ($processes as [$process, $pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            if (proc_close($process) !== 0) {
                $errors[] = trim($stderr . $stdout);
            }

            array_push($codes, ...array_filter(explode(PHP_EOL, $stdout)));
        }

        $total = self::PROCESSES * self::PER_PROCESS;

        $this->assertSame([], $errors, 'Processos falharam:' . PHP_EOL . implode(PHP_EOL, $errors));
        $this->assertCount($total, $codes);
        $this->assertCount($total, array_unique($codes), 'Códigos duplicados entre processos');
        $this->assertSame($total, DB::table('orders')->distinct()->count('code'));
        $this->assertSame($total, (int) DB::table('code_sequences')->where('key', 'orders:code:PED')->value('value'));
    }
}
