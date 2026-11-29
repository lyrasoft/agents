# lyrasoft/agents

A Windwalker Package for LYRASOFT agents. It provides a stdio [MCP](https://modelcontextprotocol.io) server for
AI coding agents and a command to install shared agent docs/skills into a project.

## Table of Contents

<!-- TOC -->
* [lyrasoft/agents](#lyrasoftagents)
    * [Table of Contents](#table-of-contents)
    * [Installation](#installation)
    * [Getting Started](#getting-started)
    * [Commands](#commands)
        * [agents:mcp](#agentsmcp)
        * [agents:mcp:install](#agentsmcpinstall)
        * [agents:mcp:restart](#agentsmcprestart)
        * [agents:install](#agentsinstall)
    * [MCP Tools](#mcp-tools)
    * [Extending the MCP Server](#extending-the-mcp-server)
    * [Development](#development)
<!-- TOC -->

## Installation

Add the package to the host application and install its resources:

```shell
composer require lyrasoft/agents
php windwalker pkg:install lyrasoft/agents --all
```

This publishes `etc/agents.config.php` as the `agents` config module. The commands are only registered in the
console client.

## Getting Started

Register the MCP server in your agent's config, then restart the agent:

```shell
php windwalker agents:mcp:install
```

## Commands

### agents:mcp

Run the MCP server over stdio. Normally launched by the agent client, not manually.

| Option                    | Description                           | Default                                         |
|---------------------------|---------------------------------------|-------------------------------------------------|
| `--name`                  | MCP server name                       | `windwalker-mcp`                                |
| `--search-endpoint`, `-S` | Docs search API URL                   | `https://docs-search.windwalker.io/search`      |
| `--chat-endpoint`, `-C`   | Docs chat completions (OpenAI format) | `https://docs-search.windwalker.io/chat/completions` |

### agents:mcp:install

Write the MCP server entry into an agent config file.

| Option                    | Description                                                                                                  |
|---------------------------|--------------------------------------------------------------------------------------------------------------|
| `--print`, `-p`           | Only print the config, do not write any file                                                                 |
| `--file`, `-f`            | Config file relative to the project root (asked interactively if omitted)                                   |
| `--target`, `-t`          | `copilot`/`1` = `.github/mcp.json`, `claude`/`2` = `.mcp.local.json`, `relative`/`3` = `.mcp.json` (relative path) |
| `--key`, `-k`             | Servers key in the config file (defaults to the target's key)                                               |
| `--id`                    | Entry id under the servers key (default `windwalker-mcp`)                                                   |
| `--force`                 | Overwrite the entry if it already exists                                                                     |
| `--php`                   | PHP binary to run (default `php`)                                                                            |
| `--name`                  | Forwarded to `agents:mcp --name`                                                                             |
| `--search-endpoint`, `-S` | Forwarded to `agents:mcp --search-endpoint`                                                                  |
| `--chat-endpoint`, `-C`   | Forwarded to `agents:mcp --chat-endpoint`                                                                    |

### agents:mcp:restart

Send a restart signal to all running MCP servers, so they reload code changes without restarting the agent.

```shell
php windwalker agents:mcp:restart
```

### agents:install

Download agent docs from GitHub repositories (Git Trees API, up to 6 parallel downloads) into the project, and add an
`@../.agents/main.instructions.md` reference to `.github/copilot-instructions.md`.

```shell
php windwalker agents:install lyrasoft/agents-docs --path=docs
php windwalker agents:install lyrasoft/agents-docs --skills -f
```

| Input / Option    | Description                                                | Default    |
|-------------------|------------------------------------------------------------|------------|
| `repo` (array)    | One or more GitHub repositories (`owner/name`)             |            |
| `--path`, `-p`    | Sub path(s) under `files/{lang}/` to install (repeatable)  | all        |
| `--skills`, `-s`  | Only install the `skills` directory                        | `false`    |
| `--lang`, `-l`    | Language folder, files are read from `files/{lang}/`       | `zh-TW`    |
| `--ref`           | Git ref to download from                                   | `staging`  |
| `--target`, `-t`  | Install directory                                          | `.agents`  |
| `--token`         | GitHub token for private repositories                      |            |
| `--no-link`       | Do not create/update `.github/copilot-instructions.md`     | `false`    |
| `--force`, `-f`   | Overwrite existing files (skipped by default)              | `false`    |

## MCP Tools

| Tool                   | Description                                                         |
|------------------------|---------------------------------------------------------------------|
| `doc_search`           | Search the official Windwalker documentation                        |
| `chat`                 | Ask a question and get an AI answer based on the official docs      |
| `application_info`     | Environment, paths, versions, packages and console commands         |
| `database_connections` | List available database connections                                 |
| `database_query`       | Run a SQL query (non-read-only statements need user confirmation)   |
| `database_schema`      | Show table schemas (columns and indexes)                            |
| `last_error`           | Most recent error log entries with stack trace                      |
| `read_logs`            | Query the application log files (Monolog, rotating by day)          |
| `debugger_history`     | Local web profiler request history (filter by method/url/status) |
| `debugger_data`        | One profiler record: db/routing/http/profiler/events/system, with `keyword`, `minTime`, `connection`, `includeBacktrace`, `limit` filters and `sort=time` (slowest first) |

> The debugger tools always read local profiler data: dev mode is forced inside the MCP server, no `APP_ENV=dev` needed. The web debugger must still be enabled and have recorded requests.

## Extending the MCP Server

Listen to `Lyrasoft\Agents\Event\BuildMcpServerEvent` to register extra tools before the server is built:

```php
use Lyrasoft\Agents\Event\BuildMcpServerEvent;

#[ListenTo(BuildMcpServerEvent::class)]
public function buildMcp(BuildMcpServerEvent $event): void
{
    $event->builder->addTool($handler, name: 'my_tool', description: 'My tool.');
}
```

## Development

```shell
composer test
composer cs-check
composer cs-fix
composer prepare-hooks   # enable the pre-commit hook
```
