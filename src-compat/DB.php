<?php

class DB
{
    // deprecated:
    public static $encoding = 'UTF-8';
    public static $charset = 'utf8';

    // protected properties
    protected static $_mysqli;
    protected static $_record_cache = [];

    /** @var string|null time zone the open connection was set to */
    protected static $_timezone;

    /** @var string|null host/port/socket identity of the configured server */
    protected static $_serverKey;

    /** @var int writes through this process since it started serving the request */
    protected static $_writeCount = 0;

    /** @var array<string,int> per-table write counts, same lifetime */
    protected static $_tableWriteCounts = [];

    // public static methods
    public static function escape($string)
    {
        if (is_array($string)) {
            foreach ($string as &$sub) {
                $sub = self::getMysqli()->real_escape_string($sub);
            }
        } else {
            $string = self::getMysqli()->real_escape_string($string);
        }

        return $string;
    }

    public static function affectedRows()
    {
        return self::getMysqli()->affected_rows;
    }

    public static function foundRows(): int
    {
        // table not found
        if (self::getMysqli()->sqlstate == '42S02') {
            return 0;
        }

        return (int)self::oneValue('SELECT FOUND_ROWS()');
    }

    public static function insertID()
    {
        return self::getMysqli()->insert_id;
    }

    public static function nonQuery($query, $parameters = null): void
    {
        $query = self::preprocessQuery($query, $parameters);

        // start query log
        $queryLog = self::startQueryLog($query);

        // preprocess and execute query
        $result = self::getMysqli()->query($query);
        self::noteWrite($query);

        // handle query error
        if ($result === false) {
            self::handleError($query, $queryLog);
        } elseif ($result !== true) {
            $result->free();
        }

        // finish query log
        self::finishQueryLog($queryLog);
    }

    public static function multiQuery($query, $parameters = null): void
    {
        $query = self::preprocessQuery($query, $parameters);

        // start query log
        $queryLog = self::startQueryLog($query);

        // preprocess and execute query
        $result = self::getMysqli()->multi_query($query);
        self::noteWrite($query);

        // handle query error
        if ($result === false) {
            self::handleError($query, $queryLog);
        }

        // free results
        while (self::getMysqli()->more_results()) {
            if ($result = self::getMysqli()->use_result()) {
                $result->free();
            }
            self::getMysqli()->next_result();
        }

        // finish query log
        self::finishQueryLog($queryLog);
    }

    public static function query($query, $parameters = null)
    {
        $query = self::preprocessQuery($query, $parameters);

        // start query log
        $queryLog = self::startQueryLog($query);

        // execute query
        $result = self::getMysqli()->query($query);
        self::noteWrite($query);

        // handle query error
        if ($result === false) {
            self::handleError($query, $queryLog);
        }

        // finish query log
        self::finishQueryLog($queryLog, $result);

        return $result;
    }

    /**
     * @return mixed[]
     */
    public static function table($tableKey, $query, $parameters = null, $nullKey = ''): array
    {
        // execute query
        $result = self::query($query, $parameters);

        $records = [];
        while ($record = $result->fetch_assoc()) {
            $records[$record[$tableKey] ?: $nullKey] = $record;
        }

        // free result
        $result->free();

        return $records;
    }

    /**
     * @return \non-empty-list<mixed>[]
     */
    public static function arrayTable($tableKey, $query, $parameters = null): array
    {
        // execute query
        $result = self::query($query, $parameters);

        $records = [];
        while ($record = $result->fetch_assoc()) {
            if (!array_key_exists($record[$tableKey], $records)) {
                $records[$record[$tableKey]] = [];
            }

            $records[$record[$tableKey]][] = $record;
        }

        // free result
        $result->free();

        return $records;
    }

    /**
     * @return mixed[]
     */
    public static function valuesTable($tableKey, $valueKey, $query, $parameters = null): array
    {
        // execute query
        $result = self::query($query, $parameters);

        $records = [];
        while ($record = $result->fetch_assoc()) {
            $records[$record[$tableKey]] = $record[$valueKey];
        }

        // free result
        $result->free();

        return $records;
    }

