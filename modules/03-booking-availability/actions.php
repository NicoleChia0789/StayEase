<?php
/*
 * Project: StayEase
 * Module: 03 - Booking and Availability
 * Assigned Student: Edalene Tay Xin Lei
 * File: actions.php
 * Purpose: Process this module’s current POST actions.
 * 中文说明：处理订单状态、取消、日历与日期封锁。
 * Included within handle_module_action() to preserve its scope.
 */

$calculateCancellationRefund = static function (array $booking, array $payments, ?string $homeCheckIn): array {
    $paidTotal = 0.0;
    $lastPaidAt = null;
    foreach ($payments as $payment) {
        if (! in_array($payment['status'], ['Paid', 'Partially Refunded', 'Refunded'], true))
            continue;
        $paidTotal += max(0, (float) $payment['amount'] - (float) $payment['refund_amount']);
        $lastPaidAt = $payment['paid_time'];
    }
    $refundAmount = 0.0;
    $refundStatus = 'No Refund Due';
    if ($paidTotal > 0) {
        $checkInTime = new DateTimeImmutable($booking['check_in'] . ' ' . ($homeCheckIn ?: '15:00:00'));
        $hoursUntilCheckIn = ($checkInTime->getTimestamp() - (new DateTimeImmutable('now'))->getTimestamp()) / 3600;
        $hoursSincePayment = $lastPaidAt ? ((new DateTimeImmutable('now'))->getTimestamp() - (new DateTimeImmutable($lastPaidAt))->getTimestamp()) / 3600 : INF;
        if ($hoursSincePayment >= 0 && $hoursSincePayment <= 24)
            $refundAmount = $paidTotal;
        elseif ($hoursUntilCheckIn >= 168)
            $refundAmount = $paidTotal;
        elseif ($hoursUntilCheckIn >= 72)
            $refundAmount = $paidTotal * 0.5;
        $refundAmount = round(min($paidTotal, $refundAmount), 2);
        $refundStatus = $refundAmount > 0 ? 'Pending Approval' : 'No Refund Due';
    }
    return [$paidTotal, $refundAmount, $refundStatus];
};

