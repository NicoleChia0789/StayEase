<?php
declare(strict_types=1);

/*
 * Project: StayEase
 * Purpose: Copy MySQL application records into the matching Supabase PostgreSQL tables.
 * 中文说明：把 MySQL 的应用资料复制到 Supabase PostgreSQL 对应资料表。
 * Safety: This script only writes when called with the explicit --apply option.
 * 安全说明：只有明确加入 --apply 参数时，这个脚本才会写入资料。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Read a connection setting from the process environment or local .env file.
// 从系统环境变量或本机 .env 文件读取连接设置。
// Input: setting name and fallback / 输入：设置名称与默认值。
// Output: setting text / 输出：设置文字。
function migration_setting(string $name, string $default = ''): string
{
    static $values = null;

    if ($values === null) {
        $values = [];
        $envPath = dirname(__DIR__) . '/.env';

        foreach (@file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = trim(trim($value), " \t\n\r\0\x0B\"'");
        }
    }

    $environmentValue = getenv($name);
    if ($environmentValue !== false && $environmentValue !== '') {
        return $environmentValue;
    }

    return (string) ($values[$name] ?? $default);
}

// Quote a known table or column name safely for SQL statements.
// 安全引用已知资料表或栏位名称，用于 SQL 语句。
// Input: identifier / 输入：资料表或栏位名称。
// Output: quoted identifier / 输出：加上引号的名称。
function migration_quote_identifier(string $identifier, string $quote): string
{
    if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
        throw new InvalidArgumentException('Unexpected database identifier.');
    }

    return $quote . $identifier . $quote;
}

// Table order follows the foreign-key dependencies in the project schema.
// 资料表顺序依照项目 schema 的外键依赖排列。
$tables = [
    'users' => ['user_id'],
    'homestays' => ['homestay_id'],
    'homestay_images' => ['image_id'],
    'tags' => ['tag_id'],
    'homestay_tags' => ['homestay_id', 'tag_id'],
    'promo_codes' => ['promo_id'],
    'pricing_rules' => ['rule_id'],
    'bookings' => ['booking_id'],
    'booking_drafts' => ['draft_id'],
    'blocked_dates' => ['block_id'],
    'payments' => ['payment_id'],
    'payment_refund_log' => ['refund_id'],
    'booking_refund_requests' => ['refund_request_id'],
    'reviews' => ['review_id'],
    'review_moderation_log' => ['log_id'],
];

$apply = in_array('--apply', $argv, true);
$mysql = null;
$postgres = null;
$stage = 'reading local settings';

try {
    $mysqlHost = migration_setting('STAYEASE_DB_HOST', '127.0.0.1');
    $mysqlPort = migration_setting('STAYEASE_DB_PORT', '3306');
    $mysqlName = migration_setting('STAYEASE_DB_NAME', 'stayease');
    $mysqlUser = migration_setting('STAYEASE_DB_USER', 'root');
    $mysqlPassword = migration_setting('STAYEASE_DB_PASSWORD');

    $postgresHost = migration_setting('STAYEASE_SUPABASE_HOST');
    $postgresPort = migration_setting('STAYEASE_SUPABASE_PORT', '5432');
    $postgresName = migration_setting('STAYEASE_SUPABASE_DATABASE', 'postgres');
    $postgresUser = migration_setting('STAYEASE_SUPABASE_USER');
    $postgresPassword = migration_setting('STAYEASE_SUPABASE_PASSWORD');
    $postgresSslMode = migration_setting('STAYEASE_SUPABASE_SSLMODE', 'require');

    if ($postgresHost === '' || $postgresUser === '' || $postgresPassword === '') {
        fwrite(STDERR, "Supabase connection settings are missing from the local .env file.\n");
        exit(1);
    }

    $stage = 'connecting to MySQL';
    $mysql = new PDO(
        "mysql:host=$mysqlHost;port=$mysqlPort;dbname=$mysqlName;charset=utf8mb4",
        $mysqlUser,
        $mysqlPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $stage = 'connecting to Supabase';
    $postgres = new PDO(
        "pgsql:host=$postgresHost;port=$postgresPort;dbname=$postgresName;sslmode=$postgresSslMode",
        $postgresUser,
        $postgresPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $postgres->exec("SET TIME ZONE 'Asia/Kuala_Lumpur'");

    $mysql->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $mysql->beginTransaction();
    $postgres->beginTransaction();
    if ($apply) {
        // Keep the target stable between the checks and the final commit.
        // 在检查与提交之间防止其他连接修改目标表。
        $postgres->exec("SET LOCAL lock_timeout = '5s'");
        $lockTables = array_map(
            static fn(string $table): string => 'public.' . migration_quote_identifier($table, '"'),
            array_keys($tables)
        );
        $postgres->exec('LOCK TABLE ' . implode(',', $lockTables) . ' IN SHARE ROW EXCLUSIVE MODE');

        $identitySql = 'SELECT user_id, LOWER(email) FROM %s ORDER BY user_id';
        $localUsers = $mysql->query(sprintf($identitySql, 'users'))->fetchAll(PDO::FETCH_KEY_PAIR);
        $cloudUsers = $postgres->query(sprintf($identitySql, 'public.users'))->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($localUsers !== $cloudUsers) {
            $stage = 'matching existing users by ID and email';
            throw new RuntimeException('The account lists differ.');
        }
    } else {
        $postgres->exec('SET TRANSACTION READ ONLY');
    }

    $copiedTotal = 0;
    $approvedRows = 408;
    $sourceCounts = [];
    $columnsByTable = [];
    foreach ($tables as $table => $primaryKey) {
        $stage = "checking table $table";
        $quotedMysqlTable = migration_quote_identifier($table, '`');
        $quotedPostgresTable = 'public.' . migration_quote_identifier($table, '"');

        // Compare columns before copying any rows so a schema mismatch stops the migration.
        // 先核对栏位；如果两边 schema 不同，就停止以免复制错位。
        $columnStatement = $mysql->query("SHOW COLUMNS FROM $quotedMysqlTable");
        $mysqlColumns = array_column($columnStatement->fetchAll(), 'Field');

        $postgresColumnQuery = $postgres->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema=\'public\' AND table_name=? ORDER BY ordinal_position');
        $postgresColumnQuery->execute([$table]);
        $postgresColumns = $postgresColumnQuery->fetchAll(PDO::FETCH_COLUMN);

        if (array_diff($mysqlColumns, $postgresColumns) || array_diff($postgresColumns, $mysqlColumns)) {
            $stage = "comparing column names in $table (MySQL and Supabase schemas differ)";
            throw new RuntimeException('Column mismatch.');
        }

        $mysqlCount = (int) $mysql->query("SELECT COUNT(*) FROM $quotedMysqlTable")->fetchColumn();
        $postgresCount = (int) $postgres->query("SELECT COUNT(*) FROM $quotedPostgresTable")->fetchColumn();
        echo "$table: MySQL $mysqlCount rows; Supabase currently $postgresCount rows.\n";

        if ($apply && $table !== 'users' && $postgresCount !== 0) {
            $stage = "checking that the target table $table is empty";
            throw new RuntimeException('The target already contains records.');
        }

        $sourceCounts[$table] = $mysqlCount;
        $columnsByTable[$table] = $mysqlColumns;
    }

    if ($apply) {
        $stage = 'matching the confirmed number of records';
        if (array_sum($sourceCounts) - $sourceCounts['users'] !== $approvedRows) {
            throw new RuntimeException('The source row count exceeds or falls short of the reviewed plan.');
        }

        // Preserve legacy cash payments while keeping the allowed methods explicit.
        // 保留历史现金付款，并明确列出数据库允许的付款方式。
        $cashCount = (int) $mysql->query("SELECT COUNT(*) FROM payments WHERE payment_method='Cash'")->fetchColumn();
        if ($cashCount > 0) {
            $stage = 'allowing the existing Cash payment method in Supabase';
            $postgres->exec(
                "ALTER TABLE public.payments
                 DROP CONSTRAINT payments_payment_method_check,
                 ADD CONSTRAINT payments_payment_method_check
                 CHECK (payment_method IN ('Credit/Debit Card','Online Banking','E-Wallet','Bank Transfer','Cash','Other'))"
            );
            echo "Preserving $cashCount existing Cash payment records.\n";
        }

        $sourceIdentity = $mysql->prepare(
            'SELECT auto_increment FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'
        );
        $targetIdentity = $postgres->prepare(
            "SELECT s.last_value
             FROM pg_sequences s
             WHERE to_regclass(format('%I.%I', s.schemaname, s.sequencename))=pg_get_serial_sequence(?, ?)::regclass"
        );
        foreach ($tables as $table => $primaryKey) {
            $quotedPostgresTable = 'public.' . migration_quote_identifier($table, '"');
            if ($table !== 'users') {
                $stage = "copying table $table";
                $quotedMysqlTable = migration_quote_identifier($table, '`');
                $mysqlColumns = $columnsByTable[$table];
                $sourceColumns = array_map(
                    static fn(string $column): string => migration_quote_identifier($column, '`'),
                    $mysqlColumns
                );
                $targetColumns = array_map(
                    static fn(string $column): string => migration_quote_identifier($column, '"'),
                    $mysqlColumns
                );
                $source = $mysql->query('SELECT ' . implode(',', $sourceColumns) . " FROM $quotedMysqlTable");
                $rowMarkers = '(' . implode(',', array_fill(0, count($targetColumns), '?')) . ')';
                foreach (array_chunk($source->fetchAll(PDO::FETCH_NUM), 100) as $rows) {
                    $markers = implode(',', array_fill(0, count($rows), $rowMarkers));
                    $insertSql = "INSERT INTO $quotedPostgresTable (" . implode(',', $targetColumns) . ") VALUES $markers";
                    $insert = $postgres->prepare($insertSql);
                    $insert->execute(array_merge(...$rows));
                    $copiedTotal += count($rows);
                }
            }

            $stage = "verifying row count for $table";
            $actualCount = (int) $postgres->query("SELECT COUNT(*) FROM $quotedPostgresTable")->fetchColumn();
            if ($actualCount !== $sourceCounts[$table]) {
                throw new RuntimeException('Row count mismatch.');
            }

            // Advance identity values in the same transaction so new records get unused IDs.
            // 在同一笔事务更新自动编号，避免新记录与旧编号碰撞。
            if (count($primaryKey) === 1) {
                $stage = "setting the next ID for $table";
                $idColumn = $primaryKey[0];
                $quotedId = migration_quote_identifier($idColumn, '"');
                $maxId = (int) $postgres->query("SELECT MAX($quotedId) FROM $quotedPostgresTable")->fetchColumn();
                $sourceIdentity->execute([$table]);
                $targetIdentity->execute(['public.' . $table, $idColumn]);
                $nextId = max(1, $maxId + 1, (int) $sourceIdentity->fetchColumn(), (int) $targetIdentity->fetchColumn() + 1);
                $postgres->exec("ALTER TABLE $quotedPostgresTable ALTER COLUMN $quotedId RESTART WITH $nextId");
            }
            echo "  Verified $table: $actualCount rows.\n";
        }

        $stage = 'committing the data copy';
        $postgres->commit();
        echo "Migration committed: $copiedTotal rows copied and {$sourceCounts['users']} existing users preserved.\n";
    } else {
        $postgres->rollBack();
        echo "Dry run only. No Supabase data was changed. Add --apply to perform the copy.\n";
    }

    $mysql->rollBack();
} catch (Throwable $error) {
    if ($postgres instanceof PDO && $postgres->inTransaction()) {
        $postgres->rollBack();
    }
    if ($mysql instanceof PDO && $mysql->inTransaction()) {
        $mysql->rollBack();
    }

    $code = (string) $error->getCode();
    $sqlState = $error instanceof PDOException && preg_match('/^[A-Z0-9]{5}$/D', $code)
        ? " (SQLSTATE $code)"
        : '';
    fwrite(STDERR, "Migration stopped while $stage$sqlState.\n");
    exit(1);
}
