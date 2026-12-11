<?php
/*
 * Project: StayEase
 * Module: 06 - Rating and Reviews
 * Assigned Student: Siow Pei En
 * File: pages.php
 * Purpose: Render this module’s existing route templates.
 * 中文说明：公开评价、顾客评价与员工审核页面。
 * Route names and form actions are preserved.
 */
?>
<?php if ($page === 'reviews-public') : ?>
<?php $reviewHomestayId = max(0, (int) ($_GET['homestay_id'] ?? 0));
        $reviewRating = max(0, min(5, (int) ($_GET['rating'] ?? 0)));
        $reviewSort = (string) ($_GET['sort'] ?? 'recent');
        if (! in_array($reviewSort, ['recent', 'highest', 'lowest'], true)) $reviewSort = 'recent';
        $reviewOrder = ['recent' => 'r.created_at DESC', 'highest' => 'r.rating DESC, r.created_at DESC', 'lowest' => 'r.rating ASC, r.created_at DESC'][$reviewSort];
        $reviewHomestays = $pdo ? stayease_timed_query($pdo, "SELECT h.homestay_id,h.name FROM homestays h WHERE h.status='Active' OR EXISTS(SELECT 1 FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE b.homestay_id=h.homestay_id AND r.status='Visible') ORDER BY h.name")->fetchAll() : [];
        $reviewQuery = $pdo ? $pdo->prepare("SELECT r.rating,r.comment,r.staff_reply,r.created_at,r.is_demo,u.full_name,h.homestay_id,h.name homestay FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE r.status='Visible' AND r.is_demo=FALSE AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURRENT_DATE)) AND (?=0 OR h.homestay_id=?) AND (?=0 OR r.rating=?) ORDER BY {$reviewOrder}") : null;
        if ($reviewQuery)
            $reviewQuery->execute([$reviewHomestayId, $reviewHomestayId, $reviewRating, $reviewRating]);
        $publicReviews = $reviewQuery ? $reviewQuery->fetchAll() : [];
        $avgQuery = $pdo ? $pdo->prepare("SELECT COALESCE(AVG(r.rating),0) FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE r.status='Visible' AND r.is_demo=FALSE AND (r.comment IS NULL OR (r.comment NOT LIKE 'Rude comment removed by staff%' AND r.comment NOT LIKE 'Great location in the heart of George Town%')) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=CURRENT_DATE)) AND (?=0 OR b.homestay_id=?) AND (?=0 OR r.rating=?)") : null;
        if ($avgQuery)
            $avgQuery->execute([$reviewHomestayId, $reviewHomestayId, $reviewRating, $reviewRating]);
        $avg = $avgQuery ? $avgQuery->fetchColumn() : 0;
        $actualReviewCount = count(array_filter($publicReviews, static fn($review) => (int) $review['is_demo'] === 0));
        $demoReviewCount = 0; ?><div class="screen-title"><div><span class="eyebrow">GUEST STORIES</span><h1>Homestay reviews</h1><p>Browse guest feedback for a homestay that interests you.</p></div></div><form class="review-property-filter" method="get"><input type="hidden" name="page" value="reviews-public"><label class="mock-field"><span>CHOOSE A HOMESTAY</span><select name="homestay_id"><option value="0" <?= $reviewHomestayId === 0 ? 'selected' : ''?>>All homestays</option><?php foreach ($reviewHomestays as $reviewHome) :
            ?><option value="<?= (int) $reviewHome['homestay_id']?>" <?= (int) $reviewHome['homestay_id'] === $reviewHomestayId ? 'selected' : ''?>><?= esc($reviewHome['name'])?></option><?php endforeach;?></select></label><label class="mock-field"><span>FILTER BY RATING</span><select name="rating"><option value="0" <?= $reviewRating === 0 ? 'selected' : ''?>>All ratings</option><?php for ($ratingOption = 5;$ratingOption >= 1;$ratingOption--) : ?><option value="<?= $ratingOption?>" <?= $reviewRating === $ratingOption ? 'selected' : ''?>><?= $ratingOption?> star<?= $ratingOption === 1 ? '' : 's'?> <?= str_repeat('★', $ratingOption)?></option><?php endfor;?></select></label><label class="mock-field"><span>SORT BY</span><select name="sort"><option value="recent" <?= $reviewSort === 'recent' ? 'selected' : ''?>>Most recent</option><option value="highest" <?= $reviewSort === 'highest' ? 'selected' : ''?>>Highest rating</option><option value="lowest" <?= $reviewSort === 'lowest' ? 'selected' : ''?>>Lowest rating</option></select></label><button class="mock-button primary" type="submit">Apply filters</button><?php if ($reviewHomestayId || $reviewRating || $reviewSort !== 'recent') :
                ?><a class="mock-button outline" href="?page=reviews-public">Clear filters</a><?php endif;?></form><div class="review-rating-summary"><?php if ($actualReviewCount) :
                    ?><b><?= number_format((float) $avg, 1)?></b><span><?= str_repeat('★', (int) round((float) $avg)) . str_repeat('☆', 5 - (int) round((float) $avg))?></span><?php else :
                        ?><b>—</b><span class="review-no-rating">No guest reviews yet</span><?php endif;?><small><?= $actualReviewCount?> guest-submitted reviews</small></div><section class="mock-panel"><?php foreach ($publicReviews as $r) :
                            ?><article class="review-item"><div class="review-stars"><?= str_repeat('★', (int) $r['rating']) . str_repeat('☆', 5 - (int) $r['rating'])?></div><div class="review-item-meta"><b><?= esc($r['full_name'])?> · <?= esc($r['homestay'])?></b><small><?= esc(date('j M Y', strtotime($r['created_at'])))?></small></div><?php if (trim((string) $r['comment']) !== '') : ?><p><?= nl2br(esc($r['comment']))?></p><?php endif;?><?php if ($r['staff_reply']) :
                                    ?><blockquote>StayEase reply: <?= nl2br(esc($r['staff_reply']))?></blockquote><?php endif;?></article><?php endforeach;?><?php if (! $publicReviews) :
                                        ?><div class="empty-state"><h2>No reviews for this homestay yet</h2><p>Customer reviews will appear here after a guest completes a stay and submits feedback.</p><a class="mock-button outline" href="?page=reviews-public">View all reviews</a></div><?php endif;?></section>

