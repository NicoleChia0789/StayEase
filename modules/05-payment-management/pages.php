<?php
/*
 * Project: StayEase
 * Module: 05 - Payment Management
 * Assigned Student: Siow Pei En
 * File: pages.php
 * Purpose: Render this module’s existing route templates.
 * 中文说明：付款、退款、详情与收据页面。
 * Route names and form actions are preserved.
 */
?>
<?php if ($page === 'payment-success') : ?>
<div class="screen-title"><div><span class="eyebrow">PAYMENT RECORDED</span><h1>Your stay is confirmed.</h1><p>Your payment record is available below.</p></div></div>
<?php if ($paymentSuccess && $paymentSuccess['booking_status'] !== 'Cancelled') :
    ?><section class="mock-panel payment-success-card"><span class="payment-success-mark" aria-hidden="true">✓</span><h2><?= esc($paymentSuccess['homestay'])?></h2><p>Booking <?= display_public_id('BKG', $paymentSuccess['booking_id'])?> · <?= money($paymentSuccess['amount'])?> · <?= esc($paymentSuccess['payment_method'])?></p><p>Payment reference: <?= esc($paymentSuccess['reference_no'] ?: 'Not supplied')?></p><div class="panel-actions"><a class="mock-button primary" href="?page=my-booking&amp;id=<?= (int) $paymentSuccess['booking_id']?>">View booking details</a><a class="mock-button outline" href="?page=receipt&amp;id=<?= (int) $paymentSuccess['payment_id']?>">View receipt</a><a class="mock-button outline" href="?page=bookings">My bookings</a></div></section><?php else :
        ?><div class="empty-state"><h2>Payment record not found</h2><a class="mock-button outline" href="?page=payments-customer">Return to payment history</a></div><?php endif;?>

<?php endif; ?>

<?php if ($page === 'payments-customer') : ?>
<?php
        $customerPaymentsFilter = (string) ($_GET['status'] ?? '');
        $customerPaymentStatuses = ['', 'Pending', 'Paid', 'Rejected', 'Partially Refunded', 'Refunded', 'Void'];
        if (! in_array($customerPaymentsFilter, $customerPaymentStatuses, true))
            $customerPaymentsFilter = '';
        $selectedBooking = max(0, (int) ($_GET['booking_id'] ?? 0));
            $myBookings = [];
            $myPayments = [];
            $bookingPaymentRows = [];
            if ($pdo && $selectedBooking) {
                $q = $pdo->prepare("SELECT b.booking_id,b.total_price,b.status,b.cancel_reason,h.name homestay,(SELECT COUNT(*) FROM payments pc WHERE pc.booking_id=b.booking_id AND pc.status IN ('Paid','Partially Refunded','Refunded')) payment_record_count,COALESCE((SELECT SUM(p.amount-p.refund_amount) FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded')),0) paid,(SELECT COUNT(*) FROM payments pp WHERE pp.booking_id=b.booking_id AND pp.status='Pending') pending_payment FROM bookings b JOIN homestays h ON h.homestay_id=b.homestay_id WHERE b.user_id=? AND b.booking_id=?");
                $q->execute([current_user()['user_id'], $selectedBooking]);
                $myBookings = $q->fetchAll();
                $q = $pdo->prepare('SELECT p.payment_id,p.amount,p.payment_method,p.status,p.remarks,p.created_at,p.paid_at FROM payments p JOIN bookings b ON b.booking_id=p.booking_id WHERE b.user_id=? AND b.booking_id=? ORDER BY p.created_at DESC,p.payment_id DESC');
                $q->execute([current_user()['user_id'], $selectedBooking]);
                $bookingPaymentRows = $q->fetchAll();
                foreach ($bookingPaymentRows as &$paymentRow) {
                    if (($paymentRow['remarks'] ?? '') === 'Awaiting customer payment selection.')
                        $paymentRow['payment_method'] = 'Choose at checkout';
                }
                unset($paymentRow);
            }
            if ($pdo && ! $selectedBooking) {
                $q = $pdo->prepare("SELECT p.*,h.name homestay,b.status booking_status,b.total_price,(SELECT COALESCE(SUM(paid.amount-paid.refund_amount),0) FROM payments paid WHERE paid.booking_id=b.booking_id AND paid.status IN ('Paid','Partially Refunded')) paid_total FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE b.user_id=? AND (p.remarks IS NULL OR p.remarks NOT LIKE 'Demo assignment fixture%') ORDER BY p.created_at DESC");
                $q->execute([current_user()['user_id']]);
                $myPayments = $q->fetchAll();
                foreach ($myPayments as &$paymentRow) {
                    if (($paymentRow['remarks'] ?? '') === 'Awaiting customer payment selection.')
                        $paymentRow['payment_method'] = 'Choose at checkout';
                }
                unset($paymentRow);
                if ($customerPaymentsFilter !== '') {
                    $myPayments = array_values(array_filter($myPayments, static function ($payment) use ($customerPaymentsFilter) {
                        return $payment['status'] === $customerPaymentsFilter;
                    }));
                }
            }
            $selectedBookingStatus = (string) ($myBookings[0]['status'] ?? '');
            ?>
