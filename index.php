<?php
// 网站入口：处理登录、搜索和页面跳转。 / Main entry: handles login, search, and page routing.
declare(strict_types=1);
session_start();
require_once __DIR__ . '/shared/bootstrap.php';

// 接收表单请求并交给对应的功能处理器。
// Send submitted forms to the matching action handler.
$page = $_GET['page'] ?? 'home';
// 纯显示页面可以直接渲染；提交表单时仍连接数据库。
// Render display-only pages without connecting; form submissions still use the database.
$needsDatabase = $_SERVER['REQUEST_METHOD'] !== 'GET'
    || isset($_GET['ai_photo_preview'])
    || ! in_array($page, ['login', 'register', 'forgot-password', 'prototype', 'logout'], true);
$pdo = $needsDatabase ? db() : null;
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
    }
    if (in_array($action, ['register', 'forgot_password', 'reset_customer_password', 'create_customer', 'update_customer', 'toggle_customer_status'], true)) {
        require __DIR__ . '/modules/01-user-management/account-actions.php';
    }
    // 清除登录资料并返回首页。 / Clear the signed-in session and return home.
    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        go('?');
    }
    if (in_array($action, ['save_draft', 'delete_draft'], true)) {
        require __DIR__ . '/modules/03-booking-availability/draft-actions.php';
    }
}

// 页面路由、搜索条件和目前选中的房源。
// Set the page route, search filters and the selected homestay.
$all = in_array($page, ['home', 'stays', 'stay'], true) ? stays() : [];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
if ($page === 'receipt-pdf') {
    require_login();
    require __DIR__ . '/modules/05-payment-management/receipt-pdf.php';}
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
$facilityOptions = $page === 'stays' ? stay_facility_options($pdo) : [];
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
if ($page === 'stays' && $pdo && $baseFiltered
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkIn)
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkOut)
    && $checkIn >= date('Y-m-d') && $checkOut > $checkIn) {
    // Get all conflicting homestay IDs in one query instead of querying for each result.
    // 一次读取所有有日期冲突的房源编号，避免逐间查询。
    $q = $pdo->prepare(<<<'SQL'
        SELECT homestay_id
        FROM bookings
        WHERE (
            status IN ('Confirmed', 'Checked-in')
            OR (status='Pending' AND (created_by IS NOT NULL OR booking_source<>'Online'))
        )
          AND check_in < ? AND check_out > ?
        UNION
        SELECT homestay_id
        FROM blocked_dates
        WHERE status='Active'
          AND start_date < ? AND end_date >= ?
        SQL);
    $q->execute([$checkOut, $checkIn, $checkOut, $checkIn]);
    $unavailable = array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN), true);
    $baseFiltered = array_values(array_filter(
        $baseFiltered,
        static fn(array $stay): bool => !isset($unavailable[(int) $stay['homestay_id']])
    ));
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
$stay = $page === 'stay' && isset($_GET['id']) ? find_stay((int) $_GET['id']) : null;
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
        $p = $pdo->prepare("SELECT promo_id FROM promo_codes WHERE code=? AND status='Active' AND valid_from<=CURRENT_DATE AND valid_to>=CURRENT_DATE");
        $p->execute([$activeDraft['promo_code']]);
        if (! $p->fetch())
            $resumeWarnings[] = 'This promotion has expired or is no longer active. The estimate uses today’s base price.';}
}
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
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= esc($page === 'home' ? 'StayEase — Extraordinary stays' : ucfirst(str_replace('-', ' ', $page)) . ' — StayEase') ?></title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/style.css?v=20261211-mobile"><link rel="stylesheet" href="assets/modules.css?v=20261211-password-toggle"><link rel="stylesheet" href="assets/mobile.css?v=20261211-bookings-rating"></head><body class="<?= $isStaffWorkspace ? 'staff-layout' : '' ?>" data-refresh-on-restore="<?= in_array($page, ['bookings', 'my-booking', 'booking-history', 'booking-detail'], true) ? 'true' : 'false' ?>">
<?php if ($isStaffWorkspace) : ?>
<aside class="staff-sidebar"><div class="staff-sidebar-head"><a class="staff-brand" href="?page=customers"><img src="assets/stayease-logo-transparent.png" alt="StayEase"></a><button type="button" class="staff-sidebar-toggle" data-staff-sidebar-toggle aria-label="Collapse management menu" aria-expanded="true" title="Collapse management menu">‹</button></div><span class="staff-nav-label">MANAGEMENT</span><nav><?php foreach ([['customers', 'Customer management', '♙'], ['homestays-admin', 'Homestay management', '⌖'], ['booking-history', 'Bookings & availabilities', '▦'], ['promotions', 'Discounts & promotions', '☆'], ['pricing-rules', 'Pricing rules', '◇'], ['payments-admin', 'Payments', '▤'], ['reviews-admin', 'Reviews', '☷']] as [$route,$label,$icon]) :
    $navPages = match ($route) {
        'customers' => ['customers', 'customer-detail', 'customer-form'],'homestays-admin' => ['homestays-admin', 'homestay-form', 'homestay-status', 'ai-description'],'booking-history' => ['booking-history', 'booking-detail', 'availability-calendar', 'blocked-date-form'],'promotions' => ['promotions', 'promotion-form'],'pricing-rules' => ['pricing-rules', 'pricing-rule-form'],'payments-admin' => ['payments-admin', 'payment-detail', 'refund-payment'],default => [$route]};?><a title="<?= esc($label)?>" aria-label="<?= esc($label)?>" class="<?= in_array($page, $navPages, true) ? 'active' : ''?>" href="?page=<?= $route?>"><span><?= $icon?></span><b><?= $label?></b></a><?php endforeach;?></nav><div class="staff-sidebar-bottom"><div class="staff-user-mini"><span><?= esc(strtoupper(substr(current_user()['full_name'], 0, 1)))?></span><div><b><?= esc(current_user()['full_name'])?></b><small>Staff</small></div></div><a href="?">↗ &nbsp; <b>View public site</b></a></div></aside>
