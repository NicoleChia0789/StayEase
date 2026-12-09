<?php
// 顾客预订时使用的日期日历。 / Customer calendar for choosing stay dates.
// 这些资料由主路由和数据库模块提供。 / The router and database module provide these shared values.
global $homestays, $customers, $pdo;
$activeHomes = array_values(array_filter($homestays, static fn($item) => $item['status'] === 'Active'));
$calendarReturnPage = $page === 'stay' ? 'stay' : 'booking-flow';
$calendarDraft = $calendarReturnPage === 'stay' ? ($activeDraft ?? null) : null;
if ($calendarReturnPage !== 'stay' && ! empty($_GET['draft']) && current_user() && current_user()['role'] === 'User' && $pdo) {
    $draftQuery = $pdo->prepare('SELECT * FROM booking_drafts WHERE draft_id=? AND user_id=?');
    $draftQuery->execute([(int) $_GET['draft'], current_user()['user_id']]);
    $calendarDraft = $draftQuery->fetch() ?: null;
}
$calendarHomeId = $calendarReturnPage === 'stay' ? (int) ($stay['homestay_id'] ?? $_GET['id'] ?? 0) : (int) ($_GET['homestay_id'] ?? $calendarDraft['homestay_id'] ?? ($activeHomes[0]['homestay_id'] ?? 0));
$calendarHome = null;
foreach ($activeHomes as $item)
    if ((int) $item['homestay_id'] === $calendarHomeId) {
    $calendarHome = $item;
    break;
    }
$requestedIn = $_GET['check_in'] ?? ($calendarDraft['check_in'] ?? '');
$requestedOut = $_GET['check_out'] ?? ($calendarDraft['check_out'] ?? '');
$calendarMonth = $_GET['month'] ?? (preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedIn) ? substr($requestedIn, 0, 7) : date('Y-m'));
if (! preg_match('/^\d{4}-\d{2}$/', $calendarMonth))
    $calendarMonth = date('Y-m');
$calendarFirst = strtotime($calendarMonth . '-01');
$calendarStart = date('Y-m-01', $calendarFirst);
$calendarNext = date('Y-m-01', strtotime('+1 month', $calendarFirst));
$calendarDays = (int) date('t', $calendarFirst);
$calendarOffset = (int) date('N', $calendarFirst) - 1;
$calendarGridStart = date('Y-m-d', strtotime('-' . $calendarOffset . ' days', $calendarFirst));
$calendarGridCount = (int) (ceil(($calendarOffset + $calendarDays) / 7) * 7);
$calendarGridEnd = date('Y-m-d', strtotime('+' . $calendarGridCount . ' days', strtotime($calendarGridStart)));
$calendarBookings = [];
$calendarBlocks = [];
if ($pdo && $calendarHomeId) {
    $q = $pdo->prepare("SELECT check_in,check_out,status FROM bookings WHERE homestay_id=? AND status IN ('Pending','Confirmed','Checked-in') AND check_in < ? AND check_out > ?");
    $q->execute([$calendarHomeId, $calendarGridEnd, $calendarGridStart]);
    $calendarBookings = $q->fetchAll();
    $q = $pdo->prepare("SELECT start_date,end_date FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?");
    $q->execute([$calendarHomeId, $calendarGridEnd, $calendarGridStart]);
    $calendarBlocks = $q->fetchAll();
    $q = $pdo->prepare("SELECT rule_type,start_date,end_date,min_nights,adjust_percent FROM pricing_rules WHERE status='Active' AND (homestay_id=? OR homestay_id IS NULL)");
    $q->execute([$calendarHomeId]);
    $calendarPricingRules = $q->fetchAll();
}
$calendarPricingRules = $calendarPricingRules ?? [];
$calendarGuestCount = max(1, (int) ($_GET['guests'] ?? $calendarDraft['guests'] ?? 2));
$availabilityChecked = false;
$stayDatesAvailable = null;
$calendarQuote = null;
$calendarInputMessages = [];
$calendarDateFormatsValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedIn) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedOut);
if ($calendarDraft && ! $calendarHome)
    $calendarInputMessages[] = 'The homestay saved in this draft is no longer available. Your draft is kept; choose another active homestay to continue.';
if ($calendarHome && $calendarGuestCount > (int) $calendarHome['capacity'])
    $calendarInputMessages[] = 'This homestay accommodates up to ' . (int) $calendarHome['capacity'] . ' guests. Reduce the guest count or choose another homestay.';