    /**
     * @return mixed[]
     */
    public static function allRecordsWithInstantiation($query, $classMapping, $parameters = null): array
    {
        // execute query
        $result = self::query($query, $parameters);

        $records = [];
        while ($record = $result->fetch_assoc()) {
            foreach ($classMapping as $key => $class) {
                $record[$key] = new $class($record[$key]);
            }

            $records[] = $record;
        }

        // free result
        $result->free();

        return $records;
    }

    /**
     * @return object[]
     */
    public static function allInstances($className, $query, $parameters = null): array
    {
        // execute query
        try {
            $result = self::query($query, $parameters);
        } catch (TableNotFoundException) {
            return [];
        }

        $records = [];
        while ($record = $result->fetch_assoc()) {
            $records[] = new $className($record);
        }

        // free result
        $result->free();

        return $records;
    }

    /**
     * @return mixed[]
     */
    public static function allRecords($query, $parameters = null): array
    {
        // MICS::dump(array('query' => $query, 'params' => $parameters), 'allRecords');

        // execute query
        try {
            $result = self::query($query, $parameters);
        } catch (TableNotFoundException) {
            return [];
        }

        $records = [];
        while ($record = $result->fetch_assoc()) {
            $records[] = $record;
        }

        // free result
        $result->free();

        return $records;
    }

    /**
     * @return mixed[]
     */
    public static function allValues($valueKey, $query, $parameters = null): array
    {
        // execute query
        try {
            $result = self::query($query, $parameters);
        } catch (TableNotFoundException) {
            return [];
        }

        $records = [];
        while ($record = $result->fetch_assoc()) {
            $records[] = $record[$valueKey];
        }

        // free result
        $result->free();

        return $records;
    }

    public static function clearCachedRecord($cacheKey): void
    {
        unset(self::$_record_cache[$cacheKey]);
    }

    public static function oneRecordCached($cacheKey, $query, $parameters = null)
    {
        // check for cached record
        if (array_key_exists($cacheKey, self::$_record_cache)) {
            // log cache hit
            Debug::log([
                'cache_hit' => true
                ,'query' => $query
                ,'cache_key' => $cacheKey
                ,'method' => __FUNCTION__
            ]);

            // return cache hit
            return self::$_record_cache[$cacheKey];
        }

        // preprocess and execute query
        try {
            $result = self::query($query, $parameters);
        } catch (TableNotFoundException) {
            return null;
        }

        // handle query error
        if ($result === false) {
            self::handleError($query);
        }

        // get record
        $record = $result->fetch_assoc();

        // free result
        $result->free();

        // save record to cache
        if ($cacheKey) {
            self::$_record_cache[$cacheKey] = $record;
        }

        // return record
        return $record;
    }

    public static function oneRecord($query, $parameters = null)
    {
        // preprocess and execute query
        try {
            $result = self::query($query, $parameters);
        } catch (TableNotFoundException) {
            return null;
        }

        // get record
        $record = $result->fetch_assoc();

        // free result
        $result->free();

        // return record
        return $record;
    }

    public static function oneValue($query, $parameters = null)
    {
        $record = self::oneRecord($query, $parameters);

        if ($record) {
            // return record
            return array_shift($record);
        }
        return false;
    }

    public static function dump($query, $parameters = null): void
    {
        Debug::dump($query, false);

        if (count($parameters) > 0) {
            Debug::dump($parameters, false);
            Debug::dump(self::preprocessQuery($query, $parameters), 'processed');
        }
    }

    public static function makeOrderString($order = []): string
    {
        $s = '';

        foreach ($order as $field => $dir) {
            if ($s !== '') {
                $s .= ',';
            }

            $s .= '`'.$field.'` '.$dir;
        }

        return $s;
    }

    public static function prepareQuery($query, $parameters = null)
    {
        return self::preprocessQuery($query, $parameters);
    }

