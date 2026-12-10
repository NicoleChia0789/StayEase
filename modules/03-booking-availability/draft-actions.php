<?php
/*
 * Project: StayEase
 * Module: 03 - Booking and Availability
 * Assigned Student: Edalene Tay Xin Lei
 * File: draft-actions.php
 * Purpose: Save, update and delete customer booking drafts.
 * 中文说明：处理顾客预订草稿的新增、修改与删除。
 */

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