<header class="staff-topbar"><div><small>Good <?= date('G') < 12 ? 'morning' : (date('G') < 18 ? 'afternoon' : 'evening')?>, <?= esc(explode(' ', current_user()['full_name'])[0])?></small><h1><?= esc($staffTitle)?></h1></div><div class="staff-topbar-actions"><span class="staff-avatar" aria-hidden="true"><?= esc(strtoupper(substr(preg_replace('/\s+/', '', current_user()['full_name']), 0, 2)))?></span><form method="post" onsubmit="return confirm('Are you sure you want to sign out?')"><input type="hidden" name="action" value="logout"><button class="staff-signout" type="submit">Sign out</button></form></div></header>
<?php else : ?>
<?php require __DIR__ . '/shared/layout/header.php'; ?>
<?php endif; ?>
<?php if ($needsDatabase && ! $pdo) : ?>
    <div class="database-status-banner" role="status">
        <strong>Database unavailable.</strong>
        <span>Sample homestays may be shown. Bookings, payments and account changes require a database connection.</span>
    </div>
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
<main><section class="hero" style="background-image:url(&quot;<?= esc($heroImage)?>&quot;)"><div class="hero-shade"></div><div class="hero-content"><span class="eyebrow light">STAYEASE PICK</span><h1>Luxury stays,<br><em>reimagined.</em></h1><p>Discover soulful villas, secluded retreats and extraordinary spaces, chosen for the way they make you feel.</p><a class="button button-cream" href="?page=stays">Explore stays <span>↗</span></a><div class="hero-feature-label"><span>FEATURED HOMESTAY</span><b><?= esc($heroStay['name'] ?? 'StayEase Homestay')?></b></div></div><div class="hero-caption">A slower kind of getaway <span>·</span> <?= esc($heroStay ? ($heroStay['city'] . ', ' . stay_state_for_home($heroStay)) : 'Malaysia')?></div></section>
<?php require __DIR__ . '/modules/02-homestay-management/home-search.php'; ?>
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
                    $homeReviews = $pdo->query("SELECT r.rating,r.comment,r.created_at,r.is_demo,u.full_name,h.name homestay FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE r.status='Visible' AND r.is_demo=FALSE AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURRENT_DATE)) ORDER BY r.created_at DESC LIMIT 3")->fetchAll();
                } catch (Throwable $e) {
                    $homeReviews = [];}} ?><section class="quote-section reveal home-reviews-section" id="reviews"><div class="section-top"><div><span class="eyebrow">GUEST STORIES</span><h2>Kind words from recent stays</h2></div><a class="arrow-link" href="?page=reviews-public">Explore guest reviews <span>↗</span></a></div><?php if ($homeReviews) :
                        ?><div class="home-review-grid"><?php foreach ($homeReviews as $homeReview) :
                            ?><article class="home-review-card"><div class="home-review-stars" aria-label="<?= (int) $homeReview['rating'] ?> out of 5 stars"><?= str_repeat('★', (int) $homeReview['rating'])?><span><?= number_format((float) $homeReview['rating'], 1)?></span></div><?php if ((int) $homeReview['is_demo'] === 1) :
                                ?><?php endif;?><?php if (trim((string) $homeReview['comment']) !== '') : ?><blockquote>“<?= esc($homeReview['comment'])?>”</blockquote><?php endif;?><p><?= esc($homeReview['full_name'])?> · <?= esc($homeReview['homestay'])?></p></article><?php endforeach;?></div><?php else :
                                    ?><div class="home-review-empty"><div class="quote-mark">✦</div><blockquote>Find a place that gives your next getaway room to feel like your own.</blockquote><p class="home-review-attribution">Guest stories will appear here after verified stays.</p></div><?php endif;?></section><section class="end-cta reveal"><span class="eyebrow light">YOUR NEXT STORY AWAITS</span><h2>Go somewhere<br><em>unforgettable.</em></h2><a class="button button-cream" href="?page=stays">Find your stay <span>↗</span></a></section></main>
