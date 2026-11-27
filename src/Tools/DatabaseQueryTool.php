<?php

declare(strict_types=1);

namespace Lyrasoft\Agents\Tools;

use InvalidArgumentException;
use Mcp\Schema\Elicitation\BooleanSchemaDefinition;
use Mcp\Schema\Elicitation\ElicitationSchema;
use Mcp\Server\ClientGateway;
use Windwalker\Core\Factory\DatabaseServiceFactory;

class DatabaseQueryTool
{
    public const string NAME = 'database_query';

    public const string DESCRIPTION = 'Run a SQL query and return the rows as JSON. Read-only queries '
        . '(SELECT/SHOW/DESCRIBE/EXPLAIN/WITH) run directly; any other statement requires the user\'s '
        . 'confirmation on the client. Use "#__" as the table prefix placeholder.';

    public const int MAX_ROWS = 200;

    public function __construct(protected DatabaseServiceFactory $factory) {}

    /**
     * @param  string       $sql         The SQL query. Only one read-only statement is allowed.
     * @param  string|null  $connection  Connection name, default connection if omitted.
     * @param  int          $limit       Max rows to return (hard limit 200).
     */
    public function handle(
        ClientGateway $client,
        string $sql,
        ?string $connection = null,
        int $limit = 50,
    ): string
    {
        $sql = trim($sql);
        $check = rtrim($sql, "; \t\n\r");

        if (str_contains($check, ';')) {
            throw new InvalidArgumentException('Only a single statement is allowed.');
        }

        if (!$this->isReadOnly($check)) {
            $this->confirm($client, $check, $connection);
        }

        $limit = max(1, min($limit, static::MAX_ROWS));

        $db = $this->factory->get($connection ?: null);

        $check = str_replace('#__', (string) $db->getOptions()->prefix, $check);

        $rows = [];
        $truncated = false;

        foreach ($db->prepare($check)->execute()->getIterator() as $row) {
            if (count($rows) >= $limit) {
                $truncated = true;
                break;
            }

            $rows[] = $row;
        }

        return json_encode(
            ['count' => count($rows), 'truncated' => $truncated, 'rows' => $rows],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    protected function isReadOnly(string $sql): bool
    {
        return preg_match('/^(select|show|describe|desc|explain|with)\b/i', $sql)
            && !preg_match('/\b(insert|update|delete|drop|alter|truncate|create|replace|grant|into\s+outfile)\b/i', $sql);
    }

    protected function confirm(ClientGateway $client, string $sql, ?string $connection): void
    {
        if (!$client->supportsElicitation()) {
            throw new InvalidArgumentException(
                'Only read-only queries are allowed: this client cannot ask the user for confirmation.'
            );
        }

        $result = $client->elicit(
            sprintf("Allow this write query on connection \"%s\"?\n\n%s", $connection ?: 'default', $sql),
            new ElicitationSchema(
                ['confirm' => new BooleanSchemaDefinition('Confirm', 'Execute this query', false)],
                ['confirm']
            ),
        );

        if (!$result->isAccepted() || empty($result->content['confirm'])) {
            throw new InvalidArgumentException('The user did not authorize this query.');
        }
    }
}
