<?php
/*
 * Project: StayEase
 * Module: 03 - Booking and Availability
 * Assigned Student: Edalene Tay Xin Lei
 * File: pages.php
 * Purpose: Render this module’s existing route templates.
 * 中文说明：顾客预订、员工订单、日历与日期封锁页面。
 * Route names and form actions are preserved.
 */
?>
<?php if ($page === 'bookings') : ?>
<?php $tab = $_GET['tab'] ?? 'upcoming';
    if (! in_array($tab, ['upcoming', 'in_progress', 'completed', 'cancelled', 'drafts'], true))
        $tab = 'upcoming';
    $userId = (int) current_user()['user_id'];
    $nowTimestamp = time();
    $upcomingBookingFilter = (string) ($_GET['booking_status'] ?? 'all');
    if (! in_array($upcomingBookingFilter, ['all', 'pending', 'confirmed'], true))
        $upcomingBookingFilter = 'all';
    $upcomingSort = (string) ($_GET['booking_sort'] ?? 'nearest');
    if (! in_array($upcomingSort, ['nearest', 'furthest', 'pending_first'], true))
        $upcomingSort = 'nearest';
    $completedSort = (string) ($_GET['completed_sort'] ?? 'nearest');
    if (! in_array($completedSort, ['nearest', 'furthest'], true))
        $completedSort = 'nearest';
    $cancelledStatusFilter = (string) ($_GET['cancelled_status'] ?? 'all');
    if (! in_array($cancelledStatusFilter, ['all', 'cancelled', 'void'], true))
        $cancelledStatusFilter = 'all';
    $bookingHomestayFilter = max(0, (int) ($_GET['homestay_id'] ?? 0));
    $draftRows = [];
    $myRows = [];
    $myBookingHomestays = [];
    if ($pdo && current_user()['role'] === 'User') {
        // PostgreSQL already expires unpaid bookings and voids their pending payments during connection setup.
        // PostgreSQL 在连接时已处理超时未付款的订单和对应付款，无需在这里重复执行。
        if (db_driver($pdo) === 'mysql') {
            $expire = $pdo->prepare("UPDATE bookings b JOIN homestays h ON h.homestay_id=b.homestay_id SET b.status='Cancelled',b.cancel_reason='Payment deadline passed before check-in',b.cancelled_at=NOW() WHERE b.user_id=? AND b.status='Pending' AND TIMESTAMP(b.check_in,h.check_in_time)<=NOW() AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded') AND p.amount>p.refund_amount)");
            $voidExpiredPayments = $pdo->prepare("UPDATE payments p JOIN bookings b ON b.booking_id=p.booking_id SET p.status='Void' WHERE b.user_id=? AND b.status='Cancelled' AND b.cancel_reason='Payment deadline passed before check-in' AND p.status='Pending'");
            $expire->execute([$userId]);
            $voidExpiredPayments->execute([$userId]);
        }
        $stayOptions = $pdo->prepare('SELECT DISTINCT h.homestay_id,h.name FROM bookings b JOIN homestays h ON h.homestay_id=b.homestay_id WHERE b.user_id=? ORDER BY h.name');
        $stayOptions->execute([$userId]);
        $myBookingHomestays = $stayOptions->fetchAll();
    }if ($tab === 'drafts' && $pdo) {
        $q = $pdo->prepare('SELECT d.*,h.name,h.city,h.state,h.base_price,h.capacity,h.status homestay_status,(SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image FROM booking_drafts d JOIN homestays h ON h.homestay_id=d.homestay_id WHERE d.user_id=? ORDER BY d.updated_at DESC');
        $q->execute([$userId]);
        $draftRows = $q->fetchAll();
    }
    elseif ($pdo) {
        $q = $pdo->prepare("SELECT b.*,h.name homestay,h.city,h.state,h.check_in_time,h.check_out_time,(SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image,(SELECT r.review_id FROM reviews r WHERE r.booking_id=b.booking_id) review_id,(SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.booking_id AND p.status='Pending') pending_payment,(SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.booking_id AND p.status='Void') void_payment_count,(SELECT COALESCE(SUM(p.amount-p.refund_amount),0) FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded')) paid_total,(SELECT COUNT(*) FROM payments p2 WHERE p2.booking_id=b.booking_id AND p2.status IN ('Paid','Partially Refunded','Refunded')) completed_payment_count,h.status homestay_status FROM bookings b JOIN homestays h ON h.homestay_id=b.homestay_id WHERE b.user_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') ORDER BY b.check_in DESC");
        $q->execute([$userId]);
        $allBookings = $q->fetchAll();
        $myRows = array_values(array_filter($allBookings, static function ($b) use ($tab, $nowTimestamp){
            $status = $b['status'];
            $paid = (float) $b['paid_total'] >= (float) $b['total_price'];
            $checkInTime = strtotime($b['check_in'] . ' ' . ($b['check_in_time'] ?? '15:00:00'));
            $checkOutTime = strtotime($b['check_out'] . ' ' . ($b['check_out_time'] ?? '12:00:00'));
            if ($tab === 'cancelled')
                return $status === 'Cancelled';
            if ($status === 'Cancelled')
                return false;
            if ($tab === 'upcoming')
                return in_array($status, ['Pending', 'Confirmed'], true) && $checkInTime > $nowTimestamp;
            if ($tab === 'in_progress')
                return $status === 'Checked-in' || ($status === 'Confirmed' && $checkInTime <= $nowTimestamp && $checkOutTime > $nowTimestamp);
            if ($tab === 'completed')
                return $status === 'Checked-out' || ($status === 'Confirmed' && $checkOutTime <= $nowTimestamp && $paid);
            return false;
        }));
        if ($tab === 'upcoming') {
            if ($upcomingBookingFilter !== 'all') {
                $myRows = array_values(array_filter($myRows, static function ($booking) use ($upcomingBookingFilter) {
                    return $upcomingBookingFilter === 'pending'
                        ? $booking['status'] === 'Pending'
                        : $booking['status'] === 'Confirmed';
                }));
            }
            usort($myRows, static function ($first, $second) use ($upcomingSort) {
                if ($upcomingSort === 'pending_first') {
                    $pendingOrder = (int) ($second['status'] === 'Pending') - (int) ($first['status'] === 'Pending');
                    if ($pendingOrder !== 0)
                        return $pendingOrder;
                }
                $dateOrder = strcmp($first['check_in'], $second['check_in']);
                return $upcomingSort === 'furthest' ? -$dateOrder : $dateOrder;
            });
        }
        if ($tab === 'completed') {
            if ($bookingHomestayFilter > 0) {
                $myRows = array_values(array_filter($myRows, static function ($booking) use ($bookingHomestayFilter) {
                    return (int) $booking['homestay_id'] === $bookingHomestayFilter;
                }));
            }
            usort($myRows, static function ($first, $second) use ($completedSort) {
                $dateOrder = strcmp($first['check_out'], $second['check_out']);
                return $completedSort === 'furthest' ? -$dateOrder : $dateOrder;
            });
        }
        if ($tab === 'cancelled') {
            if ($bookingHomestayFilter > 0) {
                $myRows = array_values(array_filter($myRows, static function ($booking) use ($bookingHomestayFilter) {
                    return (int) $booking['homestay_id'] === $bookingHomestayFilter;
                }));
            }
            if ($cancelledStatusFilter !== 'all') {
                $myRows = array_values(array_filter($myRows, static function ($booking) use ($cancelledStatusFilter) {
                    $isVoid = (int) ($booking['void_payment_count'] ?? 0) > 0
                        || str_starts_with((string) $booking['cancel_reason'], 'Payment deadline passed')
                        || str_starts_with((string) $booking['cancel_reason'], 'Dates became unavailable');

                    return $cancelledStatusFilter === 'void' ? $isVoid : ! $isVoid;
                }));
            }
        }
    }?>
