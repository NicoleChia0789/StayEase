<?php
// 连接数据库的主要模块页面。 / Main database-backed screens for customers and staff.
// 路由与数据库连接由 index.php 准备。 / index.php prepares the route and database connection.
global $page, $pdo;
$staffPages = ['homestays-admin', 'homestay-form', 'homestay-status', 'ai-description', 'booking-history', 'booking-detail', 'availability-calendar', 'blocked-date-form', 'promotions', 'promotion-form', 'pricing-rules', 'pricing-rule-form', 'payments-admin', 'refund-payment', 'reviews-admin'];
$loginPages = ['bookings', 'profile', 'booking-flow', 'my-booking', 'payments-customer', 'payment-success', 'receipts-customer', 'invoices-customer', 'payment-detail', 'receipt', 'invoice', 'reviews-customer', 'review-form'];
if (in_array($page, $staffPages, true) && (! current_user() || current_user()['role'] !== 'Staff')) {
    http_response_code(403);
    ?><main class="module-page"><div class="empty-state"><h2>Staff access only</h2><a class="button button-dark" href="?page=login">Sign in</a></div></main><?php return;
}
if (in_array($page, $loginPages, true))
    require_login();
if ($page === 'invoices-customer')
    go('?page=receipts-customer');
if ($page === 'invoice')
    go('?page=receipt&id=' . (int) ($_GET['id'] ?? 0));
