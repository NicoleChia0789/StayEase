<?php
// 网站入口：处理登录、搜索和页面跳转。 / Main entry: handles login, search, and page routing.
declare(strict_types=1);
session_start();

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

    // Load .env only once, then reuse the values for later settings.
    if ($fileValues === null) {
        $fileValues = [];
        $envFile = __DIR__ . '/.env';

        if (is_readable($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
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
    }

    $value = $fileValues[$key] ?? $default;
    return is_string($value) ? trim($value, " \t\n\r\0\x0B\"'") : $default;
}

date_default_timezone_set(app_setting('STAYEASE_TIMEZONE', 'Asia/Kuala_Lumpur'));

// 数据库连接与旧数据库兼容处理。
// Database connection and small compatibility updates for older databases.
// 功能：连接 StayEase 数据库。输入：无。输出：PDO 连线或 null。
// Purpose: Connect to the StayEase database. Input: none. Output: PDO connection or null.
function db(): ?PDO {
    static $pdo = false;
    if ($pdo !== false)
        return $pdo;
    $host = app_setting('STAYEASE_DB_HOST', '127.0.0.1');
    $name = app_setting('STAYEASE_DB_NAME', 'stayease');
    $user = app_setting('STAYEASE_DB_USER', 'root');
    $pass = app_setting('STAYEASE_DB_PASSWORD', '');
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec("CREATE TABLE IF NOT EXISTS booking_drafts (draft_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, homestay_id INT UNSIGNED NOT NULL, check_in DATE NULL, check_out DATE NULL, guests TINYINT UNSIGNED NOT NULL DEFAULT 2, promo_code VARCHAR(30) NULL, special_requests VARCHAR(500) NULL, estimated_total DECIMAL(10,2) NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_drafts_user (user_id), CONSTRAINT fk_drafts_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE, CONSTRAINT fk_drafts_homestay FOREIGN KEY (homestay_id) REFERENCES homestays(homestay_id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $paymentMethod = $pdo->query("SHOW COLUMNS FROM payments LIKE 'payment_method'")->fetch();
        if ($paymentMethod && (! str_contains((string) $paymentMethod['Type'], 'Bank Transfer') || ! str_contains((string) $paymentMethod['Type'], 'Other')))
            $pdo->exec("ALTER TABLE payments MODIFY payment_method ENUM('Credit/Debit Card','Online Banking','E-Wallet','Bank Transfer','Cash','Other') NOT NULL");
        if (! $pdo->query("SHOW COLUMNS FROM users LIKE 'travel_preference'")->fetch())
            $pdo->exec('ALTER TABLE users ADD COLUMN travel_preference VARCHAR(255) NULL AFTER phone');
        if (! $pdo->query("SHOW COLUMNS FROM tags LIKE 'is_custom'")->fetch())
            $pdo->exec('ALTER TABLE tags ADD COLUMN is_custom TINYINT(1) NOT NULL DEFAULT 0');
        // 小型兼容迁移：让旧版数据库也有房源入住时间、退款原因和评价审核记录。
        foreach ([
            'homestays' => ['check_in_time' => "TIME NOT NULL DEFAULT '15:00:00'", 'check_out_time' => "TIME NOT NULL DEFAULT '12:00:00'"],
            'bookings' => ['cancel_request_status' => "ENUM('None','Pending','Approved','Rejected') NOT NULL DEFAULT 'None'", 'cancel_requested_at' => 'DATETIME NULL', 'cancel_decision_reason' => 'VARCHAR(255) NULL', 'cancel_decided_at' => 'DATETIME NULL'],
            'payments' => ['refund_reason' => 'VARCHAR(255) NULL', 'refunded_at' => 'DATETIME NULL'],
            'promo_codes' => ['deleted_at' => 'DATETIME NULL'],
            'pricing_rules' => ['deleted_at' => 'DATETIME NULL'],
            'reviews' => ['hidden_reason' => 'VARCHAR(255) NULL', 'hidden_by' => 'INT UNSIGNED NULL', 'hidden_at' => 'DATETIME NULL', 'is_demo' => 'TINYINT(1) NOT NULL DEFAULT 0']
        ] as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if (! $pdo->query("SHOW COLUMNS FROM `$table` LIKE " . $pdo->quote($column))->fetch()) {
                    $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
                }
            }
        }
        // Official home ratings exclude assignment samples; only guest-submitted reviews count.
        // 房源正式评分不计入作业演示评价，只统计顾客提交的评价。
        $pdo->exec("CREATE OR REPLACE VIEW v_homestay_ratings AS SELECT b.homestay_id, ROUND(AVG(r.rating), 2) AS avg_rating, COUNT(*) AS review_count FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE r.status='Visible' AND r.is_demo=0 AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURDATE())) GROUP BY b.homestay_id");
        $paymentStatus = $pdo->query("SHOW COLUMNS FROM payments LIKE 'status'")->fetch();
        if ($paymentStatus && ! str_contains((string) $paymentStatus['Type'], 'Partially Refunded'))
            $pdo->exec("ALTER TABLE payments MODIFY status ENUM('Pending','Paid','Rejected','Void','Refunded','Partially Refunded') NOT NULL DEFAULT 'Pending'");
        $pdo->exec("CREATE TABLE IF NOT EXISTS payment_refund_log (refund_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, payment_id INT UNSIGNED NOT NULL, staff_id INT UNSIGNED NOT NULL, amount DECIMAL(10,2) NOT NULL, reason VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_refund_log_payment (payment_id), CONSTRAINT fk_refund_log_payment FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE CASCADE, CONSTRAINT fk_refund_log_staff FOREIGN KEY (staff_id) REFERENCES users(user_id), CONSTRAINT chk_refund_log_amount CHECK (amount > 0)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // 退款申请与实际退款分开保存；Approved 代表获批，只有员工确认已实际退回后才会变成 Refunded。
        $pdo->exec("CREATE TABLE IF NOT EXISTS booking_refund_requests (refund_request_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, booking_id INT UNSIGNED NOT NULL, cancellation_reason VARCHAR(255) NOT NULL, requested_amount DECIMAL(10,2) NOT NULL DEFAULT 0, status ENUM('Pending Approval','Approved','Rejected','Refunded','No Refund Due') NOT NULL DEFAULT 'Pending Approval', decision_reason VARCHAR(255) NULL, requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_by INT UNSIGNED NULL, decided_at DATETIME NULL, processed_by INT UNSIGNED NULL, processed_at DATETIME NULL, closed_at DATETIME NULL, UNIQUE KEY uq_refund_request_booking (booking_id), KEY idx_refund_request_status (status), CONSTRAINT fk_refund_request_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE, CONSTRAINT fk_refund_request_decider FOREIGN KEY (decided_by) REFERENCES users(user_id), CONSTRAINT fk_refund_request_processor FOREIGN KEY (processed_by) REFERENCES users(user_id), CONSTRAINT chk_refund_request_amount CHECK (requested_amount >= 0)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (! $pdo->query("SHOW COLUMNS FROM booking_refund_requests LIKE 'closed_at'")->fetch()) {
            $pdo->exec('ALTER TABLE booking_refund_requests ADD COLUMN closed_at DATETIME NULL AFTER processed_at');
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS review_moderation_log (log_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, review_id INT UNSIGNED NOT NULL, action ENUM('Hidden','Visible') NOT NULL, reason VARCHAR(255) NULL, staff_id INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_review_moderation_review (review_id), CONSTRAINT fk_review_moderation_review FOREIGN KEY (review_id) REFERENCES reviews(review_id), CONSTRAINT fk_review_moderation_staff FOREIGN KEY (staff_id) REFERENCES users(user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 为旧的未付款订单补上待付款记录；已有任何付款记录的订单不会重复建立。
        // Backfill pending payment rows for unpaid bookings; bookings with any payment history are skipped.
        $pdo->exec("INSERT INTO payments(booking_id,amount,payment_type,payment_method,status,remarks)
            SELECT b.booking_id,b.total_price,'Full','Other','Pending','Awaiting customer payment selection.'
            FROM bookings b
            WHERE b.status='Pending' AND b.total_price>0
            AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.booking_id)");

        // 自动处理过期未付款和冲突订单，并推进已付款订单的入住状态。
        // Automatically expire unpaid stays and move paid bookings through their stay dates.
        $pdo->exec("UPDATE bookings b SET b.status='Cancelled',b.cancel_reason='Payment deadline passed before check-in',b.cancelled_at=NOW() WHERE b.status='Pending' AND b.check_in<=CURDATE() AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded') AND p.amount>p.refund_amount)");
        $pdo->exec("UPDATE bookings b SET b.status='Cancelled',b.cancel_reason='Dates became unavailable after another booking was confirmed',b.cancelled_at=NOW() WHERE b.status='Pending' AND b.check_in>CURDATE() AND EXISTS (SELECT 1 FROM bookings other WHERE other.homestay_id=b.homestay_id AND other.booking_id<>b.booking_id AND other.status IN ('Confirmed','Checked-in') AND b.check_in<other.check_out AND b.check_out>other.check_in)");
        $pdo->exec("UPDATE payments p JOIN bookings b ON b.booking_id=p.booking_id SET p.status='Void' WHERE b.status='Cancelled' AND (b.cancel_reason='Payment deadline passed before check-in' OR b.cancel_reason='Dates became unavailable after another booking was confirmed') AND p.status='Pending'");
        $pdo->exec("UPDATE bookings b JOIN homestays h ON h.homestay_id=b.homestay_id SET b.status='Checked-out' WHERE b.status IN ('Confirmed','Checked-in') AND TIMESTAMP(b.check_out,h.check_out_time)<=NOW()");
        $pdo->exec("UPDATE bookings b SET b.status='Checked-in' WHERE b.status='Confirmed' AND b.check_in<=CURDATE()");

        return $pdo;
    } catch (Throwable $e) {
        $pdo = null;
        return null;
    }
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
        $query = $pdo->prepare("SELECT p.*,(SELECT COUNT(*) FROM bookings b WHERE b.promo_id=p.promo_id AND b.status<>'Cancelled') used FROM promo_codes p WHERE p.code=? AND p.status='Active' AND p.valid_from<=CURDATE() AND p.valid_to>=CURDATE()");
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
    $pdo = db();
    if (! $pdo)
        return $demo;
    try {
        $rows = $pdo->query("SELECT h.*, COALESCE(r.avg_rating, 0) rating, COALESCE(r.review_count,0) review_count, (SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image, (SELECT GROUP_CONCAT(t.tag_name SEPARATOR '|') FROM homestay_tags ht JOIN tags t ON t.tag_id=ht.tag_id WHERE ht.homestay_id=h.homestay_id) tag_list FROM homestays h LEFT JOIN v_homestay_ratings r ON r.homestay_id=h.homestay_id WHERE h.status='Active' ORDER BY h.homestay_id")->fetchAll();
        foreach ($rows as &$s) {
            $s['state'] = stay_state_for_home($s);
            $s['image'] = ! empty($s['image']) && (str_starts_with($s['image'], 'http') || is_file(__DIR__ . '/' . ltrim($s['image'], '/'))) ? $s['image'] : 'assets/homestay-placeholder.svg';
            $s['tags'] = ! empty($s['tag_list']) ? explode('|', $s['tag_list']) : [];
            unset($s['tag_list']);
        }
        return $rows;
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
        $rows = $pdo->query('SELECT DISTINCT t.tag_name FROM tags t LEFT JOIN homestay_tags ht ON ht.tag_id=t.tag_id WHERE ht.homestay_id IS NOT NULL OR t.is_custom=1 ORDER BY t.tag_name')->fetchAll(PDO::FETCH_COLUMN);
        $options = [];
        foreach ($rows as $tag) {
            $key = strtolower(trim((string) $tag));
            $options[$key] = $labels[$key] ?? ucwords(str_replace('_', ' ', $key));
        }return $options;} catch (Throwable $e) {
        }
    return $labels;
}

// 接收表单请求并交给对应的功能处理器。
// Send submitted forms to the matching action handler.
$pdo = db();
// 给房源编辑页提供同源图片读取，浏览器可把旧 AVIF 转成 Gemini 可用的 JPEG。
// Serve saved photos from this origin so the browser can convert existing AVIF files to JPEG.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ai_photo_preview'])) {
    if (! current_user() || current_user()['role'] !== 'Staff') {
        http_response_code(403);
        exit('Staff access only.');}
    if (! $pdo) {
        http_response_code(503);
        exit('The StayEase database is unavailable.');}
    $imageId = (int) $_GET['ai_photo_preview'];
    $homestayId = (int) ($_GET['homestay_id'] ?? 0);
    $q = $pdo->prepare('SELECT image_path FROM homestay_images WHERE image_id=? AND homestay_id=?');
    $q->execute([$imageId, $homestayId]);
    $imagePath = $q->fetchColumn();
    if (! $imagePath) {
        http_response_code(404);
        exit('Saved photo not found.');}
    $imagePath = (string) $imagePath;
    $bytes = false;
    $mime = '';
    $fetchStatus = 0;
    $fetchError = '';
    if (preg_match('~^https://~i', $imagePath)) {
        $parts = parse_url($imagePath);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $ips = ($host && ! isset($parts['user']) && ! isset($parts['pass']) && (! isset($parts['port']) || (int) $parts['port'] === 443)) ? gethostbynamel($host) : [];
        $publicIp = '';
        foreach ($ips ?: [] as $ip)
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $publicIp = $ip;
            break;}
        if (! $host || ! $publicIp)
            $fetchError = 'The saved photo host could not be verified.';
        elseif (function_exists('curl_init')) {
            $responseBytes = '';
            $ch = curl_init($imagePath);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_RESOLVE => [$host . ':443:' . $publicIp], CURLOPT_WRITEFUNCTION => static function ($curl, $chunk) use (&$responseBytes){if (strlen($responseBytes) + strlen($chunk) > 5 * 1024 * 1024)
                return 0;
                $responseBytes .= $chunk;
                return strlen($chunk);
            }]);
            $ok = curl_exec($ch);
            $fetchStatus = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $mime = strtolower(trim(explode(';', (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]));
            $fetchError = curl_error($ch);
            curl_close($ch);
            if ($ok !== false && $fetchStatus === 200)
                $bytes = $responseBytes;
        } elseif (ini_get('allow_url_fopen')) {
            // Apache may not load cURL, so use HTTPS streams pinned to the validated public IP.
            // 若 Apache 没有启用 cURL，就连到已验证的公网 IP，并继续验证原网站的 HTTPS 证书。
            $remotePath = (string) ($parts['path'] ?? '/');
            if (isset($parts['query']))
                $remotePath .= '?' . $parts['query'];
            $context = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 20, 'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0, 'header' => "Host: {$host}\r\nUser-Agent: StayEase saved-photo preview\r\nAccept: image/jpeg,image/png,image/webp,image/avif\r\nConnection: close\r\n"], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true, 'SNI_server_name' => $host]]);
            $responseBytes = @file_get_contents('https://' . $publicIp . $remotePath, false, $context, 0, 5 * 1024 * 1024 + 1);
            $firstHeader = (string) ($http_response_header[0] ?? '');
            if (preg_match('~\s(\d{3})\s~', $firstHeader, $statusMatch))
                $fetchStatus = (int) $statusMatch[1];
            foreach ($http_response_header ?? [] as $responseHeader)
                if (stripos($responseHeader, 'Content-Type:') === 0) {
                $mime = strtolower(trim(explode(';', trim(substr($responseHeader, 13)))[0]));
                break;}
            if (is_string($responseBytes) && $fetchStatus === 200 && strlen($responseBytes) <= 5 * 1024 * 1024)
                $bytes = $responseBytes;
            else
                $fetchError = $responseBytes === false ? 'The web server could not open the saved photo over HTTPS.' : (strlen((string) $responseBytes) > 5 * 1024 * 1024 ? 'The saved photo exceeds 5 MB.' : 'The photo server returned HTTP ' . $fetchStatus . '.');
        } else {
            $fetchError = 'The web server needs cURL or allow_url_fopen enabled to read saved photos.';
        }
    } else {
        $projectRoot = realpath(__DIR__);
        $candidate = __DIR__ . '/' . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $imagePath), DIRECTORY_SEPARATOR);
        $real = realpath($candidate);
        if ($projectRoot && $real && is_file($real) && str_starts_with(strtolower($real), strtolower(rtrim($projectRoot, '\\/') . DIRECTORY_SEPARATOR)) && filesize($real) <= 5 * 1024 * 1024) {
            $bytes = file_get_contents($real);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($real);}
    }
    if (is_string($bytes) && $bytes !== '') {
        $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (is_string($detectedMime) && $detectedMime !== '')
            $mime = $detectedMime;}
    $allowed = ['image/avif', 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];
    if (! is_string($bytes) || $bytes === '' || strlen($bytes) > 5 * 1024 * 1024 || ! in_array($mime, $allowed, true)) {
        error_log('[StayEase AI photo] image_id=' . $imageId . ' status=' . $fetchStatus . ' mime=' . ($mime ?: 'unknown') . ' bytes=' . (is_string($bytes) ? strlen($bytes) : 0) . ' error=' . $fetchError);
        http_response_code(415);
        if ($fetchError !== '')
            exit($fetchError);
        if ($fetchStatus !== 200)
            exit('The photo server returned HTTP ' . $fetchStatus . '.');
        if ($mime !== '' && ! in_array($mime, $allowed, true))
            exit('Unsupported saved photo format: ' . $mime . '.');
        exit('The saved photo was empty or larger than 5 MB.');
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $bytes;
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    require_once __DIR__ . '/module-actions.php';
    handle_module_action($action, $pdo);
    if ($action === 'login') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        // Keep the email only when the account exists and the password needs correction.
        // 只有邮箱账号存在但密码错误时，才保留邮箱方便顾客重试。
        if ($pdo) {
            $st = $pdo->prepare('SELECT user_id,full_name,email,password_hash,role,status FROM users WHERE email=?');
            $st->execute([$email]);
            $u = $st->fetch();
        } else
            $u = null;
        if (! $pdo) {
            unset($_SESSION['login_email']);
            flash('Sign in is temporarily unavailable. Please try again later.', 'error');
            go('?page=login');
        }
        if (! $u) {
            unset($_SESSION['login_email']);
            flash('Email address is incorrect. Please check it and try again.', 'error');
            go('?page=login');
        }
        if ($u['status'] !== 'Active') {
            $_SESSION['login_email'] = $email;
            flash('This account is inactive. Please contact staff for help.', 'error');
            go('?page=login');
        }
        if (! password_verify($password, $u['password_hash'])) {
            $_SESSION['login_email'] = $email;
            flash('Password is incorrect. Please try again.', 'error');
            go('?page=login');
        }
        if ($u && $u['status'] === 'Active') {
            unset($_SESSION['login_email']);
            unset($u['password_hash']);
            session_regenerate_id(true);
            $_SESSION['user'] = $u;
            flash('Welcome back, ' . $u['full_name'] . '.');
            $next = '';
            if ($u['role'] === 'User' && ! empty($_POST['next'])) {
                $parts = parse_url((string) $_POST['next']);
                $query = [];
                if (is_array($parts) && empty($parts['host']) && empty($parts['path']) && ! empty($parts['query']))
                    parse_str($parts['query'], $query);
                if (in_array(($query['page'] ?? ''), ['stay', 'booking-flow'], true)) {
                    $allowed = ['page' => $query['page']];
                    foreach (['id', 'homestay_id', 'draft'] as $idKey)
                        if (isset($query[$idKey]) && ctype_digit((string) $query[$idKey]))
                        $allowed[$idKey] = (int) $query[$idKey];
                    foreach (['check_in', 'check_out'] as $dateKey)
                        if (isset($query[$dateKey]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $query[$dateKey]))
                        $allowed[$dateKey] = $query[$dateKey];
                    if (isset($query['guests']) && ctype_digit((string) $query['guests']))
                        $allowed['guests'] = max(1, min(22, (int) $query['guests']));
                    if (($query['step'] ?? '') === 'review')
                        $allowed['step'] = 'review';
                    $next = '?' . http_build_query($allowed);
                }} go($next ?: ($u['role'] === 'Staff' ? '?page=customers' : '?'));
        }
        // 登录失败时指出对应字段，方便顾客检查输入。
        // Identify the field that needs attention after a failed sign-in.
        flash($loginError, 'error');
        go('?page=login');
    }
    if ($action === 'register') {
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = normalize_signup_phone((string) ($_POST['phone'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (! $pdo || ! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $phone || strlen($password) < 8 || $password !== $confirm) {
            flash('Use a Malaysian mobile number in +6012-3456789 format and matching passwords of at least 8 characters.', 'error');
            go('?page=register');
        }
        try {
            $st = $pdo->prepare("INSERT INTO users(full_name,email,password_hash,phone,role,status) VALUES(?,?,?,?, 'User','Active')");
            $st->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone]);
            flash('Your account is ready. Sign in to start exploring.');
            go('?page=login' . (! empty($_POST['next']) ? '&next=' . rawurlencode((string) $_POST['next']) : ''));
        } catch (Throwable $e) {
            flash('That email is already registered.', 'error');
            go('?page=register');
        }
    }
    if ($action === 'forgot_password') {
        // 忘记密码时用邮箱找到顾客账号并更新密码。
        // Find the customer account by email and update its password.
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (! $pdo || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || $password !== $confirm) {
            flash('Enter a valid email and matching passwords with at least 8 characters.', 'error');
            go('?page=forgot-password');
        }

        $q = $pdo->prepare("SELECT user_id FROM users WHERE LOWER(email)=? AND role='User' AND status='Active' LIMIT 1");
        $q->execute([$email]);
        $account = $q->fetch();

        if ($account) {
            $save = $pdo->prepare('UPDATE users SET password_hash=? WHERE user_id=?');
            $save->execute([password_hash($password, PASSWORD_DEFAULT), (int) $account['user_id']]);
            $updated = $save->rowCount() > 0;
        } else {
            $updated = false;
        }

        flash($updated ? 'Password updated. You can sign in now.' : 'No active customer account was found for that email.', $updated ? 'success' : 'error');
        go('?page=login');
    }
    if ($action === 'reset_customer_password') {
        if (! current_user() || current_user()['role'] !== 'Staff') {
            http_response_code(403);
            exit('Staff access only.');}
        $id = (int) ($_POST['user_id'] ?? 0);
        $password = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (! $pdo || strlen($password) < 8 || $password !== $confirm) {
            flash('Use matching temporary passwords with at least 8 characters.', 'error');
            go('?page=customer-detail&id=' . $id);}
        $q = $pdo->prepare("UPDATE users SET password_hash=? WHERE user_id=? AND role='User'");
        $q->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
        flash($q->rowCount() ? 'Customer password reset. Share the temporary password privately.' : 'Customer account not found.', 'error');
        go('?page=customer-detail&id=' . $id);
    }
    if (in_array($action, ['create_customer', 'update_customer', 'toggle_customer_status'], true)) {
        if (! current_user() || current_user()['role'] !== 'Staff') {
            http_response_code(403);
            exit('Staff access only.');
        }
        if (! $pdo) {
            flash('Customer management needs an available database.', 'error');
            go('?page=customers');
        }
        try {
            if ($action === 'create_customer') {
                $name = trim($_POST['full_name'] ?? '');
                $email = strtolower(trim($_POST['email'] ?? ''));
                $phone = normalize_malaysia_phone((string) ($_POST['phone'] ?? ''));
                $password = $_POST['password'] ?? '';
                if (! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $phone || strlen($password) < 8) {
                    flash('Enter a valid name, email and Malaysian mobile number. The temporary password must be at least 8 characters.', 'error');
                    go('?page=customer-form');
                }
                $q = $pdo->prepare("INSERT INTO users(full_name,email,password_hash,phone,role,status) VALUES(?,?,?,?, 'User','Active')");
                $q->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone]);
                flash('Customer account created. Share the temporary password with the customer securely.');
                go('?page=customer-detail&id=' . (int) $pdo->lastInsertId());
            }
            $id = (int) ($_POST['user_id'] ?? 0);
            $check = $pdo->prepare("SELECT user_id FROM users WHERE user_id=? AND role='User'");
            $check->execute([$id]);
            if (! $check->fetchColumn()) {
                flash('Customer account not found.', 'error');
                go('?page=customers');
            }
            if ($action === 'update_customer') {
                $name = trim($_POST['full_name'] ?? '');
                $email = strtolower(trim($_POST['email'] ?? ''));
                $phone = trim($_POST['phone'] ?? '');
                $phone = normalize_malaysia_phone((string) ($_POST['phone'] ?? ''));
                if (! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $phone) {
                    flash('Enter a valid name, email and Malaysian mobile number.', 'error');
                    go('?page=customer-detail&id=' . $id);
                }
                $q = $pdo->prepare('UPDATE users SET full_name=?,email=?,phone=? WHERE user_id=? AND role=\'User\'');
                $q->execute([$name, $email, $phone, $id]);
                flash('Customer details updated.');
                go('?page=customer-detail&id=' . $id);
            }
            $status = ($_POST['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active';
            $q = $pdo->prepare("UPDATE users SET status=? WHERE user_id=? AND role='User'");
            $q->execute([$status, $id]);
            flash($status === 'Inactive' ? 'Customer account deactivated. Existing booking history was kept.' : 'Customer account reactivated.');
            go('?page=customer-detail&id=' . $id);
        } catch (PDOException $e) {
            flash($e->getCode() === '23000' ? 'That email address is already used by another account.' : 'Could not save the customer account. Please try again.', 'error');
            go($action === 'create_customer' ? '?page=customer-form' : '?page=customer-detail&id=' . (int) ($_POST['user_id'] ?? 0));
        }
    }
    // 清除登录资料并返回首页。 / Clear the signed-in session and return home.
    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        go('?');
    }
    if ($action === 'save_draft') {
        require_login();
        $stay = find_stay((int) ($_POST['homestay_id'] ?? 0));
        if (! $stay || ! $pdo) {
            flash('Draft saving needs an available homestay and a connected StayEase database.', 'error');
            go('?page=stays');
        }
        if (current_user()['role'] !== 'User') {
            http_response_code(403);
            exit('Customer access only.');}
        $checkin = trim($_POST['check_in'] ?? '');
        $checkout = trim($_POST['check_out'] ?? '');
        $guests = (int) ($_POST['guests'] ?? 2);
        $draftId = (int) ($_POST['draft_id'] ?? 0);
        $hasAnyDate = $checkin !== '' || $checkout !== '';
        $validRange = $checkin !== '' && $checkout !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkin) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkout) && $checkout > $checkin && $checkin >= date('Y-m-d');
        $returnTo = '?page=stay&id=' . $stay['homestay_id'] . ($draftId ? '&draft=' . $draftId : '');
        if (($hasAnyDate && ! $validRange) || $guests < 1 || $guests > (int) $stay['capacity']) {
            flash('Choose valid future dates and a guest count within this homestay’s capacity.', 'error');
            go($returnTo);}
        $quote = $validRange ? quote_stay($pdo, $stay, $checkin, $checkout, trim($_POST['promo_code'] ?? '')) : ['total' => 0.0];
        $total = (float) $quote['total'];
        $draftId = (int) ($_POST['draft_id'] ?? 0);
        if ($draftId) {
            $q = $pdo->prepare('UPDATE booking_drafts SET homestay_id=?,check_in=?,check_out=?,guests=?,promo_code=?,special_requests=?,estimated_total=? WHERE draft_id=? AND user_id=?');
            $q->execute([$stay['homestay_id'], $checkin ?: null, $checkout ?: null, $guests, trim($_POST['promo_code'] ?? '') ?: null, trim($_POST['special_requests'] ?? '') ?: null, $total, $draftId, current_user()['user_id']]);
            if (! $q->rowCount()) {
                $q = $pdo->prepare('SELECT draft_id FROM booking_drafts WHERE draft_id=? AND user_id=?');
                $q->execute([$draftId, current_user()['user_id']]);
                if (! $q->fetchColumn()) {
                    flash('That saved draft could not be found.', 'error');
                    go('?page=bookings&tab=drafts');}}} else {
                        $q = $pdo->prepare('INSERT INTO booking_drafts(user_id,homestay_id,check_in,check_out,guests,promo_code,special_requests,estimated_total) VALUES(?,?,?,?,?,?,?,?)');
                        $q->execute([current_user()['user_id'], $stay['homestay_id'], $checkin ?: null, $checkout ?: null, $guests, trim($_POST['promo_code'] ?? '') ?: null, trim($_POST['special_requests'] ?? '') ?: null, $total]);}
        flash('Draft saved. Your dates are not reserved.');
        go('?page=bookings&tab=drafts');
    }
    if ($action === 'delete_draft') {
        require_login();
        if ($pdo) {
            $q = $pdo->prepare('DELETE FROM booking_drafts WHERE draft_id=? AND user_id=?');
            $q->execute([(int) $_POST['draft_id'], current_user()['user_id']]);
        } flash('Draft deleted.');
        go('?page=bookings&tab=drafts');
    }
}

