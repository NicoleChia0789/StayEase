<?php
/*
 * Project: StayEase
 * Module: 02 - Homestay Management
 * Assigned Student: Chia Koh Suan
 * File: ai-description-service.php
 * Purpose: Prepare uploaded photos and request a Gemini description.
 * 中文说明：整理房源照片并调用 Gemini 生成可编辑的描述建议。
 */


// 负责把房源资料和照片送到 Gemini。 / Sends homestay details and photos to Gemini.
declare(strict_types=1);

/**
 * 缩小并检查房源照片，整理成 Gemini 可读取的资料。
 * Resize a validated homestay photo for Gemini.
 * Input: one uploaded-photo array / 输入：一张上传照片的资料数组。
 * Output: Gemini inline image data / 输出：Gemini 使用的图片资料数组。
 */
function stayease_resize_photo(array $file): array
{
    if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException("A photo could not be uploaded.");
    }
    if (
        (int) ($file["size"] ?? 0) < 1 ||
        (int) $file["size"] > 5 * 1024 * 1024
    ) {
        throw new RuntimeException("Each photo must be 5 MB or smaller.");
    }
    $tmp = (string) ($file["tmp_name"] ?? "");
    $stagedDirectory =
        sys_get_temp_dir() .
        DIRECTORY_SEPARATOR .
        "stayease-ai-pending" .
        DIRECTORY_SEPARATOR .
        hash("sha256", session_id());
    $stagedRoot = realpath($stagedDirectory);
    $stagedPath = $tmp ? realpath($tmp) : false;
    $trustedStagedFile =
        $stagedRoot &&
        $stagedPath &&
        str_starts_with(
            $stagedPath,
            rtrim($stagedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
        ) &&
        is_file($stagedPath);
    if (! $tmp || (! is_uploaded_file($tmp) && ! $trustedStagedFile)) {
        throw new RuntimeException("The uploaded photo could not be verified.");
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $allowed = ["image/jpeg", "image/png", "image/webp"];
    if (! in_array($mime, $allowed, true)) {
        throw new RuntimeException("Use JPG, PNG or WebP photos only.");
    }
    $info = @getimagesize($tmp);
    if (
        ! $info ||
        $info[0] < 1 ||
        $info[1] < 1 ||
        $info[0] > 12000 ||
        $info[1] > 12000
    ) {
        throw new RuntimeException(
            "One photo is damaged or has unsupported dimensions.",
        );
    }
    $bytes = file_get_contents($tmp);
    if ($bytes === false) {
        throw new RuntimeException("A photo could not be read by the server.");
    }
    if (
        ! function_exists("imagecreatefromstring") ||
        ! function_exists("imagecopyresampled")
    ) {
        return [
            "inline_data" => [
                "mime_type" => $mime,
                "data" => base64_encode($bytes),
            ],
        ];
    }
    $source = @imagecreatefromstring($bytes);
    if (! $source) {
        throw new RuntimeException("One photo could not be decoded.");
    }
    $scale = min(1, 1280 / max($info[0], $info[1]));
    $width = max(1, (int) round($info[0] * $scale));
    $height = max(1, (int) round($info[1] * $scale));
    $resized = imagecreatetruecolor($width, $height);
    $white = imagecolorallocate($resized, 255, 255, 255);
    imagefill($resized, 0, 0, $white);
    imagecopyresampled(
        $resized,
        $source,
        0,
        0,
        0,
        0,
        $width,
        $height,
        $info[0],
        $info[1],
    );
    ob_start();
    $written = imagejpeg($resized, null, 82);
    $jpeg = ob_get_clean();
    imagedestroy($source);
    imagedestroy($resized);
    if (! $written || ! $jpeg) {
        throw new RuntimeException("A photo could not be resized.");
    }
    return [
        "inline_data" => [
            "mime_type" => "image/jpeg",
            "data" => base64_encode($jpeg),
        ],
    ];
}

/**
 * 根据房源资料和照片生成可编辑的描述草稿与设施建议，不直接修改房源记录。
 * Generate an editable description draft and visible-property suggestions.
 * Input: property, photo files, facilities, notes and tone / 输入：房源、照片、设施、备注和语气。
 * Output: description and suggestions, or an error / 输出：描述与建议，或错误资料。
 */
function generate_homestay_description(
    array $home,
    array $photoFiles,
    string $facilitiesText,
    string $notes,
    string $tone = "Friendly",
): array {
    $apiKey = app_setting("GEMINI_API_KEY");
    if ($apiKey === "") {
        throw new RuntimeException(
            "Gemini is not configured. Add the Gemini API key in the server settings, then try again.",
        );
    }
    $names = $photoFiles["name"] ?? [];
    $tmpNames = $photoFiles["tmp_name"] ?? [];
    $errors = $photoFiles["error"] ?? [];
    $sizes = $photoFiles["size"] ?? [];
    if (! is_array($names) || count($names) < 1 || count($names) > 5) {
        throw new RuntimeException("Select 1 to 5 homestay photos.");
    }
    $total = 0;
    $images = [];
    foreach (array_keys($names) as $index) {
        $total += (int) ($sizes[$index] ?? 0);
        $images[] = stayease_resize_photo([
            "name" => $names[$index] ?? "",
            "tmp_name" => $tmpNames[$index] ?? "",
            "error" => $errors[$index] ?? UPLOAD_ERR_NO_FILE,
            "size" => $sizes[$index] ?? 0,
        ]);
    }
    if ($total > 25 * 1024 * 1024) {
        throw new RuntimeException(
            "The selected photos must total 25 MB or less.",
        );
    }
    $facilities = array_values(
        array_unique(
            array_filter(
                array_map(
                    static fn($item) => trim(strip_tags((string) $item)),
                    array_slice(
                        preg_split('/[,;\r\n]+/', $facilitiesText) ?: [],
                        0,
                        20,
                    ),
                ),
            ),
        ),
    );
    $notes = trim(
        function_exists("mb_substr")
            ? mb_substr(strip_tags($notes), 0, 600)
            : substr(strip_tags($notes), 0, 600),
    );
    if (! in_array($tone, ["Friendly", "Professional", "Relaxed"], true)) {
        $tone = "Friendly";
    }
    $facts = [];
    foreach (
        ["name" => "Property name", "city" => "City / area", "state" => "State"] as $key => $label
    ) {
        if (trim((string) ($home[$key] ?? "")) !== "") {
            $facts[] = $label . ": " . trim((string) $home[$key]);
        }
    }
    foreach (
        [
            "bedrooms" => "Bedrooms",
            "bathrooms" => "Bathrooms",
            "capacity" => "Guest capacity",
        ] as $key => $label
    ) {
        $value = trim((string) ($home[$key] ?? ""));
        if ($value !== "" && (float) $value > 0) {
            $facts[] =
                "Staff-provided " .
                $label .
                ": " .
                (float) $value .
                " (authoritative; do not contradict it)";
        }
    }
    if ($facilities) {
        $facts[] =
            "Facilities already verified by staff: " .
            implode(", ", $facilities);
    }
    if ($notes !== "") {
        $facts[] = "Additional context supplied by staff: " . $notes;
    }
    $prompt =
        "Review the homestay photos and return a JSON object with exactly these keys: description (string, 80–140 words), bedrooms (integer or null), bathrooms (number or null), guest_capacity (integer or null), facility_suggestions (array of short strings), observations (short string). Write the description in {$tone} English. Describe only details clearly visible in the photos and supplied facts. Never invent a location, view, amenity, service, room count, or guest capacity. Only suggest bedroom/bathroom/capacity counts when there is strong visual evidence; otherwise use null. Guest capacity is usually not reliably knowable from photos, so use null unless clear evidence exists. Suggest facilities only when clearly visible and label all detections as suggestions. Staff-provided counts and verified facilities below are authoritative and must not be contradicted. Do not include claims that cannot be verified. No markdown or text outside the JSON object.\n\nSupplied property facts:\n" .
        ($facts
            ? implode("\n", $facts)
            : "No name, location, counts, or verified facilities supplied yet.");
    $parts = [["text" => $prompt], ...$images];
    $model = app_setting("GEMINI_MODEL", "gemini-3.5-flash-lite");
    if (! preg_match('/^[A-Za-z0-9._-]{2,80}$/', $model)) {
        $model = "gemini-3.5-flash-lite";
    }
    if ($model === "gemini-2.5-flash") {
        $model = "gemini-3.5-flash-lite";
    }
    $url =
        "https://generativelanguage.googleapis.com/v1beta/models/" .
        rawurlencode($model) .
        ":generateContent";
    $payload = json_encode(
        [
            "contents" => [["parts" => $parts]],
            "generationConfig" => [
                "temperature" => 0.35,
                "maxOutputTokens" => 900,
                "responseMimeType" => "application/json",
            ],
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
    );
    if ($payload === false) {
        throw new RuntimeException("The AI request could not be prepared.");
    }
    // 短暂服务器故障时自动重试一次，避免用户重新填写资料。
    // Retry once after a temporary server failure so the user keeps their form.
    $sendRequest = static function () use ($url, $payload, $apiKey): array {
        $response = false;
        $status = 0;
        $transportError = "";

        if (function_exists("curl_init")) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 75,
                CURLOPT_HTTPHEADER => [
                    "Content-Type: application/json",
                    "x-goog-api-key: " . $apiKey,
                ],
                CURLOPT_POSTFIELDS => $payload,
            ]);
            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($response === false) {
                $transportError = curl_error($ch);
            }
            curl_close($ch);
        } elseif (ini_get("allow_url_fopen")) {
            $ssl = ["verify_peer" => true, "verify_peer_name" => true];
            $ca = ini_get("openssl.cafile");
            if ($ca && is_file($ca)) {
                $ssl["cafile"] = $ca;
            }
            $context = stream_context_create([
                "http" => [
                    "method" => "POST",
                    "header" => "Content-Type: application/json\r\nx-goog-api-key: {$apiKey}\r\n",
                    "content" => $payload,
                    "timeout" => 75,
                    "ignore_errors" => true,
                ],
                "ssl" => $ssl,
            ]);
            $response = @file_get_contents($url, false, $context);
            foreach ($http_response_header ?? [] as $header) {
                if (preg_match("/^HTTP\/\S+\s+(\d{3})/", $header, $match)) {
                    $status = (int) $match[1];
                }
            }
            if ($response === false) {
                $transportError = "PHP HTTPS stream could not connect";
            }
        } else {
            throw new RuntimeException(
                "PHP is missing HTTPS request support. Enable cURL or allow_url_fopen, then restart Apache.",
            );
        }

        return [$response, $status, $transportError];
    };

    for ($attempt = 0; $attempt < 2; $attempt++) {
        [$response, $status, $transportError] = $sendRequest();
        $temporaryFailure = in_array($status, [500, 502, 503, 504], true);
        if ($attempt === 0 && $temporaryFailure) {
            usleep(700000);
            continue;
        }
        break;
    }
    if ($response === false || $status < 200 || $status >= 300) {
        error_log(
            "[StayEase Gemini] HTTP " .
                ($status ?: "transport error") .
                "; " .
                preg_replace(
                    "/[^A-Za-z0-9 .:_-]/",
                    "",
                    substr($transportError, 0, 180),
                ),
        );
        $message = match ($status) {
            401,
            403
                => "Gemini rejected the API key or this project is not allowed to use the selected model. Check the key and model access in server settings.",
            404
                => "The configured Gemini model is unavailable to this API key. The default is now gemini-3.5-flash-lite; check whether GEMINI_MODEL overrides it in the server environment.",
            429
                => "Gemini quota or rate limit reached. Check the project quota and try again later.",
            500,
            502,
            503,
            504
                => "Gemini is temporarily unavailable. Your form is still here; retry in a moment.",
            default => $status === 0
                ? "The server could not connect securely to Gemini. Check PHP HTTPS/certificate settings and try again."
                : "Gemini returned an error (HTTP " .
                    $status .
                    "). Check the server log for details.",
        };
        throw new RuntimeException($message);
    }
    $decoded = json_decode((string) $response, true);
    $text = "";
    foreach ($decoded["candidates"][0]["content"]["parts"] ?? [] as $part) {
        if (isset($part["text"])) {
            $text .= $part["text"];
        }
    }
    $result = json_decode(trim($text), true);
    if (
        ! is_array($result) ||
        trim((string) ($result["description"] ?? "")) === ""
    ) {
        error_log(
            "[StayEase Gemini] Successful HTTP response did not contain the expected JSON description.",
        );
        throw new RuntimeException(
            "Gemini replied, but the result was incomplete. Your photos and form are kept; retry or enter the description manually.",
        );
    }
    $description = trim((string) $result["description"]);
    if (
        (function_exists("mb_strlen")
            ? mb_strlen($description)
            : strlen($description)) > 5000
    ) {
        throw new RuntimeException(
            "Gemini returned an oversized description. Try again or edit it manually.",
        );
    }
    // 检查 AI 回传的数字是否在允许范围内。 / Keep only numeric suggestions in the allowed range.
    $count = static function ($value, $minimum, $maximum) {
        if ($value === null || $value === "" || ! is_numeric($value)) {
            return null;
        }
        $number = (float) $value;
        return $number >= $minimum && $number <= $maximum ? $number : null;
    };
    return [
        "description" => $description,
        "bedrooms" => $count($result["bedrooms"] ?? null, 0, 255),
        "bathrooms" => $count($result["bathrooms"] ?? null, 0, 255),
        "capacity" => $count($result["guest_capacity"] ?? null, 1, 255),
        "facilities" => array_slice(
            array_values(
                array_unique(
                    array_filter(
                        array_map(
                            static fn($v) => trim(strip_tags((string) $v)),
                            (array) ($result["facility_suggestions"] ?? []),
                        ),
                    ),
                ),
            ),
            0,
            12,
        ),
        "observations" => trim(
            strip_tags((string) ($result["observations"] ?? "")),
        ),
    ];
}
