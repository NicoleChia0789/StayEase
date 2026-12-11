<?php
declare(strict_types=1);
/*
 * Project: StayEase
 * Shared component: Application bootstrap and common helpers
 * Purpose: Load settings, connect to the selected database and provide shared page functions.
 * 中文说明：读取设置、连接当前选择的数据库，并提供全站共用辅助函数。
 */

// 读取系统设置，先看服务器环境变量，再看本机 .env。
// Read settings from server variables first, then from the local .env file.
// 功能：读取服务器或本机设置。输入：设置名称、默认值。输出：设置文字。
// Purpose: Read a server or local setting. Input: setting key and default. Output: setting text.
function app_setting(string $key, string $default = ''): string
{
    static $fileValues = null;

    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return (string) $value;
    }

    if ($fileValues === null) {
        $fileValues = [];

        $envCandidates = [
            dirname(__DIR__) . '/.env',
            dirname(__DIR__, 2) . '/.env',
        ];

        $envFile = null;

        foreach ($envCandidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $envFile = $candidate;
                break;
            }
        }

        $lines = $envFile
            ? (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [])
            : [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';') || str_starts_with($line, '//') || ! str_contains($line, '=')) {
                continue;
            }

            [$name, $setting] = explode('=', $line, 2);
            $name = trim($name);
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                $fileValues[$name] = trim(trim($setting), " \t\n\r\0\x0B\"'");
            }
        }
    }

    $value = $fileValues[$key] ?? $default;
    return is_string($value) ? trim($value, " \t\n\r\0\x0B\"'") : $default;
}

// Identify which SQL dialect a PDO connection uses.
// 读取 PDO 连接所使用的数据库类型。
// 功能：取得数据库驱动名称。输入：PDO 连线。输出：驱动名称。
// Purpose: Get the database driver. Input: PDO connection. Output: driver name.
function db_driver(PDO $pdo): string
{
    return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
}

// Read the ID created by the most recent insert on either supported database.
// 读取 MySQL 或 PostgreSQL 最近新增记录的编号。
// 功能：取得新增记录编号。输入：PDO 连线、表名、编号栏位。输出：整数编号。
// Purpose: Get the inserted row ID. Input: PDO connection, table and ID column. Output: integer ID.
function db_last_insert_id(PDO $pdo, string $table, string $column): int
{
    if (db_driver($pdo) === 'pgsql') {
        if (! preg_match('/^[a-z_][a-z0-9_]*$/i', $table)
            || ! preg_match('/^[a-z_][a-z0-9_]*$/i', $column)) {
            throw new InvalidArgumentException('Invalid table or ID column name.');
        }

        $query = $pdo->prepare('SELECT currval(pg_get_serial_sequence(?, ?))');
        $query->execute([$table, $column]);
        return (int) $query->fetchColumn();
    }

    return (int) $pdo->lastInsertId();
}

date_default_timezone_set(app_setting('STAYEASE_TIMEZONE', 'Asia/Kuala_Lumpur'));

// Track elapsed time only; never retain SQL text, parameter values, or user data.
$GLOBALS['stayease_request_started_at'] = microtime(true);
$GLOBALS['stayease_db_query_ms'] = 0.0;
$GLOBALS['stayease_db_query_count'] = 0;
$GLOBALS['stayease_db_connect_ms'] = 0.0;
$GLOBALS['stayease_booking_maintenance_ms'] = 0.0;
register_shutdown_function('stayease_report_slow_request');

function stayease_record_db_query_time(float $elapsedMs): void
{
    $GLOBALS['stayease_db_query_ms'] = (float) ($GLOBALS['stayease_db_query_ms'] ?? 0.0) + $elapsedMs;
    $GLOBALS['stayease_db_query_count'] = (int) ($GLOBALS['stayease_db_query_count'] ?? 0) + 1;
}

final class StayEaseTimedPDOStatement extends PDOStatement
{
    protected function __construct() {}

    public function execute(?array $params = null): bool
    {
        $startedAt = microtime(true);
        try {
            return parent::execute($params);
        } finally {
            stayease_record_db_query_time((microtime(true) - $startedAt) * 1000);
        }
    }
}

function stayease_timed_query(PDO $pdo, string $sql)
{
    $startedAt = microtime(true);
    try {
        return $pdo->query($sql);
    } finally {
        stayease_record_db_query_time((microtime(true) - $startedAt) * 1000);
    }
}

function stayease_timed_exec(PDO $pdo, string $sql)
{
    $startedAt = microtime(true);
    try {
        return $pdo->exec($sql);
    } finally {
        stayease_record_db_query_time((microtime(true) - $startedAt) * 1000);
    }
}

function stayease_report_slow_request(): void
{
    $elapsedMs = (microtime(true) - (float) ($GLOBALS['stayease_request_started_at'] ?? microtime(true))) * 1000;
    $connectMs = (float) ($GLOBALS['stayease_db_connect_ms'] ?? 0.0);
    $queryMs = (float) ($GLOBALS['stayease_db_query_ms'] ?? 0.0);
    $maintenanceMs = (float) ($GLOBALS['stayease_booking_maintenance_ms'] ?? 0.0);

    if (! headers_sent()) {
        $route = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['page'] ?? 'home')) ?: 'home';
        header('Server-Timing: php;dur=' . number_format($elapsedMs, 1, '.', '')
            . ', db-connect;dur=' . number_format($connectMs, 1, '.', '')
            . ', db-queries;dur=' . number_format($queryMs, 1, '.', '')
            . ', booking-maintenance;dur=' . number_format($maintenanceMs, 1, '.', '')
            . ', route;desc="' . $route . '"');
    }

    // Log only slow requests, using route/action labels and aggregate timings.
    // SQL, parameters, credentials, payment details and personal data are never logged.
    if ($elapsedMs < 500) {
        return;
    }

    $route = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['page'] ?? 'home')) ?: 'home';
    $action = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['action'] ?? '')) ?: 'none';
    error_log('[StayEase perf] route=' . $route . ' action=' . substr($action, 0, 40)
        . ' php_ms=' . number_format($elapsedMs, 1, '.', '')
        . ' db_connect_ms=' . number_format($connectMs, 1, '.', '')
        . ' db_query_ms=' . number_format($queryMs, 1, '.', '')
        . ' db_query_count=' . (int) ($GLOBALS['stayease_db_query_count'] ?? 0)
        . ' booking_maintenance_ms=' . number_format($maintenanceMs, 1, '.', ''));
}