// 页面路由、搜索条件和目前选中的房源。
// Set the page route, search filters and the selected homestay.
$page = $_GET['page'] ?? 'home';
$all = stays();
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
if ($page === 'receipt-pdf') {
    require_login();
    require __DIR__ . '/receipt-pdf.php';}
// 旧的退出链接只回首页；现在必须使用带确认提示的退出按钮。
// Old logout links return home; use the sign-out button to confirm before ending the session.
if ($page === 'logout') {
    go('?');
}
if ($page === 'admin' && ! current_user()) {
    flash('Sign in with a staff account to open the admin site.', 'error');
    go('?page=login');
}
$search = trim($_GET['q'] ?? '');
$location = stay_state_label(trim($_GET['location'] ?? ''));
$budgetChoice = (string) ($_GET['budget'] ?? $_GET['max_price'] ?? '0');
$aboveBudget = $budgetChoice === 'above-2000';
$maxPrice = $aboveBudget ? 0 : (int) $budgetChoice;
$locationOptions = array_values(array_unique(array_map(static fn($home) => stay_state_for_home($home), array_filter($all, static fn($home) => ($home['status'] ?? 'Active') === 'Active'))));
$maxGuestCapacity = max(8, (int) max(array_map(static fn($home) => (int) ($home['capacity'] ?? 0), array_filter($all, static fn($home) => ($home['status'] ?? 'Active') === 'Active')) ?: [8]));
sort($locationOptions, SORT_NATURAL | SORT_FLAG_CASE);
$legacyGuests = isset($_GET['adults']) ? (int) $_GET['adults'] + (int) ($_GET['children'] ?? 0) : (int) ($_GET['guests'] ?? 2);
$guestFilter = max(1, min(16, $legacyGuests)); // 16 表示「超过 15 位」
$facilityOptions = stay_facility_options($pdo);
$normalizeFacility = static fn(string $value): string => str_replace([' ', '-'], '_', strtolower(trim($value)));
$facilityLabels = [];
foreach ($facilityOptions as $key => $label)
    $facilityLabels[$normalizeFacility((string) $key)] = $label;
