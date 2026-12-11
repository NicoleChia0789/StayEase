<?php
/*
 * Project: StayEase
 * Module: 02 - Homestay Management
 * Assigned Student: Chia Koh Suan
 * File: functions.php
 * Purpose: Validate, stage, store and retrieve homestay photos.
 * 中文说明：验证、暂存、保存和读取房源照片。
 */
// 输入：PHP 多档上传资料。输出：通过格式、大小和数量检查的照片清单，或抛出错误。
// Input: PHP multiple-file upload data. Output: validated photo list, or an exception.
function homestay_photo_uploads(array $files): array {
    $photos = [];
    if (! isset($files['name']) || ! is_array($files['name']))
        return $photos;
    $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $totalBytes = 0;
    foreach ($files['name'] as $i => $name) {
        $error = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE)
            continue;
        if ($error !== UPLOAD_ERR_OK)
            throw new RuntimeException('A photo upload did not complete.');
        $tmp = $files['tmp_name'][$i] ?? '';
        $size = (int) ($files['size'][$i] ?? 0);
        if (! $tmp || $size < 1 || $size > 5 * 1024 * 1024)
            throw new RuntimeException('Each homestay photo must be 5 MB or smaller.');
        $totalBytes += $size;
        if ($totalBytes > 25 * 1024 * 1024)
            throw new RuntimeException('The selected photos must total 25 MB or less.');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp);
        if (! isset($mimeMap[$mime]) || ! @getimagesize($tmp))
            throw new RuntimeException('Use valid JPG, PNG or WebP homestay photos.');
        $photos[] = ['tmp' => $tmp, 'extension' => $mimeMap[$mime], 'name' => basename((string) $name)];
    }
    if (count($photos) > 5)
        throw new RuntimeException('Upload no more than 5 homestay photos.');
    return $photos;
}

/**
 * 暂存 AI 表单照片，让页面跳转后仍可继续使用。
 * Stage AI photos so they remain available after returning to the editor.
 * Input: uploaded files and homestay ID / 输入：上传照片和房源编号。
 * Output: temporary-file details or an error / 输出：暂存档案资料或错误资料。
 */
function stage_homestay_ai_photos(array $files, int $homestayId): array {
    $photos = homestay_photo_uploads($files);
    if (! $photos)
        return $_SESSION['homestay_pending_photos'][$homestayId] ?? [];
    $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stayease-ai-pending' . DIRECTORY_SEPARATOR . hash('sha256', session_id());
    if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory))
        throw new RuntimeException('Could not keep the uploaded photos for this draft.');
    foreach ($_SESSION['homestay_pending_photos'][$homestayId] ?? [] as $previous)
        if (! empty($previous['tmp']) && is_file($previous['tmp']))
        @unlink($previous['tmp']);
    $staged = [];
    foreach ($photos as $photo) {
        $target = $directory . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12)) . '.' . $photo['extension'];
        if (! copy($photo['tmp'], $target)) {
            foreach ($staged as $item)
                @unlink($item['tmp']);
            throw new RuntimeException('Could not keep the uploaded photos for this draft.');
        }$staged[] = ['tmp' => $target, 'extension' => $photo['extension'], 'name' => $photo['name']];}
    $_SESSION['homestay_pending_photos'][$homestayId] = $staged;
    return $staged;
}

