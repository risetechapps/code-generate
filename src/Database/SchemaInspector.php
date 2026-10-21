<?php

namespace RiseTechApps\CodeGenerate\Database;

use Illuminate\Support\Facades\Schema;
use RiseTechApps\CodeGenerate\DTO\FieldInfo;
use RiseTechApps\CodeGenerate\Exceptions\CodeGenerateException;

class SchemaInspector
{
    /**
     * Quantidade de dígitos que cabem com segurança em cada tipo inteiro.
     * Ex: integer vai até 2147483647 (10 dígitos), mas só 9 dígitos cabem sempre.
     */
    private const INTEGER_DIGITS = [
        'tinyint' => 2,
        'smallint' => 4,
        'int2' => 4,
        'mediumint' => 6,
        'int' => 9,
        'integer' => 9,
        'int4' => 9,
        'bigint' => 18,
        'int8' => 18,
    ];

    /**
     * Lê tipo e tamanho da coluna via Schema::getColumns(), comum a todos os drivers.
     * No PostgreSQL a tabela é buscada no schema atual (search_path).
     *
     * @throws CodeGenerateException
     */
    public static function getFieldInfo(?string $connection, string $table, string $field): FieldInfo
    {
        foreach (Schema::connection($connection)->getColumns($table) as $column) {
            if ($column['name'] !== $field) {
                continue;
            }

            $typeName = strtolower($column['type_name']);

            if (isset(self::INTEGER_DIGITS[$typeName])) {
                return new FieldInfo(type: $typeName, length: self::INTEGER_DIGITS[$typeName], numeric: true);
            }

            // varchar(7), character varying(7), nvarchar(7)... sem tamanho (text, nvarchar(max)) = ilimitado
            $length = preg_match('/\((\d+)\)/', (string) $column['type'], $matches)
                ? (int) $matches[1]
                : PHP_INT_MAX;

            // SQL Server informa nchar/nvarchar em bytes (2 por caractere): nvarchar(7) vem como nvarchar(14)
            if ($length !== PHP_INT_MAX && in_array($typeName, ['nchar', 'nvarchar'], true)) {
                $length = intdiv($length, 2);
            }

            return new FieldInfo(type: $typeName, length: $length);
        }

        throw new CodeGenerateException("Field '{$field}' not found in table '{$table}'");
    }
}
