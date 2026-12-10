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
    $homestays = $pdo->query("SELECT h.*,(SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image,COALESCE((SELECT AVG(r.rating) FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE b.homestay_id=h.homestay_id AND r.status='Visible' AND r.is_demo=0 AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURDATE()))),0) rating,(SELECT COUNT(*) FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE b.homestay_id=h.homestay_id AND r.status='Visible' AND r.is_demo=0 AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURDATE()))) review_count FROM homestays h WHERE h.name NOT LIKE 'Sample property %' AND h.name NOT IN ('The Tides Langkawi','Sawah Padi Cottage','Kasih Heritage Loft','Bukit Hijau Hillside House','Sora Glasshouse','Awan Rainforest House','Gua Villa Ipoh','Sekinchan Paddy Cabin','Riverside Melaka Townhouse','Desaru Beach House','Kinabalu Seaview Suite','Semporna Island Cabin') ORDER BY h.status='Active' DESC,h.name")->fetchAll();
    $customers = $pdo->query("SELECT user_id,full_name,email FROM users WHERE role='User' AND status='Active' ORDER BY full_name")->fetchAll();
    $paymentCustomers = $pdo->query("SELECT user_id,full_name,email FROM users WHERE role='User' ORDER BY full_name")->fetchAll();
    $homestayFilterOptions = $pdo->query("SELECT homestay_id,name FROM homestays WHERE name NOT LIKE 'Sample property %' ORDER BY name")->fetchAll();
    $promos = $pdo->query('SELECT p.*,(SELECT COUNT(*) FROM bookings b WHERE b.promo_id=p.promo_id AND b.status<>\'Cancelled\') used FROM promo_codes p WHERE p.deleted_at IS NULL ORDER BY p.created_at DESC')->fetchAll();
}
$id = (int) ($_GET['id'] ?? 0);
$liveBooking = null;
$livePayment = null;
$livePromo = null;
$liveHomestay = null;
$liveRule = null;
$paymentSuccess = null;
if ($pdo && $id && $page === 'payment-success') {
    $q = $pdo->prepare("SELECT p.payment_id,p.amount,p.reference_no,p.payment_method,p.paid_at,b.booking_id,b.user_id,b.status booking_status,h.name homestay FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE p.payment_id=? AND (b.user_id=? OR ?) AND (p.remarks IS NULL OR p.remarks NOT LIKE 'Demo assignment fixture%')");
    $q->execute([$id, current_user()['user_id'], current_user()['role'] === 'Staff']);
    $paymentSuccess = $q->fetch() ?: null;
}
if ($pdo && $id) {
    if (in_array($page, ['booking-detail', 'my-booking'], true)) {
        $q = $pdo->prepare("SELECT b.*,u.full_name customer,u.email,u.phone customer_phone,h.name homestay,h.city,h.state,h.address,h.check_in_time,h.check_out_time,(SELECT image_path FROM homestay_images hi WHERE hi.homestay_id=h.homestay_id ORDER BY hi.is_cover DESC,hi.sort_order LIMIT 1) homestay_image,p.code promo,(SELECT COALESCE(SUM(pay.amount-pay.refund_amount),0) FROM payments pay WHERE pay.booking_id=b.booking_id AND pay.status IN ('Paid','Partially Refunded')) paid_total,(SELECT COUNT(*) FROM payments pay2 WHERE pay2.booking_id=b.booking_id AND pay2.status IN ('Paid','Partially Refunded','Refunded')) completed_payment_count,(SELECT MAX(pay3.payment_id) FROM payments pay3 WHERE pay3.booking_id=b.booking_id AND pay3.status IN ('Paid','Partially Refunded','Refunded')) latest_payment_id,(SELECT COUNT(*) FROM payments pay4 WHERE pay4.booking_id=b.booking_id AND pay4.status='Pending') pending_payment_count,(SELECT MAX(pay5.payment_id) FROM payments pay5 WHERE pay5.booking_id=b.booking_id AND pay5.status='Pending') latest_pending_payment_id FROM bookings b JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id LEFT JOIN promo_codes p ON p.promo_id=b.promo_id WHERE b.booking_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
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
            $q = $pdo->prepare('SELECT p.*,b.user_id,b.status booking_status,b.total_price,b.room_total,b.rule_discount,b.promo_discount,b.booking_id,b.check_in,b.check_out,b.guests,u.full_name customer,u.email,u.phone customer_phone,h.name homestay,(SELECT image_path FROM homestay_images hi WHERE hi.homestay_id=h.homestay_id ORDER BY hi.is_cover DESC,hi.sort_order LIMIT 1) homestay_image,h.address,h.check_in_time,h.check_out_time FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE p.payment_id=? AND (b.user_id=? OR ?) AND (p.remarks IS NULL OR p.remarks NOT LIKE \'Demo assignment fixture%\')');
            $q->execute([$id, current_user()['user_id'], current_user()['role'] === 'Staff']);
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
<?php if ($page === 'profile') :
    $q = $pdo ? $pdo->prepare('SELECT full_name,email,phone,travel_preference,created_at,status FROM users WHERE user_id=?') : null;
    $profile = null;
    if ($q) {
        $q->execute([current_user()['user_id']]);
        $profile = $q->fetch();
    }
    ?>
<div class="screen-title profile-page-title"><div><span class="eyebrow">STAYEASE MEMBER</span><h1><?= esc(explode(' ', trim($profile['full_name'] ?? 'Member'))[0])?>’s profile</h1><p>Personal details, password and account controls.</p></div></div>
<?php if ($profile) :
    ?><section class="mock-panel profile-member-card"><span class="profile-member-avatar"><?= esc(strtoupper(substr(preg_replace('/\s+/', '', $profile['full_name']), 0, 2)))?></span><div><h2><?= esc($profile['full_name'])?></h2><p>StayEase member · <?= esc($profile['email'])?></p></div><a class="mock-button outline" href="#profile-details">Edit profile</a></section><section class="mock-panel spaced" id="profile-details"><div class="panel-heading"><div><h2>Personal details</h2><p>Customer ID <?= display_public_id('USR', current_user()['user_id'])?> · Member since <?= esc(date('j M Y', strtotime($profile['created_at'])))?></p></div><span class="pill <?= $profile['status'] === 'Active' ? 'active' : 'inactive' ?>"><?= esc($profile['status'])?></span></div><form class="customer-form profile-details-grid" method="post"><input type="hidden" name="action" value="save_profile"><label class="mock-field"><span>FULL NAME</span><input name="full_name" autocomplete="name" value="<?= esc($profile['full_name'])?>" maxlength="100" required></label><label class="mock-field"><span>EMAIL</span><input type="email" name="email" autocomplete="email" value="<?= esc($profile['email'])?>" maxlength="100" required></label><label class="mock-field"><span>PHONE</span><input name="phone" autocomplete="tel" value="<?= esc(display_malaysia_phone((string) $profile['phone']))?>" maxlength="20" required></label><label class="mock-field"><span>TRAVEL PREFERENCE</span><input name="travel_preference" value="<?= esc($profile['travel_preference'] ?? '')?>" maxlength="255" placeholder="Beachfront · Relaxing"></label><button class="mock-button primary profile-save-button">Save profile</button></form></section>
<section class="mock-panel form-narrow spaced" id="password"><h2>Change password</h2><p class="panel-copy">Use your current password to set a new one. Passwords need at least 8 characters.</p><form class="customer-form" method="post"><input type="hidden" name="action" value="change_password"><label class="mock-field"><span>CURRENT PASSWORD</span><input type="password" name="current_password" autocomplete="current-password" required></label><label class="mock-field"><span>NEW PASSWORD</span><input type="password" name="new_password" minlength="8" autocomplete="new-password" required></label><label class="mock-field"><span>CONFIRM NEW PASSWORD</span><input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></label><button class="mock-button primary">Change password</button></form></section>
<?php if (current_user()['role'] === 'User') :
    ?><section class="mock-panel form-narrow spaced account-danger-zone" id="deactivate"><h2>Deactivate customer account</h2><p class="panel-copy">You will be signed out and will no longer be able to book. Your existing booking history will be retained.</p><form class="customer-form" method="post" onsubmit="return confirm('Deactivate your StayEase account? You can contact staff to reactivate it.')"><input type="hidden" name="action" value="deactivate_account"><label class="mock-field"><span>CONFIRM WITH YOUR CURRENT PASSWORD</span><input type="password" name="current_password" autocomplete="current-password" required></label><button class="mock-button danger">Deactivate my account</button></form></section><?php endif;?><?php endif;?>
<?php elseif ($page === 'homestays-admin') : ?>
<div class="screen-title"><div><span class="eyebrow">HOMESTAY MANAGEMENT</span><h1>Homestay inventory</h1><p>Manage the listings customers can browse and book.</p></div><a class="mock-button primary" href="?page=homestay-form">＋ Add homestay</a></div>
<?php
    $activeListingCount = count(array_filter($homestays, static fn($item) => $item['status'] === 'Active'));
    $inactiveListingCount = count($homestays) - $activeListingCount;
    $inventoryStates = array_values(array_unique(array_map('stay_state_for_home', $homestays)));
    sort($inventoryStates, SORT_NATURAL | SORT_FLAG_CASE);
    $inventoryStateFilter = trim((string) ($_GET['state'] ?? ''));
    $inventoryHomestays = $inventoryStateFilter === ''
        ? $homestays
        : array_values(array_filter($homestays, static fn($item) => strcasecmp(stay_state_for_home($item), $inventoryStateFilter) === 0));
?>
<p class="listing-inventory-meta"><?= count($homestays)?> saved properties · <?= $activeListingCount?> bookable · <?= $inactiveListingCount?> inactive, kept for history</p>
<form class="toolbar-row staff-listing-filter" method="get">
    <input type="hidden" name="page" value="homestays-admin">
    <label class="mock-field"><span>FILTER BY STATE / REGION</span><select name="state">
        <option value="">All regions</option>
        <?php foreach ($inventoryStates as $stateOption) : ?>
            <option value="<?= esc($stateOption)?>" <?= strcasecmp($inventoryStateFilter, $stateOption) === 0 ? 'selected' : ''?>><?= esc($stateOption)?></option>
        <?php endforeach;?>
    </select></label>
    <button class="mock-button outline" type="submit">Apply filter</button>
    <?php if ($inventoryStateFilter !== '') : ?><a class="mock-button outline" href="?page=homestays-admin">Clear</a><?php endif;?>
</form>
<section class="homestay-manager-list" aria-label="Homestay listings">
<?php foreach ($inventoryHomestays as $h) :
    $managerImage = (string) ($h['image'] ?? '');
    if (! preg_match('~^https?://~i', $managerImage) && ! is_file(__DIR__ . '/' . ltrim($managerImage, '/')))
        $managerImage = 'assets/homestay-placeholder.svg';?><article class="homestay-manager-card"><a class="manager-card-photo" href="?page=homestay-form&id=<?= (int) $h['homestay_id']?>"><img src="<?= esc($managerImage)?>" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?= esc($h['name'])?> property photo"></a><div class="manager-card-name"><span class="eyebrow"><?= esc(strtoupper(stay_state_for_home($h)))?></span><h2><?= esc($h['name'])?></h2><p><?= (int) $h['bedrooms'] > 0 ? (int) $h['bedrooms'] . ' ' . ((int) $h['bedrooms'] === 1 ? 'bedroom' : 'bedrooms') : 'Studio'?> · <?= (float) $h['bathrooms']?> <?= (float) $h['bathrooms'] === 1.0 ? 'bathroom' : 'bathrooms'?> · Up to <?= (int) $h['capacity']?> guests</p></div><div class="manager-card-price"><small>PRICE / NIGHT</small><b><?= money($h['base_price'])?></b><span><?= (int) $h['review_count'] > 0 ? '★ ' . number_format((float) $h['rating'], 1) . ' · ' . (int) $h['review_count'] . ' reviews' : 'New listing'?></span></div><span class="manager-status <?= strtolower(esc($h['status']))?>"><?= esc($h['status'] === 'Active' ? 'Available' : $h['status'])?></span><div class="manager-card-actions"><a class="mock-button outline" href="?page=homestay-form&id=<?= (int) $h['homestay_id']?>">View or edit details</a><form method="post" onsubmit="return confirm('Remove this homestay? Booking and draft history will be preserved; records with history will be marked unavailable.')"><input type="hidden" name="action" value="delete_homestay"><input type="hidden" name="homestay_id" value="<?= (int) $h['homestay_id']?>"><button type="submit" class="mock-button danger">Remove homestay</button></form></div></article><?php endforeach;?>
<?php if (! $inventoryHomestays) :
        ?><div class="empty-state"><h2><?= $inventoryStateFilter === '' ? 'No homestays yet' : 'No homestays in this region'?></h2><?php if ($inventoryStateFilter === '') : ?><a class="mock-button primary" href="?page=homestay-form">＋ Add your first homestay</a><?php else : ?><a class="mock-button outline" href="?page=homestays-admin">Clear region filter</a><?php endif;?></div><?php endif;?></section>
<?php elseif ($page === 'homestay-form') :
    $formId = (int) ($liveHomestay['homestay_id'] ?? 0);
    $h = $liveHomestay ?: ['homestay_id' => 0, 'name' => '', 'state' => '', 'city' => '', 'address' => '', 'description' => '', 'bedrooms' => '', 'bathrooms' => '', 'capacity' => '', 'base_price' => '', 'status' => 'Active', 'check_in_time' => '15:00:00', 'check_out_time' => '12:00:00', 'image' => ''];
    $formValues = $_SESSION['homestay_form_values'][$formId] ?? [];
    $h = array_merge($h, $formValues);
    $aiFormDraft = $_SESSION['ai_description_drafts'][$formId] ?? null;
    $aiFormError = $_SESSION['ai_description_errors'][$formId] ?? '';
    $formDescription = is_array($aiFormDraft) ? ($aiFormDraft['description'] ?? '') : ($aiFormDraft ?? ($h['description'] ?? ''));
    $pendingPhotos = $_SESSION['homestay_pending_photos'][$formId] ?? [];
    $formGeminiReady = app_setting('GEMINI_API_KEY') !== '';
    $formTone = $formValues['tone'] ?? 'Friendly';
    $aiFactSuggestions = is_array($aiFormDraft) ? $aiFormDraft : [];
    $stateCityOptions = ['Kedah' => ['Langkawi', 'Alor Setar'], 'Kuala Lumpur' => ['Kuala Lumpur', 'Desa Sri Hartamas', 'Mont Kiara', 'OUG'], 'Melaka' => ['Melaka City', 'Paya Rumput', 'Bertam'], 'Penang' => ['George Town', 'Bertam'], 'Selangor' => ['Petaling Jaya', 'Klang', 'Batu Caves', 'Shah Alam']];
    $knownState = isset($stateCityOptions[$h['state']]);
    $stateSelectValue = $knownState ? $h['state'] : '__other';
    $stateOtherValue = $knownState ? '' : (($h['state'] === '__other' && isset($formValues['state_other'])) ? $formValues['state_other'] : $h['state']);
    $knownCity = $knownState && in_array($h['city'], $stateCityOptions[$h['state']], true);
    $citySelectValue = $knownCity ? $h['city'] : '__other';
    $cityOtherValue = $knownCity ? '' : (($h['city'] === '__other' && isset($formValues['city_other'])) ? $formValues['city_other'] : $h['city']);
    $formPhotos = [];
    $selectedTags = [];
    $tagChoices = [];
    if ($pdo) {
        if ($formId) {
            $q = $pdo->prepare('SELECT image_id,image_path FROM homestay_images WHERE homestay_id=? ORDER BY is_cover DESC,sort_order,image_id LIMIT 5');
            $q->execute([$formId]);
            $formPhotos = $q->fetchAll();
            $q = $pdo->prepare('SELECT tag_id FROM homestay_tags WHERE homestay_id=?');
            $q->execute([$formId]);
            $selectedTags = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        }if (isset($formValues['tags']))
            $selectedTags = array_map('intval', (array) $formValues['tags']);
        $tagChoices = $pdo->query('SELECT DISTINCT t.tag_id,t.tag_name FROM tags t LEFT JOIN homestay_tags ht ON ht.tag_id=t.tag_id WHERE ht.homestay_id IS NOT NULL OR t.is_custom=1 ORDER BY t.tag_name')->fetchAll();
    }
    $facilityNames = array_map(static fn($tag) => ucwords(str_replace('_', ' ', $tag['tag_name'])), array_values(array_filter($tagChoices, static fn($tag) => in_array((int) $tag['tag_id'], $selectedTags, true))));
    $facilityText = implode(', ', $facilityNames);
    $aiLocation = trim(implode(', ', array_filter([$citySelectValue === '__other' ? (string) $cityOtherValue : (string) $h['city'], $stateSelectValue === '__other' ? (string) $stateOtherValue : (string) $h['state']])));
    ?>
<div class="screen-title"><div><span class="eyebrow">HOMESTAY MANAGEMENT</span><h1><?= $formId ? 'Edit ' . esc($h['name']) : 'Add homestay'?></h1><p>One shared listing form for property details, photos, facilities and AI-assisted descriptions.</p></div></div>
<?php if ($aiFormError) :
    ?><div class="availability-result unavailable-result" role="alert"><?= esc($aiFormError)?></div><?php endif;?>
<form class="mock-panel homestay-form-layout customer-form" method="post" enctype="multipart/form-data" data-homestay-editor <?= $formId ? 'data-current-status="' . esc($h['status']) . '"' : ''?>>
<input type="hidden" name="action" value="save_homestay"><input type="hidden" name="homestay_id" value="<?= $formId?>"><input type="hidden" name="ai_reused_saved_photos" value="" data-ai-reused-saved-photos><input type="hidden" name="ai_return_page" value="homestay-form">
<section class="form-section property-details-section" id="property-details"><h2>Homestay details</h2><p class="form-section-intro">Name, address and nightly price are entered by staff. Leave photo-detectable details blank while generating if needed; review AI suggestions before saving.</p><div class="mock-form-grid"><label class="mock-field"><span>NAME</span><input name="name" data-ai-source="name" value="<?= esc($h['name'])?>" maxlength="100" required></label><label class="mock-field property-address-field"><span>FULL ADDRESS</span><input name="address" data-ai-source="address" value="<?= esc($h['address'])?>" maxlength="255" required></label><label class="mock-field"><span>STATE / TERRITORY</span><select name="state" data-state-select data-ai-source="state" required><?php foreach ($stateCityOptions as $stateName => $cityNames) :
    ?><option value="<?= esc($stateName)?>" <?= $stateSelectValue === $stateName ? 'selected' : ''?>><?= esc($stateName)?></option><?php endforeach;?><option value="__other" <?= $stateSelectValue === '__other' ? 'selected' : ''?>>Other state / territory</option></select><input name="state_other" data-state-other data-ai-source="state_other" value="<?= esc($stateOtherValue)?>" maxlength="80" placeholder="Enter state or territory" <?= $stateSelectValue === '__other' ? 'required' : 'hidden'?>></label><label class="mock-field"><span>CITY</span><select name="city" data-location-city-select data-ai-source="city" required><option value="__other" <?= $citySelectValue === '__other' ? 'selected' : ''?>>Other city / area</option><?php foreach ($stateCityOptions as $stateName => $cityNames) :
        foreach ($cityNames as $cityName) :
            ?><option value="<?= esc($cityName)?>" data-state="<?= esc($stateName)?>" <?= ($knownCity && $h['city'] === $cityName) ? 'selected' : ''?>><?= esc($cityName)?></option><?php endforeach;
    endforeach;?></select><input name="city_other" data-city-other data-ai-source="city_other" value="<?= esc($cityOtherValue)?>" maxlength="50" placeholder="Enter area name" <?= $citySelectValue === '__other' ? 'required' : ''?>></label><label class="mock-field"><span>BEDROOMS · VERIFY BEFORE SAVE</span><input type="number" name="bedrooms" data-ai-source="bedrooms" min="0" max="255" value="<?= esc($h['bedrooms'])?>" required></label><label class="mock-field"><span>BATHROOMS · VERIFY BEFORE SAVE</span><input type="number" name="bathrooms" data-ai-source="bathrooms" min="1" max="255" step="1" value="<?= esc($h['bathrooms'])?>" required></label><label class="mock-field"><span>GUEST CAPACITY · VERIFY BEFORE SAVE</span><input type="number" name="capacity" data-ai-source="capacity" min="1" max="255" value="<?= esc($h['capacity'])?>" required></label><label class="mock-field"><span>PRICE PER NIGHT (RM)</span><input type="number" name="base_price" min="1" step="0.01" value="<?= esc($h['base_price'])?>" required></label><label class="mock-field"><span>LISTING STATUS</span><select name="status"><?php foreach (['Active', 'Maintenance', 'Inactive'] as $status) :
        ?><option <?= $h['status'] === $status ? 'selected' : ''?>><?= $status?></option><?php endforeach;?></select></label><label class="mock-field"><span>CHECK-IN TIME</span><input type="time" name="check_in_time" value="<?= esc(substr((string) ($h['check_in_time'] ?? '15:00:00'), 0, 5))?>" required></label><label class="mock-field"><span>CHECK-OUT TIME</span><input type="time" name="check_out_time" value="<?= esc(substr((string) ($h['check_out_time'] ?? '12:00:00'), 0, 5))?>" required></label></div><div class="details-facilities-editor"><h3>Facilities</h3><p>Check verified facilities yourself. AI may suggest visible items; confirm them before they become listing facts.</p><div class="facility-check-grid"><?php foreach ($tagChoices as $tag) :
            ?><label><input type="checkbox" name="tags[]" data-ai-facility data-facility-name="<?= esc(str_replace('_', ' ', $tag['tag_name']))?>" value="<?= (int) $tag['tag_id']?>" <?= in_array((int) $tag['tag_id'], $selectedTags, true) ? 'checked' : ''?>><span><?= esc(ucwords(str_replace('_', ' ', $tag['tag_name'])))?></span></label><?php endforeach;?></div><div class="facility-create-row"><label class="mock-field"><span>ADD A FACILITY</span><input name="new_facility" maxlength="30" placeholder="For example, Outdoor shower"></label><button class="mock-button outline" type="submit" name="action" value="add_facility" formnovalidate>＋ Add facility</button></div></div></section>
<section class="form-section ai-inline-panel" id="description-editor"><div class="ai-panel-heading"><div><h2>Photos & AI description</h2><p>Upload 1–5 photos. Gemini uses the photos and details below to prepare a draft description that you can edit.</p></div><span class="ai-powered-badge">✧ AI powered</span></div>
  <?php if ($formPhotos) :
      ?><div class="saved-property-photos"><span class="field-kicker">SAVED PROPERTY PHOTOS · USED BY AI</span><div class="homestay-photo-grid"><?php foreach ($formPhotos as $index => $photo) :
          ?><figure class="saved-photo-item" data-saved-photo-id="<?= (int) $photo['image_id']?>"><img src="<?= esc($photo['image_path'])?>" alt="<?= esc($h['name'])?> saved photo <?= $index + 1?>"><figcaption><?= $index === 0 ? 'Cover photo' : 'Photo ' . ($index + 1)?></figcaption><input type="hidden" name="remove_homestay_photo_id" value="<?= (int) $photo['image_id']?>" disabled data-photo-remove-id><button type="submit" class="saved-photo-remove" name="action" value="remove_homestay_photo" formnovalidate aria-label="Delete saved photo <?= $index + 1?>" title="Delete this saved photo" data-remove-saved-photo data-image-id="<?= (int) $photo['image_id']?>">×</button></figure><?php endforeach;?></div></div><?php endif;?>
  <?php if ($pendingPhotos) :
      ?><div class="staged-photo-list"><b><?= count($pendingPhotos)?> photos kept for this form</b><small>They are still available to retry Gemini generation or save with the listing; you do not need to upload them again.</small><div><?php foreach ($pendingPhotos as $photoIndex => $photo) :
          ?><span class="staged-photo-item"><?= esc($photo['name'])?><button type="submit" class="photo-remove-button" name="action" value="remove_staged_photo" data-staged-photo-index="<?= $photoIndex?>" formnovalidate>Remove</button></span><?php endforeach;?></div><input type="hidden" name="remove_staged_index" value="" data-staged-photo-remove-index></div><?php endif;?>
  <input id="homestay-ai-photos" class="visually-hidden" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-pending-count="<?= count($pendingPhotos)?>" data-saved-count="<?= count($formPhotos)?>" data-homestay-photo-input aria-describedby="homestay-photo-help">
  <label class="ai-photo-dropzone" for="homestay-ai-photos"><span class="upload-icon">↑</span><strong>Drag photos here or click to upload</strong><small id="homestay-photo-help">JPG, PNG or WebP · max 5 MB each · up to 5 photos</small></label>
  <div class="ai-photo-preview" aria-live="polite"></div>
  <section class="ai-property-context" aria-label="Homestay details used by AI"><div class="ai-property-context-head"><div><h3>Homestay details used by AI</h3><p>Read-only property information included in the draft.</p></div><a href="#property-details">Edit details</a></div><div class="ai-context-stats"><div><span>STATE / CITY</span><b data-ai-summary="location"><?= esc($aiLocation ?: '—')?></b></div><div><span>CAPACITY</span><b data-ai-summary="capacity"><?= (int) $h['capacity']?> guests</b></div><div><span>BEDROOMS</span><b data-ai-summary="bedrooms"><?= (int) $h['bedrooms']?></b></div><div><span>BATHROOMS</span><b data-ai-summary="bathrooms"><?= esc($h['bathrooms'])?></b></div></div><div class="ai-context-facilities"><span>FACILITIES</span><div data-ai-summary="facilities"><?php foreach ($facilityNames as $facility) :
      ?><span class="facility-tag"><?= esc($facility)?></span><?php endforeach;?><?php if (! $facilityNames) :
          ?><small>Select verified facilities above.</small><?php endif;?></div></div></section>
  <div class="ai-generator-box"><div><span class="ai-generator-title">✧ AI Photo Description & Property Suggestions</span><p>Gemini reviews the photos and suggests a description and clearly visible room or facility details. Address and price are never guessed.</p></div><label class="mock-field ai-tone-field"><span>TONE</span><select name="tone"><?php foreach (['Friendly', 'Professional', 'Relaxed'] as $tone) :
      ?><option value="<?= esc($tone)?>" <?= $formTone === $tone ? 'selected' : ''?>><?= esc($tone)?></option><?php endforeach;?></select></label><p class="ai-generator-status" role="status">AI service: <?= $formGeminiReady ? 'Gemini configured. Suggestions remain editable and are not saved until you save the homestay.' : 'not configured. You can still enter and save the description manually.'?></p><button class="mock-button primary ai-generate-button" type="submit" name="action" value="generate_ai_description" formnovalidate <?= $formGeminiReady ? '' : 'disabled title="Configure GEMINI_API_KEY to enable generation."'?>>✧ Generate description & suggestions</button></div>
  <?php if ($aiFactSuggestions) :
      ?><div class="ai-suggestion-review"><h3>AI property suggestions · verify before saving</h3><p>Photo recognition can be wrong. Details you already entered are not overwritten.</p><div class="ai-suggestion-values" data-ai-suggestions="<?= esc(json_encode(['bedrooms' => $aiFactSuggestions['bedrooms'] ?? null, 'bathrooms' => $aiFactSuggestions['bathrooms'] ?? null, 'capacity' => $aiFactSuggestions['capacity'] ?? null, 'facilities' => $aiFactSuggestions['facilities'] ?? []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')?>"><span>Bedrooms: <b><?= isset($aiFactSuggestions['bedrooms']) && $aiFactSuggestions['bedrooms'] !== null ? esc($aiFactSuggestions['bedrooms']) : 'Not clear from photos'?></b></span><span>Bathrooms: <b><?= isset($aiFactSuggestions['bathrooms']) && $aiFactSuggestions['bathrooms'] !== null ? esc($aiFactSuggestions['bathrooms']) : 'Not clear from photos'?></b></span><span>Guest capacity: <b><?= isset($aiFactSuggestions['capacity']) && $aiFactSuggestions['capacity'] !== null ? esc($aiFactSuggestions['capacity']) : 'Cannot be reliably estimated'?></b></span><span>Facilities: <b><?= esc($aiFactSuggestions['facilities'] ? implode(', ', $aiFactSuggestions['facilities']) : 'No clear facilities detected')?></b></span></div><?php if (! empty($aiFactSuggestions['observations'])) :
          ?><p><?= esc($aiFactSuggestions['observations'])?></p><?php endif;?><button type="button" class="mock-button outline" data-apply-ai-suggestions>Use suggestions in blank fields</button></div><?php endif;?>
  <label class="mock-field ai-description-field"><span><?= $aiFormDraft ? 'GENERATED DESCRIPTION · EDITABLE' : 'HOMESTAY DESCRIPTION · EDITABLE'?></span><textarea id="description-text" name="description" maxlength="5000" rows="7" required><?= esc($formDescription)?></textarea><small><span data-description-count>0</span> / 5,000 characters</small></label>
  <?php if (! $formGeminiReady) :
      ?><div class="availability-note">Add the Gemini API key on the server to enable AI generation. You can still enter and save a description manually.</div><?php endif;?>
</section>
<div class="panel-actions"><button class="mock-button primary" type="submit" value="save_homestay">Save homestay</button><a class="mock-button outline" href="?page=homestays-admin">Cancel</a></div></form><?php elseif ($page === 'homestay-status') : ?>
<div class="screen-title"><div><span class="eyebrow">HOMESTAY MANAGEMENT</span><h1>Listing status</h1><p>Inactive and maintenance listings will not appear in customer search.</p></div></div><?php if ($liveHomestay) :
    ?><form class="mock-panel form-narrow customer-form" method="post" data-current-status="<?= esc($liveHomestay['status'])?>"><input type="hidden" name="action" value="set_homestay_status"><input type="hidden" name="homestay_id" value="<?= $id?>"><h2><?= esc($liveHomestay['name'])?></h2><label class="mock-field"><span>STATUS</span><select name="status"><?php foreach (['Active', 'Maintenance', 'Inactive'] as $s) :
        ?><option <?= $liveHomestay['status'] === $s ? 'selected' : ''?>><?= $s?></option><?php endforeach;?></select></label><button class="mock-button primary">Save status</button></form><?php else :
            ?><p>Homestay not found.</p><?php endif;?>
<?php elseif ($page === 'ai-description') : ?>
<?php $descriptionHome = $liveHomestay ?: ($homestays[0] ?? null);
                $descriptionId = (int) ($descriptionHome['homestay_id'] ?? 0);
                $aiDraft = $_SESSION['ai_description_drafts'][$descriptionId] ?? null;
                $aiError = $_SESSION['ai_description_errors'][$descriptionId] ?? '';
                $geminiReady = app_setting('GEMINI_API_KEY') !== ''; ?>
<div class="screen-title"><div><span class="eyebrow">HOMESTAY MANAGEMENT · HM-10–12</span><h1>AI description generator</h1><p>Use 1–5 property photos, verified facilities and optional notes to prepare an editable listing draft.</p></div></div>
<?php if ($homestays) : ?>
<form class="mock-panel description-home-picker" method="get"><input type="hidden" name="page" value="ai-description"><label class="mock-field"><span>CHOOSE HOMESTAY</span><select name="id" onchange="this.form.submit()"><?php foreach ($homestays as $h) :
    ?><option value="<?= (int) $h['homestay_id']?>" <?= (int) $descriptionId === (int) $h['homestay_id'] ? 'selected' : ''?>><?= esc($h['name'] . ' · ' . $h['city'] . ', ' . $h['state'])?></option><?php endforeach;?></select></label><noscript><button class="mock-button outline">Load homestay</button></noscript></form>
<?php if (! $geminiReady) :
    ?><div class="availability-note">Gemini is not configured. Set <code>GEMINI_API_KEY</code> in the server environment or protected .env file. You can still write and save the description manually.</div><?php endif;?>
<section class="mock-panel ai-generator-panel"><div class="panel-heading"><div><h2>HM-10 · Generate a draft</h2><p>Photos are resized before being sent to Gemini. The generated text is not saved until you choose Save description.</p></div></div>
<form id="ai-photo-form" class="customer-form" method="post" enctype="multipart/form-data"><input type="hidden" name="action" value="generate_ai_description"><input type="hidden" name="homestay_id" value="<?= $descriptionId?>">
  <label class="mock-field"><span>HOMESTAY PHOTOS · 1 TO 5</span><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required data-ai-photo-input><small>JPG, PNG or WebP · maximum 5 MB each and 25 MB total. Images are resized to a 1,280 px maximum edge.</small></label><div class="ai-photo-preview" aria-live="polite"></div>
  <label class="mock-field"><span>FACILITIES LIST</span><textarea name="facilities" rows="3" maxlength="1000" placeholder="Swimming pool, Wi-Fi, kitchen, parking" required></textarea><small>List only facilities that are actually available at this property.</small></label>
  <p class="admin-note">AI service: <?= $geminiReady ? 'Gemini configured' : 'not configured' ?>. If generation fails, the saved property description remains unchanged; retry or continue with manual editing below.</p><button class="mock-button primary ai-generate-button" type="submit" <?= $geminiReady ? '' : 'disabled'?>><?= $aiError ? 'Retry AI generation' : 'Generate description with AI'?></button>
</form></section>
<?php if ($aiError) :
    ?><div class="availability-result unavailable-result" role="alert"><?= esc($aiError)?></div><?php endif;?>
<section class="mock-panel description-editor-panel" id="description-editor"><div class="panel-heading"><div><h2>HM-11 · Review and save</h2><p><?= esc($descriptionHome['name'])?> · <?= esc($descriptionHome['city'] . ', ' . $descriptionHome['state'])?> · <?= (int) $descriptionHome['bedrooms']?> bedrooms · up to <?= (int) $descriptionHome['capacity']?> guests</p></div><?php if ($aiDraft) :
    ?><span class="pill active">AI draft ready to edit</span><?php else :
        ?><span class="status-chip">Current saved description</span><?php endif;?></div>
<form class="customer-form" method="post"><input type="hidden" name="action" value="save_description"><input type="hidden" name="homestay_id" value="<?= $descriptionId?>"><label class="mock-field"><span>EDITABLE DESCRIPTION · MAX 5,000 CHARACTERS</span><textarea id="description-text" name="description" maxlength="5000" rows="9" required><?= esc(is_array($aiDraft) ? ($aiDraft['description'] ?? '') : ($aiDraft ?? $descriptionHome['description'] ?? ''))?></textarea><small><span data-description-count>0</span> / 5,000 characters</small></label><button class="mock-button primary">Save description</button></form>
</section>
<?php else :
    ?><div class="empty-state"><h2>Create a homestay listing first</h2></div><?php endif;?>
<?php elseif ($page === 'promotions') : ?>
<div class="screen-title"><div><span class="eyebrow">PROMOTION MANAGEMENT</span><h1>Promotions</h1><p>Manage public discount codes and redemption limits.</p></div><a class="mock-button primary" href="?page=promotion-form">＋ Create promotion</a></div><section class="mock-panel"><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>CODE</th><th>DISCOUNT</th><th>VALID DATES</th><th>REDEMPTIONS</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><?php foreach ($promos as $p) :
    ?><tr><td><b><?= esc($p['code'])?></b><small class="table-subtext"><?= esc(trim(preg_replace('/\s*\(expired\)/i', '', (string) $p['description'])))?></small></td><td><?= esc($p['discount_type'] === 'Percent' ? $p['discount_value'] . '%' : 'RM ' . number_format((float) $p['discount_value'], 2))?></td><td><?= esc($p['valid_from'])?> – <?= esc($p['valid_to'])?></td><td><?= (int) $p['used']?> / <?= (int) $p['usage_limit']?></td><td><?php $promoState = $p['status'];
    if ($promoState === 'Active' && (int) $p['used'] >= (int) $p['usage_limit'])
        $promoState = 'Fully redeemed';
    elseif ($promoState === 'Active' && $p['valid_to'] < date('Y-m-d'))
        $promoState = 'Expired';?><span class="status-chip <?= strtolower(str_replace(' ', '-', esc($promoState)))?>"><?= esc($promoState)?></span></td><td><a class="mock-button outline table-action-button" href="?page=promotion-form&id=<?= (int) $p['promo_id']?>">Edit</a><form class="inline-form" method="post"><input type="hidden" name="action" value="set_promotion_status"><input type="hidden" name="promo_id" value="<?= (int) $p['promo_id']?>"><input type="hidden" name="status" value="<?= $p['status'] === 'Active' ? 'Inactive' : 'Active'?>"><button class="text-link"><?= $p['status'] === 'Active' ? 'Deactivate' : 'Activate'?></button></form><form class="inline-form" method="post" onsubmit="return confirm('Remove this promotion from the staff list? Existing bookings will keep their promotion history.')"><input type="hidden" name="action" value="delete_promotion"><input type="hidden" name="promo_id" value="<?= (int) $p['promo_id']?>"><button class="text-link danger-link">Delete</button></form></td></tr><?php endforeach;?><?php if (! $promos) :
        ?><tr><td colspan="6">No promotions created yet.</td></tr><?php endif;?></tbody></table></div></section>
<?php elseif ($page === 'promotion-form') :
    $p = $livePromo ?: ['promo_id' => 0, 'code' => '', 'description' => '', 'discount_type' => 'Percent', 'discount_value' => '', 'min_nights' => 1, 'min_amount' => 0, 'valid_from' => date('Y-m-d'), 'valid_to' => date('Y-m-d', strtotime('+30 days')), 'usage_limit' => 100, 'status' => 'Active'];
    $p = array_merge($p, $promotionOld); ?>
<div class="screen-title"><div><span class="eyebrow">PROMOTION MANAGEMENT</span><h1><?= $p['promo_id'] ? 'Edit promotion' : 'Create promotion'?></h1></div></div><form class="mock-panel form-narrow customer-form promotion-form" method="post"><input type="hidden" name="action" value="save_promotion"><input type="hidden" name="promo_id" value="<?= (int) $p['promo_id']?>"><div class="mock-form-grid"><label class="mock-field"><span>CODE</span><input name="code" value="<?= esc($p['code'])?>" maxlength="30" minlength="3" pattern="[A-Za-z0-9_-]{3,30}" required><small>3–30 letters or numbers, hyphen, underscore · e.g. STAY20</small><?php if (isset($promotionErrors['code'])) :
    ?><small class="field-error"><?= esc($promotionErrors['code'])?></small><?php endif;?></label><label class="mock-field"><span>DISCOUNT TYPE</span><select name="discount_type"><option value="Percent" <?= $p['discount_type'] === 'Percent' ? 'selected' : ''?>>Percentage</option><option value="Fixed" <?= $p['discount_type'] === 'Fixed' ? 'selected' : ''?>>Fixed RM</option></select><?php if (isset($promotionErrors['discount_type'])) :
        ?><small class="field-error"><?= esc($promotionErrors['discount_type'])?></small><?php endif;?></label><label class="mock-field"><span>DISCOUNT VALUE</span><input type="number" name="discount_value" min="0.01" max="<?= $p['discount_type'] === 'Percent' ? 100 : 1000?>" step="0.01" value="<?= esc($p['discount_value'])?>" required><small data-discount-help><?= $p['discount_type'] === 'Percent' ? 'Percentage: 1–100% (e.g. 20).' : 'Fixed amount: RM 0.01–RM 1,000 (e.g. 50).' ?></small><?php if (isset($promotionErrors['discount_value'])) :
            ?><small class="field-error"><?= esc($promotionErrors['discount_value'])?></small><?php endif;?></label><label class="mock-field"><span>MINIMUM NIGHTS</span><input type="number" name="min_nights" min="1" max="255" value="<?= (int) $p['min_nights']?>" required><small>Allowed: 1–255 nights.</small><?php if (isset($promotionErrors['min_nights'])) :
                ?><small class="field-error"><?= esc($promotionErrors['min_nights'])?></small><?php endif;?></label><label class="mock-field"><span>MINIMUM AMOUNT (RM)</span><input type="number" name="min_amount" min="0" max="100000" step="0.01" value="<?= esc($p['min_amount'])?>"><small>Allowed: RM 0–RM 100,000.</small><?php if (isset($promotionErrors['min_amount'])) :
                    ?><small class="field-error"><?= esc($promotionErrors['min_amount'])?></small><?php endif;?></label><label class="mock-field"><span>REDEMPTION LIMIT</span><input type="number" name="usage_limit" min="1" max="100000" value="<?= (int) $p['usage_limit']?>" required><small>Allowed: 1–100,000 uses.</small><?php if (isset($promotionErrors['usage_limit'])) :
                        ?><small class="field-error"><?= esc($promotionErrors['usage_limit'])?></small><?php endif;?></label><label class="mock-field"><span>VALID FROM</span><input type="date" name="valid_from" value="<?= esc($p['valid_from'])?>" required><?php if (isset($promotionErrors['valid_from'])) :
                            ?><small class="field-error"><?= esc($promotionErrors['valid_from'])?></small><?php endif;?></label><label class="mock-field"><span>VALID UNTIL</span><input type="date" name="valid_to" value="<?= esc($p['valid_to'])?>" required><?php if (isset($promotionErrors['valid_to'])) :
                                ?><small class="field-error"><?= esc($promotionErrors['valid_to'])?></small><?php endif;?></label></div><label class="mock-field"><span>DESCRIPTION</span><input name="description" value="<?= esc($p['description'])?>" maxlength="255"><small>Optional · maximum 255 characters.</small></label><label class="mock-field"><span>STATUS</span><select name="status"><option <?= $p['status'] === 'Active' ? 'selected' : ''?>>Active</option><option <?= $p['status'] === 'Inactive' ? 'selected' : ''?>>Inactive</option></select><?php if (isset($promotionErrors['status'])) :
                                    ?><small class="field-error"><?= esc($promotionErrors['status'])?></small><?php endif;?></label><button class="mock-button primary">Save promotion</button><a class="mock-button outline" href="?page=promotions">Cancel</a></form>
<?php elseif (in_array($page, ['pricing-rules', 'pricing-rule-form'], true)) : ?>
<?php
    $pricingHomeFilter = max(0, (int) ($_GET['homestay_id'] ?? 0));
    $rules = [];
    if ($pdo) {
        if ($pricingHomeFilter > 0) {
            $ruleQuery = $pdo->prepare('SELECT r.*,h.name homestay FROM pricing_rules r LEFT JOIN homestays h ON h.homestay_id=r.homestay_id WHERE r.deleted_at IS NULL AND (r.homestay_id IS NULL OR r.homestay_id=0 OR r.homestay_id=?) ORDER BY r.created_at DESC');
            $ruleQuery->execute([$pricingHomeFilter]);
            $rules = $ruleQuery->fetchAll();
        } else {
            $rules = $pdo->query('SELECT r.*,h.name homestay FROM pricing_rules r LEFT JOIN homestays h ON h.homestay_id=r.homestay_id WHERE r.deleted_at IS NULL ORDER BY r.created_at DESC')->fetchAll();
        }
    }
    $pr = $liveRule ?: ['rule_id' => 0, 'homestay_id' => '', 'rule_name' => '', 'rule_type' => 'Seasonal', 'start_date' => '', 'end_date' => '', 'min_nights' => '', 'adjust_percent' => '', 'status' => 'Active'];?><div class="screen-title"><div><span class="eyebrow">PROMOTION MANAGEMENT</span><h1><?= $page === 'pricing-rule-form' ? ($pr['rule_id'] ? 'Edit pricing rule' : 'Add pricing rule') : 'Pricing rules'?></h1><p>Set seasonal and weekend prices or a long-stay discount used during booking estimates.</p></div><?php if ($page === 'pricing-rules') :
        ?><a class="mock-button primary" href="?page=pricing-rule-form"><?= $pr['rule_id'] ? '＋ Add pricing rule' : '＋ Add pricing rule'?></a><?php endif;?></div><?php if ($page === 'pricing-rules') :?>
<form class="toolbar-row staff-pricing-filter" method="get">
    <input type="hidden" name="page" value="pricing-rules">
    <label class="mock-field"><span>SHOW RULES FOR</span><select name="homestay_id">
        <option value="0">All homestays</option>
        <?php foreach ($homestayFilterOptions as $homeOption) : ?>
            <option value="<?= (int) $homeOption['homestay_id']?>" <?= (int) $homeOption['homestay_id'] === $pricingHomeFilter ? 'selected' : ''?>><?= esc($homeOption['name'])?></option>
        <?php endforeach;?>
    </select></label>
    <button class="mock-button outline" type="submit">Apply filter</button>
    <?php if ($pricingHomeFilter > 0) : ?><a class="mock-button outline" href="?page=pricing-rules">Clear</a><?php endif;?>
</form>
<section class="mock-panel"><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>RULE</th><th>HOMESTAY</th><th>TYPE / CONDITIONS</th><th>PRICE CHANGE</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><?php foreach ($rules as $r) :
    ?><tr><td><?= esc($r['rule_name'])?></td><td><?= esc($r['homestay'] ?: 'All homestays')?></td><td><?= esc($r['rule_type'] . ' · ' . ($r['rule_type'] === 'Seasonal' ? $r['start_date'] . ' – ' . $r['end_date'] : ($r['rule_type'] === 'Long Stay' ? 'Minimum ' . $r['min_nights'] . ' nights' : 'Saturday & Sunday')))?></td><td><?= ((float) $r['adjust_percent'] < 0 ? 'Discount ' : 'Surcharge ') . number_format(abs((float) $r['adjust_percent']), 2)?>%</td><td><?= esc($r['status'])?></td><td><a class="text-link" href="?page=pricing-rule-form&amp;id=<?= (int) $r['rule_id']?>">Edit</a><form class="inline-form" method="post"><input type="hidden" name="action" value="set_pricing_rule_status"><input type="hidden" name="rule_id" value="<?= (int) $r['rule_id']?>"><input type="hidden" name="status" value="<?= $r['status'] === 'Active' ? 'Inactive' : 'Active'?>"><button class="text-link"><?= $r['status'] === 'Active' ? 'Deactivate' : 'Activate'?></button></form><form class="inline-form" method="post" onsubmit="return confirm('Remove this pricing rule from the staff list?')"><input type="hidden" name="action" value="delete_pricing_rule"><input type="hidden" name="rule_id" value="<?= (int) $r['rule_id']?>"><button class="text-link danger-link">Delete</button></form></td></tr><?php endforeach;?><?php if (! $rules) :
        ?><tr><td colspan="6">No pricing rules yet.</td></tr><?php endif;?></tbody></table></div></section><?php endif;?>
<?php if ($page === 'pricing-rule-form') :?>
<form id="pricing-rule-form" class="mock-panel customer-form <?= $page === 'pricing-rule-form' ? 'pricing-rule-form-page' : '' ?>" method="post"><input type="hidden" name="action" value="save_pricing_rule"><input type="hidden" name="rule_id" value="<?= (int) $pr['rule_id']?>"><h2><?= $pr['rule_id'] ? 'Edit rule' : 'Add pricing rule'?></h2><div class="mock-form-grid"><label class="mock-field"><span>RULE NAME</span><input name="rule_name" value="<?= esc($pr['rule_type'] === 'Weekend' ? 'Weekend Rate (Sat & Sun nights)' : $pr['rule_name'])?>" maxlength="100" required></label><label class="mock-field"><span>HOMESTAY</span><select name="homestay_id"><option value="0">All homestays</option><?php foreach ($homestays as $h) :
    ?><option value="<?= (int) $h['homestay_id']?>" <?= (int) $pr['homestay_id'] === (int) $h['homestay_id'] ? 'selected' : ''?>><?= esc($h['name'])?></option><?php endforeach;?></select></label><label class="mock-field"><span>RULE TYPE</span><select name="rule_type"><?php foreach (['Seasonal', 'Weekend', 'Long Stay'] as $type) :
        ?><option <?= $pr['rule_type'] === $type ? 'selected' : ''?>><?= $type?></option><?php endforeach;?></select></label><label class="mock-field"><span>ADJUSTMENT PERCENT</span><input type="number" name="adjust_percent" min="-100" max="300" step="0.01" value="<?= esc($pr['adjust_percent'])?>" required><small>Use a negative number for a discount.</small></label><label class="mock-field"><span>SEASON START DATE</span><input type="date" name="start_date" value="<?= esc($pr['start_date'] ?? '')?>"></label><label class="mock-field"><span>SEASON END DATE</span><input type="date" name="end_date" value="<?= esc($pr['end_date'] ?? '')?>"></label><label class="mock-field"><span>LONG-STAY MINIMUM NIGHTS</span><input type="number" name="min_nights" min="1" max="255" value="<?= esc($pr['min_nights'] ?? '')?>"></label><label class="mock-field"><span>STATUS</span><select name="status"><option <?= $pr['status'] === 'Active' ? 'selected' : ''?>>Active</option><option <?= $pr['status'] === 'Inactive' ? 'selected' : ''?>>Inactive</option></select></label></div><div class="panel-actions"><button class="mock-button primary">Save pricing rule</button><a class="mock-button outline" href="?page=pricing-rules">Cancel</a></div></form><?php endif;?>
<?php elseif ($page === 'promotions-public') : ?>
<div class="screen-title"><div><span class="eyebrow">STAYEASE OFFERS</span><h1>Current promotions</h1><p>Enter an available code when you request a booking.</p></div></div><div class="promo-card-grid"><?php foreach ($promos as $p) :
    if ($p['status'] !== 'Active' || $p['valid_from'] > date('Y-m-d') || $p['valid_to'] < date('Y-m-d') || (int) $p['used'] >= (int) $p['usage_limit'])
        continue;?><article class="promo-feature"><span><?= esc($p['valid_to'])?> · UNTIL FULLY REDEEMED</span><b><?= esc($p['discount_type'] === 'Percent' ? $p['discount_value'] . '% OFF' : 'RM ' . number_format((float) $p['discount_value'], 0) . ' OFF')?></b><p><?= esc($p['description'] ?: 'A StayEase offer for your next trip.')?></p><code><?= esc($p['code'])?></code><small>Minimum <?= $p['min_nights']?> night<?= (int) $p['min_nights'] === 1 ? '' : 's' ?><?= (float) $p['min_amount'] > 0 ? ' · RM ' . number_format((float) $p['min_amount'], 0) . ' minimum' : '' ?></small></article><?php endforeach;?></div>
<?php elseif ($page === 'bookings') : ?>
<?php $tab = $_GET['tab'] ?? 'upcoming';
    if (! in_array($tab, ['upcoming', 'in_progress', 'completed', 'cancelled', 'drafts'], true))
        $tab = 'upcoming';
    $userId = (int) current_user()['user_id'];
    $today = date('Y-m-d');
    $upcomingBookingFilter = (string) ($_GET['booking_status'] ?? 'all');
    if (! in_array($upcomingBookingFilter, ['all', 'pending', 'confirmed'], true))
        $upcomingBookingFilter = 'all';
    $upcomingSort = (string) ($_GET['booking_sort'] ?? 'nearest');
    if (! in_array($upcomingSort, ['nearest', 'furthest', 'pending_first'], true))
        $upcomingSort = 'nearest';
    $draftRows = [];
    $myRows = [];
    if ($pdo && current_user()['role'] === 'User') {
        $expire = $pdo->prepare("UPDATE bookings b SET status='Cancelled',cancel_reason='Payment deadline passed before check-in',cancelled_at=NOW() WHERE b.user_id=? AND b.status='Pending' AND b.check_in<=CURDATE() AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded') AND p.amount>p.refund_amount)");
        $expire->execute([$userId]);
        $pdo->prepare("UPDATE payments p JOIN bookings b ON b.booking_id=p.booking_id SET p.status='Void' WHERE b.user_id=? AND b.status='Cancelled' AND b.cancel_reason='Payment deadline passed before check-in' AND p.status='Pending'")->execute([$userId]);
    }if ($tab === 'drafts' && $pdo) {
        $q = $pdo->prepare('SELECT d.*,h.name,h.city,h.state,h.base_price,h.capacity,h.status homestay_status,(SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image FROM booking_drafts d JOIN homestays h ON h.homestay_id=d.homestay_id WHERE d.user_id=? ORDER BY d.updated_at DESC');
        $q->execute([$userId]);
        $draftRows = $q->fetchAll();
    }
    elseif ($pdo) {
        $q = $pdo->prepare("SELECT b.*,h.name homestay,h.city,h.state,(SELECT image_path FROM homestay_images i WHERE i.homestay_id=h.homestay_id ORDER BY i.is_cover DESC,i.sort_order LIMIT 1) image,(SELECT r.review_id FROM reviews r WHERE r.booking_id=b.booking_id) review_id,(SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.booking_id AND p.status='Pending') pending_payment,(SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.booking_id AND p.status='Void') void_payment_count,(SELECT COALESCE(SUM(p.amount-p.refund_amount),0) FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded')) paid_total,(SELECT COUNT(*) FROM payments p2 WHERE p2.booking_id=b.booking_id AND p2.status IN ('Paid','Partially Refunded','Refunded')) completed_payment_count,h.status homestay_status FROM bookings b JOIN homestays h ON h.homestay_id=b.homestay_id WHERE b.user_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') ORDER BY b.check_in DESC");
        $q->execute([$userId]);
        $allBookings = $q->fetchAll();
        $myRows = array_values(array_filter($allBookings, static function ($b) use ($tab, $today){
            $status = $b['status'];
            $paid = (float) $b['paid_total'] >= (float) $b['total_price'];
            if ($tab === 'cancelled')
                return $status === 'Cancelled';
            if ($status === 'Cancelled')
                return false;
            if ($tab === 'upcoming')
                return in_array($status, ['Pending', 'Confirmed'], true) && $b['check_in'] > $today;
            if ($tab === 'in_progress')
                return $status === 'Checked-in' || (in_array($status, ['Pending', 'Confirmed'], true) && $b['check_in'] <= $today && $b['check_out'] > $today);
            if ($tab === 'completed')
                return $status === 'Checked-out' || ($status === 'Confirmed' && $b['check_out'] <= $today && $paid);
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
    }?>
<div class="screen-title"><div><span class="eyebrow">YOUR STAYEASE</span><h1>My bookings</h1><p>Review active stays, completed trips and saved drafts.</p></div></div><nav class="tabs"><a class="<?= $tab === 'upcoming' ? 'active' : ''?>" href="?page=bookings&tab=upcoming">Upcoming</a><a class="<?= $tab === 'in_progress' ? 'active' : ''?>" href="?page=bookings&tab=in_progress">In progress</a><a class="<?= $tab === 'completed' ? 'active' : ''?>" href="?page=bookings&tab=completed">Completed</a><a class="<?= $tab === 'cancelled' ? 'active' : ''?>" href="?page=bookings&tab=cancelled">Cancelled</a><a class="<?= $tab === 'drafts' ? 'active' : ''?>" href="?page=bookings&tab=drafts">Drafts</a></nav>
<?php if ($tab === 'upcoming') : ?>
<form class="customer-booking-filters" method="get">
    <input type="hidden" name="page" value="bookings">
    <input type="hidden" name="tab" value="upcoming">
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
    <button class="mock-button outline" type="submit">Apply</button>
    <?php if ($upcomingBookingFilter !== 'all' || $upcomingSort !== 'nearest') : ?>
        <a class="mock-button outline" href="?page=bookings&amp;tab=upcoming">Clear</a>
    <?php endif;?>
</form>
<?php endif;?>
<?php if ($tab === 'drafts') :
    ?><div class="draft-list"><?php foreach ($draftRows as $d) :
        $draftImage = (string) ($d["image"] ?? "");
        if (! preg_match("~^https?://~i", $draftImage) && ! is_file(__DIR__ . "/" . ltrim($draftImage, "/")))
            $draftImage = "assets/homestay-placeholder.svg";
        $draftGuestMismatch = (int) $d['guests'] > (int) $d['capacity'];
        $draftDatePassed = ! empty($d['check_in']) && $d['check_in'] < date('Y-m-d');?><article class="draft-card"><img src="<?= esc($draftImage)?>" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?= esc($d['name'])?>"><div class="draft-info"><span class="status-chip">DRAFT · NOT RESERVED</span><?php if ($d["homestay_status"] !== "Active") :
            ?><span class="status-chip draft-unavailable-chip">HOMESTAY UNAVAILABLE · CANNOT CONTINUE</span><?php elseif ($draftGuestMismatch) :
                ?><span class="status-chip draft-unavailable-chip">GUEST COUNT EXCEEDS CURRENT LIMIT · MAX <?= (int) $d['capacity']?></span><?php endif;?><?php if ($draftDatePassed) :
                    ?><span class="status-chip draft-stale-chip">SAVED DATES HAVE PASSED · CHOOSE NEW DATES</span><?php endif;?><h2><?= esc($d['name'])?></h2><p><?= esc($d['city'] . ', ' . $d['state'])?></p><div class="draft-meta"><span><?= esc($d['check_in'] ?: 'Choose dates')?><?= $d['check_out'] ? ' — ' . esc($d['check_out']) : ''?></span><span><?= (int) $d['guests']?> guests</span><span><?= money($d['estimated_total'])?></span></div></div><div class="draft-actions"><?php if ($d["homestay_status"] === "Active") :
                        ?><a class="button button-dark" href="?page=booking-flow&homestay_id=<?= (int) $d['homestay_id']?>&draft=<?= (int) $d['draft_id']?>&check_in=<?= esc($d['check_in'])?>&check_out=<?= esc($d['check_out'])?>&guests=<?= (int) $d['guests']?>&promo_code=<?= urlencode($d['promo_code'] ?? '')?>"><?= $draftGuestMismatch || $draftDatePassed ? 'Update draft' : 'Continue booking'?></a><?php else :
                            ?><a class="button button-dark" href="?page=stays&draft=<?= (int) $d['draft_id']?>">Choose another homestay</a><?php endif;?><form method="post" onsubmit="return confirm('Delete this draft?')"><input type="hidden" name="action" value="delete_draft"><input type="hidden" name="draft_id" value="<?= (int) $d['draft_id']?>"><button type="submit" class="mock-button danger">Delete draft</button></form></div></article><?php endforeach;?><?php if (! $draftRows) :
                                ?><div class="empty-state"><h2>No saved drafts</h2><a class="button button-dark" href="?page=stays">Browse homestays</a></div><?php endif;?></div>
<?php else :
    ?><div class="draft-list customer-booking-list"><?php foreach ($myRows as $b) :
        $bookingImage = (string) ($b['image'] ?? '');
        if (! preg_match('~^https?://~i', $bookingImage) && ! is_file(__DIR__ . '/' . ltrim($bookingImage, '/')))
            $bookingImage = 'assets/homestay-placeholder.svg';
        $bookingNights = max(1, (int) ((strtotime($b['check_out']) - strtotime($b['check_in'])) / 86400));
        $statusLabel = $b['cancel_request_status'] === 'Pending' ? 'Cancellation request pending' : ($tab === 'completed' ? 'Completed' : ($tab === 'in_progress' && $b['status'] !== 'Checked-in' ? 'In progress' : ($tab === 'upcoming' && (int) $b['pending_payment'] > 0 && (float) $b['paid_total'] <= 0 ? 'Pending payment' : ($b['status'] === 'Checked-in' ? 'In progress' : $b['status']))));
        if ($b['status'] === 'Cancelled' && ((int) ($b['void_payment_count'] ?? 0) > 0 || str_starts_with((string) $b['cancel_reason'], 'Payment deadline passed') || str_starts_with((string) $b['cancel_reason'], 'Dates became unavailable')))
            $statusLabel = 'Void';?><article class="draft-card booking-card"><img src="<?= esc($bookingImage)?>" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?= esc($b['homestay'])?> homestay"><div class="draft-info"><span class="status-chip booking-card-status <?= strtolower(str_replace(' ', '-', esc($statusLabel)))?>"><?= esc($statusLabel)?> · BOOKING <?= display_public_id('BKG', $b['booking_id'])?></span><h2><?= esc($b['homestay'])?></h2><p><?= esc($b['city'] . ', ' . $b['state'])?></p><div class="draft-meta"><span><?= esc(date('d M Y', strtotime($b['check_in'])))?> → <?= esc(date('d M Y', strtotime($b['check_out'])))?></span><span><?= $bookingNights?> night<?= $bookingNights === 1 ? '' : 's'?></span><span><?= (int) $b['guests']?> guest<?= (int) $b['guests'] === 1 ? '' : 's'?></span><strong><?= money($b['total_price'])?></strong></div><?php if ($b['cancel_request_status'] === 'Pending') :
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
<?php elseif ($page === 'booking-flow') : ?>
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
                                                                $flowValid = $flowStay && $flowStay['status'] === 'Active' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $flowIn) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $flowOut) && $flowOut > $flowIn && $flowIn >= date('Y-m-d') && ! $flowCheckInPassed && $flowGuests <= (int) $flowStay['capacity'];
                                                                $flowQuote = $flowValid ? quote_stay($pdo, $flowStay, $flowIn, $flowOut, $flowPromo) : null;
                                                                $flowPromoInvalid = $flowPromo !== '' && $flowQuote && $flowQuote['promo_discount'] <= 0;
                                                                $flowPromoInput = $flowPromoInvalid ? '' : $flowPromo;?><div class="screen-title"><div><span class="eyebrow">SECURE BOOKING · STEP 2 OF 3</span><h1>Review your stay</h1><p>Check your dates, guest count and total before continuing to payment.</p></div></div><nav class="booking-progress" aria-label="Booking steps"><span class="complete"><b>Stay details</b></span><i></i><span class="current"><b>Review & promo</b></span><i></i><span><b>Payment</b></span></nav><?php if (! $flowValid) :
                                                                    ?><div class="empty-state"><h2>We could not reopen this stay quote</h2><p>Choose a current homestay and check availability again.</p><a class="button button-dark" href="?page=stays">Browse homestays</a></div><?php else :
                                                                        ?><div class="booking-review-layout"><section class="booking-review-main"><article class="booking-review-property"><img src="<?= esc($flowStay['image'])?>" alt="<?= esc($flowStay['name'])?>"><div><span class="eyebrow"><?= esc($flowStay['city'] . ', ' . $flowStay['state'])?></span><h2><?= esc($flowStay['name'])?></h2><p><?= esc(date('j M Y', strtotime($flowIn)))?> → <?= esc(date('j M Y', strtotime($flowOut)))?> · <?= $flowQuote['nights']?> night<?= $flowQuote['nights'] === 1 ? '' : 's'?> · <?= $flowGuests?> guest<?= $flowGuests === 1 ? '' : 's'?></p></div></article><form method="get" class="booking-promo-form"><input type="hidden" name="page" value="booking-flow"><input type="hidden" name="step" value="review"><input type="hidden" name="homestay_id" value="<?= $flowHomeId?>"><input type="hidden" name="check_in" value="<?= esc($flowIn)?>"><input type="hidden" name="check_out" value="<?= esc($flowOut)?>"><input type="hidden" name="guests" value="<?= $flowGuests?>"><input type="hidden" name="draft" value="<?= $flowDraftId?>"><label class="mock-field"><span>PROMO CODE (OPTIONAL)</span><div><input name="promo_code" value="<?= esc($flowPromoInput)?>" placeholder="Enter code"><button class="mock-button outline">Apply</button></div></label><?php if ($flowPromo && $flowQuote['promo_discount'] <= 0) :
                                                                            ?><p class="field-error">This code is not valid for the selected stay. Your estimate does not include a discount.</p><?php elseif ($flowPromo) :
                                                                                ?><p class="success-hint">Promotion applied: − <?= money($flowQuote['promo_discount'])?></p><?php endif;?></form><form method="post" class="booking-continue-form"><input type="hidden" name="action" value="create_booking"><input type="hidden" name="homestay_id" value="<?= $flowHomeId?>"><input type="hidden" name="check_in" value="<?= esc($flowIn)?>"><input type="hidden" name="check_out" value="<?= esc($flowOut)?>"><input type="hidden" name="guests" value="<?= $flowGuests?>"><input type="hidden" name="draft_id" value="<?= $flowDraftId?>"><input type="hidden" name="promo_code" value="<?= esc($flowPromoInput)?>"><input type="hidden" name="special_requests" value="<?= esc($flowRequests)?>"><div class="price-breakdown"><span>Accommodation · <?= $flowQuote['nights']?> nights</span><b><?= money($flowQuote['room_total'])?></b><?php if ($flowQuote['long_discount'] > 0) :
                                                                                    ?><span>Long-stay savings</span><b>− <?= money($flowQuote['long_discount'])?></b><?php endif;?><?php if ($flowQuote['promo_discount'] > 0) :
                                                                                        ?><span>Promotion</span><b>− <?= money($flowQuote['promo_discount'])?></b><?php endif;?><div class="price-breakdown-total"><strong>Total:</strong><strong>RM <?= number_format((float) $flowQuote['total'], 2)?></strong></div></div><div class="wizard-footer"><button class="mock-button primary">Continue to payment →</button></div></form></section><aside class="booking-review-aside"><img src="<?= esc($flowStay['image'])?>" alt=""><h2><?= esc($flowStay['name'])?></h2><p><?= esc($flowStay['city'] . ', ' . $flowStay['state'])?></p><div><span>Dates</span><b><?= esc(date('d/m/Y', strtotime($flowIn)))?> – <?= esc(date('d/m/Y', strtotime($flowOut)))?></b></div><div><span>Guests</span><b><?= $flowGuests?></b></div><div><span>Estimated total</span><b><?= money($flowQuote['total'])?></b></div><small>Dates are rechecked when you continue.</small></aside></div><?php endif;?><?php elseif (! current_user()) :
                                                                                            ?><div class="screen-title"><div><span class="eyebrow">BOOKING & AVAILABILITY</span><h1>Check dates before you book</h1></div></div><div class="empty-state"><a class="button button-dark" href="?page=login">Sign in to book</a></div><?php elseif (! $pdo) :
                                                                                                ?><div class="availability-note">Connect the StayEase database to check live reservations and availability.</div><?php else :
                                                                                                    ?><div class="screen-title"><div><span class="eyebrow">BOOKING & AVAILABILITY · STEP 1 OF 3</span><h1>Choose your dates</h1><p>See booked and blocked dates first. Only available stays can continue to a booking request.</p></div></div><?php require __DIR__ . '/customer-availability-calendar.php';
                                                                                                endif;?>
<?php elseif ($page === 'booking-history') : ?>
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
                                                                                                         $bookingWhere = " WHERE (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (?=0 OR b.user_id=?) AND (?=0 OR b.homestay_id=?) AND (?='' OR b.status=?) AND (?='' OR b.check_in>=?) AND (?='' OR b.check_out<=?)";
                                                                                                         $bookingParams = [$bookingCustomerFilter, $bookingCustomerFilter, $bookingHomeFilter, $bookingHomeFilter, $bookingStatusFilter, $bookingStatusFilter, $bookingFrom, $bookingFrom, $bookingTo, $bookingTo];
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
<?php elseif (in_array($page, ['booking-detail', 'my-booking'], true)) : ?>
<?php
// 没找到订单或照片时先用通用占位图。 / Start with the placeholder in case the booking or photo is missing.
$bookingDetailImage = 'assets/homestay-placeholder.svg';
if ($liveBooking) {
    // 计算顾客实际看到的订单状态。 / Determine the booking status shown to the customer.
    $bookingDisplayStatus = $liveBooking['status'];
    if ($bookingDisplayStatus === 'Confirmed' && $liveBooking['check_out'] <= date('Y-m-d') && (float) $liveBooking['paid_total'] >= (float) $liveBooking['total_price'])
        $bookingDisplayStatus = 'Completed';
    elseif ($bookingDisplayStatus === 'Confirmed' && $liveBooking['check_in'] <= date('Y-m-d') && $liveBooking['check_out'] > date('Y-m-d'))
        $bookingDisplayStatus = 'In progress';
    // 读取房源照片；找不到本地文件时保留占位图。 / Use the property photo when its file is available.
    $bookingDetailImage = (string) ($liveBooking['homestay_image'] ?? '');
    if (! preg_match('~^https?://~i', $bookingDetailImage) && ! is_file(__DIR__ . '/' . ltrim($bookingDetailImage, '/')))
        $bookingDetailImage = 'assets/homestay-placeholder.svg';
}?>
<div class="screen-title"><div><span class="eyebrow">BOOKING DETAILS</span><h1><?= $liveBooking ? 'Booking ' . display_public_id('BKG', $liveBooking['booking_id']) : 'Booking not found'?></h1><?php if ($liveBooking) :
    ?><p><?= esc($liveBooking['homestay'] . ' · ' . $liveBooking['check_in'] . ' – ' . $liveBooking['check_out'])?></p><?php endif;?></div></div><?php if ($liveBooking) :
        ?><div class="two-panels"><section class="mock-panel"><h2>Reservation</h2><img class="booking-detail-property-photo" src="<?= esc($bookingDetailImage)?>" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?= esc($liveBooking['homestay'])?> homestay photo"><p><b><?= esc($liveBooking['customer'])?></b><br><?= esc($liveBooking['email'])?><br>Phone: <?= esc($liveBooking['customer_phone'])?></p><p><b><?= esc($liveBooking['homestay'])?></b><br><?= esc($liveBooking['address'])?></p><p><?= (int) $liveBooking['guests']?> guests · <?= max(1, (int) ((strtotime($liveBooking['check_out']) - strtotime($liveBooking['check_in'])) / 86400))?> night<?= max(1, (int) ((strtotime($liveBooking['check_out']) - strtotime($liveBooking['check_in'])) / 86400)) === 1 ? '' : 's'?></p><p>Check-in: <?= esc(date('j M Y', strtotime($liveBooking['check_in'])))?> at <?= esc(date('g:i A', strtotime($liveBooking['check_in_time'])))?><br>Check-out: <?= esc(date('j M Y', strtotime($liveBooking['check_out'])))?> at <?= esc(date('g:i A', strtotime($liveBooking['check_out_time'])))?></p><div class="summary-stat"><span>Room total</span><b><?= money($liveBooking['room_total'])?></b></div><div class="summary-stat"><span>Rule discount</span><b>− <?= money($liveBooking['rule_discount'])?></b></div><div class="summary-stat"><span>Promotion <?= esc($liveBooking['promo'] ?? '')?></span><b>− <?= money($liveBooking['promo_discount'])?></b></div><div class="summary-stat"><span>Total:</span><b>RM <?= number_format((float) $liveBooking['total_price'], 2)?></b></div><?php if (! empty($liveBooking['special_requests'])) :
            ?><p class="booking-special-request"><b>Special request</b><br><?= nl2br(esc($liveBooking['special_requests']))?></p><?php endif;?><?php if (current_user()['role'] === 'Staff') :
                ?><?php if ($liveBooking['status'] === 'Pending' && (float) $liveBooking['paid_total'] < (float) $liveBooking['total_price']) :
                    ?><div class="booking-detail-actions"><a class="mock-button outline" href="?page=payments-admin&amp;booking_id=<?= (int) $liveBooking['booking_id']?>">View payment records</a></div><?php endif;?><?php if ($liveBooking['status'] === 'Pending' && (float) $liveBooking['paid_total'] < (float) $liveBooking['total_price']) :
                        ?><form class="mock-panel offline-payment-form customer-form" method="post"><input type="hidden" name="action" value="record_offline_payment"><input type="hidden" name="booking_id" value="<?= (int) $liveBooking['booking_id']?>"><h3>Record offline payment</h3><p>Use this after the customer pays outside StayEase. Verify the transfer or QR payment first; this form only records it and confirms the booking.</p><label class="mock-field"><span>PAYMENT METHOD</span><select name="payment_method" required><option value="">Choose how the customer paid</option><option value="Bank Transfer">Bank transfer</option><option value="E-Wallet">E-wallet / QR code</option><option value="Other">Other</option></select></label><label class="mock-field"><span>OTHER METHOD DETAILS (IF NEEDED)</span><input name="other_payment_method" maxlength="80" placeholder="Fill this in when Other is selected"></label><button class="mock-button primary" type="submit">Record payment &amp; confirm booking</button></form><?php endif;?><?php elseif ($liveBooking['status'] === 'Cancelled') :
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
                                                                                                    ?><form class="customer-form" method="post"><input type="hidden" name="action" value="change_booking_status"><input type="hidden" name="booking_id" value="<?= (int) $liveBooking['booking_id']?>"><label class="mock-field"><span>UPDATE STATUS</span><select name="status"><?php foreach (['Pending', 'Confirmed', 'Checked-in', 'Checked-out'] as $s) :
                                                                                                        ?><option <?= $liveBooking['status'] === $s ? 'selected' : ''?>><?= $s?></option><?php endforeach;?></select></label><button class="mock-button primary">Save status</button></form><?php if (in_array($liveBooking['status'], ['Pending', 'Confirmed'], true) && $liveBooking['check_in'] > date('Y-m-d')) :
                                                                                                            ?><form method="post" class="staff-cancel-booking-form" onsubmit="return confirm('Cancel this upcoming booking? Any recorded payment will need a separate refund review.')"><input type="hidden" name="action" value="staff_cancel_booking"><input type="hidden" name="booking_id" value="<?= (int) $liveBooking['booking_id']?>"><input type="hidden" name="cancel_reason" value="Cancelled by staff"><button class="mock-button danger" type="submit">Cancel booking</button></form><?php endif;?><?php elseif (in_array($liveBooking['status'], ['Pending', 'Confirmed'], true) && $liveBooking['check_in'] > date('Y-m-d')) :
                                                                                                                ?><form method="post" class="cancel-booking-form"><input type="hidden" name="action" value="cancel_booking"><input type="hidden" name="booking_id" value="<?= (int) $liveBooking['booking_id']?>"><button type="button" class="mock-button danger" data-cancel-dialog-open>Cancel booking</button><dialog class="cancel-booking-dialog" data-cancel-booking-dialog aria-label="Confirm booking cancellation"><h2>Cancel this booking?</h2><p><?= (int) $liveBooking['completed_payment_count'] > 0 ? 'Your booking will be cancelled immediately. The system calculates any refund from the cancellation policy, and staff must approve it before the refund is marked complete.' : 'This booking is unpaid. Cancel it now? No refund request is needed.'?></p><label class="mock-field"><span>REASON FOR CANCELLATION</span><select name="cancel_reason_option" data-cancel-reason required><option value="">Select a reason</option><?php foreach (cancellation_reason_options() as $reasonOption) :
                                                                                                                    ?><option value="<?= esc($reasonOption)?>"><?= esc($reasonOption)?></option><?php endforeach;?></select></label><label class="mock-field" data-cancel-other hidden><span>PLEASE EXPLAIN</span><textarea name="cancel_reason_other" maxlength="230" rows="3" placeholder="Tell us why you need to cancel" disabled></textarea></label><div class="cancel-dialog-actions"><button type="button" class="mock-button outline" data-cancel-dialog-close>Keep booking</button><button type="submit" class="mock-button danger">Cancel booking</button></div></dialog></form><?php endif;?><?php if ($liveBooking['status'] === 'Pending' && (float) $liveBooking['paid_total'] < (float) $liveBooking['total_price']) :
                                                                                                                        ?><p>Payment is due. Use the payment option in the reservation details to continue.</p><?php endif;?></section></div><?php else :
                                                                                                                            ?><div class="empty-state"><p>Use the page back button to return to bookings.</p></div><?php endif;?>
<?php elseif ($page === 'availability-calendar') : ?>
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
                                                                                                                                    $q = $pdo->prepare("SELECT check_in,check_out,status FROM bookings WHERE homestay_id=? AND (status IN ('Confirmed','Checked-in') OR (status='Pending' AND (created_by IS NOT NULL OR booking_source<>'Online'))) AND check_in < ? AND check_out > ?");
                                                                                                                                    $q->execute([$calHome, $nextMonth, $monthStart]);
                                                                                                                                    $booked = $q->fetchAll();
                                                                                                                                    $q = $pdo->prepare("SELECT start_date,end_date,reason FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?");
                                                                                                                                    $q->execute([$calHome, $nextMonth, $monthStart]);
                                                                                                                                    $blocked = $q->fetchAll();
                                                                                                                                }?>
<div class="screen-title"><div><span class="eyebrow">BOOKING & AVAILABILITY</span><h1>Availability calendar</h1><p>Active reservations and blocks are unavailable to customers.</p></div><a class="mock-button primary" href="?page=blocked-date-form&amp;homestay_id=<?= $calHome?>">＋ Block dates</a></div><form class="toolbar-row" method="get"><input type="hidden" name="page" value="availability-calendar"><select name="homestay_id" onchange="this.form.submit()"><?php foreach ($homestays as $h) :
    ?><option value="<?= (int) $h['homestay_id']?>" <?= $calHome === (int) $h['homestay_id'] ? 'selected' : ''?>><?= esc($h['name'])?></option><?php endforeach;?></select><input type="month" name="month" value="<?= esc($month)?>"><button class="mock-button outline">View month</button><a class="mock-button outline" href="?page=availability-calendar&homestay_id=<?= $calHome?>&month=<?= date('Y-m', strtotime('-1 month', $first))?>">‹ Previous</a><a class="mock-button outline" href="?page=availability-calendar&homestay_id=<?= $calHome?>&month=<?= date('Y-m', strtotime('+1 month', $first))?>">Next ›</a></form><section class="mock-panel"><h2><?= esc(date('F Y', $first))?></h2><div class="calendar-grid"><?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $wd) :
        ?><div class="calendar-day head"><?= esc($wd)?></div><?php endforeach;?><?php for ($i = 0;$i < $offset;$i++) :
            ?><div class="calendar-day"></div><?php endfor;for ($d = 1;$d <= $days;$d++) :
                $date = sprintf('%s-%02d', $month, $d);
                $isBooked = false;
                $isBlocked = false;
                $label = '';
                foreach ($booked as $b)
                    if ($date >= $b['check_in'] && $date < $b['check_out']) {
                    $isBooked = true;
                    $label = $b['status'];
                }foreach ($blocked as $b)
                    if ($date >= $b['start_date'] && $date <= $b['end_date']) {
                    $isBlocked = true;
                    $label = $b['reason'];
                    }?><div class="calendar-day <?= $date < date('Y-m-d') ? 'past-day' : ($isBlocked ? 'blocked-day' : ($isBooked ? 'booked' : ''))?>"><?= $d?><?php if ($date < date('Y-m-d')) :
                        ?><small>Past</small><?php elseif ($label) :
                            ?><small><?= esc($label)?></small><?php endif;?></div><?php endfor;?></div><div class="calendar-legend" aria-label="Calendar availability key"><span class="legend-booked"><i class="booked-day"></i><b>Booked</b><small>Unavailable</small></span><span class="legend-blocked"><i class="blocked-day"></i><b>Blocked</b><small>Unavailable</small></span><span class="legend-available"><i class="free-day"></i><b>Available</b><small>Select these dates</small></span><span class="legend-past"><i class="past-day"></i><b>Past</b><small>Cannot be selected</small></span></div></section>
<?php elseif ($page === 'blocked-date-form') : ?>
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
</form><section class="mock-panel block-date-details"><div class="panel-heading"><div><h2>Current blocks</h2><p>Edit dates or remove a block from the calendar.</p></div></div><form class="toolbar-row block-date-filter" method="get"><input type="hidden" name="page" value="blocked-date-form"><select name="homestay_id"><option value="0">All homestays</option><?php foreach ($homestays as $h) :
    ?><option value="<?= (int) $h['homestay_id']?>" <?= (int) $h['homestay_id'] === $blockFilter ? 'selected' : ''?>><?= esc($h['name'])?></option><?php endforeach;?></select><button class="mock-button outline">Filter</button><a class="mock-button outline" href="?page=blocked-date-form">Clear</a></form>
<?php foreach ($blocks as $b) :
    ?><div class="block-item"><b><?= esc($b['homestay'])?> · <?= esc($b['start_date'])?> – <?= esc($b['end_date'])?></b><small><?= esc($b['reason'] . ($b['note'] ? ' · ' . $b['note'] : '') . ' · added by ' . $b['staff'])?></small><div class="panel-actions"><a class="mock-button outline" href="?page=blocked-date-form&id=<?= (int) $b['block_id']?>">Edit</a><form method="post" onsubmit="return confirm('Remove these blocked dates?')"><input type="hidden" name="action" value="remove_block"><input type="hidden" name="block_id" value="<?= (int) $b['block_id']?>"><button class="mock-button danger">Remove</button></form></div></div><?php endforeach;?>
<?php if (! $blocks) :
        ?><p>No active date blocks.</p><?php endif;?></section></div><?php endif;?>
<?php elseif ($page === 'payment-success') : ?>
<div class="screen-title"><div><span class="eyebrow">PAYMENT RECORDED</span><h1>Your stay is confirmed.</h1><p>Your payment record is available below.</p></div></div>
<?php if ($paymentSuccess && $paymentSuccess['booking_status'] !== 'Cancelled') :
    ?><section class="mock-panel payment-success-card"><span class="payment-success-mark" aria-hidden="true">✓</span><h2><?= esc($paymentSuccess['homestay'])?></h2><p>Booking <?= display_public_id('BKG', $paymentSuccess['booking_id'])?> · <?= money($paymentSuccess['amount'])?> · <?= esc($paymentSuccess['payment_method'])?></p><p>Payment reference: <?= esc($paymentSuccess['reference_no'] ?: 'Not supplied')?></p><div class="panel-actions"><a class="mock-button primary" href="?page=my-booking&amp;id=<?= (int) $paymentSuccess['booking_id']?>">View booking details</a><a class="mock-button outline" href="?page=receipt&amp;id=<?= (int) $paymentSuccess['payment_id']?>">View receipt</a><a class="mock-button outline" href="?page=bookings">My bookings</a></div></section><?php else :
        ?><div class="empty-state"><h2>Payment record not found</h2><a class="mock-button outline" href="?page=payments-customer">Return to payment history</a></div><?php endif;?>
<?php elseif ($page === 'payments-customer') : ?>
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
                $q = $pdo->prepare("SELECT p.*,h.name homestay FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE b.user_id=? AND (p.remarks IS NULL OR p.remarks NOT LIKE 'Demo assignment fixture%') ORDER BY p.created_at DESC");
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
                ?><a class="mock-button outline table-action-button" href="?page=receipt&amp;id=<?= (int) $p['payment_id']?>">View receipt</a><?php endif;?><?php if ($p['status'] === 'Pending') :
                    ?><form method="post" class="inline-cancel" onsubmit="return confirm('Cancel this pending payment?')"><input type="hidden" name="action" value="cancel_payment"><input type="hidden" name="payment_id" value="<?= (int) $p['payment_id']?>"><button type="submit" class="mock-button danger table-action-button">Cancel pending</button></form><?php endif;?></td></tr><?php endforeach;?><?php if (! $myPayments) :
                        ?><tr><td colspan="6">No payments recorded.</td></tr><?php endif;?></tbody></table></div></section><?php endif;?>
<?php elseif ($page === 'receipts-customer') : ?>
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
<?php elseif ($page === 'payments-admin') : ?>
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
        $paymentWhere = " WHERE (p.remarks IS NULL OR p.remarks NOT LIKE 'Demo assignment fixture%') AND (?=0 OR b.booking_id=?) AND (?=0 OR b.user_id=?) AND (?='' OR p.status=?) AND (?='' OR u.full_name LIKE ? OR h.name LIKE ? OR CAST(b.booking_id AS CHAR) LIKE ? OR CAST(p.payment_id AS CHAR) LIKE ?)";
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
    }?><div class="screen-title"><div><span class="eyebrow">PAYMENT MANAGEMENT</span><h1><?= $paymentBookingFilter ? 'Payments for booking #' . $paymentBookingFilter : ($paymentCustomerFilter ? 'Payments for selected customer' : 'Payment records')?></h1><p>Review payment status and recorded refunds for each booking.</p></div></div><form class="toolbar-row staff-payment-filters" method="get"><input type="hidden" name="page" value="payments-admin"><input name="q" value="<?= esc($paymentSearch)?>" placeholder="Search payment, booking, customer or homestay"><select name="status"><option value="">All payment statuses</option><?php foreach (['Pending', 'Paid', 'Rejected', 'Partially Refunded', 'Refunded', 'Void'] as $state) :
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
<?php elseif (in_array($page, ['payment-detail', 'refund-payment'], true)) : ?>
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
  <section class="receipt-breakdown"><div class="receipt-section-label">PAYMENT SUMMARY</div><div class="receipt-line"><span>Total booking amount</span><b><?= money_precise($livePayment['total_price'])?></b></div><div class="receipt-line receipt-paid-total"><span>This payment recorded</span><b><?= money_precise($livePayment['amount'])?></b></div><?php if ((float) $livePayment['refund_amount'] > 0) :
      ?><div class="receipt-line receipt-refund"><span>Refund recorded</span><b><?= money($livePayment['refund_amount'])?></b></div><div class="receipt-line"><span>Refund date</span><b><?= esc($livePayment['refunded_at'] ?: 'Not recorded')?></b></div><?php endif;?><div class="receipt-line"><span>Payment reference</span><b><?= esc($livePayment['reference_no'] ?: 'Not supplied')?></b></div><?php if ($livePayment['remarks'] && $livePayment['status'] !== 'Rejected') :
          ?><div class="receipt-line"><span>Notes</span><b><?= esc($livePayment['remarks'])?></b></div><?php endif;?></section>
  <?php if ($livePayment['status'] === 'Rejected') :
      ?><section class="payment-detail-note payment-rejection-reason"><b>Reason payment was rejected</b><p><?= esc(str_starts_with((string) $livePayment['remarks'], 'Rejected by staff: ') ? substr((string) $livePayment['remarks'], strlen('Rejected by staff: ')) : ($livePayment['remarks'] ?: 'No rejection reason was recorded.'))?></p></section><?php endif;?>
  <?php if (current_user()['role'] === 'Staff' && $livePayment['status'] === 'Pending') :
      ?><form class="payment-detail-note payment-rejection-form customer-form" method="post"><input type="hidden" name="action" value="reject_payment"><input type="hidden" name="payment_id" value="<?= (int) $livePayment['payment_id']?>"><label class="mock-field"><span>REJECTION REASON · REQUIRED</span><textarea name="rejection_reason" rows="2" maxlength="255" required placeholder="Explain why this payment request was rejected"></textarea></label><button class="mock-button danger" type="submit">Reject payment</button></form><?php endif;?>
  <?php if ($page === 'refund-payment' && in_array($livePayment['status'], ['Paid', 'Partially Refunded'], true)) :
      ?><section class="payment-detail-note"><b>Refund review</b><p>Refunds for a cancelled booking are reviewed in Payment management.</p><a class="mock-button outline" href="?page=payments-admin">Open payment management</a></section><?php endif;?>
  <?php if (! empty($refundHistory)) :
      ?><section class="payment-detail-note"><b>Refund history</b><?php foreach ($refundHistory as $refund) :
          ?><div class="receipt-line"><span><?= esc($refund['staff_name'])?> · <?= esc($refund['created_at'])?></span><b><?= money($refund['amount'])?> · <?= esc($refund['reason'])?></b></div><?php endforeach;?></section><?php endif;?>
  <footer class="receipt-footer"><span class="receipt-footer-mark" aria-hidden="true">✓</span><p><b>StayEase project payment record</b><br>This record is simulated for the assignment; no money was transferred.</p></footer>
  <div class="receipt-actions"><?php if ($paymentIsSettled) :
      ?><a class="mock-button primary" href="?page=receipt&amp;id=<?= (int) $livePayment['payment_id']?>">View receipt</a><?php elseif ($livePayment['status'] === 'Rejected' && $livePayment['booking_status'] === 'Pending' && current_user()['role'] === 'User') :
          ?><a class="mock-button primary" href="?page=payments-customer&amp;booking_id=<?= (int) $livePayment['booking_id']?>">Choose another payment method</a><?php endif;?><a class="mock-button outline" href="?page=<?= (current_user()['role'] === 'Staff' ? 'booking-detail' : 'my-booking')?>&amp;id=<?= (int) $livePayment['booking_id']?>">View booking</a></div>
</article>
<?php else :
    ?><div class="empty-state"><h2>Payment not found</h2><p>Check the payment reference and try again.</p></div><?php endif;?>
<?php elseif ($page === 'receipt') : ?>
<div class="screen-title receipt-page-title"><div><span class="eyebrow">PAYMENT RECORD</span><h1>Your receipt</h1><p>A clear record of this StayEase booking payment.</p></div></div>
<?php if ($livePayment && in_array($livePayment['status'], ['Paid', 'Partially Refunded', 'Refunded'], true)) : ?>
<?php $receiptNights = max(1, (int) ((strtotime($livePayment['check_out']) - strtotime($livePayment['check_in'])) / 86400));
    $receiptDate = $livePayment['paid_at'] ?? $livePayment['created_at']; ?>
<article class="invoice-sheet payment-receipt">
  <header class="receipt-header">
    <div class="receipt-brand"><span class="invoice-brand">S</span><span><b>StayEase</b><small>HOMESTAY · MALAYSIA</small></span></div>
    <div class="receipt-status"><small>PAYMENT RECEIPT</small><b><?= esc(strtoupper($livePayment['status']))?></b></div>
  </header>
  <section class="receipt-intro">
    <div><span class="eyebrow">PAYMENT RECORD</span><h2>Payment recorded</h2><p>Your payment details are listed below.</p></div>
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
<?php elseif ($page === 'reviews-public') : ?>
<?php $reviewHomestayId = max(0, (int) ($_GET['homestay_id'] ?? 0));
        $reviewHomestays = $pdo ? $pdo->query("SELECT h.homestay_id,h.name FROM homestays h WHERE h.status='Active' OR EXISTS(SELECT 1 FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE b.homestay_id=h.homestay_id AND r.status='Visible') ORDER BY h.name")->fetchAll() : [];
        $reviewQuery = $pdo ? $pdo->prepare("SELECT r.rating,r.comment,r.staff_reply,r.created_at,r.is_demo,u.full_name,h.homestay_id,h.name homestay FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE r.status='Visible' AND r.is_demo=0 AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURDATE())) AND (?=0 OR h.homestay_id=?) ORDER BY r.created_at DESC") : null;
        if ($reviewQuery)
            $reviewQuery->execute([$reviewHomestayId, $reviewHomestayId]);
        $publicReviews = $reviewQuery ? $reviewQuery->fetchAll() : [];
        $avgQuery = $pdo ? $pdo->prepare("SELECT COALESCE(AVG(r.rating),0) FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE r.status='Visible' AND r.is_demo=0 AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURDATE())) AND (?=0 OR b.homestay_id=?)") : null;
        if ($avgQuery)
            $avgQuery->execute([$reviewHomestayId, $reviewHomestayId]);
        $avg = $avgQuery ? $avgQuery->fetchColumn() : 0;
        $actualReviewCount = count(array_filter($publicReviews, static fn($review) => (int) $review['is_demo'] === 0));
        $demoReviewCount = 0; ?><div class="screen-title"><div><span class="eyebrow">GUEST STORIES</span><h1>Homestay reviews</h1><p>Browse guest feedback for a homestay that interests you.</p></div></div><form class="review-property-filter" method="get"><input type="hidden" name="page" value="reviews-public"><label class="mock-field"><span>CHOOSE A HOMESTAY</span><select name="homestay_id" onchange="this.form.submit()"><option value="0" <?= $reviewHomestayId === 0 ? 'selected' : ''?>>All homestays</option><?php foreach ($reviewHomestays as $reviewHome) :
            ?><option value="<?= (int) $reviewHome['homestay_id']?>" <?= (int) $reviewHome['homestay_id'] === $reviewHomestayId ? 'selected' : ''?>><?= esc($reviewHome['name'])?></option><?php endforeach;?></select></label><?php if ($reviewHomestayId) :
                ?><a class="mock-button outline" href="?page=reviews-public">Clear filter</a><?php endif;?></form><div class="review-rating-summary"><?php if ($actualReviewCount) :
                    ?><b><?= number_format((float) $avg, 1)?></b><span><?= str_repeat('★', (int) round((float) $avg)) . str_repeat('☆', 5 - (int) round((float) $avg))?></span><?php else :
                        ?><b>—</b><span class="review-no-rating">No guest reviews yet</span><?php endif;?><small><?= $actualReviewCount?> guest-submitted reviews</small></div><section class="mock-panel"><?php foreach ($publicReviews as $r) :
                            ?><article class="review-item"><div class="review-stars"><?= str_repeat('★', (int) $r['rating']) . str_repeat('☆', 5 - (int) $r['rating'])?></div><div class="review-item-meta"><b><?= esc($r['full_name'])?> · <?= esc($r['homestay'])?></b><small><?= esc(date('j M Y', strtotime($r['created_at'])))?></small></div><?php if (trim((string) $r['comment']) !== '') : ?><p><?= nl2br(esc($r['comment']))?></p><?php endif;?><?php if ($r['staff_reply']) :
                                    ?><blockquote>StayEase reply: <?= nl2br(esc($r['staff_reply']))?></blockquote><?php endif;?></article><?php endforeach;?><?php if (! $publicReviews) :
                                        ?><div class="empty-state"><h2>No reviews for this homestay yet</h2><p>Customer reviews will appear here after a guest completes a stay and submits feedback.</p><a class="mock-button outline" href="?page=reviews-public">View all reviews</a></div><?php endif;?></section>
<?php elseif (in_array($page, ['reviews-customer', 'review-form'], true)) : ?>
<?php $q = $pdo ? $pdo->prepare("SELECT b.booking_id,h.name homestay,b.check_in,b.check_out,r.review_id,r.rating,r.comment,r.staff_reply FROM bookings b JOIN homestays h ON h.homestay_id=b.homestay_id LEFT JOIN reviews r ON r.booking_id=b.booking_id WHERE b.user_id=? AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=? AND (SELECT COALESCE(SUM(p.amount-p.refund_amount),0) FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded'))>=b.total_price)) AND (r.review_id IS NULL OR r.is_demo=0) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') ORDER BY b.check_out DESC") : null;
    $reviewRows = [];
    if ($q) {
        $q->execute([current_user()['user_id'], date('Y-m-d')]);
        $reviewRows = $q->fetchAll();
    }?>
<div class="screen-title"><div><span class="eyebrow">RATINGS & REVIEWS</span><h1>My reviews</h1><p>Rate a completed paid stay. Written feedback is optional; existing reviews can be edited or deleted below.</p></div></div><?php foreach ($reviewRows as $r) :
    ?><form class="mock-panel customer-form" method="post" id="review-booking-<?= (int) $r['booking_id']?>"><input type="hidden" name="action" value="save_review"><input type="hidden" name="booking_id" value="<?= (int) $r['booking_id']?>"><h2><?= esc($r['homestay'])?> · <?= esc($r['check_in'])?></h2><fieldset class="review-star-picker"><legend>RATING</legend><div class="review-star-options"><?php $selectedRating = (int) ($r['rating'] ?? 0);for ($star = 1;$star <= 5;$star++) :
        ?><label><input type="radio" name="rating" value="<?= $star?>" <?= $star === $selectedRating ? 'checked' : ''?> required aria-label="<?= $star?> star<?= $star === 1 ? '' : 's'?>"><span aria-hidden="true">★</span></label><?php endfor;?></div><small>Select one to five stars; a rating is required</small></fieldset><label class="mock-field"><span>YOUR REVIEW (OPTIONAL)</span><textarea name="comment" rows="4"><?= esc($r['comment'] ?? '')?></textarea></label><?php if (! empty($r['staff_reply'])) : ?><blockquote class="review-staff-reply"><b>StayEase reply</b><br><?= nl2br(esc($r['staff_reply']))?></blockquote><?php endif;?><div class="review-moderation-actions"><button class="mock-button primary" type="submit"><?= $r['review_id'] ? 'Update review' : 'Save review'?></button><?php if ($r['review_id']) : ?><button class="mock-button danger" type="submit" form="delete-review-<?= (int) $r['review_id']?>">Delete review</button><?php endif;?></div></form><?php if ($r['review_id']) : ?><form method="post" id="delete-review-<?= (int) $r['review_id']?>" onsubmit="return confirm('Delete this review? This cannot be undone.')"><input type="hidden" name="action" value="delete_review"><input type="hidden" name="review_id" value="<?= (int) $r['review_id']?>"></form><?php endif;?><?php endforeach;?><?php if (! $reviewRows) :
            ?><div class="empty-state"><h2>No completed stays ready for review</h2></div><?php endif;?>
<?php elseif ($page === 'reviews-admin') : ?>
<?php
    $reviewHomeFilter = max(0, (int) ($_GET['homestay_id'] ?? 0));
    $reviews = [];
    if ($pdo) {
        $reviewSql = "SELECT r.*,b.booking_id,u.full_name customer,h.name homestay
            FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id
            WHERE r.is_demo=0 AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')
            AND (?=0 OR b.homestay_id=?) ORDER BY r.created_at DESC";
        $reviewQuery = $pdo->prepare($reviewSql);
        $reviewQuery->execute([$reviewHomeFilter, $reviewHomeFilter]);
        $reviews = $reviewQuery->fetchAll();
    }
?>
<div class="screen-title"><div><span class="eyebrow">RATINGS & REVIEWS</span><h1>Reviews</h1><p>Read guest feedback, reply, or hide content that breaks the review policy.</p></div></div>
<form class="toolbar-row staff-review-filter" method="get">
    <input type="hidden" name="page" value="reviews-admin">
    <label class="mock-field"><span>FILTER BY HOMESTAY</span><select name="homestay_id">
        <option value="0">All homestays</option>
        <?php foreach ($homestayFilterOptions as $homeOption) : ?>
            <option value="<?= (int) $homeOption['homestay_id']?>" <?= (int) $homeOption['homestay_id'] === $reviewHomeFilter ? 'selected' : ''?>><?= esc($homeOption['name'])?></option>
        <?php endforeach;?>
    </select></label>
    <button class="mock-button outline" type="submit">Apply filter</button>
    <?php if ($reviewHomeFilter > 0) : ?><a class="mock-button outline" href="?page=reviews-admin">Clear</a><?php endif;?>
</form>
<details class="review-policy-note"><summary><span><b>Review hiding policy</b><small>When a review may be hidden</small></span><span class="review-policy-toggle">View policy</span></summary><div class="review-policy-content"><p>Keep reviews visible when they describe a real stay, including low ratings and fair criticism. Hide a review only when it breaks one of these rules:</p><ul><li>Threats, harassment, hate speech, discrimination, or explicit content.</li><li>Spam, advertising, repeated messages, or content unrelated to the homestay.</li><li>Personal or sensitive information that should not be public.</li><li>Content that is clearly abusive, unsafe, or intended to mislead.</li></ul><p>Before hiding a review, enter the specific policy reason in the review form. The reason is saved for staff reference. Use <b>Show review</b> to restore a hidden review if the decision changes.</p></div></details>
<?php foreach ($reviews as $r) :
                ?><section class="mock-panel"><div class="review-item"><div class="review-stars"><?= str_repeat('★', (int) $r['rating'])?></div><b><?= esc($r['customer'])?> · <?= esc($r['homestay'])?> · <?= esc($r['status'])?></b><p><?= nl2br(esc($r['comment']))?></p><?php if ($r['status'] === 'Hidden') :
                        ?><p><b>Hide reason:</b> <?= esc($r['hidden_reason'] ?: 'No hide reason was recorded.')?></p><?php endif;?><form class="customer-form" method="post"><input type="hidden" name="review_id" value="<?= (int) $r['review_id']?>"><input type="hidden" name="status" value="<?= $r['status'] === 'Visible' ? 'Hidden' : 'Visible'?>"><label class="mock-field"><span>STAFF REPLY</span><textarea name="staff_reply" rows="2"><?= esc($r['staff_reply'])?></textarea></label><?php if ($r['status'] === 'Visible') :
                                ?><label class="mock-field"><span>POLICY REASON · REQUIRED TO HIDE</span><input name="hidden_reason" maxlength="255" placeholder="Offensive, spam, irrelevant, or inappropriate content"></label><?php endif;?><div class="review-moderation-actions"><button class="mock-button primary" type="submit" name="action" value="reply_review">Save reply</button><button class="mock-button <?= $r['status'] === 'Visible' ? 'danger' : 'outline'?>" type="submit" name="action" value="moderate_review"><?= $r['status'] === 'Visible' ? 'Hide review' : 'Show review'?></button></div></form></div></section><?php endforeach;?><?php if (! $reviews) :
                                    ?><div class="empty-state">No reviews have been submitted.</div><?php endif;?>
<?php endif; ?>
</main>