<?php endif; ?>

<?php if (in_array($page, ['reviews-customer', 'review-form'], true)) : ?>
<?php $q = $pdo ? $pdo->prepare("SELECT b.booking_id,h.name homestay,b.check_in,b.check_out,r.review_id,r.rating,r.comment,r.staff_reply FROM bookings b JOIN homestays h ON h.homestay_id=b.homestay_id LEFT JOIN reviews r ON r.booking_id=b.booking_id WHERE b.user_id=? AND (b.status='Checked-out' OR (b.status='Confirmed' AND b.check_out<=? AND (SELECT COALESCE(SUM(p.amount-p.refund_amount),0) FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded'))>=b.total_price)) AND (r.review_id IS NULL OR r.is_demo=FALSE) AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%') ORDER BY b.check_out DESC") : null;
    $reviewRows = [];
    if ($q) {
        $q->execute([current_user()['user_id'], date('Y-m-d')]);
        $reviewRows = $q->fetchAll();
    }?>
<div class="screen-title"><div><span class="eyebrow">RATINGS & REVIEWS</span><h1>My reviews</h1><p>Share feedback after a paid stay has ended. Existing reviews can be edited or deleted below.</p></div></div><?php foreach ($reviewRows as $r) :
    ?><form class="mock-panel customer-form" method="post" id="review-booking-<?= (int) $r['booking_id']?>"><input type="hidden" name="action" value="save_review"><input type="hidden" name="booking_id" value="<?= (int) $r['booking_id']?>"><h2><?= esc($r['homestay'])?> · <?= esc($r['check_in'])?></h2><fieldset class="review-star-picker"><legend>RATING</legend><div class="review-star-options"><?php $selectedRating = (int) ($r['rating'] ?? 0);for ($star = 1;$star <= 5;$star++) :
        ?><label><input type="radio" name="rating" value="<?= $star?>" <?= $star === $selectedRating ? 'checked' : ''?> <?= $star === 1 ? 'required' : ''?> aria-label="<?= $star?> star<?= $star === 1 ? '' : 's'?>"><span aria-hidden="true">★</span></label><?php endfor;?></div><small>Select one to five stars; a rating is required</small></fieldset><label class="mock-field"><span>YOUR REVIEW (OPTIONAL)</span><textarea name="comment" rows="4"><?= esc($r['comment'] ?? '')?></textarea></label><?php if (! empty($r['staff_reply'])) : ?><blockquote class="review-staff-reply"><b>StayEase reply</b><br><?= nl2br(esc($r['staff_reply']))?></blockquote><?php endif;?><div class="review-moderation-actions"><button class="mock-button primary" type="submit"><?= $r['review_id'] ? 'Update review' : 'Save review'?></button><?php if ($r['review_id']) : ?><button class="mock-button danger" type="submit" form="delete-review-<?= (int) $r['review_id']?>">Delete review</button><?php endif;?></div></form><?php if ($r['review_id']) : ?><form method="post" id="delete-review-<?= (int) $r['review_id']?>" onsubmit="return confirm('Delete this review? This cannot be undone.')"><input type="hidden" name="action" value="delete_review"><input type="hidden" name="review_id" value="<?= (int) $r['review_id']?>"></form><?php endif;?><?php endforeach;?><?php if (! $reviewRows) :
            ?><div class="empty-state"><h2>No completed stays ready for review</h2></div><?php endif;?>

<?php endif; ?>