if (($requestedIn || $requestedOut) && ! $calendarDateFormatsValid)
    $calendarInputMessages[] = 'Choose a valid check-in and check-out date.';
elseif ($calendarDateFormatsValid && $requestedIn < date('Y-m-d'))
    $calendarInputMessages[] = 'The saved check-in date has passed. Select new dates to continue.';
elseif ($calendarDateFormatsValid && $requestedOut <= $requestedIn)
    $calendarInputMessages[] = 'Check-out must be later than check-in.';
if ($pdo && $calendarHomeId && $calendarHome && $calendarDateFormatsValid && $requestedIn >= date('Y-m-d') && $requestedOut > $requestedIn && $calendarGuestCount <= (int) $calendarHome['capacity']) {
    $availabilityChecked = true;
    $q = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE homestay_id=? AND status IN ('Pending','Confirmed','Checked-in') AND check_in < ? AND check_out > ?");
    $q->execute([$calendarHomeId, $requestedOut, $requestedIn]);
    $reserved = (int) $q->fetchColumn();
    $q = $pdo->prepare("SELECT COUNT(*) FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?");
    $q->execute([$calendarHomeId, $requestedOut, $requestedIn]);
    $blocked = (int) $q->fetchColumn();
    $stayDatesAvailable = $reserved + $blocked === 0;
    if ($calendarHome) {
        $nights = (int) ((strtotime($requestedOut) - strtotime($requestedIn)) / 86400);
        $roomTotal = 0.0;
        $longDiscount = 0.0;
        for ($stamp = strtotime($requestedIn);$stamp < strtotime($requestedOut);$stamp = strtotime('+1 day', $stamp)) {
            $date = date('Y-m-d', $stamp);
            $rate = (float) $calendarHome['base_price'];
            foreach ($calendarPricingRules as $rule) {
                if ($rule['rule_type'] === 'Seasonal' && $rule['start_date'] <= $date && $rule['end_date'] >= $date)
                    $rate *= 1 + (float) $rule['adjust_percent'] / 100;
                if ($rule['rule_type'] === 'Weekend' && (int) date('N', $stamp) >= 6)
                    $rate *= 1 + (float) $rule['adjust_percent'] / 100;
            }$roomTotal += $rate;
        }foreach ($calendarPricingRules as $rule)
            if ($rule['rule_type'] === 'Long Stay' && $nights >= (int) $rule['min_nights'])
            $longDiscount = max($longDiscount, $roomTotal * (float) $rule['adjust_percent'] / -100);
        $calendarQuote = ['nights' => $nights, 'room_total' => $roomTotal, 'long_discount' => $longDiscount, 'total' => max(0, $roomTotal - $longDiscount)];
    }
}
// 功能：建立切换日历月份的网址，并保留当前预订条件。输入：目标月份。输出：完整站内网址。
// Purpose: Build a month-navigation URL while keeping stay filters. Input: target month. Output: internal URL.
$monthLink = static function (string $month) use ($calendarHomeId, $calendarReturnPage, $requestedIn, $requestedOut, $calendarDraft): string{
    $params = ['page' => $calendarReturnPage, 'month' => $month];
    $params[$calendarReturnPage === 'stay' ? 'id' : 'homestay_id'] = $calendarHomeId;
    if ($requestedIn)
        $params['check_in'] = $requestedIn;
    if ($requestedOut)
        $params['check_out'] = $requestedOut;
    if (! empty($calendarDraft['draft_id']))
        $params['draft'] = (int) $calendarDraft['draft_id'];
    $guests = (int) ($_GET['guests'] ?? $calendarDraft['guests'] ?? 0);
    if ($guests)
        $params['guests'] = $guests;
    $promo = trim((string) ($_GET['promo_code'] ?? $calendarDraft['promo_code'] ?? ''));
    if ($promo !== '')
        $params['promo_code'] = $promo;
    $requests = trim((string) ($_GET['special_requests'] ?? $calendarDraft['special_requests'] ?? ''));
    if ($requests !== '')
        $params['special_requests'] = $requests;
    return '?' . http_build_query($params);
};
?>
<section class="mock-panel customer-calendar-panel">
  <?php if ($calendarReturnPage !== 'stay') :
      ?><form class="calendar-search-form" method="get" action="">
    <input type="hidden" name="page" value="booking-flow"><input type="hidden" name="month" value="<?= esc($calendarMonth)?>"><input type="hidden" name="draft" value="<?= (int) ($calendarDraft['draft_id'] ?? 0)?>"><input type="hidden" name="promo_code" value="<?= esc($_GET['promo_code'] ?? $calendarDraft['promo_code'] ?? '')?>"><input type="hidden" name="special_requests" value="<?= esc($_GET['special_requests'] ?? $calendarDraft['special_requests'] ?? '')?>">
    <label class="mock-field"><span>HOMESTAY</span><select name="homestay_id" required><?php foreach ($activeHomes as $item) :
        ?><option value="<?= (int) $item['homestay_id']?>" <?= (int) $item['homestay_id'] === $calendarHomeId ? 'selected' : ''?>><?= esc($item['name'] . ' · ' . $item['city'])?></option><?php endforeach;?></select></label>
    <label class="mock-field"><span>CHECK-IN</span><input name="check_in" type="date" min="<?= date('Y-m-d')?>" value="<?= esc($requestedIn)?>" required></label>
    <label class="mock-field"><span>CHECK-OUT</span><input name="check_out" type="date" min="<?= date('Y-m-d', strtotime('+1 day'))?>" value="<?= esc($requestedOut)?>" required></label>
    <label class="mock-field"><span>GUESTS</span><input name="guests" type="number" min="1" max="<?= (int) ($calendarHome['capacity'] ?? 1)?>" value="<?= max(1, (int) ($_GET['guests'] ?? $calendarDraft['guests'] ?? 2))?>" required></label>
    <button class="mock-button primary" type="submit">Check availability</button>
  </form><?php else :
      ?><div class="calendar-property-summary"><b><?= esc($calendarHome['name'] ?? 'Homestay')?></b><span><?= esc(($calendarHome['city'] ?? '') . ', ' . ($calendarHome['state'] ?? ''))?></span></div><form class="calendar-search-form customer-stay-search" method="get"><input type="hidden" name="page" value="stay"><input type="hidden" name="id" value="<?= $calendarHomeId?>"><input type="hidden" name="month" value="<?= esc($calendarMonth)?>"><label class="mock-field"><span>CHECK-IN</span><input name="check_in" type="date" min="<?= date('Y-m-d')?>" value="<?= esc($requestedIn)?>" required></label><label class="mock-field"><span>CHECK-OUT</span><input name="check_out" type="date" min="<?= date('Y-m-d', strtotime('+1 day'))?>" value="<?= esc($requestedOut)?>" required></label><label class="mock-field"><span>GUESTS</span><input name="guests" type="number" min="1" max="<?= (int) ($calendarHome['capacity'] ?? 1)?>" value="<?= max(1, (int) ($_GET['guests'] ?? $calendarDraft['guests'] ?? 2))?>" required></label><button class="mock-button primary" type="submit">Check availability</button></form><?php endif;?>
  <?php if ($availabilityChecked) :
      ?><div class="availability-result <?= $stayDatesAvailable ? 'available-result' : 'unavailable-result' ?>" role="status"><?= $stayDatesAvailable ? 'These dates are available. Continue to request this stay.' : 'These dates are not available. Choose other dates from the calendar.'?></div><?php elseif ($calendarInputMessages) :
          ?><div class="availability-result unavailable-result" role="status"><ul><?php foreach (array_unique($calendarInputMessages) as $message) :
              ?><li><?= esc($message)?></li><?php endforeach;?></ul><?php if ($calendarDraft && ! $calendarHome) :
                  ?><a class="button button-dark" href="?page=stays&amp;draft=<?= (int) $calendarDraft['draft_id']?>">Choose another homestay</a><?php endif;?></div><?php endif;?>
  <?php if ($calendarHome) :?>
  <div class="customer-calendar-toolbar"><a class="mock-button outline" href="<?= esc($monthLink(date('Y-m', strtotime('-1 month', $calendarFirst))))?>" aria-label="Previous month">‹ Previous</a><h3><?= esc(date('F Y', $calendarFirst))?></h3><a class="mock-button outline" href="<?= esc($monthLink(date('Y-m', strtotime('+1 month', $calendarFirst))))?>" aria-label="Next month">Next ›</a></div>
  <p class="calendar-selection-note" data-calendar-selection-note role="status" aria-live="polite"><?php if ($requestedIn && $requestedOut && $requestedOut > $requestedIn) :
      ?>Selected stay: <?= esc(date('j M', strtotime($requestedIn)))?> – <?= esc(date('j M Y', strtotime($requestedOut)))?>.<?php else :
          ?>Select a check-in and check-out date to see an estimate.<?php endif;?></p>
  <div class="calendar-grid customer-calendar-grid" aria-label="Availability for <?= esc($calendarHome['name'])?>">
    <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday) :
        ?><div class="calendar-day head"><?= esc($weekday)?></div><?php endforeach;?>
    <?php for ($cell = 0;$cell < $calendarGridCount;$cell++) :
        $date = date('Y-m-d', strtotime('+' . $cell . ' days', strtotime($calendarGridStart)));
        $dateMonth = substr($date, 0, 7);
        $booked = false;
        $blocked = false;
        foreach ($calendarBookings as $booking)
            if ($date >= $booking['check_in'] && $date < $booking['check_out']) {
            $booked = true;
            break;
        }foreach ($calendarBlocks as $range)
            if ($date >= $range['start_date'] && $date <= $range['end_date']) {
            $blocked = true;
            break;
        }$past = $date < date('Y-m-d');
        $dayClass = $past ? 'past-day' : ($blocked ? 'blocked-day' : ($booked ? 'booked' : 'available-day'));
        $selectedClass = $date === $requestedIn ? ' selected-arrival' : ($date === $requestedOut ? ' selected-departure' : '');
        $disabled = $blocked || $booked || $past;
        $dayRate = (float) ($calendarHome['base_price'] ?? 0);
        foreach ($calendarPricingRules as $priceRule) {
            if ($priceRule['rule_type'] === 'Seasonal' && $priceRule['start_date'] <= $date && $priceRule['end_date'] >= $date)
                $dayRate *= 1 + (float) $priceRule['adjust_percent'] / 100;
            if ($priceRule['rule_type'] === 'Weekend' && (int) date('N', strtotime($date)) >= 6)
                $dayRate *= 1 + (float) $priceRule['adjust_percent'] / 100;
        }$dayRate = max(0, $dayRate);?>
      <button class="calendar-day customer-calendar-day <?= $dayClass . $selectedClass . ($dateMonth === $calendarMonth ? '' : ' outside-month')?>" type="button" data-calendar-date="<?= esc($date)?>" data-nightly-rate="<?= number_format($dayRate, 2, '.', '')?>" <?= $disabled ? 'disabled' : ''?> aria-label="<?= esc(date('l, j F Y', strtotime($date)) . ($past ? ', past date' : ($blocked ? ', blocked' : ($booked ? ', booked' : ', available at ' . money($dayRate) . ' per night'))))?>"><span><?= (int) date('j', strtotime($date))?></span><?php if ($past) :
          ?><small>Past</small><?php elseif ($blocked) :
              ?><small>Blocked</small><?php elseif ($booked) :
                  ?><small>Booked</small><?php else :
                      ?><small class="calendar-day-price"><?= money($dayRate)?></small><?php endif;?></button>
    <?php endfor;?>
  </div>
  <div class="calendar-legend" aria-label="Calendar availability key"><span class="legend-booked"><i class="booked-day"></i><b>Booked</b><small>Unavailable</small></span><span class="legend-blocked"><i class="blocked-day"></i><b>Blocked</b><small>Unavailable</small></span><span class="legend-available"><i class="free-day"></i><b>Available</b><small>Select these dates</small></span><span class="legend-past"><i class="past-day"></i><b>Past</b><small>Cannot be selected</small></span></div><p class="calendar-price-note">Available dates show the nightly rate. Seasonal and weekend rules are included; promotions are applied at booking.</p>
  <div class="calendar-estimate" data-calendar-estimate data-base-price="<?= number_format((float) ($calendarHome['base_price'] ?? 0), 2, '.', '')?>" data-long-stay-rules="<?= esc(json_encode(array_values(array_map(static fn($rule) => ['nights' => (int) $rule['min_nights'], 'percent' => (float) $rule['adjust_percent']], array_filter($calendarPricingRules, static fn($rule) => $rule['rule_type'] === 'Long Stay')))))?>" data-quote-nights="<?= (int) ($calendarQuote['nights'] ?? 0) ?>" data-quote-total="<?= number_format((float) ($calendarQuote['total'] ?? 0), 2, '.', '')?>" data-quote-room="<?= number_format((float) ($calendarQuote['room_total'] ?? 0), 2, '.', '')?>" data-quote-discount="<?= number_format((float) ($calendarQuote['long_discount'] ?? 0), 2, '.', '')?>"><strong>Estimated total</strong><span data-calendar-total><?php if ($calendarQuote) :
      ?><?= money($calendarQuote['total'])?> for <?= $calendarQuote['nights']?> night<?= ($calendarQuote['nights'] === 1 ? '' : 's')?><?php else :
          ?>Choose your dates to calculate<?php endif;?></span><small data-calendar-breakdown><?php if ($calendarQuote) :
              ?>Room <?= money($calendarQuote['room_total'])?><?= ($calendarQuote['long_discount'] > 0 ? ' · Long-stay discount −' . money($calendarQuote['long_discount']) : '')?><?php else :
                  ?>Nightly prices include active weekend and seasonal rules.<?php endif;?></small></div>
  <?php else :
      ?><p class="empty-hint">There are no active homestays available to book.</p><?php endif;?>
