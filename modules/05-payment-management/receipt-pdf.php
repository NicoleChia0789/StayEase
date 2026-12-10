<?php
/*
 * Project: StayEase
 * Module: 05 - Payment Management
 * Assigned Student: Siow Pei En
 * File: receipt-pdf.php
 * Purpose: Generate a PDF payment receipt.
 * 中文说明：读取已付款记录并生成可打印的 PDF 收据。
 */


// 生成一页式付款收据 PDF。 / Create a one-page payment receipt without extra libraries.
// 数据库连接由主路由提供。 / The main router provides the database connection.
global $pdo;
$paymentId = (int) ($_GET["id"] ?? 0);
$q = $pdo
    ? $pdo->prepare(
        "SELECT p.*,b.user_id,b.booking_id,b.check_in,b.check_out,b.guests,b.total_price,b.room_total,b.rule_discount,b.promo_discount,u.full_name customer,u.phone customer_phone,h.name homestay,h.address,h.check_in_time,h.check_out_time FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN users u ON u.user_id=b.user_id JOIN homestays h ON h.homestay_id=b.homestay_id WHERE p.payment_id=? AND (b.user_id=? OR ?=1)",
    )
    : null;
if (! $q) {
    http_response_code(503);
    exit("StayEase database is unavailable.");
}
$q->execute([
    $paymentId,
    current_user()["user_id"],
    (int) (current_user()["role"] === "Staff"),
]);
$receipt = $q->fetch();
if (
    ! $receipt ||
    ! in_array(
        $receipt["status"],
        ["Paid", "Refunded", "Partially Refunded"],
        true,
    )
) {
    http_response_code(404);
    exit("Paid receipt not found.");
}

// PDF 文字使用标准 Helvetica 字体，减少服务器设置要求。
// 功能：转义 PDF 字串中的特殊符号。输入：原始文字。输出：安全 PDF 文字。
// Purpose: Escape special characters in PDF text. Input: raw text. Output: safe PDF text.
$escape = static function (string $text): string {
    $text = function_exists("iconv")
        ? (iconv("UTF-8", "Windows-1252//TRANSLIT//IGNORE", $text) ?:
        "")
        : $text;
    $text = preg_replace('/[^\x20-\x7E\x80-\xFF]/', "?", $text) ?? "";
    return str_replace(["\\", "(", ")"], ["\\\\", "\\(", "\\)"], $text);
};
$stream = "";
// 功能：格式化收据金额。输入：金额。输出：两位小数文字。
// Purpose: Format a receipt amount. Input: amount. Output: two-decimal text.
$number = static fn(float $value): string => number_format($value, 2, ".", ",");
// 功能：在 PDF 绘制矩形。输入：位置、大小、填色和可选边框。输出：无（更新 PDF 内容）。
// Purpose: Draw a PDF rectangle. Input: position, size, fill and optional border. Output: none (updates PDF content).
$rect = static function (
    float $x,
    float $y,
    float $w,
    float $h,
    array $fill,
    ?array $stroke = null,
) use (&$stream): void {
    $stream .=
        implode(
            " ",
            array_map(static fn($v) => number_format($v, 3, ".", ""), $fill),
        ) . " rg\n";
    if ($stroke) {
        $stream .=
            implode(
                " ",
                array_map(
                    static fn($v) => number_format($v, 3, ".", ""),
                    $stroke,
                ),
            ) . " RG\n1 w\n";
    }
    $stream .=
        number_format($x, 2, ".", " ") .
        " " .
        number_format($y, 2, ".", " ") .
        " " .
        number_format($w, 2, ".", " ") .
        " " .
        number_format($h, 2, ".", " ") .
        " re " .
        ($stroke ? "B" : "f") .
        "\n";
};
// 功能：在 PDF 绘制分隔线。输入：起点、终点和颜色。输出：无（更新 PDF 内容）。
// Purpose: Draw a divider line in the PDF. Input: endpoints and color. Output: none (updates PDF content).
$rule = static function (
    float $x1,
    float $y1,
    float $x2,
    float $y2,
    array $color = [0.84, 0.82, 0.77],
) use (&$stream): void {
    $stream .=
        implode(
            " ",
            array_map(static fn($v) => number_format($v, 3, ".", ""), $color),
        ) .
        " RG\n0.7 w\n" .
        number_format($x1, 2, ".", " ") .
        " " .
        number_format($y1, 2, ".", " ") .
        " m\n" .
        number_format($x2, 2, ".", " ") .
        " " .
        number_format($y2, 2, ".", " ") .
        " l S\n";
};
// 功能：在 PDF 指定位置绘制文字。输入：文字、位置、字号、字体和颜色。输出：无（更新 PDF 内容）。
// Purpose: Draw text at a PDF position. Input: text, position, size, font and color. Output: none (updates PDF content).
$text = static function (
    string $value,
    float $x,
    float $y,
    float $size = 10,
    string $font = "F1",
    array $color = [0.13, 0.2, 0.16],
) use (&$stream, $escape): void {
    $stream .=
        implode(
            " ",
            array_map(static fn($v) => number_format($v, 3, ".", ""), $color),
        ) .
        " rg\nBT /$font " .
        number_format($size, 1, ".", "") .
        " Tf 1 0 0 1 " .
        number_format($x, 2, ".", " ") .
        " " .
        number_format($y, 2, ".", " ") .
        " Tm (" .
        $escape($value) .
        ") Tj ET\n";
};
// 功能：靠右对齐绘制 PDF 文字。输入：文字、右边界、位置和文字样式。输出：无。
// Purpose: Draw right-aligned PDF text. Input: text, right edge, position and text style. Output: none.
$rightText = static function (
    string $value,
    float $right,
    float $y,
    float $size = 10,
    string $font = "F1",
    array $color = [0.13, 0.2, 0.16],
) use ($text, $escape): void {
    $converted = function_exists("iconv")
        ? (iconv("UTF-8", "Windows-1252//TRANSLIT//IGNORE", $value) ?:
        "")
        : $value;
    $text(
        $value,
        $right - strlen($converted) * $size * 0.52,
        $y,
        $size,
        $font,
        $color,
    );
};