<div class="screen-title"><div><span class="eyebrow">YOUR STAYEASE</span><h1>My bookings</h1><p>Review active stays, completed trips and saved drafts.</p></div></div><nav class="tabs"><a class="<?= $tab === 'upcoming' ? 'active' : ''?>" href="?page=bookings&tab=upcoming">Upcoming</a><a class="<?= $tab === 'in_progress' ? 'active' : ''?>" href="?page=bookings&tab=in_progress">In progress</a><a class="<?= $tab === 'completed' ? 'active' : ''?>" href="?page=bookings&tab=completed">Completed</a><a class="<?= $tab === 'cancelled' ? 'active' : ''?>" href="?page=bookings&tab=cancelled">Cancelled</a><a class="<?= $tab === 'drafts' ? 'active' : ''?>" href="?page=bookings&tab=drafts">Drafts</a></nav>
<?php if (in_array($tab, ['upcoming', 'completed', 'cancelled'], true)) : ?>
<form class="customer-booking-filters" method="get">
    <input type="hidden" name="page" value="bookings">
    <input type="hidden" name="tab" value="<?= esc($tab)?>">
    <?php if ($tab === 'upcoming') : ?>
        <label><span>SHOW BOOKINGS</span><select name="booking_status">
            <option value="all" <?= $upcomingBookingFilter === 'all' ? 'selected' : ''?>>All upcoming</option>
            <option value="pending" <?= $upcomingBookingFilter === 'pending' ? 'selected' : ''?>>Pending payment</option>
            <option value="confirmed" <?= $upcomingBookingFilter === 'confirmed' ? 'selected' : ''?>>Confirmed</option>
        </select></label>
        <label><span>SORT BY</span><select name="booking_sort">
            <option value="nearest" <?= $upcomingSort === 'nearest' ? 'selected' : ''?>>Nearest check-in</option>
            <option value="furthest" <?= $upcomingSort === 'furthest' ? 'selected' : ''?>>Furthest check-in</option>
            <option value="pending_first" <?= $upcomingSort === 'pending_first' ? 'selected' : ''?>>Pending payment first</option>
        </select></label>
    <?php elseif ($tab === 'completed') : ?>
        <label><span>SORT BY CHECK-OUT</span><select name="completed_sort">
            <option value="nearest" <?= $completedSort === 'nearest' ? 'selected' : ''?>>Nearest date</option>
            <option value="furthest" <?= $completedSort === 'furthest' ? 'selected' : ''?>>Furthest date</option>
        </select></label>
        <label><span>HOMESTAY</span><select name="homestay_id">
            <option value="0">All homestays</option>
            <?php foreach ($myBookingHomestays as $stayOption) : ?>
                <option value="<?= (int) $stayOption['homestay_id']?>" <?= $bookingHomestayFilter === (int) $stayOption['homestay_id'] ? 'selected' : ''?>><?= esc($stayOption['name'])?></option>
            <?php endforeach;?>
        </select></label>
    <?php else : ?>
        <label><span>BOOKING STATUS</span><select name="cancelled_status">
            <option value="all" <?= $cancelledStatusFilter === 'all' ? 'selected' : ''?>>All cancelled and void</option>
            <option value="cancelled" <?= $cancelledStatusFilter === 'cancelled' ? 'selected' : ''?>>Cancelled</option>
            <option value="void" <?= $cancelledStatusFilter === 'void' ? 'selected' : ''?>>Void</option>
        </select></label>
        <label><span>HOMESTAY</span><select name="homestay_id">
            <option value="0">All homestays</option>
            <?php foreach ($myBookingHomestays as $stayOption) : ?>
                <option value="<?= (int) $stayOption['homestay_id']?>" <?= $bookingHomestayFilter === (int) $stayOption['homestay_id'] ? 'selected' : ''?>><?= esc($stayOption['name'])?></option>
            <?php endforeach;?>
        </select></label>
    <?php endif;?>
    <button class="mock-button outline" type="submit">Apply</button>
    <?php if (($tab === 'upcoming' && ($upcomingBookingFilter !== 'all' || $upcomingSort !== 'nearest')) || ($tab === 'completed' && ($completedSort !== 'nearest' || $bookingHomestayFilter > 0)) || ($tab === 'cancelled' && ($cancelledStatusFilter !== 'all' || $bookingHomestayFilter > 0))) : ?>
        <a class="mock-button outline" href="?page=bookings&amp;tab=<?= esc($tab)?>">Clear</a>
    <?php endif;?>
</form>
<?php endif;?>
<?php if ($tab === 'drafts') :
    ?><div class="draft-list"><?php foreach ($draftRows as $draftIndex => $d) :
        $draftImage = (string) ($d["image"] ?? "");
        $draftImage = homestay_image_for_display($draftImage);
        if (! preg_match("~^https?://~i", $draftImage) && ! is_file(dirname(__DIR__, 2) . '/' . ltrim($draftImage, "/")))
            $draftImage = "assets/homestay-placeholder.svg";
        $draftGuestMismatch = (int) $d['guests'] > (int) $d['capacity'];
        $draftDatePassed = ! empty($d['check_in']) && $d['check_in'] < date('Y-m-d');?><article class="draft-card"><img src="<?= esc($draftImage)?>" loading="<?= $draftIndex === 0 ? 'eager' : 'lazy'?>" decoding="async" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?= esc($d['name'])?>"><div class="draft-info"><span class="status-chip">DRAFT · NOT RESERVED</span><?php if ($d["homestay_status"] !== "Active") :
            ?><span class="status-chip draft-unavailable-chip">HOMESTAY UNAVAILABLE · CANNOT CONTINUE</span><?php elseif ($draftGuestMismatch) :
                ?><span class="status-chip draft-unavailable-chip">GUEST COUNT EXCEEDS CURRENT LIMIT · MAX <?= (int) $d['capacity']?></span><?php endif;?><?php if ($draftDatePassed) :
                    ?><span class="status-chip draft-stale-chip">SAVED DATES HAVE PASSED · CHOOSE NEW DATES</span><?php endif;?><h2><?= esc($d['name'])?></h2><p><?= esc($d['city'] . ', ' . $d['state'])?></p><div class="draft-meta"><span><?= esc($d['check_in'] ?: 'Choose dates')?><?= $d['check_out'] ? ' — ' . esc($d['check_out']) : ''?></span><span><?= (int) $d['guests']?> guests</span><span><?= money($d['estimated_total'])?></span></div></div><div class="draft-actions"><?php if ($d["homestay_status"] === "Active") :
                        ?><a class="button button-dark" href="?page=booking-flow<?= $draftGuestMismatch || $draftDatePassed ? '' : '&step=review'?>&homestay_id=<?= (int) $d['homestay_id']?>&draft=<?= (int) $d['draft_id']?>&check_in=<?= esc($d['check_in'])?>&check_out=<?= esc($d['check_out'])?>&guests=<?= (int) $d['guests']?>&promo_code=<?= urlencode($d['promo_code'] ?? '')?>&special_requests=<?= urlencode($d['special_requests'] ?? '')?>"><?= $draftGuestMismatch || $draftDatePassed ? 'Update draft' : 'Continue booking'?></a><?php else :
                            ?><a class="button button-dark" href="?page=stays&draft=<?= (int) $d['draft_id']?>">Choose another homestay</a><?php endif;?><form method="post" onsubmit="return confirm('Delete this draft?')"><input type="hidden" name="action" value="delete_draft"><input type="hidden" name="draft_id" value="<?= (int) $d['draft_id']?>"><button type="submit" class="mock-button danger">Delete draft</button></form></div></article><?php endforeach;?><?php if (! $draftRows) :
                                ?><div class="empty-state"><h2>No saved drafts</h2><a class="button button-dark" href="?page=stays">Browse homestays</a></div><?php endif;?></div>