<div class="screen-title"><div><span class="eyebrow">PAYMENT MANAGEMENT</span><h1><?= $selectedBooking ? (in_array($selectedBookingStatus, ['Checked-out', 'Cancelled'], true) ? 'Payment records' : 'Payment') : 'Payments'?></h1><p><?= $selectedBooking ? (in_array($selectedBookingStatus, ['Checked-out', 'Cancelled'], true) ? 'Review payment records for this booking.' : 'Complete payment for this booking.') : 'Review your payment history and current status.'?> StayEase does not store card details.</p></div></div>
<?php if ($selectedBooking && ! in_array($selectedBookingStatus, ['Checked-out', 'Cancelled'], true)) :
    ?><nav class="booking-progress" aria-label="Booking steps"><span class="complete"><b>Stay details</b></span><i></i><span class="complete"><b>Review &amp; promo</b></span><i></i><span class="current"><b>Payment</b></span></nav><?php endif;?>
<?php if ($selectedBooking && ! $myBookings) :
        ?><div class="empty-state"><h2>Booking not found</h2><p>This booking is unavailable for your account.</p><a class="button button-dark" href="?page=bookings">Return to my bookings</a></div><?php endif;?>
<?php if ($selectedBooking) :
            foreach ($myBookings as $b) :
                $due = max(0, (float) $b['total_price'] - (float) $b['paid']);if (in_array($b['status'], ['Checked-out', 'Cancelled'], true)) :
                    ?><section class="mock-panel booking-payment-history"><h2><?= esc($b['homestay'])?> · Booking <?= display_public_id('BKG', $b['booking_id'])?></h2><p>Status: <b><?= esc($b['status'])?></b> · Payment records for this booking.</p><?php if ($b['status'] === 'Cancelled') :
                        ?><p class="booking-cancel-reason"><b>Cancellation reason:</b> <?= esc($b['cancel_reason'] ?: 'No reason was recorded.')?></p><?php endif;?><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>REFERENCE</th><th>AMOUNT</th><th>METHOD</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><?php foreach ($bookingPaymentRows as $paymentRow) :
                            ?><tr><td><?= display_public_id('PAY', $paymentRow['payment_id'])?></td><td><?= money_precise($paymentRow['amount'])?></td><td><?= $paymentRow['remarks'] === 'Awaiting customer payment selection.' ? 'Choose at checkout' : esc($paymentRow['payment_method'])?></td><td><span class="payment-status <?= strtolower(esc($paymentRow['status']))?>"><?= esc($paymentRow['status'] === 'Void' ? 'Void' : $paymentRow['status'])?></span></td><td><?php if ($b['status'] === 'Checked-out' && in_array($paymentRow['status'], ['Paid', 'Partially Refunded', 'Refunded'], true)) :
                                ?><a class="mock-button outline table-action-button" href="?page=receipt&amp;id=<?= (int) $paymentRow['payment_id']?>">View receipt</a><?php else :
                                    ?><a class="mock-button outline table-action-button" href="?page=payment-detail&amp;id=<?= (int) $paymentRow['payment_id']?>">Payment details</a><?php endif;?></td></tr><?php endforeach;?><?php if (! $bookingPaymentRows) :
                                        ?><tr><td colspan="5">No payment records for this booking yet.</td></tr><?php endif;?></tbody></table></div><?php if ($b['status'] === 'Cancelled' && (int) $b['payment_record_count'] === 0) :
                                            ?><p class="invoice-availability-note">No payment was taken, so there is no receipt.</p><?php elseif ($b['status'] === 'Checked-out') :
                                                ?><p class="invoice-availability-note">View the payment receipt from your Receipts page.</p><?php endif;?></section>
<?php elseif ($due <= 0 || $b['status'] === 'Confirmed') :
    ?><section id="payment-booking-<?= (int) $b['booking_id']?>" class="mock-panel payment-pending-card"><h2><?= esc($b['status'] === 'Confirmed' ? 'Booking confirmed' : 'Payment complete')?> · <?= esc($b['homestay'])?></h2><p><?= $b['status'] === 'Confirmed' ? 'This booking is confirmed. No payment action is needed here.' : 'This booking has no outstanding balance.'?></p><a class="text-link" href="?page=my-booking&amp;id=<?= (int) $b['booking_id']?>">View booking details</a></section>