<?php elseif ($page === 'stays') :
    require __DIR__ . '/modules/02-homestay-management/stays-page.php'; ?>
<?php elseif ($page === 'stay' && $stay) :
        require __DIR__ . '/modules/02-homestay-management/stay-detail.php'; ?>
<?php elseif (in_array($page, ['login', 'register', 'forgot-password'], true)) :
            $loginEmailValue = $page === 'login' ? (string) ($_SESSION['login_email'] ?? '') : '';
            unset($_SESSION['login_email']);
            ?><main class="auth-page"><div class="auth-image"></div><div class="auth-panel"><span class="eyebrow">WELCOME TO STAYEASE</span>
<?php if ($page === 'forgot-password') :
    ?><h1>Reset your password.</h1><p>Enter your customer account email and choose a new password.</p><form method="post" class="auth-form"><input type="hidden" name="action" value="forgot_password"><label>Email address<input type="email" name="email" autocomplete="email" required></label><label>New password<input type="password" name="password" minlength="8" autocomplete="new-password" data-password-toggle required></label><label>Confirm new password<input type="password" name="confirm_password" minlength="8" autocomplete="new-password" data-password-toggle required></label><button class="button button-amber full">Update password</button></form><div class="auth-switch"><a href="?page=login">Return to sign in</a></div>
<?php else :
    ?><h1><?= $page === 'login' ? 'Welcome back.' : 'Find your somewhere.' ?></h1><p><?= $page === 'login' ? 'Sign in to pick up where you left off.' : 'Create an account and start planning your next escape.' ?></p><form method="post" class="auth-form"><input type="hidden" name="action" value="<?= $page ?>"><?php if (! empty($_GET['next'])) :
        ?><input type="hidden" name="next" value="<?= esc((string) $_GET['next'])?>"><?php endif;?><?php if ($page === 'register') :
            ?><label>Full name<input name="full_name" autocomplete="name" required></label><?php endif; ?><label>Email address<input type="email" name="email" value="<?= esc($loginEmailValue)?>" autocomplete="email" required></label><?php if ($page === 'register') :
                ?><label>Phone number<input type="tel" name="phone" autocomplete="tel" placeholder="+6012-3456789" pattern="\+60\s?1\d\s?-\s?\d{7,8}" title="Use +6012-3456789 format" required><small>Format: +60, mobile prefix, hyphen, then 7–8 digits. Example: +6012-3456789.</small></label><?php endif; ?><label>Password<input type="password" name="password" autocomplete="<?= $page === 'login' ? 'current-password' : 'new-password' ?>" minlength="8" data-password-toggle required></label><?php if ($page === 'register') :
                    ?><label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" minlength="8" data-password-toggle required></label><?php endif; ?><button class="button button-amber full"><?= $page === 'login' ? 'Sign in' : 'Create account' ?></button></form><?php if ($page === 'login') :
                        ?><a class="auth-forgot" href="?page=forgot-password">Forgot password?</a><?php endif;?><div class="auth-switch"><?= $page === 'login' ? "New to StayEase?" : "Already have an account?" ?> <a href="?page=<?= $page === 'login' ? 'register' : 'login' ?><?= ! empty($_GET['next']) ? '&next=' . rawurlencode((string) $_GET['next']) : ''?>"><?= $page === 'login' ? 'Join us' : 'Sign in' ?></a></div><?php endif;?></div></main>
