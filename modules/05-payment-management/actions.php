<?php
/*
 * Project: StayEase
 * Module: 05 - Payment Management
 * Assigned Student: Siow Pei En
 * File: actions.php
 * Purpose: Process this module’s current POST actions.
 * 中文说明：处理付款、退款与付款状态。
 * Included within handle_module_action() to preserve its scope.
 */

// 日期已被占用，将未确认订单及其待付款尝试关闭。
// Close a pending booking and its unpaid attempts when its dates become unavailable.
$voidUnavailableBooking = static function (int $bookingId) use ($pdo): void {
    $pdo->prepare("UPDATE bookings SET status='Cancelled',cancel_reason='Dates became unavailable before payment was completed',cancelled_at=NOW() WHERE booking_id=? AND status='Pending'")->execute([$bookingId]);
    $pdo->prepare("UPDATE payments SET status='Void',remarks='Dates became unavailable before payment was completed.' WHERE booking_id=? AND status='Pending'")->execute([$bookingId]);
};

if ($action === 'record_offline_payment') {
    $id = (int) ($_POST['booking_id'] ?? 0);
    $method = (string) ($_POST['payment_method'] ?? '');
    $allowedMethods = ['Bank Transfer', 'E-Wallet'];
    if (! in_array($method, $allowedMethods, true)) {
        flash('Choose a supported payment method.', 'error');
        go('?page=booking-detail&id=' . $id);}
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT status,total_price,homestay_id,check_in,check_out FROM bookings WHERE booking_id=? FOR UPDATE');
    $q->execute([$id]);
    $booking = $q->fetch();
    if (! $booking || $booking['status'] !== 'Pending') {
        $pdo->rollBack();
        flash('Only an unpaid pending booking can be confirmed with an offline payment.', 'error');
        go('?page=booking-detail&id=' . $id);}
    $q = $pdo->prepare("SELECT COALESCE(SUM(amount-refund_amount),0) FROM payments WHERE booking_id=? AND status IN ('Paid','Partially Refunded')");
    $q->execute([$id]);
    $paid = (float) $q->fetchColumn();
    $due = (float) $booking['total_price'] - $paid;
    if ($due <= 0) {
        $pdo->rollBack();
        flash('This booking is already fully paid.', 'error');
        go('?page=booking-detail&id=' . $id);}
    if (booking_dates_unavailable($pdo, (int) $booking['homestay_id'], $booking['check_in'], $booking['check_out'], $id)) {
        $voidUnavailableBooking($id);
        $pdo->commit();
        flash('These dates are no longer available. The booking was cancelled and no offline payment was recorded.', 'error');
        go('?page=booking-detail&id=' . $id);
    }
    $reference = 'STAFF-' . date('Ymd') . '-' . $id . '-' . strtoupper(bin2hex(random_bytes(3)));
    $type = $paid > 0 ? 'Balance' : 'Full';
    $remarks = 'Offline payment checked and recorded by staff.';
    $pdo->prepare("UPDATE payments SET status='Void',remarks='Pending payment attempt closed because a successful payment was recorded.' WHERE booking_id=? AND status='Pending'")->execute([$id]);
    $q = $pdo->prepare("INSERT INTO payments(booking_id,verified_by,amount,payment_type,payment_method,reference_no,status,remarks,paid_at) VALUES(?,?,?,?,?,?,'Paid',?,NOW())");
    $q->execute([$id, current_user()['user_id'], $due, $type, $method, $reference, $remarks]);
    $q = $pdo->prepare("UPDATE bookings SET status='Confirmed' WHERE booking_id=? AND status='Pending'");
    $q->execute([$id]);
    $pdo->commit();
    flash('Offline payment recorded and verified by staff. Booking confirmed; no payment was processed by StayEase.');
    go('?page=booking-detail&id=' . $id);
}