// 功能：把通过检查的照片保存到房源记录。输入：数据库、房源编号和照片清单。输出：无。
// Purpose: Save validated photos for a listing. Input: database, listing ID and photo list. Output: none.
function store_homestay_photo_uploads(PDO $pdo, int $homestayId, array $photos): void {
    if (! $photos)
        return;
    $directory = dirname(__DIR__, 2) . '/uploads/homestays/' . $homestayId;
    if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory))
        throw new RuntimeException('Could not create the homestay photo folder.');
    $saved = [];
    try {
        foreach ($photos as $photo) {
            $file = 'photo-' . bin2hex(random_bytes(8)) . '.' . $photo['extension'];
            $absolute = $directory . '/' . $file;
            $source = (string) $photo['tmp'];
            if (is_uploaded_file($source))
                $stored = move_uploaded_file($source, $absolute);
            else {
                $sourceReal = realpath($source);
                $stagingRoot = realpath(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stayease-ai-pending' . DIRECTORY_SEPARATOR . hash('sha256', session_id()));
                $normalizedSource = $sourceReal ? strtolower(str_replace('\\', '/', $sourceReal)) : '';
                $normalizedRoot = $stagingRoot ? strtolower(rtrim(str_replace('\\', '/', $stagingRoot), '/') . '/') : '';
                if (! $sourceReal || ! is_file($sourceReal))
                    throw new RuntimeException('A staged homestay photo is missing. Please upload the photo again.');
                if (! $stagingRoot || $normalizedRoot === '' || ! str_starts_with($normalizedSource, $normalizedRoot))
                    throw new RuntimeException('The staged homestay photo failed its security path check. Please upload it again.');
                $stored = @copy($sourceReal, $absolute);
                if (! $stored)
                    throw new RuntimeException('The server cannot write photos to uploads/homestays. Check folder permissions.');
            }
            if (! $stored)
                throw new RuntimeException('The server could not move the uploaded homestay photo into place. Check folder permissions.');
            $saved[] = ['absolute' => $absolute, 'relative' => 'uploads/homestays/' . $homestayId . '/' . $file];
        }
        if (db_driver($pdo) === 'pgsql') {
            $q = $pdo->prepare('SELECT COUNT(*),COALESCE(MAX(sort_order),-1)+1,CASE WHEN COALESCE(BOOL_OR(is_cover),FALSE) THEN 1 ELSE 0 END FROM homestay_images WHERE homestay_id=?');
        } else {
            $q = $pdo->prepare('SELECT COUNT(*),COALESCE(MAX(sort_order),-1)+1,COALESCE(MAX(is_cover),0) FROM homestay_images WHERE homestay_id=?');
        }
        $q->execute([$homestayId]);
        [$existingCount,$nextOrder,$hasCover] = $q->fetch(PDO::FETCH_NUM);
        $q = $pdo->prepare('INSERT INTO homestay_images(homestay_id,image_path,is_cover,sort_order) VALUES(?,?,?,?)');
        foreach ($saved as $index => $photo) {
            $isCover = (int) $existingCount === 0 && ! (bool) $hasCover && $index === 0;
            // Bind the cover flag as a boolean so PDO does not send false as an empty string.
            $q->bindValue(1, $homestayId, PDO::PARAM_INT);
            $q->bindValue(2, $photo['relative'], PDO::PARAM_STR);
            $q->bindValue(3, $isCover, PDO::PARAM_BOOL);
            $q->bindValue(4, (int) $nextOrder + $index, PDO::PARAM_INT);
            $q->execute();
        }
    } catch (Throwable $e) {
        foreach ($saved as $photo)
            if (is_file($photo['absolute']))
            @unlink($photo['absolute']);
        throw $e;}
}

/**
 * Copy saved local or public listing photos into a private AI staging folder.
 * 复制已保存的本地或公开房源照片到 AI 临时文件夹。
 * Copy saved local or public listing photos into a temporary AI folder.
 * Input: database and homestay ID / 输入：数据库连线和房源编号。
 * Output: PHP upload-style photo array / 输出：符合 PHP 上传格式的照片数组。
 */