<?php else :
    ?><form id="payment-booking-<?= (int) $b['booking_id']?>" class="mock-panel payment-submit customer-form" method="post"><h2><?= esc($b['homestay'])?> · Booking <?= display_public_id('BKG', $b['booking_id'])?></h2><input type="hidden" name="action" value="submit_payment"><input type="hidden" name="booking_id" value="<?= (int) $b['booking_id']?>"><div class="payment-full-summary"><div><b>Pay in full</b><small>One payment · no deposit option</small></div><strong><?= money($due)?></strong></div><fieldset class="payment-method-options"><legend>Choose a payment method</legend><label class="payment-method-option is-selected"><input type="radio" name="payment_method" value="Credit/Debit Card" checked data-payment-method><span>Credit / debit card</span></label><label class="payment-method-option"><input type="radio" name="payment_method" value="Online Banking" data-payment-method><span>Online banking</span></label><label class="payment-method-option"><input type="radio" name="payment_method" value="E-Wallet" data-payment-method><span>E-wallet</span></label><label class="payment-method-option"><input type="radio" name="payment_method" value="Other" data-payment-method><span>Other</span></label></fieldset><section class="payment-method-fields" data-payment-fields="Credit/Debit Card"><div class="mock-form-grid"><label class="mock-field"><span>CARDHOLDER NAME</span><input data-card-name autocomplete="cc-name" placeholder="Name on card" required></label><label class="mock-field"><span>CARD NUMBER</span><input data-card-number inputmode="numeric" autocomplete="cc-number" maxlength="23" pattern="[0-9 ]{12,23}" placeholder="1234 5678 9012 3456" required></label><label class="mock-field"><span>EXPIRY (MM/YY)</span><input data-card-expiry autocomplete="cc-exp" placeholder="MM/YY" pattern="(0[1-9]|1[0-2])/[0-9]{2}" required></label><label class="mock-field"><span>CVV</span><input data-card-cvv inputmode="numeric" autocomplete="cc-csc" maxlength="4" pattern="[0-9]{3,4}" placeholder="3 or 4 digits" required></label></div><p class="mock-help">Card details are not sent to or saved by StayEase.</p></section><section class="payment-method-fields" data-payment-fields="Online Banking" hidden><label class="mock-field"><span>SELECT YOUR BANK</span><select name="bank_name" required><option value="">Choose a bank</option><?php foreach (['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Hong Leong Bank', 'AmBank', 'Bank Islam', 'UOB Malaysia', 'HSBC Malaysia'] as $bankName) :
        ?><option value="<?= esc($bankName)?>"><?= esc($bankName)?></option><?php endforeach;?></select></label><p class="mock-help">Choose your bank to continue with this booking payment.</p></section><section class="payment-method-fields" data-payment-fields="E-Wallet" hidden><label class="mock-field"><span>SELECT YOUR E-WALLET</span><select name="wallet_name" required><option value="">Choose an e-wallet</option><?php foreach (["Touch 'n Go eWallet", 'GrabPay', 'Boost', 'ShopeePay'] as $walletName) :
            ?><option value="<?= esc($walletName)?>"><?= esc($walletName)?></option><?php endforeach;?></select></label><p class="mock-help">Choose your e-wallet to continue with this booking payment.</p></section><section class="payment-method-fields" data-payment-fields="Other" hidden><label class="mock-field"><span>OTHER PAYMENT METHOD</span><input name="other_payment_method" maxlength="80" placeholder="Enter payment method" required></label><p class="mock-help">Tell us which payment method you are using.</p></section><button class="mock-button primary">Pay <?= money($due)?></button></form><?php endif;?>
<?php endforeach;
endif;?>
<?php if (! $selectedBooking) :
    ?><form class="toolbar-row customer-payment-filter" method="get"><input type="hidden" name="page" value="payments-customer"><label><span>FILTER BY PAYMENT STATUS</span><select name="status"><?php foreach ($customerPaymentStatuses as $statusOption) : ?><option value="<?= esc($statusOption)?>" <?= $customerPaymentsFilter === $statusOption ? 'selected' : ''?>><?= esc($statusOption ?: 'All statuses')?></option><?php endforeach;?></select></label><button class="mock-button outline" type="submit">Apply filter</button><?php if ($customerPaymentsFilter !== '') : ?><a class="mock-button outline" href="?page=payments-customer">Clear</a><?php endif;?></form><section class="mock-panel" id="payment-history"><h2>Payment history</h2><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>REFERENCE</th><th>HOMESTAY</th><th>AMOUNT</th><th>METHOD</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><?php foreach ($myPayments as $p) :
        ?><tr><td><?= display_public_id('PAY', $p['payment_id'])?></td><td><?= esc($p['homestay'])?></td><td><?= money_precise($p['amount'])?></td><td><?= esc($p['payment_method'])?></td><td><span class="payment-status <?= strtolower(esc($p['status']))?>"><?= esc($p['status'])?></span></td><td class="table-actions"><a class="mock-button outline table-action-button" href="?page=payment-detail&amp;id=<?= (int) $p['payment_id']?>">Details</a><?php if (in_array($p['status'], ['Paid', 'Refunded', 'Partially Refunded'], true)) :
                ?><a class="mock-button outline table-action-button" href="?page=receipt&amp;id=<?= (int) $p['payment_id']?>">View receipt</a><?php endif;?><?php if ($p['status'] === 'Pending' && $p['booking_status'] === 'Pending' && (float) $p['paid_total'] < (float) $p['total_price']) :
                    ?><form method="post" class="inline-cancel" onsubmit="return confirm('Cancel this pending payment?')"><input type="hidden" name="action" value="cancel_payment"><input type="hidden" name="payment_id" value="<?= (int) $p['payment_id']?>"><button type="submit" class="mock-button danger table-action-button">Cancel pending</button></form><?php endif;?></td></tr><?php endforeach;?><?php if (! $myPayments) :
                        ?><tr><td colspan="6">No payments recorded.</td></tr><?php endif;?></tbody></table></div></section><?php endif;?>