$allowedFacilities = array_keys($facilityLabels);
$facilityFilters = array_values(array_unique(array_intersect($allowedFacilities, array_map($normalizeFacility, array_map('strval', (array) ($_GET['facilities'] ?? []))))));
$baseFiltered = array_values(array_filter($all, function ($s) use ($search, $location, $maxPrice, $aboveBudget, $guestFilter){$text = strtolower($s['name'] . ' ' . $s['city'] . ' ' . $s['state']);
    $capacity = (int) $s['capacity'];
    $guestMatch = $guestFilter <= 15 ? $capacity >= $guestFilter : $capacity > 15;
    return (! $search || str_contains($text, strtolower($search))) && (! $location || $location === $s['state'] || $location === $s['city']) && (! $maxPrice || (float) $s['base_price'] <= $maxPrice) && (! $aboveBudget || (float) $s['base_price'] > 2000) && $guestMatch;
}));
$checkIn = trim($_GET['check_in'] ?? '');
$checkOut = trim($_GET['check_out'] ?? '');
if ($page === 'stays' && $pdo && preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkIn) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkOut) && $checkIn >= date('Y-m-d') && $checkOut > $checkIn) {
    $baseFiltered = array_values(array_filter($baseFiltered, function ($s) use ($pdo, $checkIn, $checkOut){$q = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE homestay_id=? AND (status IN ('Confirmed','Checked-in') OR (status='Pending' AND (created_by IS NOT NULL OR booking_source<>'Online'))) AND check_in < ? AND check_out > ?");
        $q->execute([$s['homestay_id'], $checkOut, $checkIn]);
        $booked = (int) $q->fetchColumn();
        $q = $pdo->prepare("SELECT COUNT(*) FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?");
        $q->execute([$s['homestay_id'], $checkOut, $checkIn]);
        return $booked + (int) $q->fetchColumn() === 0;
    }));
}
$facilityCounts = [];
foreach ($facilityLabels as $key => $label) {
    $otherSelected = array_values(array_diff($facilityFilters, [$key]));
    $count = 0;
    foreach ($baseFiltered as $home) {
        $homeTags = array_map($normalizeFacility, $home['tags'] ?? []);
        $matches = true;
        foreach ($otherSelected as $selected)
            if (! in_array($selected, $homeTags, true)) {
            $matches = false;
            break;
        }if ($matches && in_array($key, $homeTags, true))
            $count++;
    }if ($count > 0 || in_array($key, $facilityFilters, true))
        $facilityCounts[$key] = $count;}
