<?php

declare(strict_types=1);

namespace Filagora\Forums\Search;

use Closure;
use Filagora\Forums\Exceptions\SearchTooBroad;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\QueryException;

/**
 * Run a search's queries under a statement time limit of their own, shorter than any the host
 * applies to every request, and turn the database's timeout into SearchTooBroad. A FULLTEXT match
 * on a common word has to fetch and sort every matching row before it can return the first page,
 * so on a large forum it can run for most of a minute; this cuts it short. It is not a hard bound:
 * MariaDB acts on a timeout that expires while InnoDB is matching the FULLTEXT index only once the
 * match has finished.
 *
 * MariaDB's max_statement_time is in seconds, MySQL's max_execution_time in milliseconds (SELECT
 * only). The session's own value is put back afterwards, and a limit the host already set lower is
 * kept. Other databases run the query without a limit.
 *
 * @internal
 */
final class SearchTimeLimit
{
    /**
     * ER_STATEMENT_TIMEOUT (MariaDB) and ER_QUERY_TIMEOUT (MySQL). MariaDB reports 188
     * (HA_ERR_ABORTED_BY_USER) instead when the limit expires during the FULLTEXT match.
     */
    private const TIMED_OUT = [188, 1969, 3024];

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $query
     * @return TResult
     */
    public static function run(ConnectionInterface $connection, ?float $seconds, Closure $query): mixed
    {
        if ($seconds === null || $seconds <= 0 || ! $connection instanceof MySqlConnection) {
            return $query();
        }

        $maria = $connection->isMaria();
        $variable = $maria ? 'max_statement_time' : 'max_execution_time';
        $limit = $maria ? $seconds : (float) (int) ceil($seconds * 1000);
        $previous = (float) ($connection->selectOne("select @@session.{$variable} as limit_value")->limit_value ?? 0);

        if ($previous > 0 && $previous <= $limit) {
            return self::translate($query);
        }

        $connection->statement(sprintf('set session %s = %s', $variable, self::number($limit, $maria)));

        try {
            return self::translate($query);
        } finally {
            $connection->statement(sprintf('set session %s = %s', $variable, self::number($previous, $maria)));
        }
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $query
     * @return TResult
     */
    private static function translate(Closure $query): mixed
    {
        try {
            return $query();
        } catch (QueryException $exception) {
            if (in_array((int) ($exception->errorInfo[1] ?? 0), self::TIMED_OUT, true)) {
                throw new SearchTooBroad($exception);
            }

            throw $exception;
        }
    }

    private static function number(float $value, bool $fractional): string
    {
        return $fractional ? sprintf('%.6F', $value) : (string) (int) $value;
    }
}