// 奶油底、森林绿标题和细金线，构成清楚的收据层级。
$rect(0, 0, 612, 842, [0.98, 0.97, 0.94]);
$rect(0, 700, 612, 142, [0.11, 0.21, 0.17]);
$rect(48, 756, 42, 42, [0.71, 0.56, 0.34]);
$text("S", 62, 769, 23, "F2", [0.11, 0.21, 0.17]);
$text("StayEase", 104, 780, 22, "F2", [0.99, 0.97, 0.91]);
$text("HOMESTAY  ·  MALAYSIA", 105, 762, 8, "F2", [0.88, 0.8, 0.65]);
$rightText("PAYMENT RECEIPT", 564, 784, 15, "F2", [0.99, 0.97, 0.91]);
$rightText(
    "Receipt  " . display_public_id("PAY", $paymentId),
    564,
    763,
    9,
    "F1",
    [0.88, 0.9, 0.86],
);
$rightText(
    "Issued  " .
        date("j M Y", strtotime($receipt["paid_at"] ?: $receipt["created_at"])),
    564,
    747,
    9,
    "F1",
    [0.88, 0.9, 0.86],
);

$rect(48, 665, 116, 23, [0.88, 0.92, 0.84]);
$text(strtoupper((string) $receipt["status"]), 59, 673, 9, "F2", [
    0.16,
    0.38,
    0.27,
]);
$text("A record of payment for your StayEase booking", 176, 673, 9, "F1", [
    0.4,
    0.45,
    0.41,
]);

// Customer and reservation information.
$rect(48, 568, 516, 78, [1.0, 0.99, 0.96], [0.86, 0.83, 0.76]);
$text("BILLED TO", 64, 626, 8, "F2", [0.55, 0.43, 0.27]);
$text((string) $receipt["customer"], 64, 606, 13, "F2");
$text(
    (string) ($receipt["customer_phone"] ?: "Customer account"),
    64,
    588,
    9,
    "F1",
    [0.4, 0.45, 0.41],
);
$text("BOOKING REFERENCE", 362, 626, 8, "F2", [0.55, 0.43, 0.27]);
$text(display_public_id("BKG", $receipt["booking_id"]), 362, 606, 13, "F2");
$text("Guests: " . (int) $receipt["guests"], 362, 588, 9, "F1", [
    0.4,
    0.45,
    0.41,
]);

$rect(48, 432, 516, 122, [0.96, 0.94, 0.88], [0.86, 0.83, 0.76]);
$text("YOUR STAY", 64, 534, 8, "F2", [0.55, 0.43, 0.27]);
$text((string) $receipt["homestay"], 64, 512, 15, "F2");
$text((string) $receipt["address"], 64, 495, 9, "F1", [0.4, 0.45, 0.41]);
$rule(64, 482, 548, 482);
$text("CHECK IN", 64, 464, 8, "F2", [0.55, 0.43, 0.27]);
$text(
    date("j M Y", strtotime($receipt["check_in"])) .
        " · " .
        date("g:i A", strtotime($receipt["check_in_time"])),
    64,
    447,
    10,
    "F2",
);
$text("CHECK OUT", 322, 464, 8, "F2", [0.55, 0.43, 0.27]);
$text(
    date("j M Y", strtotime($receipt["check_out"])) .
        " · " .
        date("g:i A", strtotime($receipt["check_out_time"])),
    322,
    447,
    10,
    "F2",
);