</section>
<?php if ($availabilityChecked && $stayDatesAvailable && current_user() && in_array(current_user()['role'], ['User', 'Customer'], true)) :
    $guestCount = max(1, (int) ($_GET['guests'] ?? $calendarDraft['guests'] ?? 2));
    $reviewParams = ['page' => 'booking-flow', 'step' => 'review', 'homestay_id' => $calendarHomeId, 'check_in' => $requestedIn, 'check_out' => $requestedOut, 'guests' => $guestCount, 'draft' => (int) ($calendarDraft['draft_id'] ?? 0), 'promo_code' => $_GET['promo_code'] ?? $calendarDraft['promo_code'] ?? '', 'special_requests' => $_GET['special_requests'] ?? $calendarDraft['special_requests'] ?? ''];?><div class="customer-calendar-actions"><form method="post"><input type="hidden" name="action" value="save_draft"><input type="hidden" name="draft_id" value="<?= (int) ($calendarDraft['draft_id'] ?? 0)?>"><input type="hidden" name="homestay_id" value="<?= $calendarHomeId?>"><input type="hidden" name="check_in" value="<?= esc($requestedIn)?>"><input type="hidden" name="check_out" value="<?= esc($requestedOut)?>"><input type="hidden" name="guests" value="<?= $guestCount?>"><input type="hidden" name="promo_code" value="<?= esc($reviewParams['promo_code'])?>"><input type="hidden" name="special_requests" value="<?= esc($reviewParams['special_requests'])?>"><button class="mock-button outline" type="submit">Save as draft</button></form><a class="mock-button primary" href="?<?= esc(http_build_query($reviewParams))?>">Continue booking <span aria-hidden="true">→</span></a></div><?php endif;?>