if ($action === 'create_booking') {
    $home = (int) ($_POST['homestay_id'] ?? 0);
    $in = $_POST['check_in'] ?? '';
    $out = $_POST['check_out'] ?? '';
    $guests = (int) ($_POST['guests'] ?? 1);
    $source = current_user()['role'] === 'Staff' ? ($_POST['booking_source'] ?? 'Online') : 'Online';
    if (! in_array($source, ['Online', 'Walk-in', 'Phone'], true))
        $source = 'Online';
    $q = $pdo->prepare("SELECT * FROM homestays WHERE homestay_id=? AND status='Active'");
    $q->execute([$home]);
    $stay = $q->fetch();
    $todayCheckInPassed = $stay
        && $in === date('Y-m-d')
        && date('H:i:s') >= (string) ($stay['check_in_time'] ?? '15:00:00');
    if (! $stay || ! $in || ! $out || $out <= $in || $in < date('Y-m-d') || $todayCheckInPassed || $guests < 1 || $guests > (int) $stay['capacity']) {
        flash('Choose an active homestay, valid future dates and a guest count within capacity.', 'error');
        go('?page=booking-flow&step=dates');}
    $nights = (int) ((strtotime($out) - strtotime($in)) / 86400);
    $q = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE homestay_id=? AND status IN ('Confirmed','Checked-in') AND check_in < ? AND check_out > ?");
    $q->execute([$home, $out, $in]);
    $q2 = $pdo->prepare("SELECT COUNT(*) FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?");
    $q2->execute([$home, $out, $in]);
    if ((int) $q->fetchColumn() + (int) $q2->fetchColumn() > 0) {
        flash('Those dates are not available. Choose another date range.', 'error');
        go('?page=booking-flow&step=dates');}
    $q = $pdo->prepare("SELECT * FROM pricing_rules WHERE status='Active' AND deleted_at IS NULL AND (homestay_id=? OR homestay_id IS NULL)");
    $q->execute([$home]);
    $rules = stayease_resolve_pricing_rules($q->fetchAll(), $home);
    $roomTotal = 0.0;
    $longDiscount = 0.0;
    for ($day = strtotime($in);$day < strtotime($out);$day = strtotime('+1 day', $day)) {
        $date = date('Y-m-d', $day);
        $night = (float) $stay['base_price'];
        foreach ($rules as $rule) {
            if ($rule['rule_type'] === 'Seasonal' && $rule['start_date'] <= $date && $rule['end_date'] >= $date)
                $night *= 1 + (float) $rule['adjust_percent'] / 100;
            if ($rule['rule_type'] === 'Weekend' && (int) date('N', $day) >= 6)
                $night *= 1 + (float) $rule['adjust_percent'] / 100;
        } $roomTotal += $night;}
    foreach ($rules as $rule)
        if ($rule['rule_type'] === 'Long Stay' && $nights >= (int) $rule['min_nights'])
        $longDiscount = max($longDiscount, $roomTotal * (float) $rule['adjust_percent'] / -100);
    $promoId = null;
    $promoDiscount = 0.0;
    $code = strtoupper(trim($_POST['promo_code'] ?? ''));
    $eligibleTotal = max(0, $roomTotal - $longDiscount);
    if ($code !== '') {
        // Lock this promotion before counting uses so two checkouts cannot take the final use together.
        // 先锁定优惠码再统计使用次数，避免两个结账同时抢到最后一次名额。
        $pdo->beginTransaction();
        $q = $pdo->prepare("SELECT p.* FROM promo_codes p WHERE p.code=? AND p.status='Active' AND p.valid_from<=CURRENT_DATE AND p.valid_to>=CURRENT_DATE FOR UPDATE");
        $q->execute([$code]);
        $promo = $q->fetch();
        $used = 0;
        if ($promo) {
            $usageQuery = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE promo_id=? AND status<>'Cancelled'");
            $usageQuery->execute([(int) $promo['promo_id']]);
            $used = (int) $usageQuery->fetchColumn();
        }
        if (! $promo || $used >= (int) $promo['usage_limit'] || $nights < (int) $promo['min_nights'] || $eligibleTotal < (float) $promo['min_amount']) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('That promo code is invalid, expired, exhausted or does not meet its minimum stay or spend.', 'error');
            $reviewBack = ['page' => 'booking-flow', 'step' => 'review', 'homestay_id' => (int) ($_POST['homestay_id'] ?? 0), 'check_in' => (string) ($_POST['check_in'] ?? ''), 'check_out' => (string) ($_POST['check_out'] ?? ''), 'guests' => (int) ($_POST['guests'] ?? 1), 'draft' => (int) ($_POST['draft_id'] ?? 0), 'promo_code' => $code];
            go('?' . http_build_query($reviewBack));
        }$promoId = (int) $promo['promo_id'];
        $promoDiscount = $promo['discount_type'] === 'Percent' ? $eligibleTotal * (float) $promo['discount_value'] / 100 : min($eligibleTotal, (float) $promo['discount_value']);}
    $total = max(0, $eligibleTotal - $promoDiscount);
    $userId = (int) current_user()['user_id'];
    if (current_user()['role'] === 'Staff') {
        $target = (int) ($_POST['customer_id'] ?? 0);
        $q = $pdo->prepare("SELECT user_id FROM users WHERE user_id=? AND role='User' AND status='Active'");
        $q->execute([$target]);
        if (! $q->fetchColumn()) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('Select an active customer account for this staff booking.', 'error');
            go('?page=booking-flow&step=dates');
        }$userId = $target;}
    $createdBy = current_user()['role'] === 'Staff' ? (int) current_user()['user_id'] : null;
    if (! $pdo->inTransaction()) {
        $pdo->beginTransaction();
    }
    $lock = $pdo->prepare('SELECT homestay_id FROM homestays WHERE homestay_id=? FOR UPDATE');
    $lock->execute([$home]);
    $q = $pdo->prepare("SELECT booking_id FROM bookings WHERE homestay_id=? AND status IN ('Confirmed','Checked-in') AND check_in < ? AND check_out > ? FOR UPDATE");
    $q->execute([$home, $out, $in]);
    if ($q->fetch()) {
        $pdo->rollBack();
        flash('Those dates were just booked. Choose another date range.', 'error');
        go('?page=booking-flow&step=dates');
    }$blockedCheck = $pdo->prepare("SELECT block_id FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ? FOR UPDATE");
    $blockedCheck->execute([$home, $out, $in]);
    if ($blockedCheck->fetch()) {
        $pdo->rollBack();
        flash('Those dates have just been blocked. Choose another date range.', 'error');
        go('?page=booking-flow&step=dates');}
    $q = $pdo->prepare('INSERT INTO bookings(user_id,homestay_id,promo_id,created_by,check_in,check_out,guests,room_total,rule_discount,promo_discount,total_price,special_requests,status,booking_source) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,\'Pending\',?)');
    $q->execute([$userId, $home, $promoId, $createdBy, $in, $out, $guests, $roomTotal, $longDiscount, $promoDiscount, $total, trim($_POST['special_requests'] ?? '') ?: null, $source]);
    $bookingId = (int) $pdo->lastInsertId();

    // 新订单先建立一笔待付款记录，顾客选付款方式后会把它作废并保存完成的付款。
    // Create a pending payment row now; checkout later voids it and records the completed payment.
    if ($total > 0) {
        $pendingPayment = $pdo->prepare("INSERT INTO payments(booking_id,amount,payment_type,payment_method,status,remarks) VALUES(?,?,'Full','Other','Pending','Awaiting customer payment selection.')");
        $pendingPayment->execute([$bookingId, $total]);
    }

    $pdo->commit();
    if (! empty($_POST['draft_id'])) {
        $q = $pdo->prepare('DELETE FROM booking_drafts WHERE draft_id=? AND user_id=?');
        $q->execute([(int) $_POST['draft_id'], $userId]);}
    flash('Booking created. These dates remain available until payment is recorded.');
    go(current_user()['role'] === 'Staff' ? '?page=booking-detail&id=' . $bookingId : '?page=payments-customer&booking_id=' . $bookingId . '#payment-booking-' . $bookingId);
}