<?php else :
    ?><div class="draft-list customer-booking-list"><?php foreach ($myRows as $bookingIndex => $b) :
        $bookingImage = (string) ($b['image'] ?? '');
        $bookingImage = homestay_image_for_display($bookingImage);
        if (! preg_match('~^https?://~i', $bookingImage) && ! is_file(dirname(__DIR__, 2) . '/' . ltrim($bookingImage, '/')))
            $bookingImage = 'assets/homestay-placeholder.svg';
        $bookingNights = max(1, (int) ((strtotime($b['check_out']) - strtotime($b['check_in'])) / 86400));
        $statusLabel = $b['cancel_request_status'] === 'Pending' ? 'Cancellation request pending' : ($tab === 'completed' ? 'Completed' : ($tab === 'in_progress' && $b['status'] !== 'Checked-in' ? 'In progress' : ($tab === 'upcoming' && (int) $b['pending_payment'] > 0 && (float) $b['paid_total'] <= 0 ? 'Pending payment' : ($b['status'] === 'Checked-in' ? 'In progress' : $b['status']))));
        if ($b['status'] === 'Cancelled' && ((int) ($b['void_payment_count'] ?? 0) > 0 || str_starts_with((string) $b['cancel_reason'], 'Payment deadline passed') || str_starts_with((string) $b['cancel_reason'], 'Dates became unavailable')))
            $statusLabel = 'Void';?><article class="draft-card booking-card"><img src="<?= esc($bookingImage)?>" loading="<?= $bookingIndex === 0 ? 'eager' : 'lazy'?>" decoding="async" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?= esc($b['homestay'])?> homestay"><div class="draft-info"><span class="status-chip booking-card-status <?= strtolower(str_replace(' ', '-', esc($statusLabel)))?>"><?= esc($statusLabel)?> · BOOKING <?= display_public_id('BKG', $b['booking_id'])?></span><h2><?= esc($b['homestay'])?></h2><p><?= esc($b['city'] . ', ' . $b['state'])?></p><div class="draft-meta"><span><?= esc(date('d M Y', strtotime($b['check_in'])))?> → <?= esc(date('d M Y', strtotime($b['check_out'])))?></span><span><?= $bookingNights?> night<?= $bookingNights === 1 ? '' : 's'?></span><span><?= (int) $b['guests']?> guest<?= (int) $b['guests'] === 1 ? '' : 's'?></span><strong><?= money($b['total_price'])?></strong></div><?php if ($b['cancel_request_status'] === 'Pending') :
                ?><p class="booking-payment-note">Cancellation request sent · waiting for staff decision</p><?php elseif ($b['cancel_request_status'] === 'Rejected') :
                    ?><p class="booking-payment-note">Cancellation request declined · <?= esc($b['cancel_decision_reason'] ?: 'You may request again if needed.')?></p><?php elseif ($b['status'] === 'Cancelled' && str_starts_with((string) $b['cancel_reason'], 'Payment deadline passed')) :
                        ?><p class="booking-payment-note">Payment was not completed before check-in, so this booking was voided. Reason: <?= esc($b['cancel_reason'])?></p><?php elseif ($b['status'] === 'Cancelled' && str_starts_with((string) $b['cancel_reason'], 'Dates became unavailable')) :
                            ?><p class="booking-payment-note">The dates were no longer available when this booking was checked. The unpaid booking was voided. Reason: <?= esc($b['cancel_reason'])?></p><?php elseif ($b['status'] === 'Cancelled' && (int) ($b['void_payment_count'] ?? 0) > 0) :
                                ?><p class="booking-payment-note">This booking was cancelled before payment was completed. Its pending payment was voided. Reason: <?= esc($b['cancel_reason'] ?: 'Cancelled by customer or staff.')?></p><?php elseif (in_array($tab, ['upcoming', 'in_progress'], true) && (int) $b['pending_payment'] > 0) :
                            ?><p class="booking-payment-note"><?= $b['status'] === 'Confirmed' ? 'Payment record pending · review its details before paying again' : 'Payment pending · complete payment to confirm this booking' ?></p><?php elseif ((float) $b['paid_total'] > 0) :
                                ?><p class="booking-payment-note">Paid <?= money($b['paid_total'])?></p><?php endif;?></div><div class="draft-actions"><a class="mock-button outline" href="?page=my-booking&id=<?= (int) $b['booking_id']?>">View details</a><?php if ($tab === 'completed') :
                                    ?><a class="mock-button primary" href="?page=reviews-customer#review-booking-<?= (int) $b['booking_id']?>"><?= $b['review_id'] ? 'View review' : 'Write a review'?></a><?php elseif (in_array($tab, ['upcoming', 'in_progress'], true) && $b['status'] === 'Pending' && (float) $b['paid_total'] < (float) $b['total_price']) :
                                        ?><a class="mock-button primary" href="?page=payments-customer&amp;booking_id=<?= (int) $b['booking_id']?>#payment-booking-<?= (int) $b['booking_id']?>">Continue payment</a><?php elseif ($tab === 'cancelled' && $b['homestay_status'] === 'Active') :
                                            ?><a class="mock-button primary" href="?page=stay&amp;id=<?= (int) $b['homestay_id']?>">Book this stay again</a><?php endif;?><?php if ($tab === 'upcoming' && in_array($b['status'], ['Pending', 'Confirmed'], true)) :
                                                ?><form method="post" class="cancel-booking-form"><input type="hidden" name="action" value="cancel_booking"><input type="hidden" name="booking_id" value="<?= (int) $b['booking_id']?>"><button type="button" class="mock-button danger" data-cancel-dialog-open>Cancel booking</button><dialog class="cancel-booking-dialog" data-cancel-booking-dialog aria-label="Confirm booking cancellation"><h2>Cancel this booking?</h2><p><?= (int) $b['completed_payment_count'] > 0 ? 'Your booking will be cancelled immediately. The system calculates any refund from the cancellation policy, and staff must approve it before the refund is marked complete.' : 'This booking is unpaid. Cancel it now? No refund request is needed.'?></p><label class="mock-field"><span>REASON FOR CANCELLATION</span><select name="cancel_reason_option" data-cancel-reason required><option value="">Select a reason</option><?php foreach (cancellation_reason_options() as $reasonOption) :
                                                    ?><option value="<?= esc($reasonOption)?>"><?= esc($reasonOption)?></option><?php endforeach;?></select></label><label class="mock-field" data-cancel-other hidden><span>PLEASE EXPLAIN</span><textarea name="cancel_reason_other" maxlength="230" rows="3" placeholder="Tell us why you need to cancel" disabled></textarea></label><div class="cancel-dialog-actions"><button type="button" class="mock-button outline" data-cancel-dialog-close>Keep booking</button><button type="submit" class="mock-button danger">Cancel booking</button></div></dialog></form><?php endif;?></div></article><?php endforeach;?><?php if (! $myRows) :
                                                        ?><div class="empty-state"><h2><?= 'No ' . str_replace('_', ' ', $tab) . ' bookings yet' ?></h2><?php if ($tab === 'upcoming' || $tab === 'cancelled') :
                                                            ?><a class="button button-dark" href="?page=stays">Explore homestays</a><?php endif;?></div><?php endif;?></div><?php endif;?>

<?php endif; ?>