<?php elseif ($page === 'admin') :
    if (current_user()['role'] !== 'Staff') {
        http_response_code(403);?><main class="page-shell"><div class="empty-state"><h2>Staff access only</h2></div></main><?php } else {
            ?><main class="admin-shell"><aside class="admin-sidebar"><a class="brand" href="?"><img class="brand-logo" src="assets/stayease-logo-transparent.png" alt="StayEase Homestay" width="96" height="76"></a><nav><a class="selected" href="?page=admin">▦ &nbsp; Booking History</a><a href="?page=homestays-admin">⌂ &nbsp; Homestays</a><a href="?page=customers">♙ &nbsp; Customers</a><a href="?page=promotions">◷ &nbsp; Promotions</a></nav><a class="public-switch" href="?">↗ &nbsp; Public site</a></aside><section class="admin-content"><div class="admin-top"><div><span class="eyebrow">STAYEASE OPERATIONS</span><h1>Booking History</h1><p>Review every reservation and its latest status.</p></div><span class="admin-user"><?= esc(current_user()['full_name']) ?> · Staff</span></div><div class="admin-stats"><div><span>Total bookings</span><b>—</b><small>Connected to live database</small></div><div><span>Unpaid bookings</span><b>—</b><small>Recorded immediately after payment</small></div><div><span>Drafts saved</span><b>—</b><small>Not date reservations</small></div></div><form class="filters admin-filters" method="get"><input type="hidden" name="page" value="admin"><input name="q" placeholder="Search customer or homestay" aria-label="Search bookings by customer or homestay"><select name="status"><option>All statuses</option><option>Pending</option><option>Confirmed</option><option>Checked-in</option><option>Checked-out</option><option>Cancelled</option></select><input type="date" name="from"><input type="date" name="to"><button class="button button-dark">Filter</button></form><div class="table-wrap"><table><thead><tr><th>BOOKING</th><th>CUSTOMER</th><th>HOMESTAY</th><th>DATES</th><th>GUESTS</th><th>TOTAL</th><th>STATUS</th><th>CREATED BY</th></tr></thead><tbody><?php if ($pdo) {
                try {
                    $q = $pdo->query("SELECT b.*,u.full_name customer,h.name homestay FROM bookings b JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id ORDER BY b.created_at DESC LIMIT 50");foreach ($q as $b) :
                        ?><tr><td>#<?= (int) $b['booking_id'] ?></td><td><?= esc($b['customer']) ?></td><td><?= esc($b['homestay']) ?></td><td><?= esc(date('M j', strtotime($b['check_in']))) ?> – <?= esc(date('M j, Y', strtotime($b['check_out']))) ?></td><td><?= (int) $b['guests'] ?></td><td><?= money($b['total_price']) ?></td><td><span class="status-chip"><?= esc($b['status']) ?></span></td><td><?= esc($b['booking_source'] === 'Online' ? 'Customer' : 'Staff') ?></td></tr><?php endforeach;
                } catch (Throwable $e) {
                        }
            } ?></tbody></table></div><p class="admin-note">Booking status changes, calendar controls and blocked-date management can be connected next to this history view.</p></section></main><?php } ?>
<?php elseif (in_array($page, ['prototype', 'bookings', 'profile', 'customers', 'customer-detail', 'homestays-admin', 'homestay-form', 'ai-description', 'booking-flow', 'booking-history', 'booking-detail', 'availability-calendar', 'blocked-date-form', 'promotions', 'pricing-rules', 'pricing-rule-form', 'promotions-public', 'promotion-form', 'payments-customer', 'receipts-customer', 'invoices-customer', 'payments-admin', 'payment-detail', 'refund-payment', 'receipt', 'invoice', 'payment-success', 'reviews-public', 'reviews-customer', 'reviews-admin', 'review-form', 'customer-form', 'homestay-status', 'my-booking'], true)) :
                            if (in_array($page, ['customers', 'customer-detail', 'customer-form'], true)) {
                                require __DIR__ . '/modules/01-user-management/customer-management.php';
                            } elseif (in_array($page, ['bookings', 'profile', 'ai-description', 'homestays-admin', 'homestay-form', 'homestay-status', 'booking-flow', 'booking-history', 'booking-detail', 'availability-calendar', 'blocked-date-form', 'my-booking', 'promotions', 'pricing-rules', 'pricing-rule-form', 'promotions-public', 'promotion-form', 'payments-customer', 'receipts-customer', 'invoices-customer', 'payments-admin', 'payment-detail', 'refund-payment', 'receipt', 'invoice', 'payment-success', 'reviews-public', 'reviews-customer', 'reviews-admin', 'review-form'], true)) {
                                require __DIR__ . '/live-modules.php';
                            } else {
                                require __DIR__ . '/screens.php';} else :
                                    ?><main class="page-shell"><div class="empty-state"><h2>This page is taking a little break.</h2><a href="?">Return home</a></div><?php endif; ?>
<?php require __DIR__ . '/shared/layout/footer.php'; ?><script src="assets/app.js?v=20261211-guest-validation-2"></script></body></html>
