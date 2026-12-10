<?php

namespace App\Fogger\Schema;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\MySqlPlatform;
use Doctrine\DBAL\Schema as DBAL;

class SchemaManipulator
{
    private $sourceSchema;

    private $sourceConnection;

    private $targetConnection;

    private $targetSchema;

    public function __construct(Connection $source, Connection $target)
    {
        $this->sourceConnection = $source;
        $this->targetConnection = $target;
        $this->sourceSchema = $source->getSchemaManager();
        $this->targetSchema = $target->getSchemaManager();
    }

    /**
     * @throws DBAL\SchemaException
     */
    public function copySchemaDroppingIndexesAndForeignKeys()
    {
        $sourceTables = $this->sourceSchema->listTables();
        /** @var DBAL\Table $table */
        foreach ($sourceTables as $table) {
            $primary = NULL;
            $auto_increments = [];
            foreach ($table->getColumns() as $column) {
                if ($column->getAutoincrement()) {
                    $auto_increments[] = clone $column;
                    $column->setAutoincrement(false);

                }
            }
            foreach ($table->getForeignKeys() as $fk) {
                $table->removeForeignKey($fk->getName());
            }
            foreach ($table->getIndexes() as $index) {
                if ($index->isPrimary()) {
                    $primary = $index;
                }
                $table->dropIndex($index->getName());
            }
            $this->preserveMysqlEnumAndSetColumns($table);
            if (!$table->hasOption('collate')) {
                $table->addOption(
                    'collate',
                    $this->sourceConnection->getParams()['driverOptions']['collate']
                );
            }
            $this->targetSchema->createTable($table);
            if ($primary !== NULL) {
                $this->targetSchema->createIndex($primary, $table);
            }
            /** @var DBAL\Column $column */
            foreach ($auto_increments as $column) {
                $this->targetSchema->alterTable(
                    new DBAL\TableDiff($table->getName(), [], [new DBAL\ColumnDiff($column->getName(), $column)])
                );
            }
        }
    }