<?php if ($page === 'booking-flow') : ?>
<?php if (($_GET['step'] ?? '') === 'review' && current_user() && $pdo && current_user()['role'] === 'User') :
                                                                $flowHomeId = (int) ($_GET['homestay_id'] ?? 0);
                                                                $flowStay = find_stay($flowHomeId);
                                                                $flowIn = (string) ($_GET['check_in'] ?? '');
                                                                $flowOut = (string) ($_GET['check_out'] ?? '');
                                                                $flowGuests = max(1, (int) ($_GET['guests'] ?? 1));
                                                                $flowDraftId = (int) ($_GET['draft'] ?? 0);
                                                                $flowPromo = strtoupper(trim((string) ($_GET['promo_code'] ?? '')));
                                                                $flowRequests = trim((string) ($_GET['special_requests'] ?? ''));
                                                                $flowCheckInPassed = $flowStay
                                                                    && $flowIn === date('Y-m-d')
                                                                    && date('H:i:s') >= (string) ($flowStay['check_in_time'] ?? '15:00:00');
                                                                $flowGuestCapacityExceeded = $flowStay && $flowGuests > (int) $flowStay['capacity'];
                                                                $flowValid = $flowStay && $flowStay['status'] === 'Active' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $flowIn) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $flowOut) && $flowOut > $flowIn && $flowIn >= date('Y-m-d') && ! $flowCheckInPassed && $flowGuests <= (int) $flowStay['capacity'];
                                                                $flowQuote = $flowValid ? quote_stay($pdo, $flowStay, $flowIn, $flowOut, $flowPromo) : null;
                                                                $flowPromoInvalid = $flowPromo !== '' && $flowQuote && $flowQuote['promo_discount'] <= 0;
                                                                $flowPromoInput = $flowPromoInvalid ? '' : $flowPromo;
                                                                $flowCalendarBack = ['page' => 'booking-flow', 'homestay_id' => $flowHomeId, 'month' => substr($flowIn, 0, 7), 'check_in' => $flowIn, 'check_out' => $flowOut, 'guests' => $flowGuests, 'draft' => $flowDraftId, 'promo_code' => $flowPromoInput, 'special_requests' => $flowRequests];?><div class="screen-title"><div><span class="eyebrow">SECURE BOOKING · STEP 2 OF 3</span><h1>Review your stay</h1><p>Check your dates, guest count and total before continuing to payment.</p></div></div><nav class="booking-progress" aria-label="Booking steps"><span class="complete"><b>Stay details</b></span><i></i><span class="current"><b>Review & promo</b></span><i></i><span><b>Payment</b></span></nav><?php if (! $flowValid) :
                                                                    ?><div class="empty-state"><h2><?= $flowGuestCapacityExceeded ? 'Guest count exceeds this homestay’s limit' : 'We could not reopen this stay quote' ?></h2><p><?= $flowGuestCapacityExceeded ? 'This homestay accommodates up to ' . (int) $flowStay['capacity'] . ' guests. Return to availability and choose a valid guest count.' : 'Choose a current homestay and check availability again.' ?></p><a class="button button-dark" href="?page=booking-flow&amp;homestay_id=<?= $flowHomeId?>">Check availability again</a></div><?php else :
                                                                        ?><div class="booking-review-layout"><section class="booking-review-main"><article class="booking-review-property"><img src="<?= esc($flowStay['image'])?>" alt="<?= esc($flowStay['name'])?>"><div><span class="eyebrow"><?= esc($flowStay['city'] . ', ' . $flowStay['state'])?></span><h2><?= esc($flowStay['name'])?></h2><p><?= esc(date('j M Y', strtotime($flowIn)))?> → <?= esc(date('j M Y', strtotime($flowOut)))?> · <?= $flowQuote['nights']?> night<?= $flowQuote['nights'] === 1 ? '' : 's'?> · <?= $flowGuests?> guest<?= $flowGuests === 1 ? '' : 's'?></p></div></article><form method="get" class="booking-promo-form"><input type="hidden" name="page" value="booking-flow"><input type="hidden" name="step" value="review"><input type="hidden" name="homestay_id" value="<?= $flowHomeId?>"><input type="hidden" name="check_in" value="<?= esc($flowIn)?>"><input type="hidden" name="check_out" value="<?= esc($flowOut)?>"><input type="hidden" name="guests" value="<?= $flowGuests?>"><input type="hidden" name="draft" value="<?= $flowDraftId?>"><label class="mock-field"><span>PROMO CODE (OPTIONAL)</span><div><input name="promo_code" value="<?= esc($flowPromoInput)?>" placeholder="Enter code"><button class="mock-button outline">Apply</button></div></label><?php if ($flowPromo && $flowQuote['promo_discount'] <= 0) :
                                                                            ?><p class="field-error">This code is not valid for the selected stay. Your estimate does not include a discount.</p><?php elseif ($flowPromo) :
                                                                                ?><p class="success-hint">Promotion applied: − <?= money($flowQuote['promo_discount'])?></p><?php endif;?></form><form method="post" class="booking-continue-form"><input type="hidden" name="homestay_id" value="<?= $flowHomeId?>"><input type="hidden" name="check_in" value="<?= esc($flowIn)?>"><input type="hidden" name="check_out" value="<?= esc($flowOut)?>"><input type="hidden" name="guests" value="<?= $flowGuests?>"><input type="hidden" name="draft_id" value="<?= $flowDraftId?>"><input type="hidden" name="promo_code" value="<?= esc($flowPromoInput)?>"><input type="hidden" name="special_requests" value="<?= esc($flowRequests)?>"><div class="price-breakdown"><span>Accommodation · <?= $flowQuote['nights']?> nights</span><b><?= money($flowQuote['room_total'])?></b><?php if ($flowQuote['long_discount'] > 0) :
                                                                                    ?><span>Long-stay savings</span><b>− <?= money($flowQuote['long_discount'])?></b><?php endif;?><?php if ($flowQuote['promo_discount'] > 0) :
                                                                                        ?><span>Promotion</span><b>− <?= money($flowQuote['promo_discount'])?></b><?php endif;?><div class="price-breakdown-total"><strong>Total:</strong><strong>RM <?= number_format((float) $flowQuote['total'], 2)?></strong></div></div><div class="wizard-footer"><a class="mock-button outline" href="?<?= esc(http_build_query($flowCalendarBack))?>">← Back to calendar</a><button class="mock-button outline" type="submit" name="action" value="save_draft">Save as draft</button><button class="mock-button primary" type="submit" name="action" value="create_booking">Continue to payment →</button></div></form></section><aside class="booking-review-aside"><img src="<?= esc($flowStay['image'])?>" alt=""><h2><?= esc($flowStay['name'])?></h2><p><?= esc($flowStay['city'] . ', ' . $flowStay['state'])?></p><div><span>Dates</span><b><?= esc(date('d/m/Y', strtotime($flowIn)))?> – <?= esc(date('d/m/Y', strtotime($flowOut)))?></b></div><div><span>Guests</span><b><?= $flowGuests?></b></div><div><span>Estimated total</span><b><?= money($flowQuote['total'])?></b></div><small>Dates are rechecked when you continue.</small></aside></div><?php endif;?><?php elseif (! current_user()) :
                                                                                            ?><div class="screen-title"><div><span class="eyebrow">BOOKING & AVAILABILITY</span><h1>Check dates before you book</h1></div></div><div class="empty-state"><a class="button button-dark" href="?page=login">Sign in to book</a></div><?php elseif (! $pdo) :
                                                                                                ?><div class="availability-note">Connect the StayEase database to check live reservations and availability.</div><?php else :
                                                                                                    ?><div class="screen-title"><div><span class="eyebrow">BOOKING & AVAILABILITY · STEP 1 OF 3</span><h1>Choose your dates</h1><p>See booked and blocked dates first. Only available stays can continue to a booking request.</p></div></div><?php require __DIR__ . '/customer-availability-calendar.php';
                                                                                                endif;?>

<?php endif; ?>