$filtered = array_values(array_filter($baseFiltered, function ($s) use ($normalizeFacility, $facilityFilters){$tags = array_map($normalizeFacility, $s['tags'] ?? []);
    foreach ($facilityFilters as $facility)
        if (! in_array($facility, $tags, true))
        return false;
    return true;
}));
$sortOrder = (string) ($_GET['sort'] ?? 'recommended');
if (! in_array($sortOrder, ['recommended', 'price_asc', 'price_desc'], true))
    $sortOrder = 'recommended';
if ($sortOrder !== 'recommended')
    usort($filtered, static function ($a, $b) use ($sortOrder){$difference = (float) $a['base_price'] <=> (float) $b['base_price'];
    if ($sortOrder === 'price_desc')
        $difference = -$difference;
    return $difference ?: ((int) $a['homestay_id'] <=> (int) $b['homestay_id']);
});
$stay = isset($_GET['id']) ? find_stay((int) $_GET['id']) : null;
$stayImages = [];
if ($stay && $pdo) {
    $q = $pdo->prepare('SELECT image_path FROM homestay_images WHERE homestay_id=? ORDER BY is_cover DESC,sort_order,image_id LIMIT 5');
    $q->execute([(int) $stay['homestay_id']]);
    $stayImages = array_column($q->fetchAll(), 'image_path');
}if ($stay && ! $stayImages)
    $stayImages = $stay['images'] ?? [$stay['image']];
