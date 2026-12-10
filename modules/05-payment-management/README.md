# Module 05 — Payment Management

Assigned student: Siow Pei En

Main entry points:
- pages.php — customer/staff payment, refund, payment details and receipt pages.
- actions.php — simulated payment records, offline payment, rejection, cancellation and refunds.
- refund-requests-panel.php — staff refund request queue.
- receipt-pdf.php — PDF payment receipt generator.

Main tables: payments, payment_refund_log, booking_refund_requests, plus bookings/users/homestays. Payments are simulated for coursework; Void closes an unpaid attempt. The PDF is a receipt, not an independent invoice.

中文：付款不连接真实扣款服务；PDF 实际为付款收据。