<?php if ($page === 'booking-history') : ?>
<div class="screen-title"><div><span class="eyebrow">BOOKING MANAGEMENT</span><h1>Bookings</h1><p>Review reservations and update their status.</p></div><div class="screen-title-actions"><a class="mock-button outline" href="?page=availability-calendar">Manage availability</a><a class="mock-button primary" href="?page=booking-flow">＋ Create booking</a></div></div><?php $bookingCustomerFilter = max(0, (int) ($_GET['customer_id'] ?? 0));
                                                                                                    $bookingHomeFilter = max(0, (int) ($_GET['homestay_id'] ?? 0));
                                                                                                    $bookingStatusFilter = (string) ($_GET['status'] ?? '');
                                                                                                    if (! in_array($bookingStatusFilter, ['Pending', 'Confirmed', 'Checked-in', 'Checked-out', 'Cancelled'], true))
                                                                                                        $bookingStatusFilter = '';
                                                                                                    $bookingFrom = (string) ($_GET['from'] ?? '');
                                                                                                    $bookingTo = (string) ($_GET['to'] ?? '');
                                                                                                    $bookingPage = max(1, (int) ($_GET['p'] ?? 1));
                                                                                                    $bookingPerPage = 25;
                                                                                                    $rows = [];
                                                                                                    $cancelRequests = [];
                                                                                                    $bookingTotal = 0;
                                                                                                    if ($pdo) {
                                                                                                        $bookingWhere = " WHERE (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (?=0 OR b.user_id=?) AND (?=0 OR b.homestay_id=?) AND (?='' OR b.status=?)";
                                                                                                        $bookingParams = [$bookingCustomerFilter, $bookingCustomerFilter, $bookingHomeFilter, $bookingHomeFilter, $bookingStatusFilter, $bookingStatusFilter];

                                                                                                        // Bind a date only when supplied and valid on either database.
                                                                                                        // 日期有效时才加入查询条件，避免把空值当成日期。
                                                                                                        foreach (['b.check_in >= ?' => $bookingFrom, 'b.check_out <= ?' => $bookingTo] as $condition => $value) {
                                                                                                            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
                                                                                                                && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                                                                                                                $bookingWhere .= ' AND ' . $condition;
                                                                                                                $bookingParams[] = $value;
                                                                                                            }
                                                                                                        }
                                                                                                        $q = $pdo->prepare('SELECT COUNT(*) FROM bookings b JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id' . $bookingWhere);
                                                                                                        $q->execute($bookingParams);
                                                                                                        $bookingTotal = (int) $q->fetchColumn();
                                                                                                        $bookingPages = max(1, (int) ceil($bookingTotal / $bookingPerPage));
                                                                                                        $bookingPage = min($bookingPage, $bookingPages);
                                                                                                        $bookingOffset = ($bookingPage - 1) * $bookingPerPage;
                                                                                                        $q = $pdo->prepare('SELECT b.booking_id,b.check_in,b.check_out,b.total_price,b.status,b.booking_source,u.full_name,h.name homestay FROM bookings b JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id' . $bookingWhere . ' ORDER BY b.created_at DESC LIMIT ' . $bookingPerPage . ' OFFSET ' . $bookingOffset);
                                                                                                        $q->execute($bookingParams);
                                                                                                        $rows = $q->fetchAll();
                                                                                                        $rq = $pdo->prepare("SELECT b.booking_id,b.check_in,b.check_out,b.total_price,b.cancel_reason,u.full_name customer,h.name homestay FROM bookings b JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE b.cancel_request_status='Pending' AND (?=0 OR b.user_id=?) AND (?=0 OR b.homestay_id=?) ORDER BY b.cancel_requested_at");
                                                                                                        $rq->execute([$bookingCustomerFilter, $bookingCustomerFilter, $bookingHomeFilter, $bookingHomeFilter]);
                                                                                                        $cancelRequests = $rq->fetchAll();
                                                                                                    }?>
<?php if ($cancelRequests) :
                                                                                                             ?><section class="mock-panel cancellation-requests-panel"><div class="panel-heading"><div><h2>Cancellation requests</h2><p>Approve to cancel the booking, or reject to keep it active. Refunds for paid bookings are reviewed separately.</p></div></div><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>BOOKING / CUSTOMER</th><th>HOMESTAY / DATES</th><th>BOOKING TOTAL</th><th>CUSTOMER REASON</th><th>STAFF DECISION</th></tr></thead><tbody><?php foreach ($cancelRequests as $request) :
                                                                                                                 ?><tr><td><?= display_public_id('BKG', $request['booking_id'])?> · <?= esc($request['customer'])?></td><td><?= esc($request['homestay'])?><small class="table-subtext"><?= esc($request['check_in'])?> – <?= esc($request['check_out'])?></small></td><td><?= money($request['total_price'])?></td><td><?= esc($request['cancel_reason'])?></td><td><form method="post" class="cancellation-decision-form"><input type="hidden" name="action" value="decide_cancel_request"><input type="hidden" name="booking_id" value="<?= (int) $request['booking_id']?>"><label class="mock-field"><span>DECISION REASON</span><textarea name="decision_reason" rows="2" maxlength="255" required placeholder="Decision reason"></textarea></label><div class="panel-actions"><button class="mock-button primary" name="decision" value="Approved">Approve</button><button class="mock-button outline" name="decision" value="Rejected">Reject</button></div></form></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;?><form class="toolbar-row booking-filter-row" method="get"><input type="hidden" name="page" value="booking-history"><select name="status"><option value="">All statuses</option><?php foreach (['Pending', 'Confirmed', 'Checked-in', 'Checked-out', 'Cancelled'] as $state) :
                                                                                                                    ?><option value="<?= $state?>" <?= $bookingStatusFilter === $state ? 'selected' : ''?>><?= $state?></option><?php endforeach;?></select><label class="filter-date">Check-in date from<input type="date" name="from" value="<?= esc($bookingFrom)?>"></label><label class="filter-date">Check-out date to<input type="date" name="to" value="<?= esc($bookingTo)?>"></label><select name="customer_id"><option value="0">All customers</option><?php foreach ($paymentCustomers as $customer) :
                                                                                                                        ?><option value="<?= (int) $customer['user_id']?>" <?= (int) $customer['user_id'] === $bookingCustomerFilter ? 'selected' : ''?>><?= esc($customer['full_name'] . ' · ' . $customer['email'])?></option><?php endforeach;?></select><select name="homestay_id"><option value="0">All homestays</option><?php foreach ($homestayFilterOptions as $homeOption) :
                                                                                                                            ?><option value="<?= (int) $homeOption['homestay_id']?>" <?= (int) $homeOption['homestay_id'] === $bookingHomeFilter ? 'selected' : ''?>><?= esc($homeOption['name'])?></option><?php endforeach;?></select><button class="mock-button outline" type="submit">Apply filters</button><a class="mock-button outline" href="?page=booking-history">Clear</a></form><section class="mock-panel"><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>BOOKING</th><th>CUSTOMER</th><th>HOMESTAY</th><th>DATES</th><th>TOTAL</th><th>STATUS</th><th></th></tr></thead><tbody><?php foreach ($rows as $b) :
                                                                                                                                ?><tr><td><?= display_public_id('BKG', $b['booking_id'])?></td><td><?= esc($b['full_name'])?></td><td><?= esc($b['homestay'])?></td><td><?= esc($b['check_in'])?> – <?= esc($b['check_out'])?></td><td><?= money($b['total_price'])?></td><td><span class="booking-status-pill <?= strtolower(str_replace(' ', '-', (string) $b['status']))?>"><?= esc($b['status'])?></span></td><td><div class="booking-row-actions"><a class="mock-button outline table-action-button" href="?page=booking-detail&id=<?= (int) $b['booking_id']?>">Details</a><?php if (in_array($b['status'], ['Pending', 'Confirmed'], true) && $b['check_in'] > date('Y-m-d')) :
                                                                                                                                    ?><form method="post" onsubmit="return confirm('Cancel this upcoming booking? Any recorded payment will need a separate refund review.')"><input type="hidden" name="action" value="staff_cancel_booking"><input type="hidden" name="booking_id" value="<?= (int) $b['booking_id']?>"><input type="hidden" name="cancel_reason" value="Cancelled by staff"><button type="submit" class="mock-button danger table-action-button">Cancel booking</button></form><?php endif;?></div></td></tr><?php endforeach;?><?php if (! $rows) :
                                                                                                                                        ?><tr><td colspan="7">No bookings match these filters.</td></tr><?php endif;?></tbody></table></div><div class="table-pagination"><span><?= $bookingTotal?> bookings · Page <?= $bookingPage?> of <?= $bookingPages?></span><div><?php if ($bookingPage > 1) :
                                                                                                                                            ?><a class="mock-button outline" href="?<?= esc(http_build_query(array_merge($_GET, ['p' => $bookingPage - 1])))?>">Previous</a><?php endif;?><?php if ($bookingPage < $bookingPages) :
                                                                                                                                                ?><a class="mock-button outline" href="?<?= esc(http_build_query(array_merge($_GET, ['p' => $bookingPage + 1])))?>">Next</a><?php endif;?></div></div></section>