<?php endif; ?>

<?php if ($page === 'receipts-customer') : ?>
<?php $receiptStatusFilter = (string) ($_GET['status'] ?? '');
    if (! in_array($receiptStatusFilter, ['', 'Paid', 'Partially Refunded', 'Refunded'], true))
        $receiptStatusFilter = '';
    $q = $pdo ? $pdo->prepare("SELECT p.payment_id,p.amount,p.status payment_status,p.paid_at,p.created_at,p.payment_method,p.remarks,b.booking_id,b.check_in,b.check_out,h.name homestay FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE b.user_id=? AND p.status IN ('Paid','Partially Refunded','Refunded') AND (?='' OR p.status=?) AND (p.remarks IS NULL OR p.remarks NOT LIKE 'Demo assignment fixture%') ORDER BY COALESCE(p.paid_at,p.created_at) DESC,p.payment_id DESC") : null;
                            $receiptRows = [];
                            if ($q) {
                                $q->execute([current_user()['user_id'], $receiptStatusFilter, $receiptStatusFilter]);
                                $receiptRows = $q->fetchAll();
                            }?>
<div class="screen-title"><div><span class="eyebrow">YOUR STAYEASE</span><h1>My receipt</h1><p>View and save your payment receipts.</p></div></div><form class="toolbar-row customer-payment-filter" method="get"><input type="hidden" name="page" value="receipts-customer"><label><span>FILTER BY RECEIPT STATUS</span><select name="status"><option value="" <?= $receiptStatusFilter === '' ? 'selected' : ''?>>All receipts</option><?php foreach (['Paid', 'Partially Refunded', 'Refunded'] as $statusOption) : ?><option value="<?= esc($statusOption)?>" <?= $receiptStatusFilter === $statusOption ? 'selected' : ''?>><?= esc($statusOption)?></option><?php endforeach;?></select></label><button class="mock-button outline" type="submit">Apply filter</button><?php if ($receiptStatusFilter !== '') : ?><a class="mock-button outline" href="?page=receipts-customer">Clear</a><?php endif;?></form><section class="mock-panel receipt-list-panel"><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>RECEIPT</th><th>HOMESTAY</th><th>BOOKING</th><th>STAY DATES</th><th>METHOD</th><th>AMOUNT</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><?php foreach ($receiptRows as $receiptRow) :
    ?><tr><td><?= display_public_id('PAY', $receiptRow['payment_id'])?></td><td><?= esc($receiptRow['homestay'])?></td><td><?= display_public_id('BKG', $receiptRow['booking_id'])?></td><td><?= esc($receiptRow['check_in'])?> – <?= esc($receiptRow['check_out'])?></td><td><?= esc($receiptRow['payment_method'])?></td><td><?= money_precise($receiptRow['amount'])?></td><td><span class="payment-status <?= strtolower(esc($receiptRow['payment_status']))?>"><?= esc($receiptRow['payment_status'])?></span></td><td><a class="mock-button outline table-action-button" href="?page=receipt&amp;id=<?= (int) $receiptRow['payment_id']?>">View receipt</a></td></tr><?php endforeach;?><?php if (! $receiptRows) :
            ?><tr><td colspan="8">Receipts appear here after a payment is recorded.</td></tr><?php endif;?></tbody></table></div></section>

<?php endif; ?>