<?php if ($page === 'reviews-admin') : ?>
<?php
    $reviewHomeFilter = max(0, (int) ($_GET['homestay_id'] ?? 0));
    $reviewRatingFilter = max(0, min(5, (int) ($_GET['rating'] ?? 0)));
    $staffReviewSort = (string) ($_GET['sort'] ?? 'recent');
    if (! in_array($staffReviewSort, ['recent', 'highest', 'lowest'], true)) $staffReviewSort = 'recent';
    $staffReviewOrder = ['recent' => 'r.created_at DESC', 'highest' => 'r.rating DESC, r.created_at DESC', 'lowest' => 'r.rating ASC, r.created_at DESC'][$staffReviewSort];
    $reviews = [];
    if ($pdo) {
        $reviewSql = "SELECT r.*,b.booking_id,u.full_name customer,h.name homestay
            FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id
            WHERE r.is_demo=FALSE AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')
            AND (?=0 OR b.homestay_id=?) AND (?=0 OR r.rating=?) ORDER BY {$staffReviewOrder}";
        $reviewQuery = $pdo->prepare($reviewSql);
        $reviewQuery->execute([$reviewHomeFilter, $reviewHomeFilter, $reviewRatingFilter, $reviewRatingFilter]);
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
    <label class="mock-field"><span>FILTER BY RATING</span><select name="rating">
        <option value="0" <?= $reviewRatingFilter === 0 ? 'selected' : ''?>>All ratings</option>
        <?php for ($ratingOption = 5;$ratingOption >= 1;$ratingOption--) : ?>
            <option value="<?= $ratingOption?>" <?= $reviewRatingFilter === $ratingOption ? 'selected' : ''?>><?= $ratingOption?> star<?= $ratingOption === 1 ? '' : 's'?></option>
        <?php endfor;?>
    </select></label>
    <label class="mock-field"><span>SORT BY</span><select name="sort">
        <option value="recent" <?= $staffReviewSort === 'recent' ? 'selected' : ''?>>Most recent</option>
        <option value="highest" <?= $staffReviewSort === 'highest' ? 'selected' : ''?>>Highest rating</option>
        <option value="lowest" <?= $staffReviewSort === 'lowest' ? 'selected' : ''?>>Lowest rating</option>
    </select></label>
    <button class="mock-button outline" type="submit">Apply filter</button>
    <?php if ($reviewHomeFilter > 0 || $reviewRatingFilter > 0 || $staffReviewSort !== 'recent') : ?><a class="mock-button outline" href="?page=reviews-admin">Clear</a><?php endif;?>
</form>
<details class="review-policy-note"><summary><span><b>Review hiding policy</b><small>When a review may be hidden</small></span><span class="review-policy-toggle">View policy</span></summary><div class="review-policy-content"><p>Keep reviews visible when they describe a real stay, including low ratings and fair criticism. Hide a review only when it breaks one of these rules:</p><ul><li>Threats, harassment, hate speech, discrimination, or explicit content.</li><li>Spam, advertising, repeated messages, or content unrelated to the homestay.</li><li>Personal or sensitive information that should not be public.</li><li>Content that is clearly abusive, unsafe, or intended to mislead.</li></ul><p>Before hiding a review, enter the specific policy reason in the review form. The reason is saved for staff reference. Use <b>Show review</b> to restore a hidden review if the decision changes.</p></div></details>
<?php foreach ($reviews as $r) :
                ?><section class="mock-panel"><div class="review-item"><div class="review-stars"><?= str_repeat('★', (int) $r['rating'])?></div><b><?= esc($r['customer'])?> · <?= esc($r['homestay'])?> · <?= esc($r['status'])?></b><p><?= nl2br(esc($r['comment']))?></p><?php if ($r['status'] === 'Hidden') :
                        ?><p><b>Hide reason:</b> <?= esc($r['hidden_reason'] ?: 'No hide reason was recorded.')?></p><?php endif;?><form class="customer-form" method="post"><input type="hidden" name="review_id" value="<?= (int) $r['review_id']?>"><input type="hidden" name="status" value="<?= $r['status'] === 'Visible' ? 'Hidden' : 'Visible'?>"><label class="mock-field"><span>STAFF REPLY</span><textarea name="staff_reply" rows="2"><?= esc($r['staff_reply'])?></textarea></label><?php if ($r['status'] === 'Visible') :
                                ?><label class="mock-field"><span>POLICY REASON · REQUIRED TO HIDE</span><input name="hidden_reason" maxlength="255" placeholder="Offensive, spam, irrelevant, or inappropriate content"></label><?php endif;?><div class="review-moderation-actions"><button class="mock-button primary" type="submit" name="action" value="reply_review">Save reply</button><button class="mock-button <?= $r['status'] === 'Visible' ? 'danger' : 'outline'?>" type="submit" name="action" value="moderate_review"><?= $r['status'] === 'Visible' ? 'Hide review' : 'Show review'?></button></div></form></div></section><?php endforeach;?><?php if (! $reviews) :
                                    ?><div class="empty-state">No reviews have been submitted.</div><?php endif;?>

<?php endif; ?>