<?php if ($calendarReturnPage !== 'stay' && $availabilityChecked && $stayDatesAvailable && current_user() && current_user()['role'] === 'Staff') :
        ?><form class="mock-panel form-narrow customer-form booking-request-form" method="post"><input type="hidden" name="action" value="create_booking"><input type="hidden" name="homestay_id" value="<?= $calendarHomeId?>"><input type="hidden" name="check_in" value="<?= esc($requestedIn)?>"><input type="hidden" name="check_out" value="<?= esc($requestedOut)?>"><label class="mock-field"><span>GUEST ACCOUNT</span><select name="customer_id" required><option value="">Select customer</option><?php foreach ($customers as $c) :
            ?><option value="<?= (int) $c['user_id']?>"><?= esc($c['full_name'] . ' · ' . $c['email'])?></option><?php endforeach;?></select></label><button class="mock-button primary" type="submit">Create booking</button></form><?php endif;?>
<?php if ($availabilityChecked && $stayDatesAvailable && ! current_user()) :
                $next = '?page=' . $calendarReturnPage . '&id=' . $calendarHomeId . '&check_in=' . rawurlencode($requestedIn) . '&check_out=' . rawurlencode($requestedOut) . '&guests=' . (int) ($_GET['guests'] ?? 2);?><div class="availability-note">These dates are available. <a href="?page=login&amp;next=<?= rawurlencode($next)?>">Sign in to request this stay</a>.</div><?php endif;?>