if ($action === 'decide_refund_request') {
    $requestId = (int) ($_POST['refund_request_id'] ?? 0);
    $decision = (string) ($_POST['decision'] ?? '');
    $decisionReason = trim((string) ($_POST['decision_reason'] ?? ''));
    if (! in_array($decision, ['Approved', 'Rejected'], true) || ($decision === 'Rejected' && $decisionReason === '') || strlen($decisionReason) > 255) {
        flash('Rejecting a refund requires a short reason.', 'error');
        go('?page=payments-admin#refund-request-' . $requestId);}
    $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT status FROM booking_refund_requests WHERE refund_request_id=? FOR UPDATE");
    $q->execute([$requestId]);
    $request = $q->fetch();
    if (! $request || $request['status'] !== 'Pending Approval') {
        $pdo->rollBack();
        flash('This refund request has already been reviewed.', 'error');
        go('?page=payments-admin#refund-request-' . $requestId);}
    $q = $pdo->prepare('UPDATE booking_refund_requests SET status=?,decision_reason=?,decided_by=?,decided_at=NOW() WHERE refund_request_id=?');
    $q->execute([$decision, $decisionReason ?: null, current_user()['user_id'], $requestId]);
    $pdo->commit();
    flash($decision === 'Approved' ? 'Refund approved. Record it as Refunded only after the money has actually been returned.' : 'Refund request rejected; the booking remains cancelled and the original payment record stays available.');
    go('?page=payments-admin#refund-request-' . $requestId);
}

if ($action === 'close_refund_request') {
    $requestId = (int) ($_POST['refund_request_id'] ?? 0);
    $q = $pdo->prepare("UPDATE booking_refund_requests SET closed_at=NOW() WHERE refund_request_id=? AND closed_at IS NULL AND status IN ('Refunded','Rejected','No Refund Due')");
    $q->execute([$requestId]);
    $closed = $q->rowCount() > 0;
    $nextQuery = $pdo->prepare("SELECT refund_request_id FROM booking_refund_requests WHERE closed_at IS NULL AND refund_request_id<>? AND status IN ('Pending Approval','Approved','Rejected','Refunded','No Refund Due') ORDER BY CASE status WHEN 'Pending Approval' THEN 1 WHEN 'Approved' THEN 2 WHEN 'Rejected' THEN 3 WHEN 'Refunded' THEN 4 WHEN 'No Refund Due' THEN 5 ELSE 6 END,requested_at ASC LIMIT 1");
    $nextQuery->execute([$requestId]);
    $nextRequestId = (int) ($nextQuery->fetchColumn() ?: 0);
    flash($closed ? 'Completed refund request closed. Its details remain in the booking and payment records.' : 'This request is not ready to close.', $closed ? 'success' : 'error');
    go('?page=payments-admin#' . ($closed && $nextRequestId ? 'refund-request-' . $nextRequestId : 'refund-requests'));
}

