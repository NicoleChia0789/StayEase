<?php
/*
 * Project: StayEase
 * Module: 06 - Rating and Reviews
 * Assigned Student: Siow Pei En
 * File: actions.php
 * Purpose: Process this module’s current POST actions.
 * 中文说明：处理顾客评价、员工回复与审核。
 * Included within handle_module_action() to preserve its scope.
 */

if ($action === 'save_review') {
    $booking = (int) ($_POST['booking_id'] ?? 0);
    $rating = (int) ($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');
    $comment = $comment !== '' ? $comment : null;
    $q = $pdo->prepare("SELECT b.booking_id FROM bookings b WHERE b.booking_id=? AND b.user_id=? AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=? AND (SELECT COALESCE(SUM(p.amount-p.refund_amount),0) FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded'))>=b.total_price)) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
    $q->execute([$booking, current_user()['user_id'], date('Y-m-d')]);
    if (! $q->fetchColumn() || $rating < 1 || $rating > 5) {
        flash('Reviews require a completed paid stay and a 1–5 star rating.', 'error');
        go('?page=reviews-customer');
    }
    if (db_driver($pdo) === 'pgsql') {
        $q = $pdo->prepare("INSERT INTO reviews(booking_id,rating,comment,status) VALUES(?,?,?,'Visible') ON CONFLICT (booking_id) DO UPDATE SET rating=EXCLUDED.rating,comment=EXCLUDED.comment");
    } else {
        $q = $pdo->prepare("INSERT INTO reviews(booking_id,rating,comment,status) VALUES(?,?,?,'Visible') ON DUPLICATE KEY UPDATE rating=VALUES(rating),comment=VALUES(comment)");
    }
    $q->execute([$booking, $rating, $comment]);
    flash('Your review was saved.');
    go('?page=reviews-customer');}

if ($action === 'delete_review') {
    $reviewId = (int) ($_POST['review_id'] ?? 0);
    $pdo->beginTransaction();
    if (db_driver($pdo) === 'pgsql') {
        $q = $pdo->prepare("DELETE FROM review_moderation_log l USING reviews r,bookings b WHERE l.review_id=r.review_id AND b.booking_id=r.booking_id AND r.review_id=? AND r.is_demo=FALSE AND b.user_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
    } else {
        $q = $pdo->prepare("DELETE l FROM review_moderation_log l JOIN reviews r ON r.review_id=l.review_id JOIN bookings b ON b.booking_id=r.booking_id WHERE r.review_id=? AND r.is_demo=FALSE AND b.user_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
    }
    $q->execute([$reviewId, current_user()['user_id']]);
    if (db_driver($pdo) === 'pgsql') {
        $q = $pdo->prepare("DELETE FROM reviews r USING bookings b WHERE b.booking_id=r.booking_id AND r.review_id=? AND r.is_demo=FALSE AND b.user_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
    } else {
        $q = $pdo->prepare("DELETE r FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE r.review_id=? AND r.is_demo=FALSE AND b.user_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
    }
    $q->execute([$reviewId, current_user()['user_id']]);
    $deleted = $q->rowCount() > 0;
    $pdo->commit();
    flash($deleted ? 'Your review was deleted.' : 'That review could not be found for your account.', $deleted ? 'success' : 'error');
    go('?page=reviews-customer');}

if ($action === 'moderate_review') {
    $id = (int) ($_POST['review_id'] ?? 0);
    $status = ($_POST['status'] ?? '') === 'Hidden' ? 'Hidden' : 'Visible';
    $reason = trim((string) ($_POST['hidden_reason'] ?? ''));
    if ($status === 'Hidden' && ($reason === '' || strlen($reason) > 255)) {
        flash('A short policy reason is required before hiding a review.', 'error');
        go('?page=reviews-admin');}
    $pdo->beginTransaction();
    $q = $pdo->prepare('UPDATE reviews SET status=?,hidden_reason=?,hidden_by=?,hidden_at=? WHERE review_id=?');
    $q->execute([$status, $status === 'Hidden' ? $reason : null, $status === 'Hidden' ? current_user()['user_id'] : null, $status === 'Hidden' ? date('Y-m-d H:i:s') : null, $id]);
    if ($q->rowCount() || $status === 'Visible') {
        $q = $pdo->prepare('INSERT INTO review_moderation_log(review_id,action,reason,staff_id) VALUES(?,?,?,?)');
        $q->execute([$id, $status, $status === 'Hidden' ? $reason : null, current_user()['user_id']]);}
    $pdo->commit();
    flash('Review visibility update recorded.');
    go('?page=reviews-admin');
}

if ($action === 'reply_review') {
    $id = (int) ($_POST['review_id'] ?? 0);
    $reply = trim($_POST['staff_reply'] ?? '');
    if (! $reply) {
        flash('Enter a reply before saving.', 'error');
        go('?page=reviews-admin');
    }$q = $pdo->prepare('UPDATE reviews SET staff_reply=?,replied_by=?,replied_at=NOW() WHERE review_id=?');
    $q->execute([$reply, current_user()['user_id'], $id]);
    flash('Reply saved.');
    go('?page=reviews-admin');}
