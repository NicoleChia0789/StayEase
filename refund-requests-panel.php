<?php
// 员工分两步处理退款：先审核申请，实际退回资金后再登记完成。
$refundRequests=[];
if($pdo){
    $bookingFilter=max(0,(int)($_GET['booking_id']??0));
    $customerFilter=max(0,(int)($_GET['customer_id']??0));
    $query=$pdo->prepare("SELECT r.*,b.check_in,b.check_out,u.full_name customer,h.name homestay FROM booking_refund_requests r JOIN bookings b ON b.booking_id=r.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE (?=0 OR b.booking_id=?) AND (?=0 OR b.user_id=?) ORDER BY FIELD(r.status,'Pending Approval','Approved','Rejected','Refunded','No Refund Due'),r.requested_at DESC");
    $query->execute([$bookingFilter,$bookingFilter,$customerFilter,$customerFilter]);
    $refundRequests=$query->fetchAll();
}
?>
<section class="mock-panel" id="refund-requests">
  <div class="panel-heading"><div><h2>Cancellation refund requests</h2><p>Approve or reject each request. Mark it Refunded only after the money has actually been returned.</p></div></div>
  <div class="mock-table-wrap"><table class="mock-table">
    <thead><tr><th>BOOKING / CUSTOMER</th><th>HOMESTAY / DATES</th><th>CANCELLATION REASON</th><th>AMOUNT</th><th>STATUS / ACTION</th></tr></thead>
    <tbody>
    <?php foreach($refundRequests as $request): ?>
      <tr>
        <td>#<?= (int)$request['booking_id'] ?> · <?= esc($request['customer']) ?></td>
        <td><?= esc($request['homestay']) ?><small class="table-subtext"><?= esc($request['check_in']) ?> – <?= esc($request['check_out']) ?></small></td>
        <td><?= esc($request['cancellation_reason']) ?></td>
        <td><?= money_precise($request['requested_amount']) ?></td>
        <td>
          <span class="payment-status <?= strtolower(str_replace(' ','-',esc($request['status']))) ?>"><?= esc($request['status']) ?></span>
          <?php if($request['decision_reason']): ?><small class="table-subtext"><?= esc($request['decision_reason']) ?></small><?php endif; ?>
          <?php if($request['status']==='Pending Approval'): ?>
            <form method="post" class="refund-request-actions">
              <input type="hidden" name="action" value="decide_refund_request"><input type="hidden" name="refund_request_id" value="<?= (int)$request['refund_request_id'] ?>">
              <label class="mock-field"><span>REJECTION REASON (REQUIRED WHEN REJECTING)</span><textarea name="decision_reason" rows="2" maxlength="255" placeholder="Explain why this refund is rejected"></textarea></label>
              <div class="panel-actions"><button class="mock-button primary" name="decision" value="Approved">Approve refund</button><button class="mock-button outline" name="decision" value="Rejected">Reject refund</button></div>
            </form>
          <?php elseif($request['status']==='Approved'): ?>
            <form method="post" class="refund-request-actions">
              <input type="hidden" name="action" value="record_approved_refund"><input type="hidden" name="refund_request_id" value="<?= (int)$request['refund_request_id'] ?>">
              <label class="mock-field"><span>PROCESSING NOTE</span><input name="refund_reason" maxlength="255" required placeholder="Refund sent by bank transfer / e-wallet"></label>
              <button class="mock-button primary">Record refund processed</button>
            </form>
          <?php elseif($request['status']==='No Refund Due'): ?>
            <small class="table-subtext">No staff action is needed under the cancellation policy.</small>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if(!$refundRequests): ?><tr><td colspan="5">No cancellation refund requests.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