if ($action === 'change_booking_status') {
    $id = (int) ($_POST['booking_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    if (! in_array($status, ['Pending', 'Confirmed', 'Checked-in', 'Checked-out'], true)) {
        flash('Choose a valid booking status.', 'error');
        go('?page=booking-history');
    }
    $detailUrl = '?page=booking-detail&id=' . $id;
    $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT b.status, b.homestay_id, b.check_in, b.check_out, b.total_price,
        (SELECT h.check_in_time FROM homestays h WHERE h.homestay_id=b.homestay_id) AS check_in_time,
        COALESCE((SELECT SUM(p.amount-p.refund_amount) FROM payments p
            WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded')),0) AS paid
        FROM bookings b WHERE b.booking_id=? FOR UPDATE");
    $q->execute([$id]);
    $booking = $q->fetch();
    if (! $booking) {
        $pdo->rollBack();
        flash('Booking not found.', 'error');
        go($detailUrl);
    }
    if ($booking['status'] === 'Cancelled') {
        $pdo->rollBack();
        flash('This booking has already been cancelled. Its status cannot be changed.', 'error');
        go($detailUrl);
    }

    // 同一天可以提早操作。待付款及确认只用于尚未到入住时间的订单。
    // Allow early check-in or check-out on the scheduled day in the StayEase time zone.
    $now = time();
    $today = date('Y-m-d', $now);
    $scheduledCheckIn = strtotime($booking['check_in'] . ' ' . $booking['check_in_time']);
    $error = null;
    if ($status === 'Checked-in' && $booking['check_in'] !== $today) {
        $error = 'Staff can only check in this booking on ' . date('j M Y', strtotime($booking['check_in'])) . '.';
    } elseif ($status === 'Checked-out' && $booking['check_out'] !== $today) {
        $error = 'Staff can only check out this booking on ' . date('j M Y', strtotime($booking['check_out'])) . '.';
    } elseif (in_array($status, ['Pending', 'Confirmed'], true) && $scheduledCheckIn <= $now) {
        $error = 'The scheduled check-in time has already been reached. This booking cannot be set to ' . $status . '.';
    } elseif ($status !== 'Pending' && (float) $booking['paid'] + 0.001 < (float) $booking['total_price']) {
        $error = 'Record and verify the full customer payment before changing the booking to ' . $status . '.';
    } elseif ($status === 'Checked-in' && ! in_array($booking['status'], ['Confirmed', 'Checked-in'], true)) {
        $error = 'Confirm this booking before checking in the customer.';
    } elseif ($status === 'Checked-out' && ! in_array($booking['status'], ['Checked-in', 'Checked-out'], true)) {
        $error = 'Check in the customer before checking out this booking.';
    } elseif ($status === 'Confirmed' && ! in_array($booking['status'], ['Confirmed', 'Checked-in'], true)
        && booking_dates_unavailable($pdo, (int) $booking['homestay_id'], $booking['check_in'], $booking['check_out'], $id)) {
        $error = 'These dates are no longer available. The booking status was not changed.';
    }
    if ($error !== null) {
        $pdo->rollBack();
        flash($error, 'error');
        go($detailUrl);
    }

    $q = $pdo->prepare('UPDATE bookings SET status=?,cancelled_at=NULL WHERE booking_id=?');
    $q->execute([$status, $id]);
    $pdo->commit();
    flash('Booking status updated.');
    go($detailUrl);
}

if ($action === 'staff_cancel_booking') {
    $id = (int) ($_POST['booking_id'] ?? 0);
    $reason = trim((string) ($_POST['cancel_reason'] ?? 'Cancelled by staff'));
    if ($reason === '')
        $reason = 'Cancelled by staff';
    if (strlen($reason) > 255)
        $reason = substr($reason, 0, 255);
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT status,check_in FROM bookings WHERE booking_id=? FOR UPDATE');
    $q->execute([$id]);
    $booking = $q->fetch();
    if (! $booking || ! in_array($booking['status'], ['Pending', 'Confirmed'], true) || $booking['check_in'] <= date('Y-m-d')) {
        $pdo->rollBack();
        flash('Only upcoming pending or confirmed bookings can be cancelled here.', 'error');
        go('?page=booking-detail&id=' . $id);}
    $q = $pdo->prepare('SELECT payment_id,amount,refund_amount,status,COALESCE(paid_at,created_at) paid_time FROM payments WHERE booking_id=? ORDER BY COALESCE(paid_at,created_at),payment_id FOR UPDATE');
    $q->execute([$id]);
    $payments = $q->fetchAll();
    $homeQuery = $pdo->prepare('SELECT check_in_time FROM homestays WHERE homestay_id=(SELECT homestay_id FROM bookings WHERE booking_id=?)');
    $homeQuery->execute([$id]);
    [$paidTotal, $refundAmount, $refundStatus] = $calculateCancellationRefund($booking, $payments, $homeQuery->fetchColumn() ?: null);
    $pdo->prepare("UPDATE payments SET status='Void',remarks='Pending payment voided because staff cancelled the booking.' WHERE booking_id=? AND status='Pending'")->execute([$id]);
    $q = $pdo->prepare("UPDATE bookings SET status='Cancelled',cancel_request_status=CASE WHEN cancel_request_status='Pending' THEN 'Approved' ELSE 'None' END,cancel_reason=?,cancel_decision_reason=?,cancel_decided_at=CURRENT_TIMESTAMP,cancelled_at=CURRENT_TIMESTAMP WHERE booking_id=?");
    $q->execute([$reason, $reason, $id]);
    if ($paidTotal > 0) {
        $q = $pdo->prepare('INSERT INTO booking_refund_requests(booking_id,cancellation_reason,requested_amount,status) VALUES(?,?,?,?)');
        $q->execute([$id, $reason, $refundAmount, $refundStatus]);
    }
    $pdo->commit();
    flash($paidTotal <= 0 ? 'Unpaid booking cancelled.' : ($refundAmount > 0 ? 'Booking cancelled. A refund request for RM ' . number_format($refundAmount, 2) . ' is waiting for staff approval in Payments.' : 'Booking cancelled. The cancellation policy gives no refund.'));
    go('?page=booking-detail&id=' . $id);
}

if ($action === 'decide_cancel_request') {
    $id = (int) ($_POST['booking_id'] ?? 0);
    $decision = (string) ($_POST['decision'] ?? '');
    $decisionReason = trim((string) ($_POST['decision_reason'] ?? ''));
    if (! in_array($decision, ['Approved', 'Rejected'], true) || $decisionReason === '' || strlen($decisionReason) > 255) {
        flash('Choose approve or reject and enter a short decision reason.', 'error');
        go('?page=booking-history');}
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT status,cancel_request_status,check_in,cancel_reason FROM bookings WHERE booking_id=? FOR UPDATE');
    $q->execute([$id]);
    $request = $q->fetch();
    if (! $request || $request['cancel_request_status'] !== 'Pending' || ! in_array($request['status'], ['Pending', 'Confirmed'], true) || ($decision === 'Approved' && $request['check_in'] <= date('Y-m-d'))) {
        $pdo->rollBack();
        flash('This request can only be approved before check-in.', 'error');
        go('?page=booking-history');}
    if ($decision === 'Approved') {
        $q = $pdo->prepare('SELECT payment_id,amount,refund_amount,status,COALESCE(paid_at,created_at) paid_time FROM payments WHERE booking_id=? ORDER BY COALESCE(paid_at,created_at),payment_id FOR UPDATE');
        $q->execute([$id]);
        $payments = $q->fetchAll();
        $homeQuery = $pdo->prepare('SELECT check_in_time FROM homestays WHERE homestay_id=(SELECT homestay_id FROM bookings WHERE booking_id=?)');
        $homeQuery->execute([$id]);
        [$paidTotal, $refundAmount, $refundStatus] = $calculateCancellationRefund($request, $payments, $homeQuery->fetchColumn() ?: null);
        $pdo->prepare("UPDATE payments SET status='Void' WHERE booking_id=? AND status='Pending'")->execute([$id]);
        $q = $pdo->prepare("UPDATE bookings SET status='Cancelled',cancel_request_status='Approved',cancel_decision_reason=?,cancel_decided_at=NOW(),cancelled_at=NOW() WHERE booking_id=?");
        $q->execute([$decisionReason, $id]);
        if ($paidTotal > 0) {
            $reason = trim((string) $request['cancel_reason']) ?: 'Cancellation approved by staff';
            $q = $pdo->prepare('INSERT INTO booking_refund_requests(booking_id,cancellation_reason,requested_amount,status) VALUES(?,?,?,?)');
            $q->execute([$id, $reason, $refundAmount, $refundStatus]);
        }
        $message = $paidTotal <= 0 ? 'Cancellation approved. The unpaid booking is now cancelled.' : ($refundAmount > 0 ? 'Cancellation approved. A refund request for RM ' . number_format($refundAmount, 2) . ' is waiting for staff approval in Payments.' : 'Cancellation approved. The cancellation policy gives no refund.');} else {
            $q = $pdo->prepare("UPDATE bookings SET cancel_request_status='Rejected',cancel_decision_reason=?,cancel_decided_at=NOW() WHERE booking_id=?");
            $q->execute([$decisionReason, $id]);
            $message = 'Cancellation request rejected. The booking remains active.';}
    $pdo->commit();
    flash($message);
    go('?page=booking-detail&id=' . $id);
}

if ($action === 'cancel_booking') {
    $id = (int) ($_POST['booking_id'] ?? 0);
    $reasonOption = trim((string) ($_POST['cancel_reason_option'] ?? ''));
    $reasonOther = trim((string) ($_POST['cancel_reason_other'] ?? ''));
    $options = cancellation_reason_options();
    if (! in_array($reasonOption, $options, true) || ($reasonOption === 'Other' && $reasonOther === '')) {
        flash('Choose a cancellation reason and explain it if you select Other.', 'error');
        go('?page=my-booking&id=' . $id);}
    $reason = $reasonOption === 'Other' ? 'Other: ' . $reasonOther : $reasonOption;
    if (strlen($reason) > 255) {
        flash('Keep the cancellation reason under 255 characters.', 'error');
        go('?page=my-booking&id=' . $id);}
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT status,check_in,check_out FROM bookings WHERE booking_id=? AND user_id=? FOR UPDATE');
    $q->execute([$id, current_user()['user_id']]);
    $booking = $q->fetch();
    if (! $booking || ! in_array($booking['status'], ['Pending', 'Confirmed'], true)) {
        $pdo->rollBack();
        flash('This booking is already cancelled or has started/completed, so it cannot be cancelled again.', 'error');
        go('?page=my-booking&id=' . $id);}
    $q = $pdo->prepare("SELECT payment_id,amount,refund_amount,status,COALESCE(paid_at,created_at) paid_time FROM payments WHERE booking_id=? ORDER BY COALESCE(paid_at,created_at),payment_id FOR UPDATE");
    $q->execute([$id]);
    $payments = $q->fetchAll();
    $homeQuery = $pdo->prepare('SELECT check_in_time FROM homestays WHERE homestay_id=(SELECT homestay_id FROM bookings WHERE booking_id=?)');
    $homeQuery->execute([$id]);
    [$paidTotal, $refundAmount, $refundStatus] = $calculateCancellationRefund($booking, $payments, $homeQuery->fetchColumn() ?: null);
    $pdo->prepare("UPDATE payments SET status='Void',remarks='Pending payment voided because customer cancelled the booking.' WHERE booking_id=? AND status='Pending'")->execute([$id]);
    $q = $pdo->prepare("UPDATE bookings SET status='Cancelled',cancel_request_status='None',cancel_requested_at=NULL,cancel_reason=?,cancel_decision_reason=NULL,cancel_decided_at=NULL,cancelled_at=NOW() WHERE booking_id=? AND user_id=?");
    $q->execute([$reason, $id, current_user()['user_id']]);
    if ($paidTotal > 0) {
        $q = $pdo->prepare('INSERT INTO booking_refund_requests(booking_id,cancellation_reason,requested_amount,status) VALUES(?,?,?,?)');
        $q->execute([$id, $reason, $refundAmount, $refundStatus]);}
    $pdo->commit();
    flash($paidTotal <= 0 ? 'Your unpaid booking was cancelled, and its pending payment was voided. No refund is due.' : ($refundAmount > 0 ? 'Your booking is cancelled. A refund request for RM ' . number_format($refundAmount, 2) . ' is waiting for staff approval.' : 'Your booking is cancelled. The cancellation policy gives no refund for this booking.'));
    go('?page=my-booking&id=' . $id);
}

if ($action === 'create_block' || $action === 'update_block') {
    $blockId = (int) ($_POST['block_id'] ?? 0);
    $home = (int) ($_POST['homestay_id'] ?? 0);
    $start = $_POST['start_date'] ?? '';
    $end = $_POST['end_date'] ?? '';
    $reason = $_POST['reason'] ?? 'Other';
    $note = trim($_POST['note'] ?? '');
    if (($action === 'update_block' && ! $blockId) || ! $start || $start < date('Y-m-d') || ! $end || $end < $start || ! in_array($reason, ['Maintenance', 'Company Use', 'Other'], true)) {
        flash('Enter a valid future blocked date range and reason.', 'error');
        go('?page=blocked-date-form' . ($blockId ? '&id=' . $blockId : ''));}
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT homestay_id FROM homestays WHERE homestay_id=? FOR UPDATE');
    $lock->execute([$home]);
    if (! $lock->fetch()) {
        $pdo->rollBack();
        flash('Homestay not found.', 'error');
        go('?page=blocked-date-form' . ($blockId ? '&id=' . $blockId : ''));}
    if ($action === 'update_block') {
        $q = $pdo->prepare("SELECT block_id FROM blocked_dates WHERE block_id=? AND status='Active' FOR UPDATE");
        $q->execute([$blockId]);
        if (! $q->fetchColumn()) {
            $pdo->rollBack();
            flash('Active date block not found.', 'error');
            go('?page=availability-calendar');}}
    $q = $pdo->prepare("SELECT booking_id FROM bookings WHERE homestay_id=? AND status IN ('Confirmed','Checked-in') AND check_in <= ? AND check_out > ? FOR UPDATE");
    $q->execute([$home, $end, $start]);
    if ($q->fetch()) {
        $pdo->rollBack();
        flash('This range overlaps an active booking.', 'error');
        go('?page=blocked-date-form' . ($blockId ? '&id=' . $blockId : ''));}
    $q = $pdo->prepare("SELECT block_id FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date<=? AND end_date>=? AND block_id<>? LIMIT 1");
    $q->execute([$home, $end, $start, $blockId]);
    if ($q->fetchColumn()) {
        $pdo->rollBack();
        flash('This range overlaps another active date block.', 'error');
        go('?page=blocked-date-form' . ($blockId ? '&id=' . $blockId : ''));}
    if ($action === 'update_block') {
        $q = $pdo->prepare("UPDATE blocked_dates SET homestay_id=?,start_date=?,end_date=?,reason=?,note=? WHERE block_id=? AND status='Active'");
        $q->execute([$home, $start, $end, $reason, $note ?: null, $blockId]);
        $success = 'Blocked dates updated.';} else {
            $q = $pdo->prepare('INSERT INTO blocked_dates(homestay_id,created_by,start_date,end_date,reason,note) VALUES(?,?,?,?,?,?)');
            $q->execute([$home, current_user()['user_id'], $start, $end, $reason, $note ?: null]);
            $success = 'Dates blocked.';}
    $pdo->commit();
    flash($success);
    go('?page=availability-calendar&homestay_id=' . $home);
}

if ($action === 'remove_block') {
    $id = (int) ($_POST['block_id'] ?? 0);
    $q = $pdo->prepare("UPDATE blocked_dates SET status='Removed' WHERE block_id=?");
    $q->execute([$id]);
    flash('Blocked dates removed.');
    go('?page=availability-calendar');}