if ($action === 'record_approved_refund') {
    $requestId = (int) ($_POST['refund_request_id'] ?? 0);
    $processedReason = trim((string) ($_POST['refund_reason'] ?? ''));
    if ($processedReason === '' || strlen($processedReason) > 255) {
        flash('Enter a short note confirming how the refund was processed.', 'error');
        go('?page=payments-admin#refund-request-' . $requestId);}
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT booking_id,requested_amount,status FROM booking_refund_requests WHERE refund_request_id=? FOR UPDATE');
    $q->execute([$requestId]);
    $request = $q->fetch();
    if (! $request || $request['status'] !== 'Approved' || (float) $request['requested_amount'] <= 0) {
        $pdo->rollBack();
        flash('Only an approved refund with a positive amount can be marked as processed.', 'error');
        go('?page=payments-admin#refund-request-' . $requestId);}
    $q = $pdo->prepare("SELECT payment_id,amount,refund_amount,status FROM payments WHERE booking_id=? AND status IN ('Paid','Partially Refunded','Refunded') ORDER BY COALESCE(paid_at,created_at),payment_id FOR UPDATE");
    $q->execute([(int) $request['booking_id']]);
    $paymentRows = $q->fetchAll();
    $left = (float) $request['requested_amount'];
    foreach ($paymentRows as $payment) {
        if ($left <= 0.001)
            break;
        $available = max(0, (float) $payment['amount'] - (float) $payment['refund_amount']);
        $portion = min($left, $available);
        if ($portion <= 0)
            continue;
        $newRefund = round((float) $payment['refund_amount'] + $portion, 2);
        $newStatus = $newRefund + 0.001 >= (float) $payment['amount'] ? 'Refunded' : 'Partially Refunded';
        $pdo->prepare('INSERT INTO payment_refund_log(payment_id,staff_id,amount,reason) VALUES(?,?,?,?)')->execute([(int) $payment['payment_id'], current_user()['user_id'], $portion, $processedReason]);
        $pdo->prepare('UPDATE payments SET status=?,refund_amount=?,refund_reason=?,refunded_at=NOW(),remarks=?,verified_by=? WHERE payment_id=?')->execute([$newStatus, $newRefund, $processedReason, $processedReason, current_user()['user_id'], (int) $payment['payment_id']]);
        $left = round($left - $portion, 2);}
    if ($left > 0.001) {
        $pdo->rollBack();
        flash('The successful payment balance is lower than the approved refund. No refund record was changed.', 'error');
        go('?page=payments-admin#refund-request-' . $requestId);}
    $pdo->prepare("UPDATE booking_refund_requests SET status='Refunded',processed_by=?,processed_at=NOW() WHERE refund_request_id=?")->execute([current_user()['user_id'], $requestId]);
    $pdo->commit();
    flash('Refund marked as processed. Original payment receipts remain available.');
    go('?page=payments-admin#refund-request-' . $requestId);
}

if ($action === 'submit_payment') {
    $booking = (int) ($_POST['booking_id'] ?? 0);
    $method = (string) ($_POST['payment_method'] ?? '');
    $methods = ['Credit/Debit Card', 'Online Banking', 'E-Wallet'];
    $bank = (string) ($_POST['bank_name'] ?? '');
    $wallet = (string) ($_POST['wallet_name'] ?? '');
    $remarks = null;
    $banks = ['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Hong Leong Bank', 'AmBank', 'Bank Islam', 'UOB Malaysia', 'HSBC Malaysia'];
    $wallets = ["Touch 'n Go eWallet", 'GrabPay', 'Boost', 'ShopeePay'];
    $paymentReturn = '?page=payments-customer&booking_id=' . $booking . '#payment-booking-' . $booking;
    if ($method === 'Online Banking' && ! in_array($bank, $banks, true)) {
        flash('Select your bank to continue.', 'error');
        go($paymentReturn);}
    if ($method === 'E-Wallet' && ! in_array($wallet, $wallets, true)) {
        flash('Select your e-wallet to continue.', 'error');
        go($paymentReturn);}
    if ($method === 'Online Banking')
        $remarks = 'Bank selected: ' . $bank;
    if ($method === 'E-Wallet')
        $remarks = 'E-wallet selected: ' . $wallet;
    $reference = 'SE-' . date('Ymd') . '-' . $booking . '-' . strtoupper(bin2hex(random_bytes(3)));
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT b.* FROM bookings b WHERE b.booking_id=? AND (b.user_id=? OR ?=1) FOR UPDATE');
    $q->execute([$booking, current_user()['user_id'], (int) (current_user()['role'] === 'Staff')]);
    $row = $q->fetch();
    if (! $row || ! in_array($method, $methods, true) || $row['status'] === 'Cancelled') {
        $pdo->rollBack();
        flash('Choose a valid booking and payment method.', 'error');
        go($paymentReturn);}
    $q = $pdo->prepare("SELECT COALESCE(SUM(amount-refund_amount),0) FROM payments WHERE booking_id=? AND status IN ('Paid','Partially Refunded')");
    $q->execute([$booking]);
    $paid = (float) $q->fetchColumn();
    $due = (float) $row['total_price'] - $paid;
    if ($due <= 0) {
        $pdo->rollBack();
        flash('This booking is already fully paid. No further payment is due.', 'success');
        go(current_user()['role'] === 'Staff' ? '?page=booking-detail&id=' . $booking : '?page=my-booking&id=' . $booking);}
    // Pending 不占日期；付款前重新核对可订状态。
    // Pending bookings do not hold dates; check availability again before recording payment.
    if (booking_dates_unavailable($pdo, (int) $row['homestay_id'], $row['check_in'], $row['check_out'], $booking)) {
        $voidUnavailableBooking($booking);
        $pdo->commit();
        flash('These dates became unavailable before payment was completed. This booking was cancelled; choose new dates.', 'error');
        go(current_user()['role'] === 'Staff' ? '?page=booking-detail&id=' . $booking : '?page=my-booking&id=' . $booking);
    }
    $pdo->prepare("UPDATE payments SET status='Void',remarks='Pending payment attempt closed because a successful payment was recorded.' WHERE booking_id=? AND status='Pending'")->execute([$booking]);
    $type = $paid > 0 ? 'Balance' : 'Full';
    $q = $pdo->prepare("INSERT INTO payments(booking_id,amount,payment_type,payment_method,reference_no,status,remarks,paid_at) VALUES(?,?,?,?,?,'Paid',?,NOW())");
    $q->execute([$booking, $due, $type, $method, $reference, $remarks]);
    $paymentId = db_last_insert_id($pdo, 'payments', 'payment_id');
    $pdo->prepare("UPDATE bookings SET status=CASE WHEN status='Pending' THEN 'Confirmed' ELSE status END WHERE booking_id=?")->execute([$booking]);
    $pdo->commit();
    flash('Payment record saved. Your booking is confirmed.');
    go('?page=payment-success&id=' . $paymentId);
}