    /**
     * DBAL 2.x has no ENUM/SET type, so doctrine.yaml maps them to "string" and they would be
     * created on the target as VARCHAR(255). Rebuild the original definition from the source's
     * information_schema so the target keeps the real column type.
     *
     * The column definition replaces everything DBAL would generate after the column name, and the
     * test run showed DBAL does not add the comment back, so the comment is included here.
     */
    private function preserveMysqlEnumAndSetColumns(DBAL\Table $table)
    {
        if (!$this->sourceConnection->getDatabasePlatform() instanceof MySqlPlatform
            || !$this->targetConnection->getDatabasePlatform() instanceof MySqlPlatform) {
            return;
        }

        $columns = $this->sourceConnection->fetchAll(
            'SELECT COLUMN_NAME AS column_name, COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable,
                    COLUMN_DEFAULT AS column_default, CHARACTER_SET_NAME AS character_set_name,
                    COLLATION_NAME AS collation_name, EXTRA AS extra, COLUMN_COMMENT AS column_comment
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND DATA_TYPE IN (\'enum\', \'set\')',
            [$table->getName()]
        );

        foreach ($columns as $info) {
            if (!$table->hasColumn($info['column_name'])) {
                continue;
            }
            $table->getColumn($info['column_name'])
                ->setColumnDefinition($this->buildEnumOrSetColumnDefinition($info))
                // The definition carries the comment; clear it so DBAL can't add it a second time.
                ->setComment(null);
        }
    }

    private function buildEnumOrSetColumnDefinition(array $info): string
    {
        // column_type is MySQL's own rendering, e.g. enum('a','b'), with values already escaped.
        $definition = $info['column_type'];

        foreach (['character_set_name' => 'CHARACTER SET', 'collation_name' => 'COLLATE'] as $key => $keyword) {
            if ($info[$key] === null) {
                continue;
            }
            if (!preg_match('/^\w+$/', $info[$key])) {
                throw new \UnexpectedValueException(sprintf('Unexpected %s "%s"', $key, $info[$key]));
            }
            $definition .= ' '.$keyword.' '.$info[$key];
        }

        $nullable = $info['is_nullable'] === 'YES';
        $definition .= $nullable ? ' NULL' : ' NOT NULL';

        if ($info['column_default'] !== null) {
            $definition .= false !== stripos((string)$info['extra'], 'DEFAULT_GENERATED')
                ? ' DEFAULT ('.$info['column_default'].')'
                : ' DEFAULT '.$this->targetConnection->quote($info['column_default']);
        } elseif ($nullable) {
            $definition .= ' DEFAULT NULL';
        }

        if ((string)$info['column_comment'] !== '') {
            $definition .= ' COMMENT '.$this->targetConnection->quote($info['column_comment']);
        }

        return $definition;
    }

    private function recreateIndexesOnTable(DBAL\Table $table)
    {
        $indexes = [];
        foreach ($table->getIndexes() as $index) {
            if (!$index->isPrimary()) {
                echo(sprintf(
                    "  - %s's index %s on %s\n",
                    $table->getName(),
                    $index->getName(),
                    implode(', ', $index->getColumns())
                ));
                $indexes[$index->getName()] = $index;
            }

        }
        $this->targetSchema->alterTable(
            new DBAL\TableDiff($table->getName(), [], [], [], $indexes)
        );
    }

    private function recreateForeignKeysOnTable(DBAL\Table $table)
    {
        foreach ($table->getForeignKeys() as $fk) {
            echo(sprintf(
                "  - %s.%s => %s.%s\n",
                $fk->getLocalTableName(),
                implode('_', $fk->getLocalColumns()),
                $fk->getForeignTableName(),
                implode('_', $fk->getForeignColumns())
            ));
            $this->targetSchema->createForeignKey($fk, $table);
        }
    }

    public function updateAutoIncrements()
    {
        // AUTO_INCREMENT values are MySQL-specific; other platforms keep their own sequences.
        if (!$this->sourceConnection->getDatabasePlatform() instanceof MySqlPlatform
            || !$this->targetConnection->getDatabasePlatform() instanceof MySqlPlatform) {
            return;
        }

        // MySQL 8.0+ caches information_schema table statistics (by default for up to a day),
        // so AUTO_INCREMENT could be stale. Ask for live values on this connection.
        if ($this->sourceConnection->getDatabasePlatform() instanceof MySQL80Platform) {
            $this->sourceConnection->exec('SET SESSION information_schema_stats_expiry = 0');
        }

        $sourceTables = $this->sourceSchema->listTables();
        foreach ($sourceTables as $table) {
            foreach ($table->getColumns() as $column) {
                if ($column->getAutoincrement()) {
                    $sourceAutoIncrement = $this->sourceConnection->fetchColumn(
                        'SELECT AUTO_INCREMENT FROM information_schema.TABLES
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                        [$table->getName()]
                    );
                    if ($sourceAutoIncrement === false || $sourceAutoIncrement === null) {
                        break;
                    }
                    $auto_inc = (int)floor($sourceAutoIncrement * 1.1);
                    echo(sprintf(
                        "  - %s auto_increment to %s\n",
                        $table->getName(),
                        $auto_inc
                    ));
                    $this->targetConnection->exec(sprintf(
                        'ALTER TABLE %s AUTO_INCREMENT = %d',
                        $this->targetConnection->quoteIdentifier($table->getName()),
                        $auto_inc
                    ));
                    break;
                }
            }
        }
    }

    public function recreateIndexes()
    {
        $sourceTables = $this->sourceSchema->listTables();
        foreach ($sourceTables as $table) {
            $this->recreateIndexesOnTable($table);
        }
    }

    public function recreateForeignKeys()
    {
        $sourceTables = $this->sourceSchema->listTables();
        foreach ($sourceTables as $table) {
            $this->recreateForeignKeysOnTable($table);
        }
    }
}
