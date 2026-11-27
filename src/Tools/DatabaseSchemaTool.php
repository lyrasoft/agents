<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use InvalidArgumentException;
use Windwalker\Core\Factory\DatabaseServiceFactory;

class DatabaseSchemaTool
{
    public const string NAME = 'database_schema';

    public const string DESCRIPTION = 'Show table schemas (columns and indexes) of a database connection. '
        . 'Views are accepted as tables. Omit "tables" to list all table and view names only.';

    public function __construct(protected DatabaseServiceFactory $factory) {}

    /**
     * @param  string|null  $connection  Connection name, default connection if omitted.
     * @param  string[]     $tables      Table names to describe. Omit to list all table names.
     */
    public function handle(?string $connection = null, array $tables = []): string
    {
        $db = $this->factory->get($connection ?: null);
        $prefix = (string) $db->getOptions()->prefix;

        if ($tables === []) {
            $views = array_keys($db->getSchema()->getViews());
            $tableNames = array_values(array_diff(array_keys($db->getTables()), $views));

            $result = ['tables' => $tableNames, 'views' => $views];

            return $this->encode($result);
        }

        $result = [];

        foreach ($tables as $name) {
            $table = $db->getTableManager($name);

            if (!$table->exists()) {
                throw new InvalidArgumentException(sprintf('Table "%s" not found.', $name));
            }

            $columns = [];

            foreach ($table->getColumns(true) as $column) {
                $columns[] = [
                    'name' => $column->getColumnName(),
                    'type' => $column->getTypeExpression(),
                    'nullable' => $column->getIsNullable(),
                    'default' => $column->getColumnDefault(),
                    'primary' => $column->isPrimary(),
                    'auto_increment' => $column->isAutoIncrement(),
                    'comment' => $column->getComment(),
                ];

                if ($column->isGenerated()) {
                    $item = &$columns[array_key_last($columns)];
                    $item['generated'] = $column->isGeneratedStored() ? 'STORED' : 'VIRTUAL';
                    $item['generation_expression'] = $column->getGenerationExpression();
                    unset($item);
                }
            }

            $indexes = [];

            foreach ($table->getIndexes(true, true) as $index) {
                $indexes[] = [
                    'name' => $index->indexName,
                    'unique' => $index->isUnique ?? false,
                    'primary' => $index->isPrimary ?? false,
                    'columns' => $index->getColumnNames(),
                ];
            }

            $constraints = [];

            foreach ($table->getConstraints(true, true) as $constraint) {
                $constraints[] = array_filter([
                    'name' => $constraint->constraintName,
                    'type' => $constraint->constraintType,
                    'columns' => array_keys($constraint->columns),
                    'referenced_table' => $constraint->referencedTableName,
                    'referenced_columns' => array_keys($constraint->referencedColumns),
                    'update_rule' => $constraint->updateRule,
                    'delete_rule' => $constraint->deleteRule,
                    'check' => $constraint->checkClause,
                ], static fn($v) => $v !== null && $v !== []);
            }

            $result[$name] = compact('columns', 'indexes', 'constraints');
        }

        return $this->encode(['prefix' => $prefix, 'tables' => $result]);
    }

    protected function encode(array $data): string
    {
        return json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }
}