function homestay_image_for_display(string $imagePath): string
{
    static $resolved = [];
    if (array_key_exists($imagePath, $resolved)) {
        return $resolved[$imagePath];
    }

    $relativePath = ltrim(str_replace('\\', '/', $imagePath), '/');
    if (! preg_match('~^uploads/homestays/.+\.(?:jpe?g)$~i', $relativePath)) {
        return $resolved[$imagePath] = $imagePath;
    }

    $projectRoot = realpath(dirname(__DIR__));
    $uploadRoot = realpath(dirname(__DIR__) . '/uploads/homestays');
    $source = $projectRoot ? realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath)) : false;
    if (! $projectRoot || ! $uploadRoot || ! $source
        || ! str_starts_with(strtolower($source), strtolower(rtrim($uploadRoot, '\\/') . DIRECTORY_SEPARATOR))) {
        return $resolved[$imagePath] = $imagePath;
    }

    $optimized = dirname($source) . DIRECTORY_SEPARATOR . pathinfo($source, PATHINFO_FILENAME) . '.optimized.jpg';
    if (! is_file($optimized)) {
        return $resolved[$imagePath] = $imagePath;
    }

    $projectPrefix = rtrim($projectRoot, '\\/') . DIRECTORY_SEPARATOR;
    return $resolved[$imagePath] = str_replace(DIRECTORY_SEPARATOR, '/', substr($optimized, strlen($projectPrefix)));
}

// 连接目前选定的数据库，并同步会随时间变化的预订状态。
// Connect to the selected database and refresh booking states that depend on time.
// 功能：连接 StayEase 数据库。输入：无。输出：PDO 连线或 null。
// Purpose: Connect to the StayEase database. Input: none. Output: PDO connection or null.
function db(): ?PDO {
    static $pdo = false;
    if ($pdo !== false)
        return $pdo;
    $driver = strtolower(app_setting('STAYEASE_DB_DRIVER', 'mysql'));
    $databaseStartedAt = microtime(true);
    $databaseConnectedAt = null;
    $maintenanceMs = 0.0;
    try {
        if ($driver === 'pgsql') {
            $host = app_setting('STAYEASE_SUPABASE_HOST');
            $port = (int) app_setting('STAYEASE_SUPABASE_PORT', '5432');
            $name = app_setting('STAYEASE_SUPABASE_DATABASE', 'postgres');
            $user = app_setting('STAYEASE_SUPABASE_USER');
            $pass = app_setting('STAYEASE_SUPABASE_PASSWORD');
            $sslMode = app_setting('STAYEASE_SUPABASE_SSLMODE', 'require');
            $dsn = "pgsql:host=$host;port=$port;dbname=$name;sslmode=$sslMode";
        } elseif ($driver === 'mysql') {
            $host = app_setting('STAYEASE_DB_HOST', '127.0.0.1');
            $port = (int) app_setting('STAYEASE_DB_PORT', '3306');
            $name = app_setting('STAYEASE_DB_NAME', 'stayease');
            $user = app_setting('STAYEASE_DB_USER', 'root');
            $pass = app_setting('STAYEASE_DB_PASSWORD', '');
            $dsn = "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4";
        } else {
            throw new InvalidArgumentException('Unsupported database driver selected.');
        }

        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STATEMENT_CLASS => [StayEaseTimedPDOStatement::class, []],
        ]);
        $databaseConnectedAt = microtime(true);
        $GLOBALS['stayease_db_connect_ms'] = ($databaseConnectedAt - $databaseStartedAt) * 1000;

        if ($driver === 'mysql') {
            // Keep MySQL date functions aligned with the PHP timezone.
            // 让 MySQL 日期函数跟 PHP 使用的时区一致。
            stayease_timed_exec($pdo, 'SET time_zone = ' . $pdo->quote(date('P')));
        }

        // Public page views can arrive in quick succession. Re-running the booking and payment
        // maintenance batch on every read adds avoidable round trips to a remote database.
        // Keep mutations current, while sharing one maintenance pass across nearby GET requests.
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'CLI';
        if ($requestMethod === 'GET') {
            $maintenanceStartedAt = microtime(true);
            sync_booking_statuses_if_due($pdo);
            $maintenanceMs = (microtime(true) - $maintenanceStartedAt) * 1000;
        } elseif ($requestMethod !== 'POST' || in_array((string) ($_POST['action'] ?? ''), [
            'create_booking', 'change_booking_status', 'cancel_booking', 'staff_cancel_booking',
            'decide_cancel_request', 'record_offline_payment', 'reject_payment',
            'decide_refund_request', 'record_approved_refund', 'close_refund_request',
            'submit_payment', 'cancel_payment',
        ], true)) {
            $maintenanceStartedAt = microtime(true);
            sync_booking_statuses($pdo);
            $maintenanceMs = (microtime(true) - $maintenanceStartedAt) * 1000;
        }
        $GLOBALS['stayease_booking_maintenance_ms'] = $maintenanceMs;

        if (! headers_sent()) {
            $connectMs = (($databaseConnectedAt ?? microtime(true)) - $databaseStartedAt) * 1000;
            $GLOBALS['stayease_db_connect_ms'] = $connectMs;
            header('Server-Timing: db-connect;dur=' . number_format($connectMs, 1, '.', '')
                . ', booking-maintenance;dur=' . number_format($maintenanceMs, 1, '.', ''));
        }
        return $pdo;
    } catch (Throwable $e) {
        if (! headers_sent()) {
            $connectMs = (($databaseConnectedAt ?? microtime(true)) - $databaseStartedAt) * 1000;
            $GLOBALS['stayease_db_connect_ms'] = $connectMs;
            header('Server-Timing: db-connect;dur=' . number_format($connectMs, 1, '.', '')
                . ', booking-maintenance;dur=' . number_format($maintenanceMs, 1, '.', ''));
        }
        // Keep technical details in the server log, not in the page output.
        error_log('[StayEase] Database setup/query failed. SQLSTATE ' . (string) $e->getCode());
        $pdo = null;
        return null;
    }
}

