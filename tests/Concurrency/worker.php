<?php

/*
 * Processo do ConcurrencyTest: cria N pedidos assim que chega o horário de largada
 * e imprime os códigos gerados (um por linha).
 *
 * Uso: php worker.php <quantidade> <largada (microtime float)>
 */

use Orchestra\Testbench\Foundation\Application;
use RiseTechApps\CodeGenerate\CodeGenerateServiceProvider;
use RiseTechApps\CodeGenerate\Tests\Models\Order;
use RiseTechApps\CodeGenerate\Tests\TestCase;

require __DIR__ . '/../../vendor/autoload.php';

[, $count, $startAt] = $argv;

$app = Application::create(options: [
    'extra' => ['providers' => [CodeGenerateServiceProvider::class]],
]);

$app['config']->set('database.default', 'testing');
$app['config']->set('database.connections.testing', TestCase::databaseConnection());

// Todos os processos começam juntos para maximizar a disputa pelo contador
time_sleep_until((float) $startAt);

// O handler de exceções do Laravel termina com exit 0: o erro precisa sair explícito
try {
    for ($i = 0; $i < (int) $count; $i++) {
        echo Order::create()->code, PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e::class . ': ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