$activeDraft = null;
$resumeWarnings = [];
if ($page === 'stay' && isset($_GET['draft']) && current_user() && $pdo) {
    $q = $pdo->prepare('SELECT * FROM booking_drafts WHERE draft_id=? AND user_id=?');
    $q->execute([(int) $_GET['draft'], current_user()['user_id']]);
    $activeDraft = $q->fetch() ?: null;
    if ($activeDraft && $stay && (int) $activeDraft['homestay_id'] === (int) $stay['homestay_id'] && $activeDraft['check_in'] && $activeDraft['check_out']) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE homestay_id=? AND (status IN ('Confirmed','Checked-in') OR (status='Pending' AND (created_by IS NOT NULL OR booking_source<>'Online'))) AND check_in < ? AND check_out > ?");
        $q->execute([$stay['homestay_id'], $activeDraft['check_out'], $activeDraft['check_in']]);
        $q2 = $pdo->prepare("SELECT COUNT(*) FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?");
        $q2->execute([$stay['homestay_id'], $activeDraft['check_out'], $activeDraft['check_in']]);
        if ((int) $q->fetchColumn() + (int) $q2->fetchColumn() > 0)
            $resumeWarnings[] = 'These dates are no longer available. Choose new dates to continue.';
    }
    if ($activeDraft && $activeDraft['promo_code'] && $pdo) {
        $p = $pdo->prepare("SELECT promo_id FROM promo_codes WHERE code=? AND status='Active' AND valid_from<=CURDATE() AND valid_to>=CURDATE()");
        $p->execute([$activeDraft['promo_code']]);
        if (! $p->fetch())
            $resumeWarnings[] = 'This promotion has expired or is no longer active. The estimate uses today’s base price.';}
}
$drafts = [];
if ($page === 'bookings' && current_user() && $pdo) {
    $q = $pdo->prepare('SELECT d.*,h.name,h.city,h.state,h.base_price,h.status homestay_status,(SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image FROM booking_drafts d JOIN homestays h ON h.homestay_id=d.homestay_id WHERE d.user_id=? ORDER BY d.updated_at DESC');
    $q->execute([current_user()['user_id']]);
    $drafts = $q->fetchAll();}
// 每个页面默认返回到所属列表或流程上一步。
// Choose a sensible parent page for each screen's back button.
$backFallbacks = ['stay' => '?page=stays', 'booking-flow' => '?page=stay&id=' . (int) ($_GET['homestay_id'] ?? $_GET['id'] ?? 0), 'bookings' => '?', 'profile' => '?', 'customer-detail' => '?page=customers', 'customer-form' => '?page=customers', 'homestay-form' => '?page=homestays-admin', 'homestay-status' => '?page=homestays-admin', 'ai-description' => '?page=homestays-admin', 'blocked-date-form' => '?page=availability-calendar', 'availability-calendar' => '?page=booking-history', 'booking-detail' => '?page=booking-history', 'my-booking' => '?page=bookings', 'promotions' => '?page=customers', 'promotion-form' => '?page=promotions', 'pricing-rules' => '?page=customers', 'pricing-rule-form' => '?page=pricing-rules', 'payments-admin' => '?page=customers', 'refund-payment' => '?page=payments-admin', 'payment-detail' => current_user() && current_user()['role'] === 'Staff' ? '?page=payments-admin' : '?page=payments-customer', 'reviews-admin' => '?page=customers', 'receipt' => '?page=receipts-customer', 'invoice' => '?page=receipts-customer', 'review-form' => '?page=reviews-customer'];
$backFallback = $backFallbacks[$page] ?? (current_user() && current_user()['role'] === 'Staff' ? '?page=customers' : '?');
if ($page === 'admin' && current_user() && current_user()['role'] === 'Staff')
    go('?page=customers');