    // protected static methods
    protected static function preprocessQuery($query, $parameters = null)
    {
        // PHP 8 live runtime: MySQL 8 retires MyISAM (disabled outright on Cloud
        // SQL); rewrite legacy hardcoded engine declarations at the query choke
        // point (mirrors infra/archive/image/patch-core-db.sh on the archive track)
        $query = str_replace('ENGINE=MyISAM', 'ENGINE=InnoDB', $query);

        if (empty($parameters)) {
            return $query;
        }

        if (is_array($parameters)) {
            return vsprintf($query, $parameters);
        }

        return sprintf($query, $parameters);
    }

    protected static function startQueryLog($query)
    {
        static $queryLog = null;
        if ($queryLog === null) {
            $queryLog = Cache::fetch('flags/query-log');
        }

        if ($queryLog && is_string($queryLog) && $queryLog[0] == '/') {
            file_put_contents($queryLog, "{$query}\n", FILE_APPEND);
        }

        if (!Site::$debug) {
            return false;
        }

        // create a new query log structure
        return [
            'query' => $query
            ,'time_start' => sprintf('%f', microtime(true))
        ];
    }

    protected static function extendQueryLog(&$queryLog, $key, $value): ?bool
    {
        if ($queryLog == false) {
            return false;
        }

        $queryLog[$key] = $value;
        return null;
    }

    protected static function finishQueryLog(&$queryLog, $result = null): ?bool
    {
        if ($queryLog == false || static::$suspendCount > 0) {
            return false;
        }

        // save finish time and number of affected rows
        $queryLog['time_finish'] = sprintf('%f', microtime(true));
        $queryLog['time_duration_ms'] = ($queryLog['time_finish'] - $queryLog['time_start']) * 1000;
        $queryLog['affected_rows'] = self::getMysqli()->affected_rows;

        // save result information
        if ($result) {
            $queryLog['result_fields'] = $result->field_count;
            $queryLog['result_rows'] = $result->num_rows;
        }

        // build backtrace string
        $queryLog['method'] = '';
        $backtrace = debug_backtrace();
        while ($backtick = array_shift($backtrace)) {
            // skip the log routine itself
            if (!empty($backtick['function']) && $backtick['function'] == __FUNCTION__) {
                continue;
            }

            if (empty($backtick['class']) || $backtick['class'] != self::class) {
                break;
            }

            // append function
            if ($queryLog['method'] != '') {
                $queryLog['method'] .= '/';
            }
            $queryLog['method'] .= $backtick['function'];
        }

        // append to static log
        Debug::log($queryLog);
        return null;
    }

    public static function getMysqli()
    {
        if (!isset(self::$_mysqli)) {
            $config = static::getConnectionConfig();

            // PHP >= 8.1 defaults mysqli to MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT;
            // restore errno-based error flow -- ActiveRecord's on-demand table
            // creation catches TableNotFoundException raised from DB::handleError's
            // errno checks, which never run if mysqli throws mysqli_sql_exception
            mysqli_report(MYSQLI_REPORT_OFF);

            // connect to mysql database, ignoring connection errors
            $mysqli = @new mysqli($config['host'], $config['username'], $config['password'], null, $config['port'], $config['socket']);

            // handle connection errors
            if ($mysqli->connect_errno !== 0) {
                throw new Exception('Failed to connect to database: '.$mysqli->connect_error, $mysqli->connect_errno);
            }

            // select database, attempting to create if needed
            if (!$mysqli->select_db($config['database'])) {
                if (!$mysqli->query("CREATE DATABASE `$config[database]`")) {
                    throw new Exception('Failed to create database: '.$mysqli->error, $mysqli->errno);
                }

                $mysqli->select_db($config['database']);
            }

            // select unicode
            $mysqli->set_charset('utf8');

            // store established connection
            self::$_mysqli = $mysqli;

            // set timezone to match PHP
            self::syncTimezone();
        }

        return self::$_mysqli;
    }