function saved_homestay_ai_photos(PDO $pdo, int $homestayId): array {
    if ($homestayId < 1)
        return ['name' => [], 'tmp_name' => [], 'error' => [], 'size' => []];
    $q = $pdo->prepare('SELECT image_path FROM homestay_images WHERE homestay_id=? ORDER BY is_cover DESC,sort_order,image_id LIMIT 5');
    $q->execute([$homestayId]);
    $paths = $q->fetchAll(PDO::FETCH_COLUMN);
    $projectRoot = realpath(dirname(__DIR__, 2));
    $targetDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stayease-ai-pending' . DIRECTORY_SEPARATOR . hash('sha256', session_id());
    if (! is_dir($targetDirectory) && ! mkdir($targetDirectory, 0700, true) && ! is_dir($targetDirectory))
        throw new RuntimeException('Could not prepare saved photos for AI generation.');
    $files = ['name' => [], 'tmp_name' => [], 'error' => [], 'size' => []];
    $mimeExtensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($paths as $imagePath) {
        $imagePath = (string) $imagePath;
        $displayName = basename($imagePath);
        // Remote images are downloaded only from public HTTPS hosts. / 远程图片只从公开 HTTPS 主机下载。
        if (preg_match('~^https://~i', $imagePath)) {
            $parts = parse_url($imagePath);
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (! $host || isset($parts['user']) || isset($parts['pass']))
                continue;
            $ips = gethostbynamel($host) ?: [];
            if (! $ips)
                continue;
            $publicHost = true;
            foreach ($ips as $ip)
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                $publicHost = false;
                break;}
            if (! $publicHost)
                continue;
            $context = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 12, 'follow_location' => 0, 'ignore_errors' => true, 'header' => "User-Agent: StayEase image preview\r\nAccept: image/jpeg,image/png,image/webp\r\n"], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
            $content = @file_get_contents($imagePath, false, $context, 0, 5 * 1024 * 1024 + 1);
            if ($content === false || strlen($content) > 5 * 1024 * 1024)
                continue;
            $status = (string) ($http_response_header[0] ?? '');
            if (! preg_match('~\s200\s~', $status))
                continue;
            $tmp = tempnam($targetDirectory, 'saved-');
            if ($tmp === false)
                continue;
            if (file_put_contents($tmp, $content) !== strlen($content)) {
                @unlink($tmp);
                continue;}
            $real = $tmp;
        } else {
            $isAbsolutePath = preg_match('~^(?:[A-Za-z]:[\\\\/]|\\\\\\\\)~', $imagePath) || (DIRECTORY_SEPARATOR === '/' && str_starts_with($imagePath, '/'));
            $candidate = $isAbsolutePath ? $imagePath : dirname(__DIR__, 2) . '/' . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $imagePath), DIRECTORY_SEPARATOR);
            $real = realpath($candidate);
            if (! $projectRoot || ! $real || ! is_file($real) || ! str_starts_with(strtolower($real), strtolower(rtrim($projectRoot, '\\/') . DIRECTORY_SEPARATOR)))
                continue;
            $tmp = $targetDirectory . DIRECTORY_SEPARATOR . 'saved-' . bin2hex(random_bytes(10));
            if (! copy($real, $tmp))
                continue;
        }
        $mime = $finfo->file($tmp);
        $size = filesize($tmp) ?: 0;
        if (! isset($mimeExtensions[$mime]) || $size < 1 || $size > 5 * 1024 * 1024 || ! @getimagesize($tmp)) {
            @unlink($tmp);
            continue;}
        $extension = $mimeExtensions[$mime];
        $namedTmp = $tmp . '.' . $extension;
        if (! rename($tmp, $namedTmp)) {
            @unlink($tmp);
            continue;}
        $files['name'][] = $displayName ?: 'saved-photo.' . $extension;
        $files['tmp_name'][] = $namedTmp;
        $files['error'][] = UPLOAD_ERR_OK;
        $files['size'][] = $size;
    }
    return $files;
}

/**
 * 处理各个模块共用的表单动作，并在需要时更新数据库。
 * Handle shared form actions and update the database when needed.
 * Input: action name and optional database connection / 输入：动作名称和可选数据库连线。
 * Output: none; redirects or displays the action result / 输出：无；会跳转或显示处理结果。
 */