<?php endif; ?>

<?php if (in_array($page, ['booking-detail', 'my-booking'], true)) : ?>
<?php
// 没找到订单或照片时先用通用占位图。 / Start with the placeholder in case the booking or photo is missing.
$bookingDetailImage = 'assets/homestay-placeholder.svg';
if ($liveBooking) {
    // 计算顾客实际看到的订单状态。 / Determine the booking status shown to the customer.
    $bookingDisplayStatus = $liveBooking['status'];
    if (current_user()['role'] === 'User' && $bookingDisplayStatus === 'Cancelled' && (int) ($liveBooking['void_payment_count'] ?? 0) > 0 && (int) ($liveBooking['completed_payment_count'] ?? 0) === 0)
        $bookingDisplayStatus = 'Void';
    elseif ($bookingDisplayStatus === 'Confirmed' && $liveBooking['check_out'] <= date('Y-m-d') && (float) $liveBooking['paid_total'] >= (float) $liveBooking['total_price'])
        $bookingDisplayStatus = 'Completed';
    elseif ($bookingDisplayStatus === 'Confirmed' && $liveBooking['check_in'] <= date('Y-m-d') && $liveBooking['check_out'] > date('Y-m-d'))
        $bookingDisplayStatus = 'In progress';
    // 读取房源照片；找不到本地文件时保留占位图。 / Use the property photo when its file is available.
    $bookingDetailImage = (string) ($liveBooking['homestay_image'] ?? '');
    if (! preg_match('~^https?://~i', $bookingDetailImage) && ! is_file(dirname(__DIR__, 2) . '/' . ltrim($bookingDetailImage, '/')))
        $bookingDetailImage = 'assets/homestay-placeholder.svg';
}?>
<div class="screen-title"><div><span class="eyebrow">BOOKING DETAILS</span><h1><?= $liveBooking ? 'Booking ' . display_public_id('BKG', $liveBooking['booking_id']) : 'Booking not found'?></h1><?php if ($liveBooking) :
    ?><p><?= esc($liveBooking['homestay'] . ' · ' . $liveBooking['check_in'] . ' – ' . $liveBooking['check_out'])?></p><?php endif;?></div></div><?php if ($liveBooking) :
        ?><div class="two-panels"><section class="mock-panel"><h2>Reservation</h2><img class="booking-detail-property-photo" src="<?= esc($bookingDetailImage)?>" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?= esc($liveBooking['homestay'])?> homestay photo"><p><b><?= esc($liveBooking['customer'])?></b><br><?= esc($liveBooking['email'])?><br>Phone: <?= esc($liveBooking['customer_phone'])?></p><p><b><?= esc($liveBooking['homestay'])?></b><br><?= esc($liveBooking['address'])?></p><p><?= (int) $liveBooking['guests']?> guest<?= (int) $liveBooking['guests'] === 1 ? '' : 's'?> · <?= max(1, (int) ((strtotime($liveBooking['check_out']) - strtotime($liveBooking['check_in'])) / 86400))?> night<?= max(1, (int) ((strtotime($liveBooking['check_out']) - strtotime($liveBooking['check_in'])) / 86400)) === 1 ? '' : 's'?></p><p>Check-in: <?= esc(date('j M Y', strtotime($liveBooking['check_in'])))?> at <?= esc(date('g:i A', strtotime($liveBooking['check_in_time'])))?><br>Check-out: <?= esc(date('j M Y', strtotime($liveBooking['check_out'])))?> at <?= esc(date('g:i A', strtotime($liveBooking['check_out_time'])))?></p><div class="summary-stat"><span>Room total</span><b><?= money($liveBooking['room_total'])?></b></div><div class="summary-stat"><span>Rule discount</span><b>− <?= money($liveBooking['rule_discount'])?></b></div><div class="summary-stat"><span>Promotion <?= esc($liveBooking['promo'] ?? '')?></span><b>− <?= money($liveBooking['promo_discount'])?></b></div><div class="summary-stat"><span>Total:</span><b>RM <?= number_format((float) $liveBooking['total_price'], 2)?></b></div><?php if (! empty($liveBooking['special_requests'])) :
            ?><p class="booking-special-request"><b>Special request</b><br><?= nl2br(esc($liveBooking['special_requests']))?></p><?php endif;?><?php if (current_user()['role'] === 'Staff') :
                ?><?php if ($liveBooking['status'] === 'Pending' && (float) $liveBooking['paid_total'] < (float) $liveBooking['total_price']) :
                    ?><div class="booking-detail-actions"><a class="mock-button outline" href="?page=payments-admin&amp;booking_id=<?= (int) $liveBooking['booking_id']?>">View payment records</a></div><?php endif;?><?php if ($liveBooking['status'] === 'Pending' && (float) $liveBooking['paid_total'] < (float) $liveBooking['total_price']) :
                        ?><form class="mock-panel offline-payment-form customer-form" method="post"><input type="hidden" name="action" value="record_offline_payment"><input type="hidden" name="booking_id" value="<?= (int) $liveBooking['booking_id']?>"><h3>Record offline payment</h3><p>Use this after the customer pays outside StayEase. Verify the transfer or QR payment first. Dates remain available until you record the payment and confirm the booking.</p><label class="mock-field"><span>PAYMENT METHOD</span><select name="payment_method" required><option value="">Choose how the customer paid</option><option value="Bank Transfer">Bank transfer</option><option value="E-Wallet">E-wallet / QR code</option></select></label><button class="mock-button primary" type="submit">Record payment &amp; confirm booking</button></form><?php endif;?><?php elseif ($liveBooking['status'] === 'Cancelled') :
                            ?><?php if ((int) $liveBooking['completed_payment_count'] > 0) :
                                ?><a class="mock-button outline" href="?page=payments-customer&amp;booking_id=<?= (int) $liveBooking['booking_id']?>">View payment history</a><?php else :
                                    ?><p class="booking-payment-note">No payment was taken for this cancelled booking, so there is no receipt.</p><?php endif;?><?php elseif ($liveBooking['status'] === 'Checked-out') :
                                        ?><p class="booking-payment-note">Stay completed.</p><?php if ((int) $liveBooking['completed_payment_count'] > 0) :
                                            ?><a class="mock-button outline" href="?page=receipt&amp;id=<?= (int) $liveBooking['latest_payment_id']?>">View receipt</a><?php endif;?><?php elseif ($liveBooking['status'] === 'Confirmed') :
                                                ?><?php if ((float) $liveBooking['paid_total'] >= (float) $liveBooking['total_price']) :
                                                    ?><p class="booking-payment-note">Booking confirmed · payment is complete.</p><?php if ((int) $liveBooking['completed_payment_count'] > 0) :
                                                        ?><a class="mock-button outline" href="?page=receipt&amp;id=<?= (int) $liveBooking['latest_payment_id']?>">View receipt</a><?php endif;?><?php elseif ((int) $liveBooking['pending_payment_count'] > 0) :
                                                            ?><p class="booking-payment-note">This booking is marked confirmed, but a payment is still pending. Check its details before trying again.</p><a class="mock-button outline" href="?page=payment-detail&amp;id=<?= (int) $liveBooking['latest_pending_payment_id']?>">Review pending payment</a><a class="mock-button outline" href="?page=payments-customer&amp;booking_id=<?= (int) $liveBooking['booking_id']?>">View payment history</a><?php else :
                                                                ?><p class="booking-payment-note">This booking is marked confirmed, but no completed payment is recorded. Please contact staff before paying again.</p><a class="mock-button outline" href="?page=payments-customer&amp;booking_id=<?= (int) $liveBooking['booking_id']?>">View payment history</a><?php endif;?><?php elseif ((float) $liveBooking['paid_total'] >= (float) $liveBooking['total_price']) :
                                                                    ?><p class="booking-payment-note">Payment complete · no balance due.</p><?php else :
                                                                        ?><a class="mock-button outline" href="?page=payments-customer&amp;booking_id=<?= (int) $liveBooking['booking_id']?>">Continue payment</a><?php endif;?></section><section class="mock-panel"><h2>Booking status</h2><span class="booking-status-pill <?= strtolower(str_replace(' ', '-', (string) $bookingDisplayStatus))?>"><?= esc($bookingDisplayStatus)?></span><?php if ($liveBooking['cancel_request_status'] === 'Pending') :
                                                                            ?><p class="booking-payment-note">Cancellation request pending · <?= esc($liveBooking['cancel_reason'])?></p><?php elseif ($liveBooking['cancel_request_status'] === 'Rejected') :
                                                                                ?><p class="booking-payment-note">Previous cancellation request rejected · <?= esc($liveBooking['cancel_decision_reason'] ?: 'No decision reason recorded.')?></p><?php endif;?><?php if ($liveBooking['status'] === 'Cancelled' && ! empty($liveBooking['cancel_reason'])) :
                                                                                    ?><p class="booking-cancel-reason"><b>Cancellation reason</b><br><?= nl2br(esc($liveBooking['cancel_reason']))?></p><?php endif;?><?php if ($liveBooking['status'] === 'Cancelled' && ! empty($liveBooking['refund_request'])) :
                                                                                        ?><p class="booking-payment-note"><b>Refund status:</b> <?= esc($liveBooking['refund_request']['status'])?><?php if ((float) $liveBooking['refund_request']['requested_amount'] > 0) :
                                                                                            ?> · <?= money_precise($liveBooking['refund_request']['requested_amount'])?><?php endif;?></p><?php if (! empty($liveBooking['refund_request']['decision_reason'])) :
                                                                                                ?><p><?= esc($liveBooking['refund_request']['decision_reason'])?></p><?php endif;?><?php endif;?><?php if (current_user()['role'] === 'Staff') :
                                                                                                    ?>
    <?php if ($liveBooking['status'] === 'Cancelled') : ?>
        <p class="booking-payment-note">This booking has already been cancelled. Its status cannot be changed.</p>
    <?php else : ?>
        <form class="customer-form" method="post">
            <input type="hidden" name="action" value="change_booking_status">
            <input type="hidden" name="booking_id" value="<?= (int) $liveBooking['booking_id']?>">
            <label class="mock-field">
                <span>UPDATE STATUS</span>
                <select name="status" aria-describedby="booking-status-date-help">
                    <?php foreach (['Pending', 'Confirmed', 'Checked-in', 'Checked-out'] as $statusOption) : ?>
                        <option <?= $liveBooking['status'] === $statusOption ? 'selected' : ''?>><?= esc($statusOption)?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <p id="booking-status-date-help" class="booking-payment-note">Staff can check in on <?= esc(date('j M Y', strtotime($liveBooking['check_in'])))?> and check out on <?= esc(date('j M Y', strtotime($liveBooking['check_out'])))?>. You can update the status before the scheduled time on each date.</p>
            <button class="mock-button primary" type="submit">Save status</button>
        </form>
    <?php endif; ?>
    <?php if (in_array($liveBooking['status'], ['Pending', 'Confirmed'], true) && $liveBooking['check_in'] > date('Y-m-d')) :
                                                                                                            ?><form method="post" class="staff-cancel-booking-form" onsubmit="return confirm('Cancel this upcoming booking? Any recorded payment will need a separate refund review.')"><input type="hidden" name="action" value="staff_cancel_booking"><input type="hidden" name="booking_id" value="<?= (int) $liveBooking['booking_id']?>"><input type="hidden" name="cancel_reason" value="Cancelled by staff"><button class="mock-button danger" type="submit">Cancel booking</button></form><?php endif;?><?php elseif (in_array($liveBooking['status'], ['Pending', 'Confirmed'], true) && $liveBooking['check_in'] > date('Y-m-d')) :
                                                                                                                ?><form method="post" class="cancel-booking-form"><input type="hidden" name="action" value="cancel_booking"><input type="hidden" name="booking_id" value="<?= (int) $liveBooking['booking_id']?>"><button type="button" class="mock-button danger" data-cancel-dialog-open>Cancel booking</button><dialog class="cancel-booking-dialog" data-cancel-booking-dialog aria-label="Confirm booking cancellation"><h2>Cancel this booking?</h2><p><?= (int) $liveBooking['completed_payment_count'] > 0 ? 'Your booking will be cancelled immediately. The system calculates any refund from the cancellation policy, and staff must approve it before the refund is marked complete.' : 'This booking is unpaid. Cancel it now? No refund request is needed.'?></p><label class="mock-field"><span>REASON FOR CANCELLATION</span><select name="cancel_reason_option" data-cancel-reason required><option value="">Select a reason</option><?php foreach (cancellation_reason_options() as $reasonOption) :
                                                                                                                    ?><option value="<?= esc($reasonOption)?>"><?= esc($reasonOption)?></option><?php endforeach;?></select></label><label class="mock-field" data-cancel-other hidden><span>PLEASE EXPLAIN</span><textarea name="cancel_reason_other" maxlength="230" rows="3" placeholder="Tell us why you need to cancel" disabled></textarea></label><div class="cancel-dialog-actions"><button type="button" class="mock-button outline" data-cancel-dialog-close>Keep booking</button><button type="submit" class="mock-button danger">Cancel booking</button></div></dialog></form><?php endif;?><?php if ($liveBooking['status'] === 'Pending' && (float) $liveBooking['paid_total'] < (float) $liveBooking['total_price']) :
                                                                                                                        ?><p>Payment is due. Use the payment option in the reservation details to continue.</p><?php endif;?></section></div><?php else :
                                                                                                                            ?><div class="empty-state"><p>Use the page back button to return to bookings.</p></div><?php endif;?>

