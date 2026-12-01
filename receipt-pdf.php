<?php
// Creates a small one-page PDF receipt without an extra library.
$paymentId=(int)($_GET['id']??0);
$q=$pdo? $pdo->prepare("SELECT p.*,b.user_id,b.booking_id,b.check_in,b.check_out,b.guests,u.full_name customer,h.name homestay,h.address,h.check_in_time,h.check_out_time FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE p.payment_id=? AND (b.user_id=? OR ?)"):null;
if(!$q){http_response_code(503);exit('StayEase database is unavailable.');}
$q->execute([$paymentId,current_user()['user_id'],current_user()['role']==='Staff']);
$receipt=$q->fetch();
if(!$receipt||!in_array($receipt['status'],['Paid','Refunded','Partially Refunded'],true)){http_response_code(404);exit('Paid receipt not found.');}
$lines=[
    'STAYEASE HOMESTAY - PAYMENT RECEIPT',
    'Receipt: PAY-'.str_pad((string)$receipt['payment_id'],6,'0',STR_PAD_LEFT),
    'Booking: #'.$receipt['booking_id'],
    'Customer: '.$receipt['customer'],
    'Homestay: '.$receipt['homestay'],
    'Address: '.$receipt['address'],
    'Check-in: '.$receipt['check_in'].' at '.date('g:i A',strtotime($receipt['check_in_time'])),
    'Check-out: '.$receipt['check_out'].' at '.date('g:i A',strtotime($receipt['check_out_time'])),
    'Guests: '.(int)$receipt['guests'],
    'Payment method: '.$receipt['payment_method'],
    'Transaction reference: '.($receipt['reference_no']?:'Not supplied'),
    'Paid on: '.($receipt['paid_at']?:$receipt['created_at']),
    'Amount paid: RM '.number_format((float)$receipt['amount'],2),
    'Payment status: '.$receipt['status'],
];
if((float)$receipt['refund_amount']>0){
    $lines[]='Refund amount recorded: RM '.number_format((float)$receipt['refund_amount'],2);
    $lines[]='Refund date: '.($receipt['refunded_at']?:'Not recorded');
    $lines[]='Refund reason: '.($receipt['refund_reason']?:'Not recorded');
    $refunds=$pdo->prepare('SELECT amount,reason,created_at FROM payment_refund_log WHERE payment_id=? ORDER BY created_at,refund_id');
    $refunds->execute([$paymentId]);
    foreach($refunds->fetchAll() as $refund){$lines[]='Refund entry: RM '.number_format((float)$refund['amount'],2).' on '.$refund['created_at'].' - '.$refund['reason'];}
}
$escapePdfText=static function(string $text):string{
    $text=function_exists('iconv')?(iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$text)?:''):$text;
    $text=preg_replace('/[^\x20-\x7E\x80-\xFF]/','?',$text)??'';
    return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$text);
};
$stream="BT\n/F1 18 Tf\n50 790 Td\n".$escapePdfText(array_shift($lines))." Tj\n/F1 11 Tf\n";
foreach($lines as $line){$stream.="0 -28 Td\n(".$escapePdfText($line).") Tj\n";}
$stream.="ET";
$objects=[
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
    '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
];
$pdf="%PDF-1.4\n";$offsets=[0];
foreach($objects as $index=>$object){$offsets[]=strlen($pdf);$pdf.=($index+1)." 0 obj\n".$object."\nendobj\n";}
$xrefOffset=strlen($pdf);$pdf.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
for($i=1;$i<count($offsets);$i++)$pdf.=sprintf('%010d 00000 n ',$offsets[$i])."\n";
$pdf.="trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n".$xrefOffset."\n%%EOF";
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="StayEase-receipt-PAY-'.str_pad((string)$paymentId,6,'0',STR_PAD_LEFT).'.pdf"');
header('Content-Length: '.strlen($pdf));
echo $pdf;
exit;
