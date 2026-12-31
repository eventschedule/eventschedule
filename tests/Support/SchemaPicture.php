<?php

namespace Tests\Support;

use PDO;

/**
 * Everything a server says about one database, a line each, so two databases can be compared:
 * the whole of information_schema for it, every CREATE statement, and every row.
 */
class SchemaPicture
{
    /** A view of information_schema => the column that names the database. Only those the server has are read. */
    private const VIEWS = [
        'TABLES' => 'TABLE_SCHEMA', 'COLUMNS' => 'TABLE_SCHEMA', 'STATISTICS' => 'TABLE_SCHEMA',
        'TABLE_CONSTRAINTS' => 'TABLE_SCHEMA', 'KEY_COLUMN_USAGE' => 'TABLE_SCHEMA',
        'REFERENTIAL_CONSTRAINTS' => 'CONSTRAINT_SCHEMA', 'CHECK_CONSTRAINTS' => 'CONSTRAINT_SCHEMA',
        'PARTITIONS' => 'TABLE_SCHEMA', 'TRIGGERS' => 'TRIGGER_SCHEMA', 'VIEWS' => 'TABLE_SCHEMA',
        'ROUTINES' => 'ROUTINE_SCHEMA', 'EVENTS' => 'EVENT_SCHEMA',
    ];

    /** Times and measured sizes: they say when a table was made and what a sample of its pages held. */
    private const MEASURED = [
        'CREATE_TIME', 'UPDATE_TIME', 'CHECK_TIME', 'CARDINALITY', 'TABLE_ROWS', 'AVG_ROW_LENGTH',
        'DATA_LENGTH', 'INDEX_LENGTH', 'DATA_FREE', 'MAX_DATA_LENGTH', 'MAX_INDEX_LENGTH', 'CHECKSUM',
    ];

    /** @return list<string> */
    public static function of(PDO $server, string $database): array
    {
        $server->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $server->exec("USE `{$database}`");

        if ($server->query("SHOW VARIABLES LIKE 'information_schema_stats_expiry'")->fetch()) {
            $server->exec('SET SESSION information_schema_stats_expiry = 0');
        }

        $lines = [];

        foreach (self::VIEWS as $view => $schemaColumn) {
            foreach (self::read($server, $view, $schemaColumn, $database) as $row) {
                $row = array_diff_key(array_change_key_case($row, CASE_UPPER), array_flip(self::MEASURED));

                // NULL until the table is first opened, 1 once it was: the first row is 1 either way.
                if ($view === 'TABLES') {
                    $row['AUTO_INCREMENT'] = max(1, (int) $row['AUTO_INCREMENT']);
                }

                $lines[] = $view.' '.str_replace($database, '{database}', (string) json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            }
        }

        foreach ($server->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $lines[] = 'CREATE '.$server->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];

            foreach ($server->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $lines[] = "ROW {$table} ".json_encode($row);
            }
        }

        sort($lines);

        return $lines;
    }

    /** @return list<array<string, mixed>> */
    private static function read(PDO $server, string $view, string $schemaColumn, string $database): array
    {
        $known = $server->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'information_schema' AND table_name = ?");
        $known->execute([$view]);

        if (! $known->fetchColumn()) {
            return [];
        }

        $rows = $server->prepare("SELECT * FROM information_schema.{$view} WHERE {$schemaColumn} = ?");
        $rows->execute([$database]);

        return $rows->fetchAll(PDO::FETCH_ASSOC);
    }
}
