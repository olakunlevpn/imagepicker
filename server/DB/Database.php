<?php

declare(strict_types=1);

class Database
{
    /**
     * PDO connection instance.
     */
    protected static ?PDO $pdo = null;

    protected static string $prefix = '';
    protected ?PDOStatement $query = null;
    protected string $query_type = '';
    protected string $table = '';
    protected string $where = '';
    protected string $orderby = '';
    protected string $limit = '';
    protected array $columns = [];
    protected array $bind = [];
    protected array $data = [];
    protected array $operators = ['=', '!=', '<', '>', '>=', '<=', 'in', 'not in'];

    /**
     * Create a new instance.
     *
     * @throws RuntimeException
     */
    public function __construct()
    {
        if (!static::$pdo) {
            throw new RuntimeException('Not connected to database.');
        }
    }

    /**
     * Connect.
     */
    public static function connect(array $config): void
    {
        extract($config);

        static::$prefix = $prefix ?? '';

        $dns = "{$driver}:host={$hostname};dbname={$database}";

        $options = [
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$charset} COLLATE {$collation}",
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
        ];

        static::$pdo = new PDO($dns, $username, $password, $options);
    }

    /**
     * Get the PDO instance.
     */
    public static function getPdo(): ?PDO
    {
        return static::$pdo;
    }

    /**
     * Insert.
     */
    public function insert(array $data): bool
    {
        $this->query_type = 'insert';
        $this->data = $data;

        return $this->runQuery();
    }

    /**
     * Get last insert ID.
     */
    public function lastInsertId(): string|false
    {
        return self::$pdo->lastInsertId();
    }

    /**
     * Select.
     *
     * @param string|array $columns
     */
    public function select(string|array $columns = '*'): self
    {
        $this->query_type = 'select';
        $this->columns = is_array($columns) ? $columns : explode(',', $columns);

        return $this;
    }

    /**
     * Get select results.
     */
    public function get(int $fetchMode = null): ?array
    {
        if ($fetchMode === null) {
            $fetchMode = PDO::FETCH_OBJ;
        }

        if ($this->query_type !== 'select') {
            $this->query_type = 'select';
            $this->columns = ['*'];
        }

        if ($this->runQuery()) {
            return $this->query->fetchAll($fetchMode);
        }

        return null;
    }

    /**
     * Update.
     */
    public function update(array $data): bool
    {
        $this->query_type = 'update';
        $this->data = $data;

        return $this->runQuery();
    }

    /**
     * Delete.
     */
    public function delete(): bool
    {
        $this->query_type = 'delete';

        return $this->runQuery();
    }

    /**
     * Set table.
     */
    public function table(string $table): self
    {
        $this->table = $table;

        return $this;
    }

    /**
     * Where (AND).
     *
     * @param string $column
     * @param mixed $value
     */
    public function where(string $column, mixed $value, string $operator = '=', string $boolean = 'AND'): self
    {
        $operator = strtolower($operator);

        if (!in_array($operator, $this->operators)) {
            $operator = '=';
        }

        if (!empty($this->where)) {
            if (in_array(strtolower($boolean), ['and', 'or'])) {
                $this->where .= " $boolean ";
            } else {
                $this->where .= ' AND ';
            }
        }

        $this->where .= " $column $operator";

        if ($operator === 'in' || $operator === 'not in') {
            $values = implode(',', array_fill(0, count($value), '?'));
            $this->where .= ' (' . $values . ') ';
        } else {
            $this->where .= ' ? ';
        }

        if (is_array($value)) {
            foreach ($value as $val) {
                $this->bind[] = $val;
            }
        } else {
            $this->bind[] = $value;
        }

        return $this;
    }

    /**
     * Where (OR).
     */
    public function orWhere(string $column, mixed $value, string $operator = '='): self
    {
        return $this->where($column, $value, $operator, 'OR');
    }

    /**
     * Where (IN).
     */
    public function whereIn(string $column, array $values): self
    {
        return $this->where($column, $values, 'IN');
    }

    /**
     * Where (NOT IN).
     */
    public function whereNotIn(string $column, array $values): self
    {
        return $this->where($column, $values, 'NOT IN');
    }

    /**
     * Order By.
     *
     * @param string|array $columns
     */
    public function orderBy(string|array $columns, string $order = 'ASC'): self
    {
        if (!is_array($columns)) {
            $columns = [$columns];
        }

        foreach ($columns as $column) {
            $column = $column . ' ' . $order;

            if (!empty($this->orderby)) {
                $this->orderby .= ', ' . $column;
            } else {
                $this->orderby = $column;
            }
        }

        return $this;
    }

    /**
     * Limit.
     */
    public function limit(int|string $limit, int|string $range = null): self
    {
        if (is_numeric($limit)) {
            $this->limit = (string) $limit;

            if (!empty($range) && is_numeric($range)) {
                $this->limit .= ", $range";
            }
        }

        return $this;
    }

    /**
     * Reset.
     */
    protected function reset(): void
    {
        $this->query_type = '';
        $this->table = '';
        $this->where = '';
        $this->orderby = '';
        $this->limit = '';
        $this->columns = [];
        $this->bind = [];
        $this->data = [];
    }

    /**
     * Build & run query.
     */
    protected function runQuery(): bool
    {
        $sql_query = '';
        $table = static::$prefix . $this->table;

        switch ($this->query_type) {
            case 'insert':
                if (!count($this->data)) {
                    return false;
                }

                foreach ($this->data as $key => $value) {
                    $this->columns[] = $key;
                    $this->bind[] = $value;
                }

                $values = implode(',', array_fill(0, count($this->columns), '?'));
                $columns = implode(',', $this->columns);
                $sql_query .= 'INSERT INTO ' . $table . ' (' . $columns . ') VALUES(' . $values . ')';
                break;

            case 'select':
                $cols = is_array($this->columns) ? implode(',', $this->columns) : $this->columns;
                $sql_query .= 'SELECT ' . $cols . ' FROM ' . $table;
                break;

            case 'update':
                $bind = $this->bind;
                $this->bind = [];

                $sql_query .= 'UPDATE ' . $table . ' SET ';
                if (count($this->data)) {
                    foreach ($this->data as $key => $value) {
                        $sql_query .= $key . '=?,';
                        $this->bind[] = $value;
                    }
                    $sql_query = substr($sql_query, 0, strlen($sql_query) - 1);
                }

                if (count($bind)) {
                    foreach ($bind as $value) {
                        $this->bind[] = $value;
                    }
                }
                break;

            case 'delete':
                $sql_query .= 'DELETE FROM ' . $table;
                break;
        }

        if (!empty($this->where)) {
            $sql_query .= ' WHERE ' . $this->where;
        }

        if (!empty($this->orderby)) {
            $sql_query .= ' ORDER BY ' . $this->orderby;
        }

        if (!empty($this->limit)) {
            $sql_query .= ' LIMIT ' . $this->limit;
        }

        $bind = $this->bind;
        $this->reset();

        if ($this->query = self::$pdo->prepare($sql_query)) {
            if (count($bind)) {
                $k = 1;
                foreach ($bind as $value) {
                    $this->query->bindValue($k, $value);
                    $k++;
                }
            }

            if ($this->query->execute()) {
                return true;
            }
        }

        return false;
    }
}