    protected static function handleError(string $query = '', $queryLog = false)
    {
        // save queryLog
        if ($queryLog) {
            $queryLog['error'] = static::$_mysqli->error;
            self::finishQueryLog($queryLog);
        }

        $message = sprintf("Query: %s\nReported: %s", $query, static::$_mysqli->error);
        // get error message
        if (static::$_mysqli->errno == 1062) {
            throw new DuplicateKeyException($message, static::$_mysqli->errno);
        }

        // get error message
        if (static::$_mysqli->errno == 1146) {
            throw new TableNotFoundException($message, static::$_mysqli->errno);
        }
        throw new QueryException($message, static::$_mysqli->errno);
    }

    /**
     * Sets timezone for connection to match current PHP default
     *
     * One statement per connection: the named zone is tried first and, when
     * the server has no time zone tables (error 1298), the current UTC offset
     * is used instead. Which of the two the server accepts is a property of
     * the server, so it is remembered in the cache for later connections and
     * for getTimezone(), which can then answer without connecting at all.
     */
    public static function syncTimezone(): void
    {
        if (!isset(self::$_mysqli)) {
            return;
        }

        $namedTimezone = date_default_timezone_get();
        $supportKey = static::getTimezoneSupportCacheKey($namedTimezone);
        $namedSupported = Cache::rawFetch($supportKey);

        if ($namedSupported !== 'no') {
            try {
                self::nonQuery('SET time_zone = "%s"', self::escape($namedTimezone));
                self::$_timezone = $namedTimezone;

                if ($namedSupported !== 'yes') {
                    Cache::rawStore($supportKey, 'yes');
                }

                return;
            } catch (QueryException $e) {
                // 1298: unknown or incorrect time zone (no time zone tables loaded)
                if ((int) $e->getCode() !== 1298) {
                    throw $e;
                }

                Cache::rawStore($supportKey, 'no');
            }
        }

        // use static timezone offset because MySQL doesn't have timezone tables loaded
        $offsetTimezone = date('P');
        self::nonQuery('SET time_zone = "%s"', self::escape($offsetTimezone));
        self::$_timezone = $offsetTimezone;
    }

    /**
     * Get the time zone the connection runs in (as set by syncTimezone()):
     * the PHP default zone's name when the server knows it, else its
     * current UTC offset (e.g. "-05:00").
     *
     * Answers without connecting when the cache already knows whether the
     * server accepts the named zone, so records served from cache can
     * convert their timestamps without opening a connection.
     */
    public static function getTimezone(): string
    {
        $namedTimezone = date_default_timezone_get();

        if (isset(self::$_mysqli) && self::$_timezone !== null) {
            return self::$_timezone;
        }

        $namedSupported = Cache::rawFetch(static::getTimezoneSupportCacheKey($namedTimezone));

        if ($namedSupported === 'yes') {
            return $namedTimezone;
        }

        if ($namedSupported === 'no') {
            return date('P');
        }

        self::getMysqli();

        return self::$_timezone ?? date('P');
    }

    protected static function getTimezoneSupportCacheKey(string $timezone): string
    {
        if (self::$_serverKey === null) {
            $config = static::getConnectionConfig();
            self::$_serverKey = sprintf('%s:%s:%s', $config['host'], $config['port'], $config['socket'] ?? '');
        }

        return 'db-time-zone-support/'.self::$_serverKey.'/'.$timezone;
    }

    /**
     * @return array<string,mixed>
     */
    protected static function getConnectionConfig(): array
    {
        return array_merge([
            'host' => 'localhost',
            'port' => 3306,
            'socket' => null,
            'username' => null,
            'password' => null
        ], Site::getConfig('database') ?? []);
    }