// Run periodic booking maintenance at most once per short window for this app/database pair.
// The lock makes the check safe when several visitors open pages at the same time.
function sync_booking_statuses_if_due(PDO $pdo, int $intervalSeconds = 30): void
{
    $driver = db_driver($pdo);
    $host = $driver === 'pgsql'
        ? app_setting('STAYEASE_SUPABASE_HOST')
        : app_setting('STAYEASE_DB_HOST', '127.0.0.1');
    $database = $driver === 'pgsql'
        ? app_setting('STAYEASE_SUPABASE_DATABASE', 'postgres')
        : app_setting('STAYEASE_DB_NAME', 'stayease');
    $cacheKey = hash('sha256', __DIR__ . '|' . $driver . '|' . $host . '|' . $database);
    $cachePath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'stayease-booking-sync-' . $cacheKey . '.lock';
    $lock = @fopen($cachePath, 'c+');

    // Keep correctness if the host does not provide a writable temporary directory.
    if ($lock === false) {
        sync_booking_statuses($pdo);
        return;
    }

    try {
        if (! flock($lock, LOCK_EX)) {
            sync_booking_statuses($pdo);
            return;
        }

        rewind($lock);
        $lastSync = (int) trim((string) stream_get_contents($lock));
        $now = time();
        if ($lastSync === 0 || $now < $lastSync || ($now - $lastSync) >= max(1, $intervalSeconds)) {
            sync_booking_statuses($pdo);
            rewind($lock);
            ftruncate($lock, 0);
            fwrite($lock, (string) $now);
            fflush($lock);
        }
    } finally {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

// 根据入住和退房时间自动推进预订状态，并补齐旧订单的待付款记录。
// Move booking states using the actual check-in/out times and backfill unpaid payment rows.
// 输入：PDO 数据库连线。输出：无；更新符合条件的订单与付款记录。
// Input: PDO database connection. Output: none; updates eligible booking and payment rows.
function sync_booking_statuses(PDO $pdo): void
{
    if (db_driver($pdo) === 'pgsql') {
        sync_postgres_booking_statuses($pdo);
        return;
    }

    stayease_timed_exec($pdo, "INSERT INTO payments(booking_id,amount,payment_type,payment_method,status,remarks)
        SELECT b.booking_id,b.total_price,'Full','Other','Pending','Awaiting customer payment selection.'
        FROM bookings b
        WHERE b.status='Pending' AND b.total_price>0
        AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.booking_id)");

    // A same-day booking stays payable until the property's check-in time.
    // 当天入住的订单，在房源入住时间之前仍可付款。
    stayease_timed_exec($pdo, "UPDATE bookings b
        JOIN homestays h ON h.homestay_id=b.homestay_id
        SET b.status='Cancelled',b.cancel_reason='Payment deadline passed before check-in',b.cancelled_at=NOW()
        WHERE b.status='Pending'
        AND TIMESTAMP(b.check_in,h.check_in_time)<=NOW()
        AND NOT EXISTS (
            SELECT 1 FROM payments p
            WHERE p.booking_id=b.booking_id
              AND p.status IN ('Paid','Partially Refunded')
              AND p.amount>p.refund_amount
        )");

    stayease_timed_exec($pdo, "UPDATE bookings b
        JOIN homestays h ON h.homestay_id=b.homestay_id
        SET b.status='Cancelled',b.cancel_reason='Dates became unavailable after another booking was confirmed',b.cancelled_at=NOW()
        WHERE b.status='Pending'
          AND TIMESTAMP(b.check_in,h.check_in_time)>NOW()
          AND EXISTS (
              SELECT 1 FROM bookings other
              WHERE other.homestay_id=b.homestay_id
                AND other.booking_id<>b.booking_id
                AND other.status IN ('Confirmed','Checked-in')
                AND b.check_in<other.check_out
                AND b.check_out>other.check_in
          )");

    stayease_timed_exec($pdo, "UPDATE payments p
        JOIN bookings b ON b.booking_id=p.booking_id
        SET p.status='Void'
        WHERE b.status='Cancelled'
          AND b.cancel_reason IN (
              'Payment deadline passed before check-in',
              'Dates became unavailable after another booking was confirmed'
          )
          AND p.status='Pending'");

    stayease_timed_exec($pdo, "UPDATE bookings b
        JOIN homestays h ON h.homestay_id=b.homestay_id
        SET b.status='Checked-out'
        WHERE b.status IN ('Confirmed','Checked-in')
          AND TIMESTAMP(b.check_out,h.check_out_time)<=NOW()");

    stayease_timed_exec($pdo, "UPDATE bookings b
        JOIN homestays h ON h.homestay_id=b.homestay_id
        SET b.status='Checked-in'
        WHERE b.status='Confirmed'
          AND TIMESTAMP(b.check_in,h.check_in_time)<=NOW()");

    // Close an unpaid placeholder after its booking has been fully paid.
    // 订单已经全额付款后，关闭旧的待付款占位记录。
    stayease_timed_exec($pdo, "UPDATE payments pending_payment
        JOIN bookings b ON b.booking_id=pending_payment.booking_id
        JOIN (
            SELECT booking_id,SUM(amount-refund_amount) paid_total
            FROM payments
            WHERE status IN ('Paid','Partially Refunded')
            GROUP BY booking_id
        ) settled ON settled.booking_id=b.booking_id
        SET pending_payment.status='Void',
            pending_payment.remarks='Pending payment attempt closed because a successful payment was recorded.'
        WHERE pending_payment.status='Pending'
          AND b.status IN ('Confirmed','Checked-in','Checked-out')
          AND settled.paid_total >= b.total_price");

    // Correct legacy void placeholders that still claim checkout is awaiting payment.
    // 修正旧的作废记录，避免已付款后仍显示等待顾客付款。
    stayease_timed_exec($pdo, "UPDATE payments old_placeholder
        JOIN bookings b ON b.booking_id=old_placeholder.booking_id
        JOIN (
            SELECT booking_id,SUM(amount-refund_amount) paid_total
            FROM payments
            WHERE status IN ('Paid','Partially Refunded')
            GROUP BY booking_id
        ) settled ON settled.booking_id=b.booking_id
        SET old_placeholder.remarks='Pending payment attempt closed because a successful payment was recorded.'
        WHERE old_placeholder.status='Void'
          AND old_placeholder.remarks='Awaiting customer payment selection.'
          AND b.status IN ('Confirmed','Checked-in','Checked-out')
          AND settled.paid_total >= b.total_price");
}

// Synchronise time-based booking and payment states using PostgreSQL syntax.
// 使用 PostgreSQL 语法同步依赖时间的预订和付款状态。
// 功能：推进预订状态并关闭旧待付款记录。输入：PDO 连线。输出：无。
// Purpose: Advance booking states and close stale payment rows. Input: PDO connection. Output: none.
function sync_postgres_booking_statuses(PDO $pdo): void
{
    // 先设马来西亚时区，再在同一批次更新预订状态。
    // Set the app time zone and update booking statuses in one database round trip.
    $timezone = $pdo->quote(app_setting('STAYEASE_TIMEZONE', 'Asia/Kuala_Lumpur'));
    stayease_timed_exec($pdo, 'SET TIME ZONE ' . $timezone . ';' . <<<'SQL'
        INSERT INTO payments(booking_id,amount,payment_type,payment_method,status,remarks)
        SELECT b.booking_id,b.total_price,'Full','Other','Pending','Awaiting customer payment selection.'
        FROM bookings b
        WHERE b.status='Pending' AND b.total_price>0
        AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.booking_id);

        UPDATE bookings b
        SET status='Cancelled',cancel_reason='Payment deadline passed before check-in',cancelled_at=CURRENT_TIMESTAMP
        FROM homestays h
        WHERE h.homestay_id=b.homestay_id
          AND b.status='Pending'
          AND (b.check_in + h.check_in_time)<=CURRENT_TIMESTAMP
          AND NOT EXISTS (
              SELECT 1 FROM payments p
              WHERE p.booking_id=b.booking_id
                AND p.status IN ('Paid','Partially Refunded')
                AND p.amount>p.refund_amount
          );

        UPDATE bookings b
        SET status='Cancelled',cancel_reason='Dates became unavailable after another booking was confirmed',cancelled_at=CURRENT_TIMESTAMP
        FROM homestays h
        WHERE h.homestay_id=b.homestay_id
          AND b.status='Pending'
          AND (b.check_in + h.check_in_time)>CURRENT_TIMESTAMP
          AND EXISTS (
              SELECT 1 FROM bookings other
              WHERE other.homestay_id=b.homestay_id
                AND other.booking_id<>b.booking_id
                AND other.status IN ('Confirmed','Checked-in')
                AND b.check_in<other.check_out
                AND b.check_out>other.check_in
          );

        UPDATE payments p
        SET status='Void'
        FROM bookings b
        WHERE b.booking_id=p.booking_id
          AND b.status='Cancelled'
          AND b.cancel_reason IN (
              'Payment deadline passed before check-in',
              'Dates became unavailable after another booking was confirmed'
          )
          AND p.status='Pending';

        UPDATE bookings b
        SET status='Checked-out'
        FROM homestays h
        WHERE h.homestay_id=b.homestay_id
          AND b.status IN ('Confirmed','Checked-in')
          AND (b.check_out + h.check_out_time)<=CURRENT_TIMESTAMP;

        UPDATE bookings b
        SET status='Checked-in'
        FROM homestays h
        WHERE h.homestay_id=b.homestay_id
          AND b.status='Confirmed'
          AND (b.check_in + h.check_in_time)<=CURRENT_TIMESTAMP;

        UPDATE payments pending_payment
        SET status='Void',remarks='Pending payment attempt closed because a successful payment was recorded.'
        FROM bookings b
        JOIN (
            SELECT booking_id,SUM(amount-refund_amount) paid_total
            FROM payments
            WHERE status IN ('Paid','Partially Refunded')
            GROUP BY booking_id
        ) settled ON settled.booking_id=b.booking_id
        WHERE pending_payment.booking_id=b.booking_id
          AND pending_payment.status='Pending'
          AND b.status IN ('Confirmed','Checked-in','Checked-out')
          AND settled.paid_total>=b.total_price;

        UPDATE payments old_placeholder
        SET remarks='Pending payment attempt closed because a successful payment was recorded.'
        FROM bookings b
        JOIN (
            SELECT booking_id,SUM(amount-refund_amount) paid_total
            FROM payments
            WHERE status IN ('Paid','Partially Refunded')
            GROUP BY booking_id
        ) settled ON settled.booking_id=b.booking_id
        WHERE old_placeholder.booking_id=b.booking_id
          AND old_placeholder.status='Void'
          AND old_placeholder.remarks='Awaiting customer payment selection.'
          AND b.status IN ('Confirmed','Checked-in','Checked-out')
          AND settled.paid_total>=b.total_price;
        SQL);
}

// 共用的小工具：文字安全显示、登录状态、金额和地点格式。
// Small shared helpers for safe text, login state, money and location labels.
// 功能：安全处理网页文字。输入：任意值。输出：HTML 安全文字。
// Purpose: Escape text before showing it in HTML. Input: any value. Output: safe HTML text.
function esc($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

// 把数据库数字编号转换成报告使用的字母数字编号。
// Format a numeric database ID as the alphanumeric reference used in the report.
// 输入：编号前缀和数据库 ID。输出：前缀加四位数字，例如 BKG0001。
// Input: ID prefix and database ID. Output: prefix plus four digits, such as BKG0001.
function display_public_id(string $prefix, $id): string
{
    return strtoupper($prefix) . str_pad((string) max(0, (int) $id), 4, '0', STR_PAD_LEFT);
}

// 统一州名，避免搜索筛选出现重复的拼法。
// Normalize state labels so filters do not show duplicate spellings.
// 功能：统一州名显示。输入：州名文字。输出：标准州名。
// Purpose: Normalize a state label. Input: state text. Output: standard state name.
function stay_state_label(string $state): string {
    $state = trim(preg_replace('/\s+/', ' ', $state));
    $key = strtolower($state);
    $aliases = [
        'kl' => 'Kuala Lumpur',
        'kuala lumpur' => 'Kuala Lumpur',
        'wilayah persekutuan kuala lumpur' => 'Kuala Lumpur',
        'selangor' => 'Selangor',
        'negeri melaka' => 'Melaka',
        'melaka' => 'Melaka',
        'malacca' => 'Melaka',
        'pulau pinang' => 'Penang',
        'penang' => 'Penang',
        'pulau pinang (penang)' => 'Penang',
        'negeri sembilan' => 'Negeri Sembilan',
        'pahang' => 'Pahang',
        'kedah' => 'Kedah',
        'johor' => 'Johor',
        'perak' => 'Perak',
        'terengganu' => 'Terengganu',
        'kelantan' => 'Kelantan',
        'perlis' => 'Perlis',
        'sabah' => 'Sabah',
        'sarawak' => 'Sarawak',
    ];

    // Some old records store a city and state together, such as "OUG, KL".
    // 旧房源有时会把城市和州写在一起，例如 "OUG, KL"。
    if (str_contains($state, ',')) {
        $parts = array_map('trim', explode(',', $state));
        if (strtolower((string) end($parts)) === 'malaysia') {
            array_pop($parts);
        }

        $lastPart = strtolower((string) end($parts));
        if (isset($aliases[$lastPart])) {
            return $aliases[$lastPart];
        }

        $state = implode(', ', $parts);
        $key = strtolower($state);
    }

    return $aliases[$key] ?? ucwords($state);
}
// 根据房源地点资料返回标准州名。
// Return one normalized state name for a homestay.
// 功能：从房源资料找出州名。输入：房源资料数组。输出：标准州名。
// Purpose: Find the normalized state for a listing. Input: homestay data. Output: state name.
function stay_state_for_home(array $home): string {
    $state = stay_state_label((string) ($home['state'] ?? ''));
    $city = strtolower(trim((string) ($home['city'] ?? '')));
    $address = strtolower((string) ($home['address'] ?? ''));
    $localityMap = [
        'batu caves' => 'Selangor',
        'petaling jaya' => 'Selangor',
        'klang' => 'Selangor',
        'shah alam' => 'Selangor',
        'desa sri hartamas' => 'Kuala Lumpur',
        'mont kiara' => 'Kuala Lumpur',
        'oug' => 'Kuala Lumpur',
        'paya rumput' => 'Melaka',
    ];

    if (isset($localityMap[$city])) {
        return $localityMap[$city];
    }

    if ($city === 'bertam') {
        return str_contains($address, 'melaka') ? 'Melaka' : 'Penang';
    }

    if ($city === 'langkawi') {
        return 'Kedah';
    }

    return $state;
}
// 功能：跳转到指定页面。输入：网址。输出：无（跳转后结束请求）。
// Purpose: Redirect to a page. Input: URL. Output: none (the request ends after redirect).
function go(string $url): never
{
    header('Location: ' . $url);
    exit;
}

// 功能：保存一次性提示讯息。输入：讯息和提示类别。输出：无。
// Purpose: Store a one-time notice. Input: message and notice type. Output: none.
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [$message, $type];
}

// 功能：读取目前登录者。输入：无。输出：用户资料或 null。
// Purpose: Get the signed-in user. Input: none. Output: user data or null.
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

// 功能：要求顾客先登录。输入：无。输出：无（未登录时跳转）。
// Purpose: Require a customer login. Input: none. Output: none (redirects if signed out).
function require_login(): void
{
    if (! current_user()) {
        flash('Sign in to continue.', 'error');
        // Keep the safe local route so the customer returns to the exact booking step.
        $route = '?' . (string) ($_SERVER['QUERY_STRING'] ?? '');
        if (str_contains($route, "\r") || str_contains($route, "\n"))
            $route = '?';
        go('?page=login&next=' . rawurlencode($route));
    }
}

// 功能：显示马币整数金额。输入：金额。输出：格式化金额文字。
// Purpose: Format a whole-ringgit amount. Input: amount. Output: formatted currency text.
function money($v): string
{
    return 'RM ' . number_format((float) $v, 0);
}

// 功能：显示两位小数的马币金额。输入：金额。输出：格式化金额文字。
// Purpose: Format a ringgit amount to two decimals. Input: amount. Output: formatted currency text.
function money_precise($v): string
{
    return 'RM ' . number_format((float) $v, 2);
}
// 规范顾客填写的马来西亚手机号码。
// Check and standardize customer phone numbers.
// 功能：检查并标准化马来西亚手机号码。输入：号码文字。输出：标准号码或 null。
// Purpose: Validate and normalize a Malaysian mobile number. Input: phone text. Output: normalized number or null.
function normalize_malaysia_phone(string $phone): ?string {
    $value = trim($phone);
    if ($value === '' || preg_match('/[A-Za-z]/', $value))
        return null;
    $digits = preg_replace('/\D+/', '', $value);
    if (str_starts_with($digits, '60'))
        $digits = '0' . substr($digits, 2);
    if (! preg_match('/^01\d{7,9}$/', $digits))
        return null;
    return '+60' . substr($digits, 1);
}
// 注册时只接受带 +60 和连字符的指定格式。
// Sign-up requires the displayed +60 mobile number format.
// 功能：格式化手机号码供页面显示。输入：号码文字。输出：显示格式。
// Purpose: Format a phone number for display. Input: phone text. Output: formatted phone text.
function display_malaysia_phone(string $phone): string {
    $normalized = normalize_malaysia_phone($phone);
    if (! $normalized)
        return trim($phone) ?: 'Not provided';
    $national = substr($normalized, 3);
    $prefix = 2;
    return '+60' . substr($national, 0, $prefix) . '-' . substr($national, $prefix);
}

// 功能：检查注册页面指定格式的号码。输入：号码文字。输出：标准号码或 null。
// Purpose: Validate the sign-up phone format. Input: phone text. Output: normalized number or null.
function normalize_signup_phone(string $phone): ?string {
    // 注册只接受国际手机格式，例如 +6012-3456789。
    if (! preg_match('/^\+60\s?(1\d)\s?-\s?(\d{7,8})$/', trim($phone), $match))
        return null;
    return '+60' . $match[1] . $match[2];
}
// 顾客取消预订时可以选择的原因。
// Reasons a customer can select when cancelling a booking.
// 功能：提供取消预订的选项。输入：无。输出：原因选项数组。
// Purpose: List booking-cancellation choices. Input: none. Output: an array of reasons.
function cancellation_reason_options(): array {
    return ['Wrong dates or times', 'Change of travel plans', 'Guest count changed', 'Found another homestay', 'Booking made by mistake', 'Other'];
}

// 在事务内锁定房源，检查是否与已确认的订单或封锁日期重叠。
// Lock the homestay within a transaction and check for confirmed bookings or blocked dates.
// Input / 输入：PDO, homestay ID, check-in/out dates, booking ID to exclude.
// Output / 输出：true if the dates cannot be confirmed / 日期无法确认时返回 true。
function booking_dates_unavailable(PDO $pdo, int $home, string $checkIn, string $checkOut, int $bookingId): bool
{
    $lock = $pdo->prepare('SELECT homestay_id FROM homestays WHERE homestay_id=? FOR UPDATE');
    $lock->execute([$home]);
    if ($lock->fetchColumn() === false) {
        return true;
    }

    $booked = $pdo->prepare(
        "SELECT booking_id FROM bookings
         WHERE homestay_id=? AND booking_id<>? AND status IN ('Confirmed','Checked-in')
           AND check_in < ? AND check_out > ?
         LIMIT 1 FOR UPDATE"
    );
    $booked->execute([$home, $bookingId, $checkOut, $checkIn]);
    if ($booked->fetchColumn() !== false) {
        return true;
    }

    $blocked = $pdo->prepare(
        "SELECT block_id FROM blocked_dates
         WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?
         LIMIT 1 FOR UPDATE"
    );
    $blocked->execute([$home, $checkOut, $checkIn]);
    return $blocked->fetchColumn() !== false;
}

// 计算住宿总价、价格规则折扣和优惠码折扣。
// Calculate the stay total, pricing-rule discount and promo discount.
// 功能：计算住宿价格、规则折扣和优惠码。输入：数据库、房源、日期和优惠码。输出：报价资料数组。
// Purpose: Calculate stay price and discounts. Input: database, listing, dates and promo code. Output: quote data.
function quote_stay(PDO $pdo, array $stay, string $checkin, string $checkout, string $promoCode = ''): array {
    $nights = (int) ((strtotime($checkout) - strtotime($checkin)) / 86400);
    $roomTotal = 0.0;
    $longDiscount = 0.0;

    if ($nights < 1) {
        return [
            'nights' => 0,
            'room_total' => 0.0,
            'long_discount' => 0.0,
            'promo_discount' => 0.0,
            'total' => 0.0,
        ];
    }

    $query = $pdo->prepare("SELECT * FROM pricing_rules WHERE status='Active' AND (homestay_id=? OR homestay_id IS NULL)");
    $query->execute([(int) $stay['homestay_id']]);
    $rules = $query->fetchAll();

    // Add each night's rate after applying any matching date or weekend rule.
    // 按晚计算价格，并应用符合日期的季节或周末规则。
    for ($stamp = strtotime($checkin); $stamp < strtotime($checkout); $stamp = strtotime('+1 day', $stamp)) {
        $date = date('Y-m-d', $stamp);
        $rate = (float) $stay['base_price'];

        foreach ($rules as $rule) {
            if ($rule['rule_type'] === 'Seasonal' && $rule['start_date'] <= $date && $rule['end_date'] >= $date) {
                $rate *= 1 + (float) $rule['adjust_percent'] / 100;
            }

            if ($rule['rule_type'] === 'Weekend' && (int) date('N', $stamp) >= 6) {
                $rate *= 1 + (float) $rule['adjust_percent'] / 100;
            }
        }

        $roomTotal += $rate;
    }

    foreach ($rules as $rule) {
        if ($rule['rule_type'] === 'Long Stay' && $nights >= (int) $rule['min_nights']) {
            $longDiscount = max($longDiscount, $roomTotal * (float) $rule['adjust_percent'] / -100);
        }
    }

    $eligibleTotal = max(0, $roomTotal - $longDiscount);
    $promoDiscount = 0.0;
    $code = strtoupper(trim($promoCode));

    // A promo code only applies when it is active and all its conditions match.
    // 优惠码必须有效，并且满足所有使用条件才会折扣。
    if ($code !== '') {
        $query = $pdo->prepare("SELECT p.*,(SELECT COUNT(*) FROM bookings b WHERE b.promo_id=p.promo_id AND b.status<>'Cancelled') used FROM promo_codes p WHERE p.code=? AND p.status='Active' AND p.valid_from<=CURRENT_DATE AND p.valid_to>=CURRENT_DATE");
        $query->execute([$code]);
        $promo = $query->fetch();

        if ($promo && (int) $promo['used'] < (int) $promo['usage_limit'] && $nights >= (int) $promo['min_nights'] && $eligibleTotal >= (float) $promo['min_amount']) {
            if ($promo['discount_type'] === 'Percent') {
                $promoDiscount = $eligibleTotal * (float) $promo['discount_value'] / 100;
            } else {
                $promoDiscount = min($eligibleTotal, (float) $promo['discount_value']);
            }
        }
    }

    return [
        'nights' => $nights,
        'room_total' => $roomTotal,
        'long_discount' => $longDiscount,
        'promo_discount' => $promoDiscount,
        'total' => max(0, $eligibleTotal - $promoDiscount),
    ];
}

// 数据库暂时无法连接时使用的少量房源示例。
// A small fallback list for public pages when the database is unavailable.
$demo = [
    ['homestay_id' => 1, 'name' => '4Balance Homestay OUG', 'state' => 'Kuala Lumpur', 'city' => 'OUG', 'address' => '6, Jalan Awan Selimpat, Taman Yarl, 58200 Kuala Lumpur', 'description' => 'A six-bedroom whole-house bungalow for group stays, with a full kitchen, free parking, Wi-Fi, family-friendly space and pet-friendly accommodation. The official listing highlights a BBQ pit, foosball and a gym corner.', 'bedrooms' => 6, 'bathrooms' => 4, 'capacity' => 22, 'base_price' => 1288, 'status' => 'Active', 'rating' => 'New', 'review_count' => 0, 'image' => 'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/0Cover.jpeg', 'tags' => ['Family friendly', 'Pet friendly', 'WiFi', 'Kitchen', 'BBQ', 'Free parking', 'Foosball', 'Gym'], 'images' => ['https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/0Cover.jpeg', 'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/1LivingRoom1/1.avif', 'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/1LivingRoom1/2.avif', 'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/1LivingRoom1/3.avif', 'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/1LivingRoom1/4.webp']],
    ['homestay_id' => 2, 'name' => 'Societe Suites Hartamas · One Bedroom', 'state' => 'Kuala Lumpur', 'city' => 'Desa Sri Hartamas', 'address' => 'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur', 'description' => 'A 60 m² serviced suite for two, with a separate bedroom and living area, king bed, kitchenette, microwave, washer and dryer, high-speed Wi-Fi and complimentary parking.', 'bedrooms' => 1, 'bathrooms' => 1, 'capacity' => 2, 'base_price' => 220, 'status' => 'Active', 'rating' => 'New', 'review_count' => 0, 'image' => 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/photo_6213244572981640137_y-6-qm3ucbu5l6iktqpmu41rmyeqs31jqk5fdnrprp3iqc.jpg', 'tags' => ['City center', 'WiFi', 'Kitchen', 'Laundry'], 'images' => ['https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/photo_6213244572981640137_y-6-qm3ucbu5l6iktqpmu41rmyeqs31jqk5fdnrprp3iqc.jpg', 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/lobby-1-scaled-rqtro8glww4fcj8y5d3z7z1321yroivx44x195j4ic.jpg', 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/photo_6185911791951920129_y-1-1-qm3uccrzs0jv5co9omge7g67dgwwy995psf78z24k4.jpg', 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/dining-area-scaled-rqtqcfe4b8oeuiowb762wjc3djlp6q3e7iezjieyz8.jpeg', 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/8-rqtrni54lj4ebgb6f1qfa5o6f9khozzfoinftem5ck.jpeg']],
    ['homestay_id' => 3, 'name' => 'The Ooak Suites · One Bedroom', 'state' => 'Kuala Lumpur', 'city' => 'Mont Kiara', 'address' => 'The Ooak @ Kiara 163, No. 5, Jalan Kiara 4, Mont Kiara, 50480 Kuala Lumpur', 'description' => 'A 76 m² one-bedroom suite for up to four guests, with a separate bedroom and living area, kitchenette, in-suite washer and dryer, high-speed Wi-Fi and complimentary parking. The residence also lists a rooftop sky pool.', 'bedrooms' => 1, 'bathrooms' => 1, 'capacity' => 4, 'base_price' => 210, 'status' => 'Active', 'rating' => 'New', 'review_count' => 0, 'image' => 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/5c132953-0d9e-47c8-8e16-585099322b4eK163_OOAK_Facade-1-rqofqh3q0t6kiw26akytvmkh8jajsrm9s00aamp8r8.jpg', 'tags' => ['City center', 'WiFi', 'Kitchen', 'Laundry', 'Balcony', 'Sky pool'], 'images' => ['https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/5c132953-0d9e-47c8-8e16-585099322b4eK163_OOAK_Facade-1-rqofqh3q0t6kiw26akytvmkh8jajsrm9s00aamp8r8.jpg', 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/WhatsApp-Image-2023-10-02-at-10.18.00-1-qm3uc9yh7ig06isd538ihyvtlbatb5xypegqt56b2s.jpg', 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/WhatsApp-Image-2024-09-28-at-19.15.42_3beea7a0-qvdydwbp5zz0e45j2vpr0hz4rlzq764i01gg41hris.jpg', 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/WhatsApp-Image-2024-10-08-at-12.20.09_f2da8c43-qvdyfb2zf1wht23suhnlr560uf1jqtq070oo0zei6s.jpg', 'https://bamboohospitality.com.my/wp-content/uploads/elementor/thumbs/bedroom--rqttnsw89s3dbpaj8ssdkevjb77uqw06md2xolf0r8.jpeg']],
];

// 读取当前可显示的房源及照片、设施和评分。
// Load active homestays together with photos, facilities and ratings.
// 功能：读取可显示的房源资料。输入：无。输出：房源数组。
// Purpose: Load listings that can be displayed. Input: none. Output: homestay data array.
function stays(): array {
    global $demo;
    static $activeStays = null;

    // Reuse the same listing data if one request needs it in more than one component.
    // 同一请求内多个组件需要房源资料时，共用第一次读到的结果。
    if ($activeStays !== null) {
        return $activeStays;
    }

    $pdo = db();
    if (! $pdo)
        return $demo;
    try {
        $tagAggregate = db_driver($pdo) === 'pgsql'
            ? "STRING_AGG(t.tag_name, '|')"
            : "GROUP_CONCAT(t.tag_name SEPARATOR '|')";
        $rows = stayease_timed_query($pdo, "SELECT h.*, COALESCE(r.avg_rating, 0) rating, COALESCE(r.review_count,0) review_count, (SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image, (SELECT $tagAggregate FROM homestay_tags ht JOIN tags t ON t.tag_id=ht.tag_id WHERE ht.homestay_id=h.homestay_id) tag_list FROM homestays h LEFT JOIN v_homestay_ratings r ON r.homestay_id=h.homestay_id WHERE h.status='Active' ORDER BY h.homestay_id")->fetchAll();
        foreach ($rows as &$s) {
            $s['state'] = stay_state_for_home($s);
            $s['image'] = ! empty($s['image']) && (str_starts_with($s['image'], 'http') || is_file(dirname(__DIR__) . '/' . ltrim($s['image'], '/'))) ? homestay_image_for_display((string) $s['image']) : 'assets/homestay-placeholder.svg';
            $s['tags'] = ! empty($s['tag_list']) ? explode('|', $s['tag_list']) : [];
            unset($s['tag_list']);
        }
        $activeStays = $rows;
        return $activeStays;
    } catch (Throwable $e) {
        return $demo;
    }
}
// 从当前房源清单中寻找指定编号的房源。
// Find one homestay by its ID from the current listing data.
// 功能：按编号寻找房源。输入：房源编号。输出：房源资料或 null。
// Purpose: Find a homestay by ID. Input: homestay ID. Output: listing data or null.
function find_stay(int $id): ?array
{
    foreach (stays() as $stay) {
        if ((int) $stay['homestay_id'] === $id) {
            return $stay;
        }
    }

    return null;
}
// 获取房源设施筛选选项，优先使用数据库中的设施标签。
// Get facility filters, using saved database tags when available.
// 功能：读取房源设施筛选选项。输入：可选数据库连线。输出：设施名称数组。
// Purpose: Load facility filter options. Input: optional database connection. Output: facility labels.
function stay_facility_options(?PDO $pdo = null): array {
    $labels = ['beachfront' => 'Beachfront', 'quiet' => 'Quiet stay', 'family_friendly' => 'Family friendly', 'pet_friendly' => 'Pet friendly', 'pool' => 'Swimming pool', 'city_center' => 'City center', 'nature' => 'Nature', 'wifi' => 'Wi-Fi', 'kitchen' => 'Kitchen', 'romantic' => 'Romantic stay', 'bbq' => 'BBQ facilities', 'free_parking' => 'Free parking', 'foosball' => 'Foosball', 'gym' => 'Gym', 'laundry' => 'Laundry', 'balcony' => 'Balcony', 'sky_pool' => 'Sky pool', 'air_conditioning' => 'Air conditioning', 'heating' => 'Heating', 'workspace' => 'Dedicated workspace', 'tv' => 'TV', 'refrigerator' => 'Refrigerator', 'microwave' => 'Microwave', 'washer' => 'Washer', 'dryer' => 'Dryer', 'hot_water' => 'Hot water', 'hair_dryer' => 'Hair dryer', 'iron' => 'Iron', 'self_checkin' => 'Self check-in', 'keypad' => 'Keypad entry', 'bbq_grill' => 'BBQ grill', 'garden' => 'Garden', 'beach_access' => 'Beach access', 'high_chair' => 'High chair', 'crib' => 'Baby crib', 'smoke_alarm' => 'Smoke alarm', 'first_aid_kit' => 'First-aid kit', 'fire_extinguisher' => 'Fire extinguisher', 'elevator' => 'Elevator', 'ev_charger' => 'EV charger', 'hot_tub' => 'Hot tub'];
    if (! $pdo)
        return $labels;
    try {
        $rows = stayease_timed_query($pdo, 'SELECT DISTINCT t.tag_name FROM tags t LEFT JOIN homestay_tags ht ON ht.tag_id=t.tag_id WHERE ht.homestay_id IS NOT NULL OR t.is_custom=TRUE ORDER BY t.tag_name')->fetchAll(PDO::FETCH_COLUMN);
        $options = [];
        foreach ($rows as $tag) {
            $key = strtolower(trim((string) $tag));
            $options[$key] = $labels[$key] ?? ucwords(str_replace('_', ' ', $key));
        }return $options;} catch (Throwable $e) {
        }
    return $labels;
}

// 功能：建立一张房源卡片。输入：房源、草稿、日期和人数。输出：卡片 HTML。
                                    // Purpose: Build one listing card. Input: listing, draft, dates and guest count. Output: card HTML.
                                    function stay_card(array $s, int $draftId = 0, string $checkIn = '', string $checkOut = '', int $guests = 0): string {
                                        $id = (int) $s['homestay_id'];
                                        $img = esc(homestay_image_for_display((string) $s['image']));
                                        $name = esc($s['name']);
                                        // Customer listing cards show only the normalized state to avoid duplicate city/state text.
                                        $place = esc(strtoupper(stay_state_for_home($s)));
                                        $rating = (int) ($s['review_count'] ?? 0) > 0 ? '★ ' . esc($s['rating']) : 'New';
                                        $price = money($s['base_price']);
                                        $detailParams = ['page' => 'stay', 'id' => $id];
                                        if ($draftId)
                                            $detailParams['draft'] = $draftId;
                                        if ($checkIn !== '')
                                            $detailParams['check_in'] = $checkIn;
                                        if ($checkOut !== '')
                                            $detailParams['check_out'] = $checkOut;
                                        if ($guests > 0)
                                            $detailParams['guests'] = $guests;
                                        $detailUrl = '?' . http_build_query($detailParams);
                                        return '<article class="stay-card"><div class="stay-image"><img src="' . $img . '" loading="lazy" decoding="async" onerror="this.onerror=null;this.src=\'assets/homestay-placeholder.svg\'" alt="' . $name . ' photo"><a class="stay-image-link" href="' . $detailUrl . '" aria-label="View ' . $name . '"></a><span class="card-label">STAYEASE PICK</span></div><div class="stay-card-body"><div class="stay-card-meta"><span>' . $place . '</span><b>' . $rating . '</b></div><a href="' . $detailUrl . '"><h3>' . $name . '</h3></a><div class="stay-card-bottom"><span>' . $price . ' <small>/ night</small></span><a href="' . $detailUrl . '">' . ($draftId ? 'Choose this homestay ↗' : 'View stay ↗') . '</a></div></div></article>';
                                    }