// 员工侧栏页面共用员工工作区布局。
// Staff routes share the staff workspace layout and navigation.
$staffWorkspacePages = ['booking-flow', 'booking-history', 'booking-detail', 'homestays-admin', 'homestay-form', 'homestay-status', 'ai-description', 'availability-calendar', 'blocked-date-form', 'customers', 'customer-detail', 'customer-form', 'promotions', 'promotion-form', 'pricing-rules', 'pricing-rule-form', 'payments-admin', 'payment-detail', 'refund-payment', 'reviews-admin'];
$isStaffWorkspace = current_user() && current_user()['role'] === 'Staff' && in_array($page, $staffWorkspacePages, true);
$staffTitle = match ($page) {
    'profile' => 'Profile','booking-history','booking-detail' => 'Bookings & availabilities','homestays-admin','homestay-form','homestay-status','ai-description' => 'Homestays','availability-calendar','blocked-date-form' => 'Availability','customers','customer-detail','customer-form' => 'Customer management','promotions','promotion-form' => 'Discounts & promotions','pricing-rules','pricing-rule-form' => 'Pricing rules','payments-admin','payment-detail','refund-payment' => 'Payments','reviews-admin' => 'Reviews',default => 'Workspace'};
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= esc($page === 'home' ? 'StayEase — Extraordinary stays' : ucfirst(str_replace('-', ' ', $page)) . ' — StayEase') ?></title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/style.css?v=20261210-promo-calendar-contrast"><link rel="stylesheet" href="assets/modules.css?v=20261210-promo-calendar-contrast"></head><body class="<?= $isStaffWorkspace ? 'staff-layout' : '' ?>">
<?php if ($isStaffWorkspace) : ?>
<aside class="staff-sidebar"><div class="staff-sidebar-head"><a class="staff-brand" href="?page=customers"><img src="assets/stayease-logo-transparent.png" alt="StayEase"></a><button type="button" class="staff-sidebar-toggle" data-staff-sidebar-toggle aria-label="Collapse management menu" aria-expanded="true" title="Collapse management menu">‹</button></div><span class="staff-nav-label">MANAGEMENT</span><nav><?php foreach ([['customers', 'Customer management', '♙'], ['homestays-admin', 'Homestay management', '⌖'], ['booking-history', 'Bookings & availabilities', '▦'], ['promotions', 'Discounts & promotions', '☆'], ['pricing-rules', 'Pricing rules', '◇'], ['payments-admin', 'Payments', '▤'], ['reviews-admin', 'Reviews', '☷']] as [$route,$label,$icon]) :
    $navPages = match ($route) {
        'customers' => ['customers', 'customer-detail', 'customer-form'],'homestays-admin' => ['homestays-admin', 'homestay-form', 'homestay-status', 'ai-description'],'booking-history' => ['booking-history', 'booking-detail', 'availability-calendar', 'blocked-date-form'],'promotions' => ['promotions', 'promotion-form'],'pricing-rules' => ['pricing-rules', 'pricing-rule-form'],'payments-admin' => ['payments-admin', 'payment-detail', 'refund-payment'],default => [$route]};?><a title="<?= esc($label)?>" aria-label="<?= esc($label)?>" class="<?= in_array($page, $navPages, true) ? 'active' : ''?>" href="?page=<?= $route?>"><span><?= $icon?></span><b><?= $label?></b></a><?php endforeach;?></nav><div class="staff-sidebar-bottom"><div class="staff-user-mini"><span><?= esc(strtoupper(substr(current_user()['full_name'], 0, 1)))?></span><div><b><?= esc(current_user()['full_name'])?></b><small>Staff</small></div></div><a href="?">↗ &nbsp; <b>View public site</b></a></div></aside>
<header class="staff-topbar"><div><small>Good <?= date('G') < 12 ? 'morning' : (date('G') < 18 ? 'afternoon' : 'evening')?>, <?= esc(explode(' ', current_user()['full_name'])[0])?></small><h1><?= esc($staffTitle)?></h1></div><div class="staff-topbar-actions"><span class="staff-avatar" aria-hidden="true"><?= esc(strtoupper(substr(preg_replace('/\s+/', '', current_user()['full_name']), 0, 2)))?></span><form method="post" onsubmit="return confirm('Are you sure you want to sign out?')"><input type="hidden" name="action" value="logout"><button class="staff-signout" type="submit">Sign out</button></form></div></header>
<?php else : ?>
<header class="site-header"><a class="brand" href="?" aria-label="StayEase home"><img class="brand-logo" src="assets/stayease-logo-transparent.png" alt="StayEase Homestay" width="96" height="76"></a><button class="menu-toggle" aria-label="Toggle navigation" aria-controls="main-nav" aria-expanded="false">☰</button><nav class="main-nav" id="main-nav"><a class="<?= $page === 'home' ? 'active' : '' ?>" href="?">Home</a><a class="<?= $page === 'stays' ? 'active' : '' ?>" href="?page=stays">Homestays</a><a href="?page=bookings">My Bookings</a><a href="?page=promotions-public">Promotions</a><a href="?page=reviews-public">Reviews</a></nav><div class="header-actions"><?php if (current_user() && current_user()['role'] === 'User') :
    ?><div class="account-menu"><button class="avatar-trigger" type="button" aria-label="Open account menu" aria-expanded="false" data-account-toggle><?= esc(strtoupper(substr(preg_replace('/\s+/', '', current_user()['full_name']), 0, 2)))?></button><div class="account-popover" data-account-popover><strong><?= esc(current_user()['full_name'])?></strong><small><?= esc(current_user()['email'])?></small><a href="?page=profile">Profile <span>›</span></a><a href="?page=payments-customer">Payments <span>›</span></a><a href="?page=receipts-customer">Receipts <span>›</span></a><a href="?page=reviews-customer">My reviews <span>›</span></a><form method="post" onsubmit="return confirm('Are you sure you want to sign out?')"><input type="hidden" name="action" value="logout"><button type="submit">Sign out <span>›</span></button></form></div></div><?php elseif (current_user() && current_user()['role'] === 'Staff') :
        ?><a class="staff-return-link" href="?page=customers">← Return to staff workspace</a><?php else :
            ?><a class="sign-in" href="?page=login">Sign in</a><a class="button button-dark button-small" href="?page=register">Join StayEase</a><?php endif; ?></div></header>
<?php endif; ?>
<?php if ($page !== 'home') :
    ?><div class="page-backbar"><button type="button" data-page-back data-fallback="<?= esc($backFallback)?>">← Back</button></div><?php endif; ?>
<?php if ($flash) :
        ?><div class="toast <?= esc($flash[1]) ?>"><?= esc($flash[0]) ?></div><?php endif; ?>
<?php if ($page === 'home') :
            $heroStay = null;
            foreach ($all as $candidate) {
                if ((int) $candidate['homestay_id'] === 3 && ($candidate['status'] ?? 'Active') === 'Active') {
                    $heroStay = $candidate;
                    break;
                }}if (! $heroStay) {
                    foreach ($all as $candidate) {
                        if (($candidate['status'] ?? 'Active') === 'Active') {
                            $heroStay = $candidate;
                            break;
                        }}}$heroImage = $heroStay['image'] ?? 'assets/homestay-placeholder.svg'; ?>