<?php if ($page === 'payments-admin') : ?>
<?php $paymentBookingFilter = max(0, (int) ($_GET['booking_id'] ?? 0));
    $paymentCustomerFilter = max(0, (int) ($_GET['customer_id'] ?? 0));
    $paymentStatusFilter = (string) ($_GET['status'] ?? '');
    if (! in_array($paymentStatusFilter, ['Pending', 'Paid', 'Rejected', 'Refunded', 'Partially Refunded', 'Void'], true))
        $paymentStatusFilter = '';
    $paymentSearch = trim((string) ($_GET['q'] ?? ''));
    $paymentPage = max(1, (int) ($_GET['p'] ?? 1));
    $paymentPerPage = 25;
    $payments = [];
    $paymentTotal = 0;
    if ($pdo) {
        $paymentIdTextType = db_driver($pdo) === 'pgsql' ? 'TEXT' : 'CHAR';
        $paymentWhere = " WHERE (p.remarks IS NULL OR p.remarks NOT LIKE 'Demo assignment fixture%') AND (?=0 OR b.booking_id=?) AND (?=0 OR b.user_id=?) AND (?='' OR p.status=?) AND (?='' OR u.full_name LIKE ? OR h.name LIKE ? OR CAST(b.booking_id AS $paymentIdTextType) LIKE ? OR CAST(p.payment_id AS $paymentIdTextType) LIKE ?)";
        $paymentLike = '%' . $paymentSearch . '%';
        $paymentParams = [$paymentBookingFilter, $paymentBookingFilter, $paymentCustomerFilter, $paymentCustomerFilter, $paymentStatusFilter, $paymentStatusFilter, $paymentSearch, $paymentLike, $paymentLike, $paymentLike, $paymentLike];
        $q = $pdo->prepare('SELECT COUNT(*) FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id' . $paymentWhere);
        $q->execute($paymentParams);
        $paymentTotal = (int) $q->fetchColumn();
        $paymentPages = max(1, (int) ceil($paymentTotal / $paymentPerPage));
        $paymentPage = min($paymentPage, $paymentPages);
        $paymentOffset = ($paymentPage - 1) * $paymentPerPage;
        $q = $pdo->prepare('SELECT p.*,b.user_id,b.booking_id,u.full_name customer,h.name homestay FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id' . $paymentWhere . ' ORDER BY p.created_at DESC LIMIT ' . $paymentPerPage . ' OFFSET ' . $paymentOffset);
        $q->execute($paymentParams);
        $payments = $q->fetchAll();
        foreach ($payments as &$paymentRow) {
            if (($paymentRow['remarks'] ?? '') === 'Awaiting customer payment selection.')
                $paymentRow['payment_method'] = 'Choose at checkout';
        }
        unset($paymentRow);
    }?><div class="screen-title"><div><span class="eyebrow">PAYMENT MANAGEMENT</span><h1><?= $paymentBookingFilter ? 'Payments for booking #' . $paymentBookingFilter : ($paymentCustomerFilter ? 'Payments for selected customer' : 'Payment records')?></h1><p>Review payment status and recorded refunds for each booking.</p></div></div><form class="toolbar-row staff-payment-filters" method="get"><input type="hidden" name="page" value="payments-admin"><input name="q" value="<?= esc($paymentSearch)?>" placeholder="Search payment, booking, customer or homestay" aria-label="Search payments by reference, booking, customer or homestay"><select name="status"><option value="">All payment statuses</option><?php foreach (['Pending', 'Paid', 'Rejected', 'Partially Refunded', 'Refunded', 'Void'] as $state) :
            ?><option value="<?= esc($state)?>" <?= $paymentStatusFilter === $state ? 'selected' : ''?>><?= esc($state)?></option><?php endforeach;?></select><?php if ($paymentBookingFilter) :
                ?><input type="hidden" name="booking_id" value="<?= $paymentBookingFilter?>"><?php endif;?><select name="customer_id"><option value="0">All customers</option><?php foreach ($paymentCustomers as $customer) :
                    ?><option value="<?= (int) $customer['user_id']?>" <?= (int) $customer['user_id'] === $paymentCustomerFilter ? 'selected' : ''?>><?= esc($customer['full_name'] . ' · ' . $customer['email'])?></option><?php endforeach;?></select><button class="mock-button outline" type="submit">Apply filter</button><?php if ($paymentCustomerFilter || $paymentStatusFilter || $paymentSearch) :
                        ?><a class="mock-button outline" href="?page=payments-admin<?= $paymentBookingFilter ? '&amp;booking_id=' . $paymentBookingFilter : ''?>">Clear filters</a><?php endif;?></form>
<?php require __DIR__ . '/refund-requests-panel.php'; ?>
<section class="mock-panel"><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>PAYMENT</th><th>BOOKING / CUSTOMER</th><th>AMOUNT</th><th>METHOD</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><?php foreach ($payments as $p) :
    ?><tr><td><?= display_public_id('PAY', $p['payment_id'])?></td><td><?= display_public_id('BKG', $p['booking_id'])?> · <?= esc($p['customer'])?></td><td><?= money_precise($p['amount'])?></td><td><?= $p['remarks'] === 'Awaiting customer payment selection.' ? 'Choose at checkout' : esc(trim($p['payment_method'] . ' ' . $p['reference_no']))?></td><td><span class="payment-status <?= strtolower(esc($p['status']))?>"><?= esc($p['status'])?></span></td><td class="table-actions"><a class="mock-button outline table-action-button" href="?page=payment-detail&amp;id=<?= (int) $p['payment_id']?>">View details</a></td></tr><?php endforeach;?><?php if (! $payments) :
            ?><tr><td colspan="6"><?= $paymentBookingFilter ? 'No payment records for this booking yet.' : 'No payment records yet.'?></td></tr><?php endif;?></tbody></table></div><div class="table-pagination"><span><?= $paymentTotal?> payments · Page <?= $paymentPage?> of <?= $paymentPages?></span><div><?php if ($paymentPage > 1) :
                ?><a class="mock-button outline" href="?<?= esc(http_build_query(array_merge($_GET, ['p' => $paymentPage - 1])))?>">Previous</a><?php endif;?><?php if ($paymentPage < $paymentPages) :
                    ?><a class="mock-button outline" href="?<?= esc(http_build_query(array_merge($_GET, ['p' => $paymentPage + 1])))?>">Next</a><?php endif;?></div></div></section>