<?php endif; ?>

<?php if ($page === 'availability-calendar') : ?>
<?php $month = $_GET['month'] ?? date('Y-m');
                                                                                                                                if (! preg_match('/^\d{4}-\d{2}$/', $month))
                                                                                                                                    $month = date('Y-m');
                                                                                                                                $first = strtotime($month . '-01');
                                                                                                                                $monthStart = date('Y-m-01', $first);
                                                                                                                                $nextMonth = date('Y-m-01', strtotime('+1 month', $first));
                                                                                                                                $days = (int) date('t', $first);
                                                                                                                                $offset = ((int) date('N', $first)) - 1;
                                                                                                                                $calHome = (int) ($_GET['homestay_id'] ?? ($homestays[0]['homestay_id'] ?? 0));
                                                                                                                                $booked = [];
                                                                                                                                $blocked = [];
                                                                                                                                if ($pdo && $calHome) {
                                                                                                                                    $q = $pdo->prepare("SELECT check_in,check_out,status FROM bookings WHERE homestay_id=? AND status IN ('Confirmed','Checked-in') AND check_in < ? AND check_out > ?");
                                                                                                                                    $q->execute([$calHome, $nextMonth, $monthStart]);
                                                                                                                                    $booked = $q->fetchAll();
                                                                                                                                    $q = $pdo->prepare("SELECT start_date,end_date,reason FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?");
                                                                                                                                    $q->execute([$calHome, $nextMonth, $monthStart]);
                                                                                                                                    $blocked = $q->fetchAll();
                                                                                                                                }?>