if ($action === 'reject_payment') {
    $paymentId = (int) ($_POST['payment_id'] ?? 0);
    $reason = trim((string) ($_POST['rejection_reason'] ?? ''));
    if ($paymentId < 1 || $reason === '' || strlen($reason) > 255) {
        flash('Enter a rejection reason of up to 255 characters.', 'error');
        go('?page=payment-detail&id=' . $paymentId);}
    $q = $pdo->prepare("UPDATE payments SET status='Rejected',remarks=? ,verified_by=? WHERE payment_id=? AND status='Pending'");
    $q->execute(['Rejected by staff: ' . $reason, current_user()['user_id'], $paymentId]);
    flash($q->rowCount() ? 'Payment rejected. The reason is saved in payment details.' : 'This payment is no longer pending.', $q->rowCount() ? 'success' : 'error');
    go('?page=payment-detail&id=' . $paymentId);}

if ($action === 'cancel_payment') {
    $paymentId = (int) ($_POST['payment_id'] ?? 0);
    if (db_driver($pdo) === 'pgsql') {
        $q = $pdo->prepare("UPDATE payments p SET status='Void',remarks='Pending payment attempt cancelled by customer before payment.' FROM bookings b WHERE b.booking_id=p.booking_id AND p.payment_id=? AND p.status='Pending' AND b.status='Pending' AND b.user_id=? AND (SELECT COALESCE(SUM(paid.amount-paid.refund_amount),0) FROM payments paid WHERE paid.booking_id=b.booking_id AND paid.status IN ('Paid','Partially Refunded'))<b.total_price");
    } else {
        $q = $pdo->prepare("UPDATE payments p JOIN bookings b ON b.booking_id=p.booking_id SET p.status='Void',p.remarks='Pending payment attempt cancelled by customer before payment.' WHERE p.payment_id=? AND p.status='Pending' AND b.status='Pending' AND b.user_id=? AND (SELECT COALESCE(SUM(paid.amount-paid.refund_amount),0) FROM payments paid WHERE paid.booking_id=b.booking_id AND paid.status IN ('Paid','Partially Refunded'))<b.total_price");
    }
    $q->execute([$paymentId, current_user()['user_id']]);
    flash($q->rowCount() ? 'Pending payment voided.' : 'This pending payment can no longer be voided.', $q->rowCount() ? 'success' : 'error');
    go('?page=payments-customer');}