    /**
     * Count of write statements run through this class during the current
     * request, overall or (with $table) ones that may have changed $table.
     * A write whose table can't be parsed counts against every table.
     *
     * Callers that keep per-request copies of rows compare this before and
     * after to tell whether their copy may be stale.
     */
    public static function getWriteGeneration(?string $table = null): int
    {
        if ($table === null) {
            return self::$_writeCount;
        }

        return (self::$_tableWriteCounts[$table] ?? 0) + (self::$_tableWriteCounts['*'] ?? 0);
    }

    /**
     * Token that changes whenever this instance writes to $table, kept in
     * the shared cache so it outlives the request. Callers that cache rows
     * of $table across requests include it in their cache keys: after any
     * write (through any code path that uses this class) the old keys are
     * no longer read and simply expire.
     *
     * The token lives in this instance's cache only: writes made by another
     * instance, or by a process with its own cache (CLI), do not change it.
     */
    public static function getTableCacheGeneration(string $table): string
    {
        return static::getCacheGenerationToken('*').'.'.static::getCacheGenerationToken($table);
    }

    protected static function getCacheGenerationToken(string $table): string
    {
        $key = 'db-table-generation/'.$table;

        if (!is_string($token = Cache::fetch($key))) {
            $token = static::newCacheGenerationToken();
            Cache::store($key, $token);
        }

        return $token;
    }

    protected static function newCacheGenerationToken(): string
    {
        return base_convert((string) hrtime(true), 10, 36).bin2hex(random_bytes(3));
    }

    /**
     * Parse the table a write statement changes; null when the statement is
     * not a write, '*' when it is a write whose table can't be told
     */
    public static function getWriteTable(string $query): ?string
    {
        $query = ltrim($query, " \t\n\r\0\x0B(");

        if ($query === '' || preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|SET|USE|START\s+TRANSACTION|BEGIN|COMMIT|SAVEPOINT|RELEASE|LOCK|UNLOCK|DO|HANDLER|CHECKSUM|ANALYZE|OPTIMIZE|CHECK)\b/i', $query)) {
            return null;
        }

        // a WITH ... SELECT reads; a WITH ... UPDATE/DELETE writes somewhere
        if (preg_match('/^WITH\b/i', $query)) {
            return preg_match('/\b(UPDATE|DELETE|INSERT|REPLACE)\b/i', $query) ? '*' : null;
        }

        $table = '[`"]?([A-Za-z0-9_$]+)[`"]?';

        if (
            preg_match('/^(?:INSERT|REPLACE)(?:\s+(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY|IGNORE))*\s+(?:INTO\s+)?'.$table.'/i', $query, $matches)
            || preg_match('/^DELETE(?:\s+(?:LOW_PRIORITY|QUICK|IGNORE))*\s+FROM\s+'.$table.'\s*(?:$|WHERE\b|ORDER\b|LIMIT\b|;)/i', $query, $matches)
            || preg_match('/^TRUNCATE(?:\s+TABLE)?\s+'.$table.'/i', $query, $matches)
            || preg_match('/^(?:CREATE|ALTER|DROP)\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+(?:NOT\s+)?EXISTS\s+)?'.$table.'/i', $query, $matches)
            || preg_match('/^UPDATE(?:\s+(?:LOW_PRIORITY|IGNORE))*\s+'.$table.'(?:\s+(?:AS\s+)?[A-Za-z0-9_]+)?\s+SET\b/i', $query, $matches)
        ) {
            return $matches[1];
        }

        return '*';
    }

    protected static function noteWrite(string $query): void
    {
        if (null === ($table = static::getWriteTable($query))) {
            return;
        }

        self::$_writeCount++;
        self::$_tableWriteCounts[$table] = (self::$_tableWriteCounts[$table] ?? 0) + 1;

        Cache::store('db-table-generation/'.$table, static::newCacheGenerationToken());
    }


    // API to suspend/resume query logging
    protected static $suspendCount = 0;

    public static function suspendQueryLogging(): void
    {
        static::$suspendCount++;
    }

    public static function resumeQueryLogging(): void
    {
        static::$suspendCount--;

        if (static::$suspendCount < 0) {
            static::$suspendCount = 0;
        }
    }
}