<div class="screen-title"><div><span class="eyebrow">BOOKING & AVAILABILITY</span><h1>Availability calendar</h1><p>Confirmed bookings and blocked dates are unavailable to customers.</p></div><a class="mock-button primary" href="?page=blocked-date-form&amp;homestay_id=<?= $calHome?>">＋ Block dates</a></div><form class="toolbar-row" method="get"><input type="hidden" name="page" value="availability-calendar"><select name="homestay_id" onchange="this.form.submit()"><?php foreach ($homestays as $h) :
    ?><option value="<?= (int) $h['homestay_id']?>" <?= $calHome === (int) $h['homestay_id'] ? 'selected' : ''?>><?= esc($h['name'])?></option><?php endforeach;?></select><input type="month" name="month" value="<?= esc($month)?>"><button class="mock-button outline">View month</button><a class="mock-button outline" href="?page=availability-calendar&homestay_id=<?= $calHome?>&month=<?= date('Y-m', strtotime('-1 month', $first))?>">‹ Previous</a><a class="mock-button outline" href="?page=availability-calendar&homestay_id=<?= $calHome?>&month=<?= date('Y-m', strtotime('+1 month', $first))?>">Next ›</a></form><section class="mock-panel"><h2><?= esc(date('F Y', $first))?></h2><div class="calendar-scroll"><div class="calendar-grid"><?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $wd) :
        ?><div class="calendar-day head"><?= esc($wd)?></div><?php endforeach;?><?php for ($i = 0;$i < $offset;$i++) :
            ?><div class="calendar-day"></div><?php endfor;for ($d = 1;$d <= $days;$d++) :
                $date = sprintf('%s-%02d', $month, $d);
                $isBooked = false;
                $isBlocked = false;
                $label = '';
                foreach ($booked as $b)
                    if ($date >= $b['check_in'] && $date < $b['check_out']) {
                    $isBooked = true;
                    $label = $b['status'] === 'Confirmed' ? 'Booked' : $b['status'];
                }foreach ($blocked as $b)
                    if ($date >= $b['start_date'] && $date <= $b['end_date']) {
                    $isBlocked = true;
                    $label = $b['reason'];
                    }?><div class="calendar-day <?= $date < date('Y-m-d') ? 'past-day' : ($isBlocked ? 'blocked-day' : ($isBooked ? 'booked' : ''))?>"><?= $d?><?php if ($date < date('Y-m-d')) :
                        ?><small>Past</small><?php elseif ($label) :
                            ?><small><?= esc($label)?></small><?php endif;?></div><?php endfor;?></div></div><div class="calendar-legend" aria-label="Calendar availability key"><span class="legend-booked"><i class="booked-day"></i><b>Booked</b><small>Unavailable</small></span><span class="legend-blocked"><i class="blocked-day"></i><b>Blocked</b><small>Unavailable</small></span><span class="legend-available"><i class="free-day"></i><b>Available</b><small>Select these dates</small></span><span class="legend-past"><i class="past-day"></i><b>Past</b><small>Cannot be selected</small></span></div></section>

<?php endif; ?>

<?php if ($page === 'blocked-date-form') : ?>
<?php $blockId = (int) ($_GET['id'] ?? 0);
    $editBlock = null;
    if ($blockId && $pdo) {
        $q = $pdo->prepare("SELECT * FROM blocked_dates WHERE block_id=? AND status='Active'");
        $q->execute([$blockId]);
        $editBlock = $q->fetch() ?: null;
    }$requestedBlockHome = max(0, (int) ($_GET['homestay_id'] ?? 0));
    $validBlockHomeIds = array_map(static fn($homestay) => (int) $homestay['homestay_id'], $homestays);
    $defaultBlockHome = in_array($requestedBlockHome, $validBlockHomeIds, true) ? $requestedBlockHome : (int) ($homestays[0]['homestay_id'] ?? 0);
    $blockValues = $editBlock ?: ['homestay_id' => $defaultBlockHome, 'start_date' => '', 'end_date' => '', 'reason' => 'Maintenance', 'note' => ''];
    $blockFilter = max(0, (int) ($_GET['homestay_id'] ?? 0));
    $blocks = [];
    if ($pdo) {
        $blockSql = "SELECT d.*,h.name homestay,u.full_name staff FROM blocked_dates d JOIN homestays h ON h.homestay_id=d.homestay_id JOIN users u ON u.user_id=d.created_by WHERE d.status='Active'";
        $blockParams = [];
        if ($blockFilter) {
            $blockSql .= " AND d.homestay_id=?";
            $blockParams[] = $blockFilter;
        }$blockSql .= " ORDER BY d.start_date DESC";
        $q = $pdo->prepare($blockSql);
        $q->execute($blockParams);
        $blocks = $q->fetchAll();
    } ?>
<div class="screen-title"><div><span class="eyebrow">BOOKING & AVAILABILITY</span><h1><?= $editBlock ? 'Edit blocked dates' : 'Block dates'?></h1><p>Block dates for maintenance or private use. Active bookings cannot be overlapped.</p></div></div>
<?php if ($blockId && ! $editBlock) :
    ?><div class="empty-state"><h2>Active block not found</h2><p>Use the page back button to return to availability.</p></div><?php else : ?>
<div class="two-panels block-date-layout"><form class="mock-panel customer-form block-date-editor" method="post"><input type="hidden" name="action" value="<?= $editBlock ? 'update_block' : 'create_block'?>"><input type="hidden" name="block_id" value="<?= $blockId?>">
  <label class="mock-field"><span>HOMESTAY</span><select name="homestay_id" required><?php foreach ($homestays as $h) :
      ?><option value="<?= (int) $h['homestay_id']?>" <?= (int) $blockValues['homestay_id'] === (int) $h['homestay_id'] ? 'selected' : ''?>><?= esc($h['name'])?></option><?php endforeach;?></select></label>
  <div class="mock-form-grid"><label class="mock-field"><span>START DATE</span><input type="date" name="start_date" min="<?= date('Y-m-d')?>" value="<?= esc($blockValues['start_date'])?>" required></label><label class="mock-field"><span>END DATE (INCLUSIVE)</span><input type="date" name="end_date" min="<?= date('Y-m-d')?>" value="<?= esc($blockValues['end_date'])?>" required></label></div>
  <label class="mock-field"><span>REASON</span><select name="reason"><?php foreach (['Maintenance', 'Company Use', 'Other'] as $reason) :
      ?><option <?= $blockValues['reason'] === $reason ? 'selected' : ''?>><?= $reason?></option><?php endforeach;?></select></label><label class="mock-field"><span>NOTE</span><input name="note" value="<?= esc($blockValues['note'] ?? '')?>" maxlength="255"></label><div class="panel-actions"><button class="mock-button primary"><?= $editBlock ? 'Save changes' : 'Block dates'?></button><a class="mock-button outline" href="?page=availability-calendar">Cancel</a></div>
</form><section class="mock-panel block-date-details"><div class="panel-heading"><div><h2 id="current-blocks-heading">Current blocks</h2><p>Edit dates or remove a block from the calendar.</p></div></div><form class="toolbar-row block-date-filter" method="get"><input type="hidden" name="page" value="blocked-date-form"><select name="homestay_id"><option value="0">All homestays</option><?php foreach ($homestays as $h) :
    ?><option value="<?= (int) $h['homestay_id']?>" <?= (int) $h['homestay_id'] === $blockFilter ? 'selected' : ''?>><?= esc($h['name'])?></option><?php endforeach;?></select><button class="mock-button outline">Filter</button><a class="mock-button outline" href="?page=blocked-date-form">Clear</a></form>
<?php if ($blocks) : ?>
    <div class="current-blocks-list" role="region" aria-labelledby="current-blocks-heading" tabindex="0">
        <?php foreach ($blocks as $b) : ?>
            <div class="block-item">
                <b><?= esc($b['homestay'])?> · <?= esc($b['start_date'])?> – <?= esc($b['end_date'])?></b>
                <small><?= esc($b['reason'] . ($b['note'] ? ' · ' . $b['note'] : '') . ' · added by ' . $b['staff'])?></small>

                <div class="panel-actions">
                    <a class="mock-button outline" href="?page=blocked-date-form&id=<?= (int) $b['block_id']?>">Edit</a>
                    <form method="post" onsubmit="return confirm('Remove these blocked dates?')">
                        <input type="hidden" name="action" value="remove_block">
                        <input type="hidden" name="block_id" value="<?= (int) $b['block_id']?>">
                        <button class="mock-button danger">Remove</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else : ?>
    <p>No active date blocks.</p>
<?php endif; ?>
</section></div><?php endif; ?>

<?php endif; ?>
