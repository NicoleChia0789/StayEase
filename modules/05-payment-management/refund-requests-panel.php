<?php
/*
 * Project: StayEase
 * Module: 05 - Payment Management
 * Assigned Student: Siow Pei En
 * File: refund-requests-panel.php
 * Purpose: Staff refund request queue and actions.
 * 中文说明：显示员工退款申请队列、审核决策和退款处理操作。
 */

// 员工可在这里查看取消退款申请，并分开处理审核与退款完成状态。
// Staff can review cancellation refunds and record approval separately from completion.
// 共用数据库连接由主路由提供。 / The main router provides the shared database connection.
global $pdo;
$refundRequests = [];
if ($pdo) {
    $bookingFilter = max(0, (int) ($_GET['booking_id'] ?? 0));
    $customerFilter = max(0, (int) ($_GET['customer_id'] ?? 0));
    $query = $pdo->prepare("SELECT r.*,b.check_in,b.check_out,u.full_name customer,h.name homestay FROM booking_refund_requests r JOIN bookings b ON b.booking_id=r.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE r.closed_at IS NULL AND (?=0 OR b.booking_id=?) AND (?=0 OR b.user_id=?) ORDER BY CASE r.status WHEN 'Pending Approval' THEN 1 WHEN 'Approved' THEN 2 WHEN 'Rejected' THEN 3 WHEN 'Refunded' THEN 4 WHEN 'No Refund Due' THEN 5 ELSE 6 END,r.requested_at ASC");
    $query->execute([$bookingFilter, $bookingFilter, $customerFilter, $customerFilter]);
    $refundRequests = $query->fetchAll();
}
?>
<section class="mock-panel refund-requests-panel" id="refund-requests">
  <div class="panel-heading"><div><h2>Cancellation refund requests</h2><p>Review the policy, decide on pending requests, and record a refund only after it has been sent.</p></div></div>
  <details class="refund-policy"><summary>Refund policy</summary><div class="refund-policy-grid"><p><b>Within 24 hours of payment</b><span>Cancellations made within 24 hours of payment qualify for a 100% refund. This takes priority.</span></p><p><b>7 or more days before check-in</b><span>100% refund.</span></p><p><b>3–6 days before check-in</b><span>50% refund.</span></p><p><b>Less than 3 days before check-in</b><span>No refund.</span></p></div></details>
  <div class="refund-request-list">
    <?php foreach ($refundRequests as $request) :
        $statusClass = strtolower(str_replace(' ', '-', (string) $request['status'])); ?>
      <article class="refund-request-card" id="refund-request-<?= (int) $request['refund_request_id']?>">
        <div class="refund-request-summary">
          <div><span class="eyebrow">BOOKING <?= display_public_id('BKG', $request['booking_id']) ?></span><h3><?= esc($request['homestay'])?></h3><p><?= esc($request['customer'])?> · <?= esc($request['check_in'])?> – <?= esc($request['check_out'])?></p></div>
          <span class="payment-status <?= esc($statusClass)?>"><?= esc($request['status'])?></span>
        </div>
        <div class="refund-request-facts"><div><small>CANCELLATION REASON</small><p><?= nl2br(esc($request['cancellation_reason']))?></p></div><div><small>REQUESTED REFUND</small><strong><?= money_precise($request['requested_amount'])?></strong></div></div>
        <?php if ($request['decision_reason']) :
            ?><p class="refund-decision-note"><b>Staff decision:</b> <?= esc($request['decision_reason'])?></p><?php endif;?>
        <?php if ($request['status'] === 'Pending Approval') : ?>
          <form method="post" class="refund-request-actions"><input type="hidden" name="action" value="decide_refund_request"><input type="hidden" name="refund_request_id" value="<?= (int) $request['refund_request_id'] ?>">
            <label class="mock-field"><span>REJECTION REASON · REQUIRED WHEN REJECTING</span><textarea name="decision_reason" rows="2" maxlength="255" placeholder="Explain why this refund is rejected"></textarea></label>
            <div class="panel-actions"><button class="mock-button primary" name="decision" value="Approved">Approve refund</button><button class="mock-button outline" name="decision" value="Rejected" data-refund-reject>Reject refund</button></div>
          </form>
        <?php elseif ($request['status'] === 'Approved') : ?>
          <form method="post" class="refund-request-actions refund-process-form"><input type="hidden" name="action" value="record_approved_refund"><input type="hidden" name="refund_request_id" value="<?= (int) $request['refund_request_id'] ?>">
            <label class="mock-field"><span>REFUND METHOD & PROCESSING NOTE</span><input name="refund_reason" maxlength="255" required placeholder="Bank transfer · Maybank · Reference ABC123"></label><button class="mock-button primary">Record refund processed</button>
          </form>
        <?php elseif ($request['status'] === 'No Refund Due') :
            ?><p class="refund-decision-note">No staff action is needed under the cancellation policy.</p><?php endif;?>
        <?php if (in_array($request['status'], ['Refunded', 'Rejected', 'No Refund Due'], true)) : ?>
          <form method="post" class="refund-close-form" onsubmit="return confirm('Close this completed request? Its payment and booking details will remain available.');">
            <input type="hidden" name="action" value="close_refund_request">
            <input type="hidden" name="refund_request_id" value="<?= (int) $request['refund_request_id']?>">
            <button class="mock-button outline">Close completed request</button>
          </form>
        <?php endif;?>
      </article>
    <?php endforeach;?>
    <?php if (! $refundRequests) :
        ?><div class="empty-state refund-empty"><h3>No cancellation refund requests</h3><p>Requests will appear here when a paid booking is cancelled.</p></div><?php endif;?>
  </div>
</section>