if ($page === 'profile' && current_user()['role'] !== 'User') {
    http_response_code(403);
    ?><main class="module-page"><div class="empty-state"><h2>Customer profile only</h2><a class="button button-dark" href="?page=customers">Return to staff workspace</a></div></main><?php return;
}
if ($page === 'bookings' && current_user()['role'] !== 'User') {
    ?><main class="module-page"><div class="empty-state"><h2>Sign in with your customer account</h2><p>Your staff account does not have customer booking history.</p><a class="button button-dark" href="?page=customers">Return to staff workspace</a></div></main><?php return;
}
if ($page === 'receipts-customer' && current_user()['role'] !== 'User') {
    http_response_code(403);
    ?><main class="module-page"><div class="empty-state"><h2>Customer receipts only</h2><a class="button button-dark" href="?page=customers">Return to staff workspace</a></div></main><?php return;
}
$homestays = [];
$customers = [];
$promos = [];
$homestayFilterOptions = [];
$paymentCustomers = [];
if ($pdo) {
    // Load lists only for the pages that show them.
    // 只为会使用这些资料的页面读取清单。
    $bookingCalendar = $page === 'booking-flow'
        && (($_GET['step'] ?? '') !== 'review' || current_user()['role'] === 'Staff');
    if ($bookingCalendar || in_array($page, ['homestays-admin', 'ai-description', 'availability-calendar', 'blocked-date-form', 'pricing-rule-form'], true)) {
        $homestays = stayease_timed_query($pdo, "SELECT h.*,
            (SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image,
            COALESCE(review_stats.rating,0) rating,COALESCE(review_stats.review_count,0) review_count
            FROM homestays h
            LEFT JOIN (
                SELECT b.homestay_id,AVG(r.rating) rating,COUNT(*) review_count
                FROM reviews r
                JOIN bookings b ON b.booking_id=r.booking_id
                WHERE r.status='Visible' AND r.is_demo=FALSE
                  AND r.comment NOT LIKE 'Rude comment removed by staff%'
                  AND r.comment NOT LIKE 'Great location in the heart of George Town%'
                  AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')
                  AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURRENT_DATE))
                GROUP BY b.homestay_id
            ) review_stats ON review_stats.homestay_id=h.homestay_id
            WHERE h.name NOT LIKE 'Sample property %'
              AND h.name NOT IN ('The Tides Langkawi','Sawah Padi Cottage','Kasih Heritage Loft','Bukit Hijau Hillside House','Sora Glasshouse','Awan Rainforest House','Gua Villa Ipoh','Sekinchan Paddy Cabin','Riverside Melaka Townhouse','Desaru Beach House','Kinabalu Seaview Suite','Semporna Island Cabin')
            ORDER BY CASE WHEN h.status='Active' THEN 1 ELSE 0 END DESC,h.name")->fetchAll();
    }
    if ($bookingCalendar && current_user()['role'] === 'Staff') {
        $customers = stayease_timed_query($pdo, "SELECT user_id,full_name,email FROM users WHERE role='User' AND status='Active' ORDER BY full_name")->fetchAll();
    }
    if (in_array($page, ['booking-history', 'payments-admin'], true)) {
        $paymentCustomers = stayease_timed_query($pdo, "SELECT user_id,full_name,email FROM users WHERE role='User' ORDER BY full_name")->fetchAll();
    }
    if (in_array($page, ['booking-history', 'pricing-rules', 'reviews-admin'], true)) {
        $homestayFilterOptions = stayease_timed_query($pdo, "SELECT homestay_id,name FROM homestays WHERE name NOT LIKE 'Sample property %' ORDER BY name")->fetchAll();
    }
    if (in_array($page, ['promotions', 'promotions-public'], true)) {
        $promos = stayease_timed_query($pdo, 'SELECT p.*,(SELECT COUNT(*) FROM bookings b WHERE b.promo_id=p.promo_id AND b.status<>\'Cancelled\') used FROM promo_codes p WHERE p.deleted_at IS NULL ORDER BY p.created_at DESC')->fetchAll();
    }
}
$id = (int) ($_GET['id'] ?? 0);
$liveBooking = null;
$livePayment = null;
$livePromo = null;
$liveHomestay = null;
$liveRule = null;
$paymentSuccess = null;
if ($pdo && $id && $page === 'payment-success') {
    $q = $pdo->prepare("SELECT p.payment_id,p.amount,p.reference_no,p.payment_method,p.paid_at,b.booking_id,b.user_id,b.status booking_status,h.name homestay FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE p.payment_id=? AND (b.user_id=? OR ?=1) AND (p.remarks IS NULL OR p.remarks NOT LIKE 'Demo assignment fixture%')");
    $q->execute([$id, current_user()['user_id'], (int) (current_user()['role'] === 'Staff')]);
    $paymentSuccess = $q->fetch() ?: null;
}
if ($pdo && $id) {
    if (in_array($page, ['booking-detail', 'my-booking'], true)) {
        $q = $pdo->prepare("SELECT b.*,u.full_name customer,u.email,u.phone customer_phone,h.name homestay,h.city,h.state,h.address,h.check_in_time,h.check_out_time,(SELECT image_path FROM homestay_images hi WHERE hi.homestay_id=h.homestay_id ORDER BY hi.is_cover DESC,hi.sort_order LIMIT 1) homestay_image,p.code promo,(SELECT COALESCE(SUM(pay.amount-pay.refund_amount),0) FROM payments pay WHERE pay.booking_id=b.booking_id AND pay.status IN ('Paid','Partially Refunded')) paid_total,(SELECT COUNT(*) FROM payments pay2 WHERE pay2.booking_id=b.booking_id AND pay2.status IN ('Paid','Partially Refunded','Refunded')) completed_payment_count,(SELECT MAX(pay3.payment_id) FROM payments pay3 WHERE pay3.booking_id=b.booking_id AND pay3.status IN ('Paid','Partially Refunded','Refunded')) latest_payment_id,(SELECT COUNT(*) FROM payments pay4 WHERE pay4.booking_id=b.booking_id AND pay4.status='Pending') pending_payment_count,(SELECT MAX(pay5.payment_id) FROM payments pay5 WHERE pay5.booking_id=b.booking_id AND pay5.status='Pending') latest_pending_payment_id,(SELECT COUNT(*) FROM payments pay6 WHERE pay6.booking_id=b.booking_id AND pay6.status='Void') void_payment_count FROM bookings b JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id LEFT JOIN promo_codes p ON p.promo_id=b.promo_id WHERE b.booking_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
        $q->execute([$id]);
        $liveBooking = $q->fetch() ?: null;
        if ($liveBooking && $page === 'my-booking' && current_user()['role'] !== 'Staff' && (int) $liveBooking['user_id'] !== (int) current_user()['user_id'])
            $liveBooking = null;
        if ($liveBooking) {
            $refundQuery = $pdo->prepare('SELECT status,requested_amount,decision_reason FROM booking_refund_requests WHERE booking_id=?');
            $refundQuery->execute([$id]);
            $liveBooking['refund_request'] = $refundQuery->fetch() ?: null;
        }
    }if (in_array($page, ['payment-detail', 'refund-payment', 'receipt', 'invoice'], true)) {
            $q = $pdo->prepare("SELECT p.*,b.user_id,b.status booking_status,b.cancel_reason booking_cancel_reason,b.total_price,(SELECT COALESCE(SUM(paid.amount-paid.refund_amount),0) FROM payments paid WHERE paid.booking_id=b.booking_id AND paid.status IN ('Paid','Partially Refunded')) booking_paid_total,b.room_total,b.rule_discount,b.promo_discount,b.booking_id,b.check_in,b.check_out,b.guests,u.full_name customer,u.email,u.phone customer_phone,h.name homestay,(SELECT image_path FROM homestay_images hi WHERE hi.homestay_id=h.homestay_id ORDER BY hi.is_cover DESC,hi.sort_order LIMIT 1) homestay_image,h.address,h.check_in_time,h.check_out_time FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE p.payment_id=? AND (b.user_id=? OR ?=1) AND (p.remarks IS NULL OR p.remarks NOT LIKE 'Demo assignment fixture%')");
            $q->execute([$id, current_user()['user_id'], (int) (current_user()['role'] === 'Staff')]);
            $livePayment = $q->fetch() ?: null;
            if ($livePayment) {
                if (($livePayment['remarks'] ?? '') === 'Awaiting customer payment selection.')
                    $livePayment['payment_method'] = 'Choose at checkout';
                $rq = $pdo->prepare('SELECT l.*,u.full_name staff_name FROM payment_refund_log l JOIN users u ON u.user_id=l.staff_id WHERE l.payment_id=? ORDER BY l.created_at,l.refund_id');
                $rq->execute([$id]);
                $refundHistory = $rq->fetchAll();
            }
        }if ($page === 'promotion-form') {
                $q = $pdo->prepare('SELECT * FROM promo_codes WHERE promo_id=? AND deleted_at IS NULL');
                $q->execute([$id]);
                $livePromo = $q->fetch() ?: null;
            }if (in_array($page, ['pricing-rules', 'pricing-rule-form'], true)) {
                $q = $pdo->prepare('SELECT * FROM pricing_rules WHERE rule_id=? AND deleted_at IS NULL');
                $q->execute([$id]);
                $liveRule = $q->fetch() ?: null;
            }if (in_array($page, ['homestay-form', 'homestay-status', 'ai-description'], true)) {
                $q = $pdo->prepare('SELECT h.*,(SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image FROM homestays h WHERE homestay_id=?');
                $q->execute([$id]);
                $liveHomestay = $q->fetch() ?: null;
            }
}
?>
<?php
$promotionErrors = $_SESSION['promotion_form_errors'] ?? [];
unset($_SESSION['promotion_form_errors']);
$promotionOld = $_SESSION['promotion_form_old'] ?? [];
unset($_SESSION['promotion_form_old']);
/*
 * 页面分区 / Page sections:
 * - 顾客：profile、bookings、payments、receipts、reviews。
 * - Customer: profile, bookings, payments, receipts and reviews.
 * - 员工：homestays、availability、bookings、promotions、pricing、payments、reviews。
 * - Staff: homestays, availability, bookings, promotions, pricing, payments and reviews.
 */
?>
<main class="module-page live-module<?= $page === 'booking-flow' ? ' booking-flow-page' : ''?>">
<?php
$pageModules = [
    ...array_fill_keys(['profile'], '01-user-management'),
    ...array_fill_keys(['homestays-admin', 'homestay-form', 'ai-description'], '02-homestay-management'),
    ...array_fill_keys(['bookings', 'booking-flow', 'booking-history', 'booking-detail', 'my-booking', 'availability-calendar', 'blocked-date-form'], '03-booking-availability'),
    ...array_fill_keys(['promotions', 'promotion-form', 'pricing-rules', 'pricing-rule-form', 'promotions-public'], '04-promotion-discount'),
    ...array_fill_keys(['payment-success', 'payments-customer', 'receipts-customer', 'payments-admin', 'payment-detail', 'refund-payment', 'receipt'], '05-payment-management'),
    ...array_fill_keys(['reviews-public', 'reviews-customer', 'review-form', 'reviews-admin'], '06-rating-reviews'),
];
if (isset($pageModules[$page])) {
    $modulePages = __DIR__ . '/modules/' . $pageModules[$page] . '/pages.php';
    require $modulePages;
}
?>
</main>