<main><section class="hero" style="background-image:url(&quot;<?= esc($heroImage)?>&quot;)"><div class="hero-shade"></div><div class="hero-content"><span class="eyebrow light">CURATED STAYS ACROSS MALAYSIA</span><h1>Luxury stays,<br><em>reimagined.</em></h1><p>Discover soulful villas, secluded retreats and extraordinary spaces, chosen for the way they make you feel.</p><a class="button button-cream" href="?page=stays">Explore stays <span>↗</span></a><div class="hero-feature-label"><span>FEATURED HOMESTAY</span><b><?= esc($heroStay['name'] ?? 'StayEase Homestay')?></b></div></div><div class="hero-caption">A slower kind of getaway <span>·</span> <?= esc($heroStay ? ($heroStay['city'] . ', ' . stay_state_for_home($heroStay)) : 'Malaysia')?></div></section>
<?php require __DIR__ . '/home-search.php'; ?>
<section class="section featured reveal"><div class="section-top"><div><span class="eyebrow">THE STAYEASE COLLECTION</span><h2>Featured homestays</h2></div><a class="arrow-link" href="?page=stays">Explore all stays <span>↗</span></a></div><div class="stay-grid"><?php $featuredIds = [13, 25, 26, 28, 1, 2, 3, 27, 29, 30, 31, 32];
            $featuredHomes = [];
            foreach ($featuredIds as $featuredId) {
                foreach ($all as $home) {
                    if ((int) $home['homestay_id'] === $featuredId) {
                        $featuredHomes[] = $home;
                        break;
                    }}if (count($featuredHomes) >= 4)
                        break;
            }if (count($featuredHomes) < 4) {
                foreach ($all as $home) {
                    if (! in_array((int) $home['homestay_id'], array_column($featuredHomes, 'homestay_id'), true))
                        $featuredHomes[] = $home;
                    if (count($featuredHomes) >= 4)
                        break;
                }}foreach ($featuredHomes as $s)
                    echo stay_card($s); ?></div></section>
 <section class="offer-banner reveal" id="offers"><div class="offer-photo"></div><div class="offer-copy"><span class="eyebrow light">LIMITED TIME ESCAPE</span><h2>Stay longer.<br><em>Feel more.</em></h2><p>Enjoy a little more time away. Find considered offers on your next Malaysian escape.</p><a class="button button-cream" href="?page=promotions-public">Discover our offers <span>↗</span></a></div><div class="offer-code"><span>EXPLORE THIS WEEK</span><b>GOOD DAYS<br>START HERE</b><small>Thoughtful stays, just around the corner.</small></div></section>
 <section class="section edit-section reveal"><div class="section-top"><div><span class="eyebrow">THE STAYEASE EDIT</span><h2>Places to remember</h2></div><div class="edit-controls"><button type="button" aria-label="Previous stays" data-direction="previous">←</button><button type="button" aria-label="Next stays" data-direction="next">→</button></div></div><div class="edit-grid" role="region" aria-label="Featured stays carousel"><?php $editorialIds = [22, 19, 21];
            $editorialHomes = array_values(array_filter($all, static fn($home) => in_array((int) $home['homestay_id'], $editorialIds, true)));
            if (! $editorialHomes)
                $editorialHomes = array_slice($all, 3, 3);foreach ($editorialHomes as $s) :
                ?><a class="edit-tile" href="?page=stay&id=<?= (int) $s['homestay_id'] ?>" style="background-image:url('<?= esc($s['image']) ?>')"><span><?= esc(strtoupper($s['city'] . ', ' . $s['state'])) ?></span><b><?= esc($s['name']) ?></b><small>From <?= money($s['base_price']) ?> / night</small></a><?php endforeach; ?></div></section>
 <?php $homeReviews = [];
            if ($pdo) {
                try {
                    $homeReviews = $pdo->query("SELECT r.rating,r.comment,r.created_at,r.is_demo,u.full_name,h.name homestay FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE r.status='Visible' AND r.is_demo=0 AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURDATE())) ORDER BY r.created_at DESC LIMIT 3")->fetchAll();
                } catch (Throwable $e) {
                    $homeReviews = [];}} ?><section class="quote-section reveal home-reviews-section" id="reviews"><div class="section-top"><div><span class="eyebrow">GUEST STORIES</span><h2>Kind words from recent stays</h2></div><a class="arrow-link" href="?page=reviews-public">Explore guest reviews <span>↗</span></a></div><?php if ($homeReviews) :
                        ?><div class="home-review-grid"><?php foreach ($homeReviews as $homeReview) :
                            ?><article class="home-review-card"><div class="home-review-stars" aria-label="<?= (int) $homeReview['rating'] ?> out of 5 stars"><?= str_repeat('★', (int) $homeReview['rating'])?><span><?= number_format((float) $homeReview['rating'], 1)?></span></div><?php if ((int) $homeReview['is_demo'] === 1) :
                                ?><?php endif;?><?php if (trim((string) $homeReview['comment']) !== '') : ?><blockquote>“<?= esc($homeReview['comment'])?>”</blockquote><?php endif;?><p><?= esc($homeReview['full_name'])?> · <?= esc($homeReview['homestay'])?></p></article><?php endforeach;?></div><?php else :
                                    ?><div class="home-review-empty"><div class="quote-mark">✦</div><blockquote>Find a place that gives your next getaway room to feel like your own.</blockquote><p class="home-review-attribution">Guest stories will appear here after verified stays.</p></div><?php endif;?></section><section class="end-cta reveal"><span class="eyebrow light">YOUR NEXT STORY AWAITS</span><h2>Go somewhere<br><em>unforgettable.</em></h2><a class="button button-cream" href="?page=stays">Find your stay <span>↗</span></a></section></main>
<?php elseif ($page === 'stays') :
    require __DIR__ . '/stays-page.php'; ?>
<?php elseif ($page === 'stay' && $stay) :
        require __DIR__ . '/stay-detail.php'; ?>
<?php elseif (in_array($page, ['login', 'register', 'forgot-password'], true)) :
            $loginEmailValue = $page === 'login' ? (string) ($_SESSION['login_email'] ?? '') : '';
            unset($_SESSION['login_email']);
            ?><main class="auth-page"><div class="auth-image"></div><div class="auth-panel"><span class="eyebrow">WELCOME TO STAYEASE</span>
<?php if ($page === 'forgot-password') :
    ?><h1>Reset your password.</h1><p>Enter your customer account email and choose a new password.</p><form method="post" class="auth-form"><input type="hidden" name="action" value="forgot_password"><label>Email address<input type="email" name="email" autocomplete="email" required></label><label>New password<input type="password" name="password" minlength="8" autocomplete="new-password" data-password-toggle required></label><label>Confirm new password<input type="password" name="confirm_password" minlength="8" autocomplete="new-password" data-password-toggle required></label><button class="button button-amber full">Update password</button></form><div class="auth-switch"><a href="?page=login">Return to sign in</a></div>
<?php else :
    ?><h1><?= $page === 'login' ? 'Welcome back.' : 'Find your somewhere.' ?></h1><p><?= $page === 'login' ? 'Sign in to pick up where you left off.' : 'Create an account and start planning your next escape.' ?></p><form method="post" class="auth-form"><input type="hidden" name="action" value="<?= $page ?>"><?php if (! empty($_GET['next'])) :
        ?><input type="hidden" name="next" value="<?= esc((string) $_GET['next'])?>"><?php endif;?><?php if ($page === 'register') :
            ?><label>Full name<input name="full_name" autocomplete="name" required></label><?php endif; ?><label>Email address<input type="email" name="email" autocomplete="email" required></label><?php if ($page === 'register') :
                ?><label>Phone number<input type="tel" name="phone" autocomplete="tel" placeholder="+6012-3456789" pattern="\+60\s?1\d\s?-\s?\d{7,8}" title="Use +6012-3456789 format" required><small>Format: +60, mobile prefix, hyphen, then 7–8 digits. Example: +6012-3456789.</small></label><?php endif; ?><label>Password<input type="password" name="password" autocomplete="<?= $page === 'login' ? 'current-password' : 'new-password' ?>" minlength="8" data-password-toggle required></label><?php if ($page === 'register') :
                    ?><label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" minlength="8" data-password-toggle required></label><?php endif; ?><button class="button button-amber full"><?= $page === 'login' ? 'Sign in' : 'Create account' ?></button></form><?php if ($page === 'login') :
                        ?><a class="auth-forgot" href="?page=forgot-password">Forgot password?</a><?php endif;?><div class="auth-switch"><?= $page === 'login' ? "New to StayEase?" : "Already have an account?" ?> <a href="?page=<?= $page === 'login' ? 'register' : 'login' ?><?= ! empty($_GET['next']) ? '&next=' . rawurlencode((string) $_GET['next']) : ''?>"><?= $page === 'login' ? 'Join us' : 'Sign in' ?></a></div><?php endif;?></div></main>