<?php endif; ?>

<?php if (in_array($page, ['payment-detail', 'refund-payment'], true)) : ?>
<div class="screen-title receipt-page-title"><div><span class="eyebrow">PAYMENT RECORD</span><h1>Payment details</h1><p>A clear record of this StayEase booking payment.</p></div></div>
<?php if ($livePayment) :
    $paymentNights = max(1, (int) ((strtotime($livePayment['check_out']) - strtotime($livePayment['check_in'])) / 86400));
    $paymentDate = $livePayment['paid_at'] ?: $livePayment['created_at'];
    $paymentIsSettled = in_array($livePayment['status'], ['Paid', 'Partially Refunded', 'Refunded'], true); ?>
<article class="invoice-sheet payment-receipt payment-detail-sheet">
  <header class="receipt-header"><div class="receipt-brand"><span class="invoice-brand">S</span><span><b>StayEase</b><small>HOMESTAY · MALAYSIA</small></span></div><div class="receipt-status"><small>PAYMENT STATUS</small><b><?= esc(strtoupper($livePayment['status']))?></b></div></header>
  <section class="receipt-intro"><div><span class="eyebrow">BOOKING <?= display_public_id('BKG', $livePayment['booking_id'])?></span><h2><?= $paymentIsSettled ? 'Payment recorded' : 'Payment details' ?></h2><p><?= esc($livePayment['customer'])?> · <?= esc($livePayment['customer_phone'] ? display_malaysia_phone((string) $livePayment['customer_phone']) : $livePayment['email'])?></p></div><div class="receipt-paid-amount"><small>PAYMENT AMOUNT</small><strong><?= money_precise($livePayment['amount'])?></strong><span><?= esc(date('j F Y', strtotime($paymentDate)))?></span></div></section>
  <section class="receipt-reference-grid" aria-label="Payment references"><div><small>PAYMENT ID</small><b><?= display_public_id('PAY', $livePayment['payment_id'])?></b></div><div><small>BOOKING REFERENCE</small><b><?= display_public_id('BKG', $livePayment['booking_id'])?></b></div><div><small>PAYMENT METHOD</small><b><?= esc($livePayment['payment_method'])?></b></div></section>
  <section class="receipt-stay-card"><div class="receipt-section-label">YOUR STAY</div><div class="receipt-stay-heading"><div><h3><?= esc($livePayment['homestay'])?></h3><p><?= esc($livePayment['address'])?></p></div><span class="receipt-booking-chip">BOOKING <?= display_public_id('BKG', $livePayment['booking_id'])?></span></div><div class="receipt-stay-meta"><div><small>CHECK-IN</small><b><?= esc(date('j M Y', strtotime($livePayment['check_in'])))?></b></div><span class="receipt-date-arrow" aria-hidden="true">→</span><div><small>CHECK-OUT</small><b><?= esc(date('j M Y', strtotime($livePayment['check_out'])))?></b></div><div><small>DURATION</small><b><?= $paymentNights?> night<?= $paymentNights === 1 ? '' : 's'?></b></div><div><small>GUESTS</small><b><?= (int) $livePayment['guests']?></b></div></div></section>
  <section class="receipt-breakdown"><div class="receipt-section-label">PAYMENT SUMMARY</div><div class="receipt-line"><span>Total booking amount</span><b><?= money_precise($livePayment['total_price'])?></b></div><div class="receipt-line receipt-paid-total"><span><?= $paymentIsSettled ? 'This payment recorded' : ($livePayment['status'] === 'Void' ? 'Amount on this unpaid attempt' : 'Amount due')?></span><b><?= money_precise($livePayment['amount'])?></b></div><?php if ((float) $livePayment['refund_amount'] > 0) :
      ?><div class="receipt-line receipt-refund"><span>Refund recorded</span><b><?= money($livePayment['refund_amount'])?></b></div><div class="receipt-line"><span>Refund date</span><b><?= esc($livePayment['refunded_at'] ?: 'Not recorded')?></b></div><?php endif;?><div class="receipt-line"><span>Payment reference</span><b><?= esc($livePayment['reference_no'] ?: 'Not supplied')?></b></div><?php if ($livePayment['remarks'] && $livePayment['status'] !== 'Rejected' && $livePayment['status'] !== 'Void') :
      ?><div class="receipt-line"><span>Notes</span><b><?= esc($livePayment['remarks'])?></b></div><?php endif;?></section>
  <?php if ($livePayment['status'] === 'Rejected') :
      ?><section class="payment-detail-note payment-rejection-reason"><b>Reason payment was rejected</b><p><?= esc(str_starts_with((string) $livePayment['remarks'], 'Rejected by staff: ') ? substr((string) $livePayment['remarks'], strlen('Rejected by staff: ')) : ($livePayment['remarks'] ?: 'No rejection reason was recorded.'))?></p></section><?php endif;?>
  <?php if ($livePayment['status'] === 'Void') :
      $voidCancelReason = (string) ($livePayment['booking_cancel_reason'] ?? '');
      $voidHasSettledBookingPayment = in_array($livePayment['booking_status'], ['Confirmed', 'Checked-in', 'Checked-out'], true)
          && (float) $livePayment['booking_paid_total'] >= (float) $livePayment['total_price']
          && (float) $livePayment['total_price'] > 0;
      ?><section class="payment-detail-note payment-void-note"><?php if ($livePayment['booking_status'] === 'Cancelled' && $voidCancelReason === 'Payment deadline passed before check-in') : ?><b>Unpaid booking expired</b><p>Payment was not completed before check-in time. The booking was cancelled and this pending payment was voided.</p><?php elseif ($livePayment['booking_status'] === 'Cancelled' && ($voidCancelReason === 'Dates became unavailable after another booking was confirmed' || $voidCancelReason === 'Dates became unavailable before payment was completed')) : ?><b>Booking dates became unavailable</b><p>Another booking or block took these dates before payment was completed. This payment attempt was voided and the booking was cancelled.</p><?php elseif ($voidHasSettledBookingPayment) : ?><b>Extra pending payment attempt closed</b><p>A separate completed payment covers this booking. This unpaid attempt was voided; the booking remains <?= esc($livePayment['booking_status'])?>.</p><?php elseif ($livePayment['booking_status'] === 'Cancelled') : ?><b>Payment voided · booking cancelled</b><p>This payment was not completed. Reason: <?= esc($voidCancelReason ?: 'No cancellation reason was recorded.')?></p><?php else : ?><b>Payment attempt voided</b><p>No payment was completed for this attempt. Current booking status: <?= esc($livePayment['booking_status'])?>. If that status is unexpected, ask staff to check the booking and its payment history.</p><?php endif;?></section><?php endif;?>
  <?php if (current_user()['role'] === 'Staff' && $livePayment['status'] === 'Pending') :
      ?><form class="payment-detail-note payment-rejection-form customer-form" method="post"><input type="hidden" name="action" value="reject_payment"><input type="hidden" name="payment_id" value="<?= (int) $livePayment['payment_id']?>"><label class="mock-field"><span>REJECTION REASON · REQUIRED</span><textarea name="rejection_reason" rows="2" maxlength="255" required placeholder="Explain why this payment request was rejected"></textarea></label><button class="mock-button danger" type="submit">Reject payment</button></form><?php endif;?>
  <?php if ($page === 'refund-payment' && in_array($livePayment['status'], ['Paid', 'Partially Refunded'], true)) :
      ?><section class="payment-detail-note"><b>Refund review</b><p>Refunds for a cancelled booking are reviewed in Payment management.</p><a class="mock-button outline" href="?page=payments-admin">Open payment management</a></section><?php endif;?>
  <?php if (! empty($refundHistory)) :
      ?><section class="payment-detail-note"><b>Refund history</b><?php foreach ($refundHistory as $refund) :
          ?><div class="receipt-line"><span><?= esc($refund['staff_name'])?> · <?= esc($refund['created_at'])?></span><b><?= money($refund['amount'])?> · <?= esc($refund['reason'])?></b></div><?php endforeach;?></section><?php endif;?>
  <div class="receipt-actions"><?php if ($paymentIsSettled) :
      ?><a class="mock-button primary" href="?page=receipt&amp;id=<?= (int) $livePayment['payment_id']?>">View receipt</a><?php elseif ($livePayment['status'] === 'Rejected' && $livePayment['booking_status'] === 'Pending' && current_user()['role'] === 'User') :
          ?><a class="mock-button primary" href="?page=payments-customer&amp;booking_id=<?= (int) $livePayment['booking_id']?>">Choose another payment method</a><?php endif;?><a class="mock-button outline" href="?page=<?= (current_user()['role'] === 'Staff' ? 'booking-detail' : 'my-booking')?>&amp;id=<?= (int) $livePayment['booking_id']?>">View booking</a></div>
