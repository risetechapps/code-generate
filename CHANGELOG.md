# Changelog

Todas as mudanças relevantes do `risetechapps/code-generate` são documentadas neste arquivo.

O formato segue o [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o projeto usa [Versionamento Semântico](https://semver.org/lang/pt-BR/).

## [1.0.0] - 2026-10-21

Primeira versão estável.

### Geração de códigos

- Trait `HasCodeGenerate`: preenche o código no `creating` quando o campo está vazio.
- Prefixo e tamanho configuráveis; `length` é o tamanho total do código, incluindo o prefixo.
- Vários campos de código no mesmo model.
- Configuração por `codeGenerateConfigs()`, `codeGenerateConfig()`, propriedade `$codeGenerateConfig` (única ou lista) ou propriedades simples (`$codeField`, `$codeLength`, `$codePrefix`).
- Colunas string (`varchar`, `char`, `nvarchar`) e inteiras (`smallint`, `integer`, `bigint`).
- Reset por período (`resetPattern`): atalhos `Y`, `y`, `M`, `m`, `D`, `d` ou formato customizado com `Y` `y` `o` `m` `M` `d` `W`. Padrões inválidos lançam exceção.
- Sequência por grupo (`scope`): numeração própria por empresa, loja etc.
  - `'scope' => ['company_id']` separa pelos valores de colunas do model (`Scopes\ColumnScope`).
  - Regras customizadas implementando `Contracts\SequenceScope` (ou `Contracts\EnumerableSequenceScope`, para o `sync` listar os grupos).
- `CodeGenerate::generate()` gera um código com configuração avulsa; `CodeGenerate::peek()` mostra o próximo sem consumir o número.

### Concorrência

- Contador atômico por chave na tabela `code_sequences`, travado por linha: requests simultâneos nunca recebem o mesmo código.
- O contador nasce semeado com o maior código já existente na tabela (ignorando global scopes e incluindo soft deleted).
- Testado com processos paralelos em MySQL, PostgreSQL e SQL Server.

### Proteção

- Código já emitido não muda em `update()`/`save()`; registros sem código podem receber um.
- `updateCode()`, `regenerateCodes()` e `ignoreCodeGenerateUpdating()` para alterações intencionais.

### Manutenção

- `php artisan code-generate:sync {models*} {--force}`: recalcula os contadores a partir do maior código da tabela (após importações).
- `php artisan code-generate:purge {--days=} {--connection=}`: remove contadores sem uso, como os de períodos de reset antigos.

### Banco de dados

- MySQL, PostgreSQL, SQL Server e SQLite.
- Leitura de tipo e tamanho da coluna via `Schema::getColumns()`, com validação antes de gerar (prefixo maior que o `length`, código maior que a coluna, sequência estourada).
- Cache opcional das informações de schema (`cache_schema`), separado por connection e banco.
- Macros de Blueprint `codeGenerate()` e `codeGenerates()`, com unique composto quando há `scope`.

### Requisitos

- PHP 8.2+ e Laravel 12 ou 13 (Laravel 13 exige PHP 8.3+).

[1.0.0]: https://github.com/risetechapps/code-generate/releases/tag/1.0.0