<?php elseif ($page === 'admin') :
    if (current_user()['role'] !== 'Staff') {
        http_response_code(403);?><main class="page-shell"><div class="empty-state"><h2>Staff access only</h2></div></main><?php } else {
            ?><main class="admin-shell"><aside class="admin-sidebar"><a class="brand" href="?"><img class="brand-logo" src="assets/stayease-logo-transparent.png" alt="StayEase Homestay" width="96" height="76"></a><nav><a class="selected" href="?page=admin">▦ &nbsp; Booking History</a><a href="?page=homestays-admin">⌂ &nbsp; Homestays</a><a href="?page=customers">♙ &nbsp; Customers</a><a href="?page=promotions">◷ &nbsp; Promotions</a></nav><a class="public-switch" href="?">↗ &nbsp; Public site</a></aside><section class="admin-content"><div class="admin-top"><div><span class="eyebrow">STAYEASE OPERATIONS</span><h1>Booking History</h1><p>Review every reservation and its latest status.</p></div><span class="admin-user"><?= esc(current_user()['full_name']) ?> · Staff</span></div><div class="admin-stats"><div><span>Total bookings</span><b>—</b><small>Connected to live database</small></div><div><span>Unpaid bookings</span><b>—</b><small>Recorded immediately after payment</small></div><div><span>Drafts saved</span><b>—</b><small>Not date reservations</small></div></div><form class="filters admin-filters" method="get"><input type="hidden" name="page" value="admin"><input name="q" placeholder="Search customer or homestay"><select name="status"><option>All statuses</option><option>Pending</option><option>Confirmed</option><option>Checked-in</option><option>Checked-out</option><option>Cancelled</option></select><input type="date" name="from"><input type="date" name="to"><button class="button button-dark">Filter</button></form><div class="table-wrap"><table><thead><tr><th>BOOKING</th><th>CUSTOMER</th><th>HOMESTAY</th><th>DATES</th><th>GUESTS</th><th>TOTAL</th><th>STATUS</th><th>CREATED BY</th></tr></thead><tbody><?php if ($pdo) {
                try {
                    $q = $pdo->query("SELECT b.*,u.full_name customer,h.name homestay FROM bookings b JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id ORDER BY b.created_at DESC LIMIT 50");foreach ($q as $b) :
                        ?><tr><td>#<?= (int) $b['booking_id'] ?></td><td><?= esc($b['customer']) ?></td><td><?= esc($b['homestay']) ?></td><td><?= esc(date('M j', strtotime($b['check_in']))) ?> – <?= esc(date('M j, Y', strtotime($b['check_out']))) ?></td><td><?= (int) $b['guests'] ?></td><td><?= money($b['total_price']) ?></td><td><span class="status-chip"><?= esc($b['status']) ?></span></td><td><?= esc($b['booking_source'] === 'Online' ? 'Customer' : 'Staff') ?></td></tr><?php endforeach;
                } catch (Throwable $e) {
                        }
            } ?></tbody></table></div><p class="admin-note">Booking status changes, calendar controls and blocked-date management can be connected next to this history view.</p></section></main><?php } ?>
<?php elseif (in_array($page, ['prototype', 'bookings', 'profile', 'customers', 'customer-detail', 'homestays-admin', 'homestay-form', 'ai-description', 'booking-flow', 'booking-history', 'booking-detail', 'availability-calendar', 'blocked-date-form', 'promotions', 'pricing-rules', 'pricing-rule-form', 'promotions-public', 'promotion-form', 'payments-customer', 'receipts-customer', 'invoices-customer', 'payments-admin', 'payment-detail', 'refund-payment', 'receipt', 'invoice', 'payment-success', 'reviews-public', 'reviews-customer', 'reviews-admin', 'review-form', 'customer-form', 'homestay-status', 'my-booking'], true)) :
                            if (in_array($page, ['customers', 'customer-detail', 'customer-form'], true)) {
                                require __DIR__ . '/customer-management.php';
                            } elseif (in_array($page, ['bookings', 'profile', 'ai-description', 'homestays-admin', 'homestay-form', 'homestay-status', 'booking-flow', 'booking-history', 'booking-detail', 'availability-calendar', 'blocked-date-form', 'my-booking', 'promotions', 'pricing-rules', 'pricing-rule-form', 'promotions-public', 'promotion-form', 'payments-customer', 'receipts-customer', 'invoices-customer', 'payments-admin', 'payment-detail', 'refund-payment', 'receipt', 'invoice', 'payment-success', 'reviews-public', 'reviews-customer', 'reviews-admin', 'review-form'], true)) {
                                require __DIR__ . '/live-modules.php';
                            } else {
                                require __DIR__ . '/screens.php';} else :
                                    ?><main class="page-shell"><div class="empty-state"><h2>This page is taking a little break.</h2><a href="?">Return home</a></div><?php endif; ?>
<footer class="site-footer"><div class="footer-brand"><a class="brand" href="?"><img class="brand-logo" src="assets/stayease-logo-transparent.png" alt="StayEase Homestay" width="96" height="76"></a><p>Thoughtful places.<br>Unforgettable stays.</p></div><div><b>EXPLORE</b><a href="?page=stays">Homestays</a><a href="?page=promotions-public">Offers</a><a href="?page=stays">Featured stays</a></div><div><b>SUPPORT</b><a href="?page=reviews-public">Guest stories</a><details class="footer-contact"><summary>Contact us</summary><div class="footer-contact-popover" role="group" aria-label="StayEase contact details"><b>StayEase contact</b><p>Email: hello@stayease.my</p><p>Facebook: StayEase Facebook</p><p>Instagram: @stayease_ig</p><p>Xiaohongshu: StayEase xhs</p><p>WhatsApp: +6018 - 8888 888</p><small>Please contact us if you need any assistance.</small></div></details><a href="?page=bookings">My bookings</a></div><div class="newsletter"><b>STAY IN THE KNOW</b><p>Private escapes, new openings and considered offers.</p><form onsubmit="event.preventDefault();this.innerHTML='<span>Thanks for staying in touch.</span>'"><input type="email" placeholder="Your email address" required><button aria-label="Subscribe">→</button></form></div><div class="footer-bottom">© 2026 StayEase Malaysia <span>StayEase school project · Payment is simulated; no money is transferred.</span></div></footer><script src="assets/app.js?v=20261210-status-filters"></script></body></html>
<?php
                                    // 功能：建立一张房源卡片。输入：房源、草稿、日期和人数。输出：卡片 HTML。
                                    // Purpose: Build one listing card. Input: listing, draft, dates and guest count. Output: card HTML.
                                    function stay_card(array $s, int $draftId = 0, string $checkIn = '', string $checkOut = '', int $guests = 0): string {
                                        $id = (int) $s['homestay_id'];
                                        $img = esc($s['image']);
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
                                        return '<article class="stay-card"><div class="stay-image"><img src="' . $img . '" onerror="this.onerror=null;this.src=\'assets/homestay-placeholder.svg\'" alt="' . $name . ' photo"><a class="stay-image-link" href="' . $detailUrl . '" aria-label="View ' . $name . '"></a><span class="card-label">STAYEASE PICK</span></div><div class="stay-card-body"><div class="stay-card-meta"><span>' . $place . '</span><b>' . $rating . '</b></div><a href="' . $detailUrl . '"><h3>' . $name . '</h3></a><div class="stay-card-bottom"><span>' . $price . ' <small>/ night</small></span><a href="' . $detailUrl . '">' . ($draftId ? 'Choose this homestay ↗' : 'View stay ↗') . '</a></div></div></article>';
                                    }
?>