</article>
<?php else :
    ?><div class="empty-state"><h2>Payment not found</h2><p>Check the payment reference and try again.</p></div><?php endif;?>

<?php endif; ?>

<?php if ($page === 'receipt') : ?>
<div class="screen-title receipt-page-title"><div><span class="eyebrow">YOUR STAYEASE</span><h1>Your receipt</h1><p>A clear summary of this booking payment.</p></div></div>
<?php if ($livePayment && in_array($livePayment['status'], ['Paid', 'Partially Refunded', 'Refunded'], true)) : ?>
<?php $receiptNights = max(1, (int) ((strtotime($livePayment['check_out']) - strtotime($livePayment['check_in'])) / 86400));
    $receiptDate = $livePayment['paid_at'] ?? $livePayment['created_at']; ?>
<article class="invoice-sheet payment-receipt">
  <header class="receipt-header">
    <div class="receipt-brand"><span class="invoice-brand">S</span><span><b>StayEase</b><small>HOMESTAY · MALAYSIA</small></span></div>
    <div class="receipt-status"><small>PAYMENT RECEIPT</small><b><?= esc(strtoupper($livePayment['status']))?></b></div>
  </header>
  <section class="receipt-intro">
    <div><span class="eyebrow">RECEIPT DETAILS</span><h2>Payment recorded</h2><p>Your payment details are listed below.</p></div>
    <div class="receipt-paid-amount"><small>AMOUNT RECORDED</small><strong><?= money_precise($livePayment['amount'])?></strong><span><?= esc(date('j F Y', strtotime($receiptDate)))?></span></div>
  </section>
  <section class="receipt-reference-grid" aria-label="Receipt references">
    <div><small>RECEIPT NUMBER</small><b><?= display_public_id('PAY', $livePayment['payment_id'])?></b></div>
    <div><small>BOOKING REFERENCE</small><b><?= display_public_id('BKG', $livePayment['booking_id'])?></b></div>
    <div><small>PAYMENT METHOD</small><b><?= esc($livePayment['payment_method'])?></b></div>
  </section>
  <section class="receipt-stay-card">
    <div class="receipt-section-label">YOUR STAY</div>
    <div class="receipt-stay-heading"><div><h3><?= esc($livePayment['homestay'])?></h3><p><?= esc($livePayment['address'])?></p></div><span class="receipt-booking-chip">BOOKING <?= display_public_id('BKG', $livePayment['booking_id'])?></span></div>
    <div class="receipt-stay-meta"><div><small>CHECK-IN</small><b><?= esc(date('j M Y', strtotime($livePayment['check_in'])))?></b></div><span class="receipt-date-arrow" aria-hidden="true">→</span><div><small>CHECK-OUT</small><b><?= esc(date('j M Y', strtotime($livePayment['check_out'])))?></b></div><div><small>DURATION</small><b><?= $receiptNights?> night<?= $receiptNights === 1 ? '' : 's'?></b></div><div><small>GUESTS</small><b><?= (int) $livePayment['guests']?></b></div></div>
  </section>
  <section class="receipt-breakdown">
    <div class="receipt-section-label">PAYMENT SUMMARY</div>
    <div class="receipt-line"><span>Accommodation</span><b><?= money_precise($livePayment['room_total'])?></b></div>
    <?php if ((float) $livePayment['rule_discount'] > 0) :
        ?><div class="receipt-line receipt-discount"><span>Pricing savings</span><b>− <?= money_precise($livePayment['rule_discount'])?></b></div><?php endif; ?>
    <?php if ((float) $livePayment['promo_discount'] > 0) :
        ?><div class="receipt-line receipt-discount"><span>Promotion savings</span><b>− <?= money_precise($livePayment['promo_discount'])?></b></div><?php endif; ?>
    <div class="receipt-line receipt-booking-total"><span>Total booking amount</span><b>RM <?= number_format((float) $livePayment['total_price'], 2)?></b></div>
    <div class="receipt-line receipt-paid-total"><span>This payment recorded</span><b><?= money_precise($livePayment['amount'])?></b></div>
    <?php if ((float) $livePayment['refund_amount'] > 0) :
        ?><div class="receipt-line receipt-refund"><span>Refund recorded</span><b>− <?= money($livePayment['refund_amount'])?></b></div><?php endif; ?>
  </section>
  <footer class="receipt-footer"><span class="receipt-footer-mark" aria-hidden="true">✓</span><p><b>StayEase payment record.</b><br>No bank, card or e-wallet was contacted; no money was transferred.</p></footer>
  <div class="receipt-actions"><button class="mock-button primary print-button" type="button" onclick="window.print()">Print / Save as PDF</button></div>
</article>
<?php else :
    ?><div class="empty-state"><h2>Paid payment not found</h2><a class="button button-dark" href="?page=payments-customer">View payments</a></div><?php endif; ?>

<?php endif; ?>