$rect(48, 342, 516, 78, [1.0, 0.99, 0.96], [0.86, 0.83, 0.76]);
$text("PAYMENT DETAILS", 64, 400, 8, "F2", [0.55, 0.43, 0.27]);
$text("Method", 64, 381, 8, "F1", [0.4, 0.45, 0.41]);
$text((string) $receipt["payment_method"], 64, 363, 10, "F2");
$text("REFERENCE", 252, 381, 8, "F1", [0.4, 0.45, 0.41]);
$text(
    (string) ($receipt["reference_no"] ?: "Not supplied"),
    252,
    363,
    10,
    "F2",
);
$text("PAID ON", 425, 381, 8, "F1", [0.4, 0.45, 0.41]);
$text(
    date("j M Y", strtotime($receipt["paid_at"] ?: $receipt["created_at"])),
    425,
    363,
    10,
    "F2",
);

// Itemized totals make the amount paid easy to check.
$rect(48, 145, 516, 180, [0.96, 0.94, 0.88], [0.86, 0.83, 0.76]);
$text("PAYMENT SUMMARY", 64, 304, 9, "F2", [0.55, 0.43, 0.27]);
$text("Accommodation", 64, 280, 10);
$rightText("RM " . $number((float) $receipt["room_total"]), 548, 280, 10, "F1");
if ((float) $receipt["rule_discount"] > 0) {
    $text("Pricing savings", 64, 260, 10, "F1", [0.4, 0.45, 0.41]);
    $rightText(
        "− RM " . $number((float) $receipt["rule_discount"]),
        548,
        260,
        10,
        "F1",
        [0.16, 0.38, 0.27],
    );
}
if ((float) $receipt["promo_discount"] > 0) {
    $text("Promotion savings", 64, 241, 10, "F1", [0.4, 0.45, 0.41]);
    $rightText(
        "− RM " . $number((float) $receipt["promo_discount"]),
        548,
        241,
        10,
        "F1",
        [0.16, 0.38, 0.27],
    );
}
$rule(64, 226, 548, 226);
$text("Booking total", 64, 208, 10, "F2");
$rightText(
    "RM " . $number((float) $receipt["total_price"]),
    548,
    208,
    10,
    "F2",
);
$text("Amount paid in this transaction", 64, 188, 10, "F1", [0.4, 0.45, 0.41]);
$rightText(
    "RM " . number_format((float) $receipt["amount"], 2),
    548,
    188,
    10,
    "F2",
);
$text("Payment status", 64, 165, 9, "F1", [0.4, 0.45, 0.41]);
$rightText((string) $receipt["status"], 548, 165, 9, "F2", [0.16, 0.38, 0.27]);
if ((float) $receipt["refund_amount"] > 0) {
    $text(
        "Refund recorded: RM " .
            number_format((float) $receipt["refund_amount"], 2) .
            " · " .
            ($receipt["refunded_at"]
                ? date("j M Y", strtotime($receipt["refunded_at"]))
                : "date not recorded"),
        64,
        126,
        9,
        "F2",
        [0.55, 0.35, 0.27],
    );
    $text(
        "Reason: " . (string) ($receipt["refund_reason"] ?: "Not recorded"),
        64,
        111,
        8,
        "F1",
        [0.4, 0.45, 0.41],
    );
}
$rule(48, 88, 564, 88, [0.82, 0.79, 0.72]);
$text("Thank you for choosing StayEase.", 48, 68, 10, "F2", [0.11, 0.21, 0.17]);
$rightText("StayEase payment record · no money transferred", 564, 68, 8, "F1", [
    0.45,
    0.48,
    0.44,
]);

$objects = [
    "<< /Type /Catalog /Pages 2 0 R >>",
    "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
    "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>",
    "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
    "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>",
    "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream",
];
$pdf = "%PDF-1.4\n";
$offsets = [0];
foreach ($objects as $index => $object) {
    $offsets[] = strlen($pdf);
    $pdf .= $index + 1 . " 0 obj\n" . $object . "\nendobj\n";
}
$xrefOffset = strlen($pdf);
$pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
for ($i = 1; $i < count($offsets); $i++) {
    $pdf .= sprintf("%010d 00000 n ", $offsets[$i]) . "\n";
}
$pdf .=
    "trailer\n<< /Size " .
    (count($objects) + 1) .
    " /Root 1 0 R >>\nstartxref\n" .
    $xrefOffset .
    "\n%%EOF";
header("Content-Type: application/pdf");
header(
    'Content-Disposition: attachment; filename="StayEase-receipt-' .
        display_public_id("PAY", $paymentId) .
        '.pdf"',
);
header("Content-Length: " . strlen($pdf));
echo $pdf;
exit();
