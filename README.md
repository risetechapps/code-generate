# Laravel Code Generate

[![Latest Version](https://img.shields.io/packagist/v/risetechapps/code-generate.svg)](https://packagist.org/packages/risetechapps/code-generate)
[![Tests](https://github.com/risetechapps/code-generate/actions/workflows/main.yml/badge.svg)](https://github.com/risetechapps/code-generate/actions/workflows/main.yml)
[![License](https://img.shields.io/packagist/l/risetechapps/code-generate.svg)](LICENSE.md)

## 📌 Sobre o Projeto

O **Laravel Code Generate** é um package para Laravel que gera automaticamente códigos sequenciais para os registros do seu banco de dados. Suporta MySQL, PostgreSQL, SQL Server e SQLite.

## ✨ Funcionalidades

- 🔢 **Código Automático** - Gera códigos sequenciais automaticamente (ex: 0001, 0002, A0001)
- 📝 **Prefixos Customizáveis** - Adicione prefixos aos códigos (ex: ORD-0001, CLI-0001)
- 🔄 **Reset de Sequência** - Reinicie a sequência automaticamente (anual, mensal, diário)
- 🚀 **Múltiplos Códigos** - Suporte a vários campos de código no mesmo model
- 🧩 **Sequência por Grupo** - Numeração própria por empresa, loja etc. (`scope`)
- ⚡ **Cache de Schema** - Melhora performance com cache das informações do banco
- 🛡️ **Seguro em Concorrência** - Contador atômico na tabela `code_sequences`, sem códigos duplicados entre requests simultâneos
- 🧰 **Manutenção** - Comandos `code-generate:sync` (após importações) e `code-generate:purge` (contadores antigos)
- 💾 **Múltiplos Drivers** - MySQL, PostgreSQL, SQL Server e SQLite

---

## 🚀 Instalação

### Requisitos

- PHP >= 8.2 (8.3+ para Laravel 13)
- Laravel 12 ou 13

### Instalação

```bash
composer require risetechapps/code-generate
```

### Rodar a Migration

O package usa a tabela `code_sequences` para controlar os contadores. A migration é carregada automaticamente:

```bash
php artisan migrate
```

A tabela precisa existir **na mesma connection do model**. Se a aplicação usa vários bancos, rode a migration em cada um deles (ex: `php artisan migrate --database=tenant`).

### Publicar Configuração

```bash
php artisan vendor:publish --tag=code-generate-config
```

---

## 📝 Uso Básico

### 1. Criar a Migração

```php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->codeGenerate(); // Cria campo 'code' varchar(4) unique
            $table->string('customer_name');
            $table->timestamps();
        });
    }
};
```

### 2. Adicionar a Trait ao Model

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use RiseTechApps\CodeGenerate\Traits\HasCodeGenerate;

class Order extends Model
{
    use HasCodeGenerate;
}
```

### 3. Usar o Model

```php
// O código será gerado automaticamente: "0001", "0002", etc.
$order = Order::create(['customer_name' => 'João Silva']);
echo $order->code; // "0001"

$order2 = Order::create(['customer_name' => 'Maria Santos']);
echo $order2->code; // "0002"
```

---

## ⚙️ Configuração por Model

### Configuração Simples (Propriedades)

```php
class Order extends Model
{
    use HasCodeGenerate;

    protected $codeField = 'order_number';  // Campo personalizado
    protected $codeLength = 6;                // 6 dígitos
    protected $codePrefix = 'ORD-';           // Prefixo
}
// Resultado: ORD-000001, ORD-000002, ...
```

### Configuração Avançada (Método)

```php
class Order extends Model
{
    use HasCodeGenerate;

    public function codeGenerateConfig(): array
    {
        return [
            'field' => 'order_number',
            'length' => 12,         // inclui o prefixo efetivo: 'ORD-2025' (8) + 4 dígitos
            'prefix' => 'ORD-',
            'resetPattern' => 'Y',  // Reinicia a cada ano
        ];
    }
}
// Resultado 2025: ORD-20250001, ORD-20250002
// Resultado 2026: ORD-20260001, ORD-20260002 (reiniciou)
```

### Múltiplos Códigos no Mesmo Model

```php
class Order extends Model
{
    use HasCodeGenerate;

    public function codeGenerateConfigs(): array
    {
        return [
            [
                'field' => 'public_code',
                'length' => 6,
                'prefix' => 'PUB-',
            ],
            [
                'field' => 'internal_code',
                'length' => 8,
                'prefix' => 'INT-',
                'resetPattern' => 'M',  // Reinicia mensalmente
            ],
        ];
    }
}

// Migração:
Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->codeGenerate('public_code', 10, true, 'string');
    $table->codeGenerate('internal_code', 12, true, 'string');
    $table->string('customer_name');
    $table->timestamps();
});
```

---

## 🔢 Padrões de Reset de Sequência

| Padrão | Descrição               | Exemplo de Código |
|--------|-------------------------|-------------------|
| `Y` | Anual                   | ORD-20250001, ORD-20260001 |
| `y` | Anual (2 dígitos)       | ORD-250001, ORD-260001 |
| `M` | Mensal                  | ORD-2025-010001, ORD-2025-020001 |
| `m` | Mensal (compacto)       | ORD-2025010001, ORD-2025020001 |
| `D` | Diário                  | ORD-2025-01-150001 |
| `d` | Diário (compacto)       | ORD-202501150001 |
| Custom | Combinação de `Y` `y` `o` `m` `M` `d` `W` com `-` `/` `.` `_` | `Y-M` → ORD-2026-Oct-0001 |

> ⚠️ No formato custom, cada token aparece uma vez e o ano (`Y`, `y` ou `o`) é obrigatório: sem ele a sequência nunca reinicia. Padrões inválidos (ex: `YYYY`, `m-d`) lançam `CodeGenerateException`.

> ⚠️ `length` é o tamanho **total** do código, incluindo o prefixo efetivo (prefixo + data). Se o prefixo ocupar todo o `length`, uma exceção é lançada.

```php
public function codeGenerateConfig(): array
{
    return [
        'field' => 'code',
        'length' => 15,           // 'ORD-2025-01' (11) + 4 dígitos
        'prefix' => 'ORD-',
        'resetPattern' => 'Y-m',  // Reinicia mensalmente: ORD-2025-010001
    ];
}
```

---

## 🗄️ Migrações Avançadas

### Tipos de Coluna

```php
Schema::create('orders', function (Blueprint $table) {
    // String (padrão)
    $table->codeGenerate('code', 6, true, 'string');

    // Char
    $table->codeGenerate('short_code', 4, true, 'char');

    // Integer (apenas prefixos numéricos!)
    $table->codeGenerate('numeric_id', null, true, 'integer');

    // Big Integer
    $table->codeGenerate('big_id', null, true, 'bigint');

    // Múltiplas colunas de uma vez
    $table->codeGenerates([
        ['column' => 'code1', 'length' => 6, 'unique' => true],
        ['column' => 'code2', 'length' => 8, 'unique' => false],
    ]);
});
```

---

## ⚡ Cache de Schema

As informações de schema da coluna são lidas uma única vez por processo e ficam em memória. Para compartilhar entre processos/workers, ative também o cache:

```bash
# .env
CODE_GENERATE_CACHE_SCHEMA=true
CODE_GENERATE_CACHE_TTL=3600
```

Após alterar a coluna em uma migration, limpe o cache:

```php
use RiseTechApps\CodeGenerate\CodeGenerateFacade as CodeGenerate;

// Limpar cache de uma tabela específica (connection default)
CodeGenerate::clearSchemaCache('orders', 'code');

// Em outra connection
CodeGenerate::clearSchemaCache('orders', 'code', 'tenant');
```

A chave do cache inclui a connection e o nome do banco, então em multi-tenant cada banco guarda as próprias informações de coluna.

---

## 🛠️ Métodos Úteis

### Na Trait

```php
$order = Order::first();

// Atualizar código manualmente
$order->updateCode('order_number', 'NOVO-9999');

// Regenerar todos os códigos
$order->regenerateCodes();

// Verificar configuração
$config = $order->getCodeConfig('order_number');
echo $config->prefix;  // "ORD-"
```

### Na Classe CodeGenerate

```php
use RiseTechApps\CodeGenerate\CodeGenerate;
use RiseTechApps\CodeGenerate\DTO\CodeConfig;

// Gerar código manualmente com configuração específica
$config = new CodeConfig(
    field: 'custom_code',
    length: 8,
    prefix: 'CUST-',
);

$result = CodeGenerate::generate(Order::class, $config);
echo $result->code;      // CUST-00000001
echo $result->field;     // custom_code
echo $result->success;   // true

// Ver o próximo código sem consumir o número (ex: exibir em formulário)
CodeGenerate::peek(Order::class)->code;  // PED0042
```

> `peek()` é apenas informativo: outro request pode consumir o número antes do save.

---

## 🧩 Sequência por Grupo (Scope)

Por padrão existe **um contador por tabela + campo + prefixo**. Com `scope`, cada grupo de registros ganha a **própria numeração**:

| Cadastro | company_id | Sem scope | Com `scope => ['company_id']` |
|---|---|---|---|
| 1º | 1 | CLI0001 | CLI0001 |
| 2º | 2 | CLI0002 | CLI0001 |
| 3º | 1 | CLI0003 | CLI0002 |

### Por coluna(s) do model

```php
public function codeGenerateConfig(): array
{
    return [
        'field' => 'code',
        'length' => 7,
        'prefix' => 'CLI',
        'scope' => ['company_id'],          // uma ou mais colunas
    ];
}

// Migration: o código se repete entre grupos, então o unique vira (company_id, code)
$table->codeGenerate('code', 7, scope: ['company_id']);
```

Se a coluna do scope estiver vazia no `create`, uma `CodeGenerateException` é lançada.

### Por classe (regra customizada)

Quando o grupo não é uma coluna simples (vem do contexto da request, de um relacionamento etc.), implemente `SequenceScope`:

```php
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RiseTechApps\CodeGenerate\Contracts\SequenceScope;

class BranchSequenceScope implements SequenceScope
{
    // Qual contador usar. Deve depender só do registro / contexto de ESCRITA,
    // nunca de quem está visualizando. String vazia = exceção.
    public function key(Model $model): string
    {
        return 'branch=' . currentBranchId();
    }

    // Onde procurar o maior código já existente (semente do contador e sync).
    // $query vem SEM global scopes e inclui soft deleted.
    public function apply(Builder $query, Model $model): void
    {
        $query->where('branch_id', currentBranchId());
    }
}
```

```php
'scope' => BranchSequenceScope::class,   // ou uma instância
```

Com classe customizada, o índice unique da tabela fica por conta da migration.

> ⚠️ `key()` é chamado no evento `creating`, **antes** do INSERT: relacionamentos do registro (pivots etc.) ainda não existem. Use atributos do model ou o contexto de escrita.

### Scope × sync

- `code-generate:sync "App\Models\Client"` sincroniza **todos os grupos** quando o scope é por coluna.
- Scopes customizados não conseguem listar os grupos: pela classe, a config é pulada com aviso. Sincronize um grupo passando uma instância:

```php
CodeGenerate::sync($client);   // sincroniza o grupo deste registro
```

Para que um scope customizado seja sincronizável pela classe, implemente `EnumerableSequenceScope` (método `samples()`, que devolve um model de exemplo por grupo).

### Scope padrão (registrado por outro pacote)

Quem conhece a regra dos grupos pode valer para **todos os models** que não declaram scope, sem mexer em cada um (ex: um pacote multi-tenant que numera por filial):

```php
CodeGenerate::defaultScopeUsing(fn (Model $model) => $model instanceof TemFilial ? new FilialScope() : null);
```

- `null` no retorno = sequência única, como sem o gancho.
- Model com `scope` próprio ignora o padrão; com `'scope' => false` recusa o padrão.
- `CodeGenerate::defaultScopeUsing(null)` desliga.

Quando a regra dos grupos muda por fora (o grupo de um registro passa a ser outro), o contador de um grupo pode ficar atrás de códigos criados enquanto valia a regra antiga. `CodeGenerate::forgetScopedCounters(Model::class)` apaga os contadores **com scope** do model (os sem scope ficam); o próximo código de cada grupo é semeado pelo maior código do grupo.

---

## 🔁 Manutenção dos Contadores

### Sincronizar após importação

O contador é criado a partir do maior código da tabela **apenas no primeiro uso**. Só contam códigos cujo resto depois do prefixo é número: um código manual como `CAIXA` ou `PEDIDO-X` é ignorado (antes, por ser mais longo, zerava o contador e os códigos se repetiam). Se registros forem importados ou códigos editados por fora do package, sincronize:

```bash
php artisan code-generate:sync "App\Models\Order" "App\Models\Client"

# --force: define o contador exatamente como o maior código da tabela,
# mesmo que seja menor (reaproveita números de registros excluídos)
php artisan code-generate:sync "App\Models\Order" --force
```

Por padrão o contador só avança, nunca reaproveita números já entregues.

```php
CodeGenerate::sync(Order::class);  // [['key' => 'orders:code:PED', 'from' => 12, 'to' => 50]]
```

### Limpar contadores antigos

Com `resetPattern`, cada período cria um contador novo (reset diário = ~365 linhas/ano por tabela). Remova os que não são usados há mais de N dias:

```bash
php artisan code-generate:purge             # usa config purge_after_days (400)
php artisan code-generate:purge --days=90
php artisan code-generate:purge --connection=mysql_secondary
```

Se a chave voltar a ser usada, o contador é recriado a partir do **maior código existente na tabela**:

| Situação | Seguro? |
|----------|---------|
| Contador de período passado (ex: `P25` quando já é 2026) | ✅ O prefixo nunca mais é gerado |
| Registros com soft delete | ✅ O recálculo inclui registros soft deleted |
| Sequência sem reset (ou grupo de scope) parada há mais de N dias, com **hard delete** dos maiores códigos | ⚠️ Números já entregues voltam a ser usados |

> ⚠️ Exemplo: a empresa 7 tinha `CLI0001`–`CLI0050`, apagou `CLI0041`–`CLI0050` de verdade e ficou mais de 400 dias sem cadastrar. Depois do purge, o próximo cliente recebe `CLI0041` de novo. Nenhum erro acontece, porque o código antigo não existe mais na tabela.
>
> Se você apaga registros de verdade e usa sequências sem `resetPattern`, prefira soft delete, use um `--days` maior do que o tempo que um grupo pode ficar parado ou não agende o purge.

---

## 🔒 Proteção de Códigos

Por padrão, o código não pode ser alterado em updates:

```php
$order = Order::first();
$order->code = 'HACKED';
$order->save();

echo $order->fresh()->code;  // Código original preservado!
```

A proteção vale para códigos já emitidos. Um registro sem código (coluna nullable, ex: dados anteriores à instalação do package) pode receber um por `update()`/`save()` normal.

### Permitir Alteração Temporária

```php
// Para todas as operações
Order::ignoreCodeGenerateUpdating(true);
$order->update(['code' => 'NOVO-9999']);
Order::ignoreCodeGenerateUpdating(false);
```

---

## 🔐 Concorrência

Cada combinação `tabela:campo:prefixo efetivo` tem um contador na tabela `code_sequences`. A geração:

1. Cria a linha do contador na primeira vez com um upsert atômico, semeada com o maior código já existente na tabela.
2. Trava a linha (`SELECT ... FOR UPDATE`), incrementa e devolve o novo valor.

Dois requests simultâneos sempre recebem números diferentes, mesmo antes de o INSERT do model acontecer. A suíte de testes comprova isso com processos paralelos em MySQL, PostgreSQL e SQL Server.

**Buracos na sequência:** se o `save()` do model falhar depois da geração, o número fica consumido. Para evitar isso, envolva o save em uma transação: o rollback desfaz também o contador. Nesse caso os inserts da mesma chave ficam serializados até o commit.

```php
DB::transaction(fn () => Order::create([...]));
```

**Passou dos dígitos:** o `length` é o tamanho **mínimo** (zeros à esquerda). Quando o próximo número não cabe nos dígitos (ex: `PED9999` com `length` 7), o código **cresce** (`PED10000`) em vez de travar o cadastro; os códigos já gravados não mudam. A exceção `Sequence overflow` só é lançada quando o código não cabe na **coluna** (ex: `varchar(7)`) ou em coluna **numérica com prefixo** (crescer confundiria os prefixos).

---

## ⚙️ Configuração Global

Arquivo `config/code-generate.php`:

```php
return [
    // Cache de schema
    'cache_schema' => true,
    'cache_store' => 'redis',
    'cache_ttl' => 3600,

    // Comportamento em erro
    'throw_on_error' => true,

    // Padrões (usados quando o model não define o valor, e pelos macros do Blueprint)
    'default_length' => 4,
    'default_field' => 'code',
    'default_prefix' => '',

    // Contadores sem uso há mais desses dias são removidos por code-generate:purge
    'purge_after_days' => 400,
];
```

### Tratamento de Erros

Todos os erros do package lançam `RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException`:

```php
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;

try {
    Order::create([...]);
} catch (CodeGenerateException $e) {
    // prefixo maior que o length, sequência estourada, campo inexistente...
}
```

Com `throw_on_error => false`, a falha na geração (`CodeGenerateException`) é apenas logada e o model é salvo sem código. Erros de banco, como a tabela `code_sequences` ausente ou um deadlock, sempre são lançados.

---

## 🧪 Exemplos Completos

### Sistema de Pedidos (Anual)

```php
class Order extends Model
{
    use HasCodeGenerate;

    public function codeGenerateConfig(): array
    {
        return [
            'field' => 'order_number',
            'length' => 10,
            'prefix' => 'PED-',
            'resetPattern' => 'Y',
        ];
    }
}

// PED-20250001, PED-20250002...
// Em 2026: PED-20260001, PED-20260002... (reiniciou)
```

### Sistema de Protocolos (Mensal)

```php
class Protocol extends Model
{
    use HasCodeGenerate;

    public function codeGenerateConfig(): array
    {
        return [
            'field' => 'protocol_number',
            'length' => 12,
            'prefix' => 'PROT-',
            'resetPattern' => 'm',  // 202501, 202502...
        ];
    }
}

// PROT-2025010001, PROT-2025010002...
// Em fevereiro: PROT-2025020001... (reiniciou)
```

### Clientes com Código e Código Interno

```php
class Customer extends Model
{
    use HasCodeGenerate;

    public function codeGenerateConfigs(): array
    {
        return [
            [
                'field' => 'public_id',
                'length' => 6,
                'prefix' => 'CLI-',
            ],
            [
                'field' => 'internal_id',
                'length' => 10,
                'prefix' => 'INT-C-',
                'resetPattern' => null,  // Sequência contínua
            ],
        ];
    }
}
```

---

## 🛠 Contribuição

Sinta-se à vontade para contribuir:

1. Faça um fork do repositório
2. Crie uma branch (`feature/nova-funcionalidade`)
3. Faça commits das suas alterações
4. Envie um Pull Request

Antes de enviar:

```bash
composer test      # testes (SQLite; use DB_CONNECTION=pgsql|mysql|sqlsrv para um banco real)
composer format    # Pint
composer analyse   # PHPStan (Larastan)
```

Veja também o [CONTRIBUTING.md](CONTRIBUTING.md) e o [CHANGELOG.md](CHANGELOG.md).

---

## 📜 Licença

Este projeto é distribuído sob a licença MIT. Veja o arquivo [LICENSE](LICENSE.md) para mais detalhes.

---

💡 **Desenvolvido por [Rise Tech](https://risetech.com.br)**
