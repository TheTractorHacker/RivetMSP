<?php

declare(strict_types=1);

namespace RivetMSP\Core\Adapter\Database;

use RivetCore\Database\DatabaseException;
use RivetCore\Database\DatabaseInterface;
use RivetCore\Database\ExecutionResult;

/**
 * RivetMSP's DatabaseInterface implementation over the application's existing mysqli connection.
 * Reuses the connection from includes/db.php; never opens a second one. Keep behaviour identical to RivetIT's adapter.
 */
final class MysqliDatabaseAdapter implements DatabaseInterface
{
    private int $depth = 0;

    public function __construct(private \mysqli $mysqli)
    {
    }

    /** The connection this adapter runs on, for edition code that must write on the same one (same transaction). */
    public function connection(): \mysqli
    {
        return $this->mysqli;
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        [$rows] = $this->run($sql, $params);

        return $rows[0] ?? null;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        [$rows] = $this->run($sql, $params);

        return $rows;
    }

    public function execute(string $sql, array $params = []): ExecutionResult
    {
        [, $result] = $this->run($sql, $params);

        return $result;
    }

    public function transaction(callable $callback): mixed
    {
        if ($this->depth > 0) {
            // Nested call joins the outer transaction; no savepoints.
            return $callback();
        }

        $this->guard(fn () => $this->mysqli->begin_transaction());
        $this->depth = 1;
        try {
            $value = $callback();
            $this->guard(fn () => $this->mysqli->commit());

            return $value;
        } catch (\Throwable $e) {
            try {
                $this->mysqli->rollback();
            } catch (\Throwable) {
                // keep the original failure
            }
            throw $e;
        } finally {
            $this->depth = 0;
        }
    }

    /**
     * R2 MONEY-9: audit_events.created_at is DEFAULT current_timestamp(), i.e. the WRITER's session zone (web and cron run SET time_zone = company
     * offset; api/v1, the MCP server and CLI scripts do not). Rows dated in several zones made the late-seal check and the retention prune compare
     * wall clocks that do not mean the same instant. Every audit insert through this adapter (ChainedAudit, the MCP pipeline, pending actions) is
     * therefore written under a UTC session; the previous zone is restored right after.
     *
     * @return array{0: list<array<string,mixed>>, 1: ExecutionResult}
     */
    private function run(string $sql, array $params): array
    {
        if (stripos(ltrim($sql), 'INSERT INTO audit_events') === 0) {
            $prevZone = null;
            try {
                $r = $this->mysqli->query('SELECT @@session.time_zone');
                $x = $r ? $r->fetch_row() : null;
                $prevZone = $x ? (string) $x[0] : null;
                if ($prevZone !== null && $prevZone !== '+00:00') {
                    $this->mysqli->query("SET time_zone = '+00:00'");
                } else {
                    $prevZone = null;
                }
            } catch (\Throwable) {
                $prevZone = null;
            }
            try {
                $out = $this->runSql($sql, $params);
                // R4: the first UTC audit row fixes the UTC era (signed file next to the chain anchor), whether or not sealing works
                try {
                    \RivetMSP\Audit\AuditChain::noteUtcInsert($this->mysqli, (int) $this->mysqli->insert_id);
                } catch (\Throwable) {
                    // auditing never breaks the audited action
                }

                return $out;
            } finally {
                if ($prevZone !== null) {
                    try {
                        $this->mysqli->query("SET time_zone = '" . $this->mysqli->real_escape_string($prevZone) . "'");
                    } catch (\Throwable) {
                        // the session zone is only a convenience for the rest of this request
                    }
                }
            }
        }

        return $this->runSql($sql, $params);
    }

    /** @return array{0: list<array<string,mixed>>, 1: ExecutionResult} */
    private function runSql(string $sql, array $params): array
    {
        try {
            $stmt = $this->mysqli->prepare($sql);
            if ($stmt === false) {
                throw new DatabaseException('Prepare failed: ' . $this->mysqli->error, (int) $this->mysqli->errno);
            }
            try {
                if ($params !== []) {
                    $values = array_values($params);
                    $types = '';
                    foreach ($values as $i => $v) {
                        if (is_bool($v)) {
                            $values[$i] = (int) $v;
                            $types .= 'i';
                        } elseif (is_int($v)) {
                            $types .= 'i';
                        } elseif (is_float($v)) {
                            $types .= 'd';
                        } elseif ($v === null || is_string($v)) {
                            $types .= 's';
                        } else {
                            throw new \InvalidArgumentException('Unsupported parameter type: ' . get_debug_type($v));
                        }
                    }
                    $stmt->bind_param($types, ...$values);
                }
                if (!$stmt->execute()) {
                    throw new DatabaseException('Execute failed: ' . $stmt->error, (int) $stmt->errno);
                }
                $result = $stmt->get_result();
                $rows = $result === false ? [] : $result->fetch_all(MYSQLI_ASSOC);
                $insertId = $stmt->insert_id > 0 ? (int) $stmt->insert_id : null;
                $affected = $result === false ? max(0, (int) $stmt->affected_rows) : count($rows);

                return [$rows, new ExecutionResult($affected, $insertId)];
            } finally {
                $stmt->close();
            }
        } catch (DatabaseException | \InvalidArgumentException $e) {
            throw $e;
        } catch (\mysqli_sql_exception $e) {
            throw new DatabaseException($e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    private function guard(callable $fn): void
    {
        try {
            if ($fn() === false) {
                throw new DatabaseException('Transaction control failed: ' . $this->mysqli->error);
            }
        } catch (\mysqli_sql_exception $e) {
            throw new DatabaseException($e->getMessage(), (int) $e->getCode(), $e);
        }
    }
}
