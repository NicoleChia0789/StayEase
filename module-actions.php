<?php

// 表单送出后在这里检查资料并更新数据库。 / Validate submitted forms and save changes to MySQL.
// 本档案按功能处理 POST 表单，不负责显示页面。
// This file handles POST actions; it does not build the page layout.
/**
 * 检查房源照片上传的格式、数量和大小。
 * Check the format, count and size of uploaded homestay photos.
 * Input: PHP upload array / 输入：PHP 上传档案数组。
 * Output: validated photo list or an error / 输出：有效照片清单或错误资料。
 */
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
    $directory = __DIR__ . '/uploads/homestays/' . $homestayId;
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
        $q = $pdo->prepare('SELECT COUNT(*),COALESCE(MAX(sort_order),-1)+1,COALESCE(MAX(is_cover),0) FROM homestay_images WHERE homestay_id=?');
        $q->execute([$homestayId]);
        [$existingCount,$nextOrder,$hasCover] = $q->fetch(PDO::FETCH_NUM);
        $q = $pdo->prepare('INSERT INTO homestay_images(homestay_id,image_path,is_cover,sort_order) VALUES(?,?,?,?)');
        foreach ($saved as $index => $photo)
            $q->execute([$homestayId, $photo['relative'], ((int) $existingCount === 0 && ! $hasCover && $index === 0) ? 1 : 0, (int) $nextOrder + $index]);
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
    $projectRoot = realpath(__DIR__);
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
            $candidate = $isAbsolutePath ? $imagePath : __DIR__ . '/' . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $imagePath), DIRECTORY_SEPARATOR);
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
function handle_module_action(string $action, ?PDO $pdo): void {
    $actions = ['save_homestay', 'add_facility', 'remove_staged_photo', 'remove_homestay_photo', 'set_homestay_status', 'delete_homestay', 'generate_ai_description', 'save_description', 'save_promotion', 'set_promotion_status', 'delete_promotion', 'save_pricing_rule', 'set_pricing_rule_status', 'delete_pricing_rule', 'create_booking', 'change_booking_status', 'cancel_booking', 'staff_cancel_booking', 'record_offline_payment', 'reject_payment', 'decide_cancel_request', 'decide_refund_request', 'record_approved_refund', 'close_refund_request', 'create_block', 'update_block', 'remove_block', 'submit_payment', 'cancel_payment', 'save_review', 'delete_review', 'moderate_review', 'reply_review', 'save_profile', 'change_password', 'deactivate_account'];
    if (! in_array($action, $actions, true))
        return;
    if (! current_user()) {
        flash('Sign in to continue.', 'error');
        go('?page=login');
    }
    $staffActions = ['save_homestay', 'add_facility', 'remove_staged_photo', 'remove_homestay_photo', 'set_homestay_status', 'delete_homestay', 'generate_ai_description', 'save_description', 'save_promotion', 'set_promotion_status', 'delete_promotion', 'save_pricing_rule', 'set_pricing_rule_status', 'delete_pricing_rule', 'change_booking_status', 'staff_cancel_booking', 'record_offline_payment', 'reject_payment', 'decide_cancel_request', 'decide_refund_request', 'record_approved_refund', 'close_refund_request', 'create_block', 'update_block', 'remove_block', 'moderate_review', 'reply_review'];
    if (in_array($action, $staffActions, true) && current_user()['role'] !== 'Staff') {
        http_response_code(403);
        exit('Staff access only.');
    }
    if (in_array($action, ['save_review', 'delete_review'], true) && current_user()['role'] !== 'User') {
        http_response_code(403);
        exit('Customer access only.');
    }
    if (! $pdo) {
        // AI 草稿与图片处理：生成失败时保留已输入资料。
        // AI drafts and photo handling: keep entered data if generation fails.
        if ($action === 'generate_ai_description' && ($_POST['ai_return_page'] ?? '') === 'homestay-form') {
            $inlineId = (int) ($_POST['homestay_id'] ?? 0);
            $_SESSION['homestay_form_values'][$inlineId] = array_intersect_key($_POST, array_flip(['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'extra_notes', 'tone']));
            $_SESSION['ai_description_errors'][$inlineId] = 'The database is unavailable, so Gemini cannot read the selected facilities right now. Your form details are kept; try again when the database is connected.';
            try {
                stage_homestay_ai_photos($_FILES['photos'] ?? [], $inlineId);} catch (Throwable $e) {
                }
            go('?page=homestay-form' . ($inlineId ? '&id=' . $inlineId : '') . '#description-editor');
        }
        flash('This action needs an active StayEase database connection.', 'error');
        go('?page=home');
    }
    try {
        if ($action === 'remove_staged_photo') {
            $id = (int) ($_POST['homestay_id'] ?? 0);
            $index = (int) ($_POST['remove_staged_index'] ?? -1);
            $_SESSION['homestay_form_values'][$id] = array_intersect_key($_POST, array_flip(['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'tone']));
            try {
                stage_homestay_ai_photos($_FILES['photos'] ?? [], $id);} catch (Throwable $e) {
                }
            $pending = $_SESSION['homestay_pending_photos'][$id] ?? [];
            if (isset($pending[$index])) {
                @unlink($pending[$index]['tmp']);
                unset($pending[$index]);
                $_SESSION['homestay_pending_photos'][$id] = array_values($pending);}
            flash('Photo removed from this form.');
            go('?page=homestay-form' . ($id ? '&id=' . $id : '') . '#description-editor');
        }
        if ($action === 'remove_homestay_photo') {
            $id = (int) ($_POST['homestay_id'] ?? 0);
            $imageId = (int) ($_POST['remove_homestay_photo_id'] ?? 0);
            $_SESSION['homestay_form_values'][$id] = array_intersect_key($_POST, array_flip(['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'tone']));
            try {
                stage_homestay_ai_photos($_FILES['photos'] ?? [], $id);} catch (Throwable $e) {
                }
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT image_path FROM homestay_images WHERE image_id=? AND homestay_id=? FOR UPDATE');
            $q->execute([$imageId, $id]);
            $relative = $q->fetchColumn();
            if (! $relative) {
                $pdo->rollBack();
                flash('That property photo was already removed.', 'error');
                go('?page=homestay-form&id=' . $id . '#description-editor');}
            $pdo->prepare('DELETE FROM homestay_images WHERE image_id=? AND homestay_id=?')->execute([$imageId, $id]);
            $q = $pdo->prepare('SELECT COUNT(*) FROM homestay_images WHERE homestay_id=? AND is_cover=1');
            $q->execute([$id]);
            if ((int) $q->fetchColumn() === 0) {
                $q = $pdo->prepare('SELECT image_id FROM homestay_images WHERE homestay_id=? ORDER BY sort_order,image_id LIMIT 1');
                $q->execute([$id]);
                if ($nextCover = $q->fetchColumn())
                    $pdo->prepare('UPDATE homestay_images SET is_cover=1 WHERE image_id=?')->execute([$nextCover]);}
            $pdo->commit();
            $path = (string) $relative;
            if (str_starts_with($path, 'uploads/homestays/' . $id . '/')) {
                $file = __DIR__ . '/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
                if (is_file($file))
                    @unlink($file);}
            flash('Property photo removed.');
            go('?page=homestay-form&id=' . $id . '#description-editor');
        }
        if ($action === 'add_facility') {
            $id = (int) ($_POST['homestay_id'] ?? 0);
            $label = trim((string) ($_POST['new_facility'] ?? ''));
            $formFields = ['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'tone'];
            $_SESSION['homestay_form_values'][$id] = array_intersect_key($_POST, array_flip($formFields));
            try {
                stage_homestay_ai_photos($_FILES['photos'] ?? [], $id);} catch (Throwable $e) {
                }
            $tag = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '_', $label), '_'));
            if ($tag === '' || strlen($tag) > 30) {
                flash('Enter a facility name up to 30 characters. Your form entries are kept.', 'error');
                go('?page=homestay-form' . ($id ? '&id=' . $id : '') . '#property-details');}
            $pdo->prepare('INSERT INTO tags(tag_name,is_custom) VALUES(?,1) ON DUPLICATE KEY UPDATE is_custom=1')->execute([$tag]);
            $q = $pdo->prepare('SELECT tag_id FROM tags WHERE tag_name=?');
            $q->execute([$tag]);
            $tagId = (int) $q->fetchColumn();
            $values = $_SESSION['homestay_form_values'][$id];
            $values['tags'] = array_values(array_unique(array_merge(array_map('intval', (array) ($values['tags'] ?? [])), [$tagId])));
            $_SESSION['homestay_form_values'][$id] = $values;
            flash('Facility added and selected. It is now available in homestay filters.');
            go('?page=homestay-form' . ($id ? '&id=' . $id : '') . '#property-details');
        }
        // 顾客账号：更新个人资料、密码或停用账号。
        // Customer account actions: update profile, password or account status.
        if ($action === 'save_profile') {
            $name = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $phone = normalize_malaysia_phone((string) ($_POST['phone'] ?? ''));
            $preference = trim($_POST['travel_preference'] ?? '');
            if (! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $phone || (function_exists('mb_strlen') ? mb_strlen($preference) : strlen($preference)) > 255) {
                flash('Enter a valid name, email, phone and travel preference.', 'error');
                go('?page=profile');
            }
            $q = $pdo->prepare('UPDATE users SET full_name=?,email=?,phone=?,travel_preference=? WHERE user_id=?');
            $q->execute([$name, $email, $phone, $preference ?: null, current_user()['user_id']]);
            $_SESSION['user']['full_name'] = $name;
            $_SESSION['user']['email'] = $email;
            flash('Your profile was updated.');
            go('?page=profile');
        }
        if ($action === 'change_password') {
            $current = $_POST['current_password'] ?? '';
            $next = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            $q = $pdo->prepare('SELECT password_hash FROM users WHERE user_id=?');
            $q->execute([current_user()['user_id']]);
            $hash = $q->fetchColumn();
            if (! $hash || ! password_verify($current, $hash) || strlen($next) < 8 || $next !== $confirm) {
                flash('Current password must be correct. New passwords must match and contain at least 8 characters.', 'error');
                go('?page=profile#password');}
            $q = $pdo->prepare('UPDATE users SET password_hash=? WHERE user_id=?');
            $q->execute([password_hash($next, PASSWORD_DEFAULT), current_user()['user_id']]);
            session_regenerate_id(true);
            flash('Your password was changed.');
            go('?page=profile');
        }
        if ($action === 'deactivate_account') {
            if (current_user()['role'] !== 'User') {
                flash('Staff accounts cannot be deactivated from this page.', 'error');
                go('?page=profile');}
            $password = $_POST['current_password'] ?? '';
            $q = $pdo->prepare('SELECT password_hash FROM users WHERE user_id=? AND role=\'User\' AND status=\'Active\'');
            $q->execute([current_user()['user_id']]);
            $hash = $q->fetchColumn();
            if (! $hash || ! password_verify($password, $hash)) {
                flash('Enter your current password to deactivate your account.', 'error');
                go('?page=profile#deactivate');}
            $q = $pdo->prepare("UPDATE users SET status='Inactive' WHERE user_id=? AND role='User'");
            $q->execute([current_user()['user_id']]);
            unset($_SESSION['user']);
            session_regenerate_id(true);
            flash('Your account is deactivated. Existing booking records are retained.');
            go('?page=login');
        }
        // 房源管理：新增、编辑、停用与移除房源。
        // Homestay management: add, edit, deactivate or remove a listing.
        if ($action === 'save_homestay') {
            $id = (int) ($_POST['homestay_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $state = trim($_POST['state'] ?? '');
            if ($state === '__other')
                $state = trim($_POST['state_other'] ?? '');
            $city = trim($_POST['city'] ?? '');
            if ($city === '__other')
                $city = trim($_POST['city_other'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $_SESSION['homestay_form_values'][$id] = array_intersect_key($_POST, array_flip(['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'tone']));
            $bedrooms = (int) ($_POST['bedrooms'] ?? 0);
            $bathrooms = (int) ($_POST['bathrooms'] ?? 0);
            $capacity = (int) ($_POST['capacity'] ?? 0);
            $price = (float) ($_POST['base_price'] ?? 0);
            $status = $_POST['status'] ?? 'Active';
            $checkInTime = $_POST['check_in_time'] ?? '15:00';
            $checkOutTime = $_POST['check_out_time'] ?? '12:00';
            $descriptionLength = function_exists('mb_strlen') ? mb_strlen($description) : strlen($description);
            if (! $name || ! $state || strlen($state) > 80 || ! $city || ! $address || $description === '' || $descriptionLength > 5000 || $bedrooms < 0 || $bathrooms < 1 || $capacity < 1 || $price <= 0 || ! in_array($status, ['Active', 'Maintenance', 'Inactive'], true) || ! preg_match('/^([01]\\d|2[0-3]):[0-5]\\d$/', $checkInTime) || ! preg_match('/^([01]\\d|2[0-3]):[0-5]\\d$/', $checkOutTime)) {
                $_SESSION['homestay_form_values'][$id] = array_intersect_key($_POST, array_flip(['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'extra_notes', 'tone']));
                flash('Complete the required name, address, price, description, times and verified room/guest details before saving. Your entries are kept.', 'error');
                go('?page=homestay-form' . ($id ? '&id=' . $id : ''));
            }
            $removePhotoIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['remove_photo_ids'] ?? [])))));
            $photos = homestay_photo_uploads($_FILES['photos'] ?? []);
            if (! $photos)
                $photos = $_SESSION['homestay_pending_photos'][$id] ?? [];
            $existingPhotoCount = 0;
            if ($id) {
                $q = $pdo->prepare('SELECT COUNT(*) FROM homestay_images WHERE homestay_id=?');
                $q->execute([$id]);
                $existingPhotoCount = (int) $q->fetchColumn();
                if ($removePhotoIds) {
                    $marks = implode(',', array_fill(0, count($removePhotoIds), '?'));
                    $q = $pdo->prepare("SELECT COUNT(*) FROM homestay_images WHERE homestay_id=? AND image_id IN ($marks)");
                    $q->execute(array_merge([$id], $removePhotoIds));
                    $existingPhotoCount -= (int) $q->fetchColumn();
                }}if (! $photos && ! $existingPhotoCount) {
                    flash('Upload at least one homestay photo before saving. Your entered details are kept.', 'error');
                    go('?page=homestay-form' . ($id ? '&id=' . $id : ''));
                }if (count($photos) + $existingPhotoCount > 5) {
                    try {
                        stage_homestay_ai_photos($_FILES['photos'] ?? [], $id);
                    } catch (Throwable $e) {
                    }flash('A homestay can have up to 5 photos. Mark saved photos for removal or choose fewer new photos. Your details are kept.', 'error');
                    go('?page=homestay-form' . ($id ? '&id=' . $id : ''));}
            $pdo->beginTransaction();
            if ($id) {
                $q = $pdo->prepare('UPDATE homestays SET name=?,state=?,city=?,address=?,description=?,bedrooms=?,bathrooms=?,capacity=?,base_price=?,status=?,check_in_time=?,check_out_time=? WHERE homestay_id=?');
                $q->execute([$name, $state, $city, $address, $description, $bedrooms, $bathrooms, $capacity, $price, $status, $checkInTime, $checkOutTime, $id]);} else {
                    $q = $pdo->prepare('INSERT INTO homestays(name,state,city,address,description,bedrooms,bathrooms,capacity,base_price,status,check_in_time,check_out_time) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
                    $q->execute([$name, $state, $city, $address, $description, $bedrooms, $bathrooms, $capacity, $price, $status, $checkInTime, $checkOutTime]);
                    $id = (int) $pdo->lastInsertId();}
            if ($removePhotoIds) {
                $marks = implode(',', array_fill(0, count($removePhotoIds), '?'));
                $q = $pdo->prepare("SELECT image_path FROM homestay_images WHERE homestay_id=? AND image_id IN ($marks)");
                $q->execute(array_merge([$id], $removePhotoIds));
                $removedPhotoPaths = $q->fetchAll(PDO::FETCH_COLUMN);
                $q = $pdo->prepare("DELETE FROM homestay_images WHERE homestay_id=? AND image_id IN ($marks)");
                $q->execute(array_merge([$id], $removePhotoIds));
                $q = $pdo->prepare('SELECT COUNT(*) FROM homestay_images WHERE homestay_id=? AND is_cover=1');
                $q->execute([$id]);
                if ((int) $q->fetchColumn() === 0) {
                    $q = $pdo->prepare('SELECT image_id FROM homestay_images WHERE homestay_id=? ORDER BY sort_order,image_id LIMIT 1');
                    $q->execute([$id]);
                    $nextCover = $q->fetchColumn();
                    if ($nextCover)
                        $pdo->prepare('UPDATE homestay_images SET is_cover=1 WHERE image_id=?')->execute([$nextCover]);}}
            $image = trim($_POST['image_path'] ?? '');
            if (! $photos && $image !== '') {
                $q = $pdo->prepare('SELECT image_id FROM homestay_images WHERE homestay_id=? AND is_cover=1 LIMIT 1');
                $q->execute([$id]);
                $imgId = $q->fetchColumn();
                if ($imgId) {
                    $u = $pdo->prepare('UPDATE homestay_images SET image_path=? WHERE image_id=?');
                    $u->execute([$image, $imgId]);
                } else {
                    $u = $pdo->prepare('INSERT INTO homestay_images(homestay_id,image_path,is_cover,sort_order) VALUES(?,?,1,0)');
                    $u->execute([$id, $image]);}}
            $tagIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['tags'] ?? [])))));
            $pdo->prepare('DELETE FROM homestay_tags WHERE homestay_id=?')->execute([$id]);
            if ($tagIds) {
                $q = $pdo->prepare('INSERT INTO homestay_tags(homestay_id,tag_id) SELECT ?,tag_id FROM tags WHERE tag_id=?');
                foreach ($tagIds as $tagId)
                    $q->execute([$id, $tagId]);}
            store_homestay_photo_uploads($pdo, $id, $photos);
            $pdo->commit();
            foreach ($removedPhotoPaths ?? [] as $removedPath) {
                $relative = (string) $removedPath;
                if (str_starts_with($relative, 'uploads/homestays/' . $id . '/')) {
                    $file = __DIR__ . '/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
                    if (is_file($file))
                        @unlink($file);}}
            foreach ($_SESSION['homestay_pending_photos'][$id] ?? [] as $pending)
                if (! empty($pending['tmp']) && is_file($pending['tmp']))
                @unlink($pending['tmp']);
            unset($_SESSION['homestay_pending_photos'][$id], $_SESSION['homestay_form_values'][$id], $_SESSION['ai_description_drafts'][$id], $_SESSION['ai_description_errors'][$id]);
            if ($id !== 0) {
                foreach ($_SESSION['homestay_pending_photos'][0] ?? [] as $pending)
                    if (! empty($pending['tmp']) && is_file($pending['tmp']))
                    @unlink($pending['tmp']);
                unset($_SESSION['homestay_pending_photos'][0], $_SESSION['homestay_form_values'][0], $_SESSION['ai_description_drafts'][0], $_SESSION['ai_description_errors'][0]);
            }flash('Homestay details, facilities and photos saved.');
            go('?page=homestays-admin');
        }
        if ($action === 'delete_homestay') {
            $id = (int) ($_POST['homestay_id'] ?? 0);
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT homestay_id FROM homestays WHERE homestay_id=? FOR UPDATE');
            $q->execute([$id]);
            if (! $q->fetchColumn()) {
                $pdo->rollBack();
                flash('Homestay not found.', 'error');
                go('?page=homestays-admin');}
            $q = $pdo->prepare('SELECT (SELECT COUNT(*) FROM bookings WHERE homestay_id=?)+(SELECT COUNT(*) FROM booking_drafts WHERE homestay_id=?)');
            $q->execute([$id, $id]);
            if ((int) $q->fetchColumn() > 0) {
                $q = $pdo->prepare("UPDATE homestays SET status='Inactive' WHERE homestay_id=?");
                $q->execute([$id]);
                $pdo->commit();
                flash('This homestay has booking or draft history, so it was marked unavailable to preserve those records.');
                go('?page=homestays-admin');}
            foreach (['blocked_dates', 'pricing_rules'] as $table) {
                $q = $pdo->prepare("DELETE FROM {$table} WHERE homestay_id=?");
                $q->execute([$id]);}
            $q = $pdo->prepare('DELETE FROM homestays WHERE homestay_id=?');
            $q->execute([$id]);
            $pdo->commit();
            flash('Homestay deleted.');
            go('?page=homestays-admin');
        }
        if ($action === 'set_homestay_status') {
            $id = (int) ($_POST['homestay_id'] ?? 0);
            $status = $_POST['status'] ?? '';
            if (! in_array($status, ['Active', 'Maintenance', 'Inactive'], true)) {
                flash('Choose a valid listing status.', 'error');
                go('?page=homestays-admin');}
            $q = $pdo->prepare('UPDATE homestays SET status=? WHERE homestay_id=?');
            $q->execute([$status, $id]);
            flash('Homestay status updated.');
            go('?page=homestays-admin');
        }
        if ($action === 'generate_ai_description') {
            require_once __DIR__ . '/ai-description-service.php';
            $id = (int) ($_POST['homestay_id'] ?? 0);
            $isInline = ($_POST['ai_return_page'] ?? '') === 'homestay-form';
            $home = null;
            if ($id > 0) {
                $q = $pdo->prepare('SELECT name,city,state,bedrooms,bathrooms,capacity FROM homestays WHERE homestay_id=?');
                $q->execute([$id]);
                $home = $q->fetch() ?: null;} elseif ($isInline) {
                    $home = ['name' => trim($_POST['name'] ?? ''), 'city' => trim($_POST['city'] ?? '') === '__other' ? trim($_POST['city_other'] ?? '') : trim($_POST['city'] ?? ''), 'state' => trim($_POST['state'] ?? '') === '__other' ? trim($_POST['state_other'] ?? '') : trim($_POST['state'] ?? ''), 'bedrooms' => trim((string) ($_POST['bedrooms'] ?? '')), 'bathrooms' => trim((string) ($_POST['bathrooms'] ?? '')), 'capacity' => trim((string) ($_POST['capacity'] ?? ''))];}
            $facilitiesText = trim((string) ($_POST['facilities'] ?? ''));
            $notes = trim((string) ($_POST['extra_notes'] ?? ''));
            $tone = (string) ($_POST['tone'] ?? 'Friendly');
            $photos = $_FILES['photos'] ?? [];
            $savedPhotoCopies = [];
            if ($isInline) {
                $home = ['name' => trim($_POST['name'] ?? ''), 'city' => trim($_POST['city'] ?? '') === '__other' ? trim($_POST['city_other'] ?? '') : trim($_POST['city'] ?? ''), 'state' => trim($_POST['state'] ?? '') === '__other' ? trim($_POST['state_other'] ?? '') : trim($_POST['state'] ?? ''), 'bedrooms' => trim((string) ($_POST['bedrooms'] ?? '')), 'bathrooms' => trim((string) ($_POST['bathrooms'] ?? '')), 'capacity' => trim((string) ($_POST['capacity'] ?? ''))];
                $tagIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['tags'] ?? [])))));
                if ($tagIds) {
                    $marks = implode(',', array_fill(0, count($tagIds), '?'));
                    $q = $pdo->prepare("SELECT tag_name FROM tags WHERE tag_id IN ($marks) ORDER BY tag_name");
                    $q->execute($tagIds);
                    $facilitiesText = implode(', ', array_map(static fn($tag) => str_replace('_', ' ', $tag['tag_name']), $q->fetchAll()));}
                $_SESSION['homestay_form_values'][$id] = array_intersect_key($_POST, array_flip(['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'extra_notes', 'tone']));
                $reusedSavedPhotos = ($_POST['ai_reused_saved_photos'] ?? '') === '1';
                $stagedPhotos = [];
                if (! $reusedSavedPhotos) {
                    try {
                        $stagedPhotos = stage_homestay_ai_photos($photos, $id);
                    } catch (Throwable $e) {
                        $_SESSION['ai_description_errors'][$id] = 'We could not keep the uploaded photos for this draft. Please choose the photos again; your saved homestay remains unchanged.';
                        go('?page=homestay-form' . ($id ? '&id=' . $id : '') . '#description-editor');
                    }}$stagedPhotos = array_values(array_filter($stagedPhotos, static fn($photo) => ! empty($photo['tmp']) && is_file($photo['tmp'])));
                $uploadedNow = count(array_filter((array) ($photos['error'] ?? []), static fn($error) => (int) $error === UPLOAD_ERR_OK)) > 0;
                if (! $uploadedNow && $stagedPhotos) {
                    $photos = ['name' => [], 'tmp_name' => [], 'error' => [], 'size' => []];
                    foreach ($stagedPhotos as $photo) {
                        $photos['name'][] = $photo['name'];
                        $photos['tmp_name'][] = $photo['tmp'];
                        $photos['error'][] = UPLOAD_ERR_OK;
                        $photos['size'][] = filesize($photo['tmp']) ?: 0;}} elseif (! $uploadedNow && $id) {
                            try {
                                $photos = saved_homestay_ai_photos($pdo, $id);
                                $savedPhotoCopies = $photos['tmp_name'];
                            } catch (Throwable $e) {
                                $photos = ['name' => [], 'tmp_name' => [], 'error' => [], 'size' => []];}}
            }
            if (! $home) {
                $_SESSION['ai_description_errors'][$id] = 'Homestay details could not be loaded. Your form values and staged photos are kept; reload the form and retry.';
                go($isInline ? '?page=homestay-form' . ($id ? '&id=' . $id : '') . '#description-editor' : '?page=ai-description&id=' . $id . '#description-editor');}
            try {
                $draft = generate_homestay_description($home, $photos, $facilitiesText, $notes, $tone);
                $_SESSION['ai_description_drafts'][$id] = $draft;
                unset($_SESSION['ai_description_errors'][$id]);
                flash('AI suggestions generated. Review and edit the description and suggested facts before saving.');} catch (Throwable $e) {
                    error_log('[StayEase AI description] ' . $e->getMessage());
                    $_SESSION['ai_description_errors'][$id] = $e->getMessage() . ' Your form values and staged photos are kept. The saved homestay remains unchanged.';}
            foreach ($savedPhotoCopies as $temporaryPhoto)
                if (is_file($temporaryPhoto))
                @unlink($temporaryPhoto);
            go($isInline ? '?page=homestay-form' . ($id ? '&id=' . $id : '') . '#description-editor' : '?page=ai-description&id=' . $id . '#description-editor');
        }
        if ($action === 'save_description') {
            $id = (int) ($_POST['homestay_id'] ?? 0);
            $description = trim($_POST['description'] ?? '');
            $descriptionLength = function_exists('mb_strlen') ? mb_strlen($description) : strlen($description);
            if (! $id || $description === '' || $descriptionLength > 5000) {
                flash('Description must not be empty and cannot exceed 5,000 characters.', 'error');
                go('?page=ai-description&id=' . $id . '#description-editor');
            }$q = $pdo->prepare('UPDATE homestays SET description=? WHERE homestay_id=?');
            $q->execute([$description, $id]);
            unset($_SESSION['ai_description_drafts'][$id], $_SESSION['ai_description_errors'][$id]);
            flash('Homestay description saved.');
            go('?page=ai-description&id=' . $id);}
        // 促销与价格规则：保存规则并切换使用状态。
        // Promotions and pricing rules: save rules and change their status.
        if ($action === 'save_promotion') {
            $id = (int) ($_POST['promo_id'] ?? 0);
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $desc = trim($_POST['description'] ?? '');
            $type = $_POST['discount_type'] ?? 'Percent';
            $value = (float) ($_POST['discount_value'] ?? 0);
            $minNights = max(1, (int) ($_POST['min_nights'] ?? 1));
            $minAmount = max(0, (float) ($_POST['min_amount'] ?? 0));
            $from = $_POST['valid_from'] ?? '';
            $to = $_POST['valid_to'] ?? '';
            $limit = (int) ($_POST['usage_limit'] ?? 0);
            $status = $_POST['status'] ?? 'Active';
            // 逐项检查促销表单 / Validate each promotion field and show its own error.
            $errors = [];
            $validDate = static fn($date) => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
            if ($code === '' || strlen($code) < 3 || strlen($code) > 30 || ! preg_match('/^[A-Z0-9_-]+$/', $code))
                $errors['code'] = 'Use 3–30 letters, numbers, hyphens or underscores (example: STAY20).';
            if (! in_array($type, ['Percent', 'Fixed'], true))
                $errors['discount_type'] = 'Choose Percentage or Fixed RM.';
            if ($value <= 0)
                $errors['discount_value'] = 'Enter a discount greater than 0.';
            elseif ($type === 'Percent' && $value > 100)
                $errors['discount_value'] = 'Percentage discounts must be 1–100% (example: 20).';
            elseif ($type === 'Fixed' && $value > 1000)
                $errors['discount_value'] = 'Fixed discounts can be RM 0.01–RM 1,000 (example: 50).';
            $rawNights = (int) ($_POST['min_nights'] ?? 0);
            if ($rawNights < 1 || $rawNights > 255)
                $errors['min_nights'] = 'Enter 1–255 nights (example: 2).';
            $rawMinAmount = (float) ($_POST['min_amount'] ?? 0);
            if ($rawMinAmount < 0 || $rawMinAmount > 100000)
                $errors['min_amount'] = 'Enter RM 0–RM 100,000 (example: 300).';
            if ($limit < 1 || $limit > 100000)
                $errors['usage_limit'] = 'Enter a redemption limit from 1 to 100,000.';
            if (! $validDate($from))
                $errors['valid_from'] = 'Choose a valid start date.';
            if (! $validDate($to))
                $errors['valid_to'] = 'Choose a valid end date.';
            elseif ($validDate($from) && $to < $from)
                $errors['valid_to'] = 'End date must be the same as or later than the start date.';
            if (! in_array($status, ['Active', 'Inactive'], true))
                $errors['status'] = 'Choose Active or Inactive.';
            if ($code !== '' && ! isset($errors['code'])) {
                $q = $pdo->prepare('SELECT promo_id FROM promo_codes WHERE code=? AND promo_id<>?');
                $q->execute([$code, $id]);
                if ($q->fetchColumn())
                    $errors['code'] = 'This code is already in use. Choose another code.';}
            if ($errors) {
                $_SESSION['promotion_form_errors'] = $errors;
                $_SESSION['promotion_form_old'] = $_POST;
                flash('Please correct the highlighted promotion fields.', 'error');
                go('?page=promotion-form' . ($id ? '&id=' . $id : ''));}
            if ($id) {
                $q = $pdo->prepare('UPDATE promo_codes SET code=?,description=?,discount_type=?,discount_value=?,min_nights=?,min_amount=?,valid_from=?,valid_to=?,usage_limit=?,status=? WHERE promo_id=?');
                $q->execute([$code, $desc, $type, $value, $minNights, $minAmount, $from, $to, $limit, $status, $id]);} else {
                    $q = $pdo->prepare('INSERT INTO promo_codes(code,description,discount_type,discount_value,min_nights,min_amount,valid_from,valid_to,usage_limit,status) VALUES(?,?,?,?,?,?,?,?,?,?)');
                    $q->execute([$code, $desc, $type, $value, $minNights, $minAmount, $from, $to, $limit, $status]);}
            flash('Promotion saved.');
            go('?page=promotions');
        }
        if ($action === 'set_promotion_status') {
            $id = (int) ($_POST['promo_id'] ?? 0);
            $status = ($_POST['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active';
            $q = $pdo->prepare('UPDATE promo_codes SET status=? WHERE promo_id=?');
            $q->execute([$status, $id]);
            flash('Promotion status updated.');
            go('?page=promotions');}
        if ($action === 'delete_promotion') {
            $id = (int) ($_POST['promo_id'] ?? 0);
            $q = $pdo->prepare("UPDATE promo_codes SET status='Inactive',deleted_at=NOW() WHERE promo_id=? AND deleted_at IS NULL");
            $q->execute([$id]);
            flash($q->rowCount() ? 'Promotion removed from the active list. Existing booking history is preserved.' : 'This promotion was already removed.', $q->rowCount() ? 'success' : 'error');
            go('?page=promotions');}
        if ($action === 'save_pricing_rule') {
            $id = (int) ($_POST['rule_id'] ?? 0);
            $home = (int) ($_POST['homestay_id'] ?? 0);
            $name = trim($_POST['rule_name'] ?? '');
            $type = $_POST['rule_type'] ?? '';
            $start = $_POST['start_date'] ?? '';
            $end = $_POST['end_date'] ?? '';
            $nights = (int) ($_POST['min_nights'] ?? 0);
            $adjust = (float) ($_POST['adjust_percent'] ?? 0);
            $status = $_POST['status'] ?? 'Active';
            if (! $name || ! in_array($type, ['Seasonal', 'Weekend', 'Long Stay'], true) || $adjust < -100 || $adjust > 300 || ! in_array($status, ['Active', 'Inactive'], true) || ($type === 'Seasonal' && (! $start || ! $end || $end < $start)) || ($type === 'Long Stay' && $nights < 1)) {
                flash('Check the pricing rule name, type and required dates or minimum nights.', 'error');
                go('?page=pricing-rules');
            }$start = $type === 'Seasonal' ? $start : null;
            $end = $type === 'Seasonal' ? $end : null;
            $nights = $type === 'Long Stay' ? $nights : null;
            $home = $home ?: null;
            if ($id) {
                $q = $pdo->prepare('UPDATE pricing_rules SET homestay_id=?,rule_name=?,rule_type=?,start_date=?,end_date=?,min_nights=?,adjust_percent=?,status=? WHERE rule_id=?');
                $q->execute([$home, $name, $type, $start, $end, $nights, $adjust, $status, $id]);
            } else {
                $q = $pdo->prepare('INSERT INTO pricing_rules(homestay_id,rule_name,rule_type,start_date,end_date,min_nights,adjust_percent,status) VALUES(?,?,?,?,?,?,?,?)');
                $q->execute([$home, $name, $type, $start, $end, $nights, $adjust, $status]);
            }flash('Pricing rule saved.');
            go('?page=pricing-rules');}
        if ($action === 'set_pricing_rule_status') {
            $id = (int) ($_POST['rule_id'] ?? 0);
            $status = ($_POST['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active';
            $q = $pdo->prepare('UPDATE pricing_rules SET status=? WHERE rule_id=?');
            $q->execute([$status, $id]);
            flash('Pricing rule status updated.');
            go('?page=pricing-rules');}
        if ($action === 'delete_pricing_rule') {
            $id = (int) ($_POST['rule_id'] ?? 0);
            $q = $pdo->prepare("UPDATE pricing_rules SET status='Inactive',deleted_at=NOW() WHERE rule_id=? AND deleted_at IS NULL");
            $q->execute([$id]);
            flash($q->rowCount() ? 'Pricing rule removed from the active list.' : 'This pricing rule was already removed.', $q->rowCount() ? 'success' : 'error');
            go('?page=pricing-rules');}
        // 预订流程：创建预订、记录线下付款及变更订单状态。
        // Booking flow: create bookings, record offline payments and update status.
        if ($action === 'create_booking') {
            $home = (int) ($_POST['homestay_id'] ?? 0);
            $in = $_POST['check_in'] ?? '';
            $out = $_POST['check_out'] ?? '';
            $guests = (int) ($_POST['guests'] ?? 1);
            $source = current_user()['role'] === 'Staff' ? ($_POST['booking_source'] ?? 'Online') : 'Online';
            if (! in_array($source, ['Online', 'Walk-in', 'Phone'], true))
                $source = 'Online';
            $q = $pdo->prepare("SELECT * FROM homestays WHERE homestay_id=? AND status='Active'");
            $q->execute([$home]);
            $stay = $q->fetch();
            $todayCheckInPassed = $stay
                && $in === date('Y-m-d')
                && date('H:i:s') >= (string) ($stay['check_in_time'] ?? '15:00:00');
            if (! $stay || ! $in || ! $out || $out <= $in || $in < date('Y-m-d') || $todayCheckInPassed || $guests < 1 || $guests > (int) $stay['capacity']) {
                flash('Choose an active homestay, valid future dates and a guest count within capacity.', 'error');
                go('?page=booking-flow&step=dates');}
            $nights = (int) ((strtotime($out) - strtotime($in)) / 86400);
            $q = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE homestay_id=? AND (status IN ('Confirmed','Checked-in') OR (status='Pending' AND (created_by IS NOT NULL OR booking_source<>'Online'))) AND check_in < ? AND check_out > ?");
            $q->execute([$home, $out, $in]);
            $q2 = $pdo->prepare("SELECT COUNT(*) FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ?");
            $q2->execute([$home, $out, $in]);
            if ((int) $q->fetchColumn() + (int) $q2->fetchColumn() > 0) {
                flash('Those dates are not available. Choose another date range.', 'error');
                go('?page=booking-flow&step=dates');}
            $q = $pdo->prepare("SELECT * FROM pricing_rules WHERE status='Active' AND (homestay_id=? OR homestay_id IS NULL)");
            $q->execute([$home]);
            $rules = $q->fetchAll();
            $roomTotal = 0.0;
            $longDiscount = 0.0;
            for ($day = strtotime($in);$day < strtotime($out);$day = strtotime('+1 day', $day)) {
                $date = date('Y-m-d', $day);
                $night = (float) $stay['base_price'];
                foreach ($rules as $rule) {
                    if ($rule['rule_type'] === 'Seasonal' && $rule['start_date'] <= $date && $rule['end_date'] >= $date)
                        $night *= 1 + (float) $rule['adjust_percent'] / 100;
                    if ($rule['rule_type'] === 'Weekend' && (int) date('N', $day) >= 6)
                        $night *= 1 + (float) $rule['adjust_percent'] / 100;
                } $roomTotal += $night;}
            foreach ($rules as $rule)
                if ($rule['rule_type'] === 'Long Stay' && $nights >= (int) $rule['min_nights'])
                $longDiscount = max($longDiscount, $roomTotal * (float) $rule['adjust_percent'] / -100);
            $promoId = null;
            $promoDiscount = 0.0;
            $code = strtoupper(trim($_POST['promo_code'] ?? ''));
            $eligibleTotal = max(0, $roomTotal - $longDiscount);
            if ($code !== '') {
                $q = $pdo->prepare("SELECT p.*,(SELECT COUNT(*) FROM bookings b WHERE b.promo_id=p.promo_id AND b.status<>'Cancelled') used FROM promo_codes p WHERE p.code=? AND p.status='Active' AND p.valid_from<=CURDATE() AND p.valid_to>=CURDATE()");
                $q->execute([$code]);
                $promo = $q->fetch();
                if (! $promo || (int) $promo['used'] >= (int) $promo['usage_limit'] || $nights < (int) $promo['min_nights'] || $eligibleTotal < (float) $promo['min_amount']) {
                    flash('That promo code is invalid, expired, exhausted or does not meet its minimum stay or spend.', 'error');
                    $reviewBack = ['page' => 'booking-flow', 'step' => 'review', 'homestay_id' => (int) ($_POST['homestay_id'] ?? 0), 'check_in' => (string) ($_POST['check_in'] ?? ''), 'check_out' => (string) ($_POST['check_out'] ?? ''), 'guests' => (int) ($_POST['guests'] ?? 1), 'draft' => (int) ($_POST['draft_id'] ?? 0), 'promo_code' => $code];
                    go('?' . http_build_query($reviewBack));
                }$promoId = (int) $promo['promo_id'];
                $promoDiscount = $promo['discount_type'] === 'Percent' ? $eligibleTotal * (float) $promo['discount_value'] / 100 : min($eligibleTotal, (float) $promo['discount_value']);}
            $total = max(0, $eligibleTotal - $promoDiscount);
            $userId = (int) current_user()['user_id'];
            if (current_user()['role'] === 'Staff') {
                $target = (int) ($_POST['customer_id'] ?? 0);
                $q = $pdo->prepare("SELECT user_id FROM users WHERE user_id=? AND role='User' AND status='Active'");
                $q->execute([$target]);
                if (! $q->fetchColumn()) {
                    flash('Select an active customer account for this staff booking.', 'error');
                    go('?page=booking-flow&step=dates');
                }$userId = $target;}
            $createdBy = current_user()['role'] === 'Staff' ? (int) current_user()['user_id'] : null;
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT homestay_id FROM homestays WHERE homestay_id=? FOR UPDATE');
            $lock->execute([$home]);
            $q = $pdo->prepare("SELECT booking_id FROM bookings WHERE homestay_id=? AND (status IN ('Confirmed','Checked-in') OR (status='Pending' AND (created_by IS NOT NULL OR booking_source<>'Online'))) AND check_in < ? AND check_out > ? FOR UPDATE");
            $q->execute([$home, $out, $in]);
            if ($q->fetch()) {
                $pdo->rollBack();
                flash('Those dates were just booked. Choose another date range.', 'error');
                go('?page=booking-flow&step=dates');
            }$blockedCheck = $pdo->prepare("SELECT block_id FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ? FOR UPDATE");
            $blockedCheck->execute([$home, $out, $in]);
            if ($blockedCheck->fetch()) {
                $pdo->rollBack();
                flash('Those dates have just been blocked. Choose another date range.', 'error');
                go('?page=booking-flow&step=dates');}
            $q = $pdo->prepare('INSERT INTO bookings(user_id,homestay_id,promo_id,created_by,check_in,check_out,guests,room_total,rule_discount,promo_discount,total_price,special_requests,status,booking_source) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,\'Pending\',?)');
            $q->execute([$userId, $home, $promoId, $createdBy, $in, $out, $guests, $roomTotal, $longDiscount, $promoDiscount, $total, trim($_POST['special_requests'] ?? '') ?: null, $source]);
            $bookingId = (int) $pdo->lastInsertId();

            // 新订单先建立一笔待付款记录，顾客选付款方式后会把它作废并保存完成的付款。
            // Create a pending payment row now; checkout later voids it and records the completed payment.
            if ($total > 0) {
                $pendingPayment = $pdo->prepare("INSERT INTO payments(booking_id,amount,payment_type,payment_method,status,remarks) VALUES(?,?,'Full','Other','Pending','Awaiting customer payment selection.')");
                $pendingPayment->execute([$bookingId, $total]);
            }

            $pdo->commit();
            if (! empty($_POST['draft_id'])) {
                $q = $pdo->prepare('DELETE FROM booking_drafts WHERE draft_id=? AND user_id=?');
                $q->execute([(int) $_POST['draft_id'], $userId]);}
            flash('Booking created. Complete the payment request below.');
            go(current_user()['role'] === 'Staff' ? '?page=booking-detail&id=' . $bookingId : '?page=payments-customer&booking_id=' . $bookingId . '#payment-booking-' . $bookingId);
        }
        if ($action === 'change_booking_status') {
            $id = (int) ($_POST['booking_id'] ?? 0);
            $status = $_POST['status'] ?? '';
            if (! in_array($status, ['Pending', 'Confirmed', 'Checked-in', 'Checked-out'], true)) {
                flash('Choose a valid booking status.', 'error');
                go('?page=booking-history');
            }if (in_array($status, ['Confirmed', 'Checked-in', 'Checked-out'], true)) {
                $q = $pdo->prepare("SELECT b.total_price,COALESCE((SELECT SUM(p.amount-p.refund_amount) FROM payments p WHERE p.booking_id=b.booking_id AND p.status IN ('Paid','Partially Refunded')),0) paid FROM bookings b WHERE b.booking_id=?");
                $q->execute([$id]);
                $check = $q->fetch();
                if (! $check || (float) $check['paid'] + 0.001 < (float) $check['total_price']) {
                    flash('Record and verify the full customer payment before confirming or checking in this booking.', 'error');
                    go('?page=booking-detail&id=' . $id);
                }}$q = $pdo->prepare('UPDATE bookings SET status=?,cancelled_at=NULL WHERE booking_id=?');
            $q->execute([$status, $id]);
            flash('Booking status updated.');
            go('?page=booking-detail&id=' . $id);}
        // 员工只记录已在系统外核实的付款，不会从 StayEase 转账。 / Staff records externally verified payments; StayEase does not transfer money.
        // 顾客线下付款由员工记录；线上付款走顾客付款表单。
        // Staff record offline payments; online payments use the customer payment form.
        if ($action === 'record_offline_payment') {
            $id = (int) ($_POST['booking_id'] ?? 0);
            $method = (string) ($_POST['payment_method'] ?? '');
            $otherMethod = trim((string) ($_POST['other_payment_method'] ?? ''));
            $allowedMethods = ['Bank Transfer', 'E-Wallet', 'Other'];
            if (! in_array($method, $allowedMethods, true) || ($method === 'Other' && ($otherMethod === '' || strlen($otherMethod) > 80))) {
                flash('Choose a supported payment method and describe it if you selected Other.', 'error');
                go('?page=booking-detail&id=' . $id);}
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT status,total_price,check_in FROM bookings WHERE booking_id=? FOR UPDATE');
            $q->execute([$id]);
            $booking = $q->fetch();
            if (! $booking || $booking['status'] !== 'Pending') {
                $pdo->rollBack();
                flash('Only an unpaid pending booking can be confirmed with an offline payment.', 'error');
                go('?page=booking-detail&id=' . $id);}
            $q = $pdo->prepare("SELECT COALESCE(SUM(amount-refund_amount),0) FROM payments WHERE booking_id=? AND status IN ('Paid','Partially Refunded')");
            $q->execute([$id]);
            $paid = (float) $q->fetchColumn();
            $due = (float) $booking['total_price'] - $paid;
            if ($due <= 0) {
                $pdo->rollBack();
                flash('This booking is already fully paid.', 'error');
                go('?page=booking-detail&id=' . $id);}
            $reference = 'STAFF-' . date('Ymd') . '-' . $id . '-' . strtoupper(bin2hex(random_bytes(3)));
            $type = $paid > 0 ? 'Balance' : 'Full';
            $remarks = $method === 'Other' ? 'Other payment: ' . $otherMethod : 'Offline payment checked and recorded by staff.';
            $q = $pdo->prepare("INSERT INTO payments(booking_id,verified_by,amount,payment_type,payment_method,reference_no,status,remarks,paid_at) VALUES(?,?,?,?,?,?,'Paid',?,NOW())");
            $q->execute([$id, current_user()['user_id'], $due, $type, $method, $reference, $remarks]);
            $q = $pdo->prepare("UPDATE bookings SET status='Confirmed' WHERE booking_id=? AND status='Pending'");
            $q->execute([$id]);
            $pdo->commit();
            flash('Offline payment recorded and verified by staff. Booking confirmed; no payment was processed by StayEase.');
            go('?page=booking-detail&id=' . $id);
        }
        // 取消与退款：订单取消、申请审核和退款记录分开处理。
        // Cancellation and refunds: booking cancellation and refund steps stay separate.
        if ($action === 'staff_cancel_booking') {
            $id = (int) ($_POST['booking_id'] ?? 0);
            $reason = trim((string) ($_POST['cancel_reason'] ?? 'Cancelled by staff'));
            if ($reason === '')
                $reason = 'Cancelled by staff';
            if (strlen($reason) > 255)
                $reason = substr($reason, 0, 255);
            $pdo->beginTransaction();
            $q = $pdo->prepare("SELECT status,check_in,COALESCE((SELECT SUM(amount-refund_amount) FROM payments WHERE booking_id=bookings.booking_id AND status IN ('Paid','Partially Refunded')),0) paid FROM bookings WHERE booking_id=? FOR UPDATE");
            $q->execute([$id]);
            $booking = $q->fetch();
            if (! $booking || ! in_array($booking['status'], ['Pending', 'Confirmed'], true) || $booking['check_in'] <= date('Y-m-d')) {
                $pdo->rollBack();
                flash('Only upcoming pending or confirmed bookings can be cancelled here.', 'error');
                go('?page=booking-detail&id=' . $id);}
            $pdo->prepare("UPDATE payments SET status='Void' WHERE booking_id=? AND status='Pending'")->execute([$id]);
            $q = $pdo->prepare("UPDATE bookings SET status='Cancelled',cancel_request_status=IF(cancel_request_status='Pending','Approved','None'),cancel_reason=?,cancel_decision_reason=?,cancel_decided_at=NOW(),cancelled_at=NOW() WHERE booking_id=?");
            $q->execute([$reason, $reason, $id]);
            $pdo->commit();
            flash((float) $booking['paid'] > 0 ? 'Booking cancelled. Review and record any refund separately in Payments.' : 'Unpaid booking cancelled.');
            go('?page=booking-detail&id=' . $id);
        }
        if ($action === 'decide_cancel_request') {
            $id = (int) ($_POST['booking_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $decisionReason = trim((string) ($_POST['decision_reason'] ?? ''));
            if (! in_array($decision, ['Approved', 'Rejected'], true) || $decisionReason === '' || strlen($decisionReason) > 255) {
                flash('Choose approve or reject and enter a short decision reason.', 'error');
                go('?page=booking-history');}
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT status,cancel_request_status,check_in FROM bookings WHERE booking_id=? FOR UPDATE');
            $q->execute([$id]);
            $request = $q->fetch();
            if (! $request || $request['cancel_request_status'] !== 'Pending' || ! in_array($request['status'], ['Pending', 'Confirmed'], true) || ($decision === 'Approved' && $request['check_in'] <= date('Y-m-d'))) {
                $pdo->rollBack();
                flash('This request can only be approved before check-in.', 'error');
                go('?page=booking-history');}
            if ($decision === 'Approved') {
                $q = $pdo->prepare("UPDATE bookings SET status='Cancelled',cancel_request_status='Approved',cancel_decision_reason=?,cancel_decided_at=NOW(),cancelled_at=NOW() WHERE booking_id=?");
                $q->execute([$decisionReason, $id]);
                $message = 'Cancellation approved. The booking is now cancelled.';} else {
                    $q = $pdo->prepare("UPDATE bookings SET cancel_request_status='Rejected',cancel_decision_reason=?,cancel_decided_at=NOW() WHERE booking_id=?");
                    $q->execute([$decisionReason, $id]);
                    $message = 'Cancellation request rejected. The booking remains active.';}
            $pdo->commit();
            flash($message);
            go('?page=booking-detail&id=' . $id);
        }
        if ($action === 'cancel_booking') {
            $id = (int) ($_POST['booking_id'] ?? 0);
            $reasonOption = trim((string) ($_POST['cancel_reason_option'] ?? ''));
            $reasonOther = trim((string) ($_POST['cancel_reason_other'] ?? ''));
            $options = cancellation_reason_options();
            if (! in_array($reasonOption, $options, true) || ($reasonOption === 'Other' && $reasonOther === '')) {
                flash('Choose a cancellation reason and explain it if you select Other.', 'error');
                go('?page=my-booking&id=' . $id);}
            $reason = $reasonOption === 'Other' ? 'Other: ' . $reasonOther : $reasonOption;
            if (strlen($reason) > 255) {
                flash('Keep the cancellation reason under 255 characters.', 'error');
                go('?page=my-booking&id=' . $id);}
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT status,check_in,check_out FROM bookings WHERE booking_id=? AND user_id=? FOR UPDATE');
            $q->execute([$id, current_user()['user_id']]);
            $booking = $q->fetch();
            if (! $booking || ! in_array($booking['status'], ['Pending', 'Confirmed'], true)) {
                $pdo->rollBack();
                flash('This booking is already cancelled or has started/completed, so it cannot be cancelled again.', 'error');
                go('?page=my-booking&id=' . $id);}
            $q = $pdo->prepare("SELECT payment_id,amount,refund_amount,status,COALESCE(paid_at,created_at) paid_time FROM payments WHERE booking_id=? ORDER BY COALESCE(paid_at,created_at),payment_id FOR UPDATE");
            $q->execute([$id]);
            $payments = $q->fetchAll();
            $paidTotal = 0.0;
            $lastPaidAt = null;
            foreach ($payments as $payment)
                if (in_array($payment['status'], ['Paid', 'Partially Refunded', 'Refunded'], true)) {
                $paidTotal += max(0, (float) $payment['amount'] - (float) $payment['refund_amount']);
                $lastPaidAt = $payment['paid_time'];}
            $refundAmount = 0.0;
            $refundStatus = 'No Refund Due';
            if ($paidTotal > 0) {
                $checkInTime = new DateTimeImmutable($booking['check_in'] . ' 15:00:00');
                $homeQuery = $pdo->prepare('SELECT check_in_time FROM homestays WHERE homestay_id=(SELECT homestay_id FROM bookings WHERE booking_id=?)');
                $homeQuery->execute([$id]);
                $homeCheckIn = $homeQuery->fetchColumn();
                if ($homeCheckIn)
                    $checkInTime = new DateTimeImmutable($booking['check_in'] . ' ' . $homeCheckIn);
                $now = new DateTimeImmutable('now');
                $hoursUntilCheckIn = ($checkInTime->getTimestamp() - $now->getTimestamp()) / 3600;
                $hoursSincePayment = $lastPaidAt ? ($now->getTimestamp() - (new DateTimeImmutable($lastPaidAt))->getTimestamp()) / 3600 : INF;
                if ($hoursSincePayment >= 0 && $hoursSincePayment <= 24)
                    $refundAmount = $paidTotal;
                elseif ($hoursUntilCheckIn >= 168)
                    $refundAmount = $paidTotal;
                elseif ($hoursUntilCheckIn >= 72)
                    $refundAmount = $paidTotal * 0.5;
                $refundAmount = round(min($paidTotal, $refundAmount), 2);
                $refundStatus = $refundAmount > 0 ? 'Pending Approval' : 'No Refund Due';
            }
            $pdo->prepare("UPDATE payments SET status='Void' WHERE booking_id=? AND status='Pending'")->execute([$id]);
            $q = $pdo->prepare("UPDATE bookings SET status='Cancelled',cancel_request_status='None',cancel_requested_at=NULL,cancel_reason=?,cancel_decision_reason=NULL,cancel_decided_at=NULL,cancelled_at=NOW() WHERE booking_id=? AND user_id=?");
            $q->execute([$reason, $id, current_user()['user_id']]);
            if ($paidTotal > 0) {
                $q = $pdo->prepare('INSERT INTO booking_refund_requests(booking_id,cancellation_reason,requested_amount,status) VALUES(?,?,?,?)');
                $q->execute([$id, $reason, $refundAmount, $refundStatus]);}
            $pdo->commit();
            flash($paidTotal <= 0 ? 'Your unpaid booking has been cancelled. No refund is due.' : ($refundAmount > 0 ? 'Your booking is cancelled. A refund request for RM ' . number_format($refundAmount, 2) . ' is waiting for staff approval.' : 'Your booking is cancelled. The cancellation policy gives no refund for this booking.'));
            go('?page=my-booking&id=' . $id);
        }
        if ($action === 'decide_refund_request') {
            $requestId = (int) ($_POST['refund_request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $decisionReason = trim((string) ($_POST['decision_reason'] ?? ''));
            if (! in_array($decision, ['Approved', 'Rejected'], true) || ($decision === 'Rejected' && $decisionReason === '') || strlen($decisionReason) > 255) {
                flash('Rejecting a refund requires a short reason.', 'error');
                go('?page=payments-admin#refund-requests');}
            $pdo->beginTransaction();
            $q = $pdo->prepare("SELECT status FROM booking_refund_requests WHERE refund_request_id=? FOR UPDATE");
            $q->execute([$requestId]);
            $request = $q->fetch();
            if (! $request || $request['status'] !== 'Pending Approval') {
                $pdo->rollBack();
                flash('This refund request has already been reviewed.', 'error');
                go('?page=payments-admin#refund-requests');}
            $q = $pdo->prepare('UPDATE booking_refund_requests SET status=?,decision_reason=?,decided_by=?,decided_at=NOW() WHERE refund_request_id=?');
            $q->execute([$decision, $decisionReason ?: null, current_user()['user_id'], $requestId]);
            $pdo->commit();
            flash($decision === 'Approved' ? 'Refund approved. Record it as Refunded only after the money has actually been returned.' : 'Refund request rejected; the booking remains cancelled and the original payment record stays available.');
            go('?page=payments-admin#refund-requests');
        }
        if ($action === 'close_refund_request') {
            $requestId = (int) ($_POST['refund_request_id'] ?? 0);
            $q = $pdo->prepare("UPDATE booking_refund_requests SET closed_at=NOW() WHERE refund_request_id=? AND closed_at IS NULL AND status IN ('Refunded','Rejected','No Refund Due')");
            $q->execute([$requestId]);
            flash($q->rowCount() ? 'Completed refund request closed. Its details remain in the booking and payment records.' : 'This request is not ready to close.', $q->rowCount() ? 'success' : 'error');
            go('?page=payments-admin#refund-requests');
        }
        if ($action === 'record_approved_refund') {
            $requestId = (int) ($_POST['refund_request_id'] ?? 0);
            $processedReason = trim((string) ($_POST['refund_reason'] ?? ''));
            if ($processedReason === '' || strlen($processedReason) > 255) {
                flash('Enter a short note confirming how the refund was processed.', 'error');
                go('?page=payments-admin#refund-requests');}
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT booking_id,requested_amount,status FROM booking_refund_requests WHERE refund_request_id=? FOR UPDATE');
            $q->execute([$requestId]);
            $request = $q->fetch();
            if (! $request || $request['status'] !== 'Approved' || (float) $request['requested_amount'] <= 0) {
                $pdo->rollBack();
                flash('Only an approved refund with a positive amount can be marked as processed.', 'error');
                go('?page=payments-admin#refund-requests');}
            $q = $pdo->prepare("SELECT payment_id,amount,refund_amount,status FROM payments WHERE booking_id=? AND status IN ('Paid','Partially Refunded','Refunded') ORDER BY COALESCE(paid_at,created_at),payment_id FOR UPDATE");
            $q->execute([(int) $request['booking_id']]);
            $paymentRows = $q->fetchAll();
            $left = (float) $request['requested_amount'];
            foreach ($paymentRows as $payment) {
                if ($left <= 0.001)
                    break;
                $available = max(0, (float) $payment['amount'] - (float) $payment['refund_amount']);
                $portion = min($left, $available);
                if ($portion <= 0)
                    continue;
                $newRefund = round((float) $payment['refund_amount'] + $portion, 2);
                $newStatus = $newRefund + 0.001 >= (float) $payment['amount'] ? 'Refunded' : 'Partially Refunded';
                $pdo->prepare('INSERT INTO payment_refund_log(payment_id,staff_id,amount,reason) VALUES(?,?,?,?)')->execute([(int) $payment['payment_id'], current_user()['user_id'], $portion, $processedReason]);
                $pdo->prepare('UPDATE payments SET status=?,refund_amount=?,refund_reason=?,refunded_at=NOW(),remarks=?,verified_by=? WHERE payment_id=?')->execute([$newStatus, $newRefund, $processedReason, $processedReason, current_user()['user_id'], (int) $payment['payment_id']]);
                $left = round($left - $portion, 2);}
            if ($left > 0.001) {
                $pdo->rollBack();
                flash('The successful payment balance is lower than the approved refund. No refund record was changed.', 'error');
                go('?page=payments-admin#refund-requests');}
            $pdo->prepare("UPDATE booking_refund_requests SET status='Refunded',processed_by=?,processed_at=NOW() WHERE refund_request_id=?")->execute([current_user()['user_id'], $requestId]);
            $pdo->commit();
            flash('Refund marked as processed. Original payment receipts remain available.');
            go('?page=payments-admin#refund-requests');
        }
        // 可订日历：建立、编辑或移除员工封锁的日期。
        // Availability calendar: add, edit or remove staff-blocked dates.
        if ($action === 'create_block' || $action === 'update_block') {
            $blockId = (int) ($_POST['block_id'] ?? 0);
            $home = (int) ($_POST['homestay_id'] ?? 0);
            $start = $_POST['start_date'] ?? '';
            $end = $_POST['end_date'] ?? '';
            $reason = $_POST['reason'] ?? 'Other';
            $note = trim($_POST['note'] ?? '');
            if (($action === 'update_block' && ! $blockId) || ! $start || $start < date('Y-m-d') || ! $end || $end < $start || ! in_array($reason, ['Maintenance', 'Company Use', 'Other'], true)) {
                flash('Enter a valid future blocked date range and reason.', 'error');
                go('?page=blocked-date-form' . ($blockId ? '&id=' . $blockId : ''));}
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT homestay_id FROM homestays WHERE homestay_id=? FOR UPDATE');
            $lock->execute([$home]);
            if (! $lock->fetch()) {
                $pdo->rollBack();
                flash('Homestay not found.', 'error');
                go('?page=blocked-date-form' . ($blockId ? '&id=' . $blockId : ''));}
            if ($action === 'update_block') {
                $q = $pdo->prepare("SELECT block_id FROM blocked_dates WHERE block_id=? AND status='Active' FOR UPDATE");
                $q->execute([$blockId]);
                if (! $q->fetchColumn()) {
                    $pdo->rollBack();
                    flash('Active date block not found.', 'error');
                    go('?page=availability-calendar');}}
            $q = $pdo->prepare("SELECT booking_id FROM bookings WHERE homestay_id=? AND (status IN ('Confirmed','Checked-in') OR (status='Pending' AND (created_by IS NOT NULL OR booking_source<>'Online'))) AND check_in <= ? AND check_out > ? FOR UPDATE");
            $q->execute([$home, $end, $start]);
            if ($q->fetch()) {
                $pdo->rollBack();
                flash('This range overlaps an active booking.', 'error');
                go('?page=blocked-date-form' . ($blockId ? '&id=' . $blockId : ''));}
            $q = $pdo->prepare("SELECT block_id FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date<=? AND end_date>=? AND block_id<>? LIMIT 1");
            $q->execute([$home, $end, $start, $blockId]);
            if ($q->fetchColumn()) {
                $pdo->rollBack();
                flash('This range overlaps another active date block.', 'error');
                go('?page=blocked-date-form' . ($blockId ? '&id=' . $blockId : ''));}
            if ($action === 'update_block') {
                $q = $pdo->prepare("UPDATE blocked_dates SET homestay_id=?,start_date=?,end_date=?,reason=?,note=? WHERE block_id=? AND status='Active'");
                $q->execute([$home, $start, $end, $reason, $note ?: null, $blockId]);
                $success = 'Blocked dates updated.';} else {
                    $q = $pdo->prepare('INSERT INTO blocked_dates(homestay_id,created_by,start_date,end_date,reason,note) VALUES(?,?,?,?,?,?)');
                    $q->execute([$home, current_user()['user_id'], $start, $end, $reason, $note ?: null]);
                    $success = 'Dates blocked.';}
            $pdo->commit();
            flash($success);
            go('?page=availability-calendar&homestay_id=' . $home);
        }
        if ($action === 'remove_block') {
            $id = (int) ($_POST['block_id'] ?? 0);
            $q = $pdo->prepare("UPDATE blocked_dates SET status='Removed' WHERE block_id=?");
            $q->execute([$id]);
            flash('Blocked dates removed.');
            go('?page=availability-calendar');}
        // 顾客付款与评价：保存付款记录，完成入住后才可评价。
        // Customer payment and reviews: record payment and allow reviews after checkout.
        if ($action === 'submit_payment') {
            $booking = (int) ($_POST['booking_id'] ?? 0);
            $method = (string) ($_POST['payment_method'] ?? '');
            $methods = ['Credit/Debit Card', 'Online Banking', 'E-Wallet', 'Other'];
            $bank = (string) ($_POST['bank_name'] ?? '');
            $wallet = (string) ($_POST['wallet_name'] ?? '');
            $otherMethod = trim((string) ($_POST['other_payment_method'] ?? ''));
            $remarks = null;
            $banks = ['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Hong Leong Bank', 'AmBank', 'Bank Islam', 'UOB Malaysia', 'HSBC Malaysia'];
            $wallets = ["Touch 'n Go eWallet", 'GrabPay', 'Boost', 'ShopeePay'];
            $paymentReturn = '?page=payments-customer&booking_id=' . $booking . '#payment-booking-' . $booking;
            if ($method === 'Online Banking' && ! in_array($bank, $banks, true)) {
                flash('Select your bank to continue.', 'error');
                go($paymentReturn);}
            if ($method === 'E-Wallet' && ! in_array($wallet, $wallets, true)) {
                flash('Select your e-wallet to continue.', 'error');
                go($paymentReturn);}
            if ($method === 'Other' && ($otherMethod === '' || strlen($otherMethod) > 80)) {
                flash('Enter the other payment method (up to 80 characters).', 'error');
                go($paymentReturn);}
            if ($method === 'Online Banking')
                $remarks = 'Bank selected: ' . $bank;
            if ($method === 'E-Wallet')
                $remarks = 'E-wallet selected: ' . $wallet;
            if ($method === 'Other')
                $remarks = 'Other payment: ' . $otherMethod;
            $reference = 'SE-' . date('Ymd') . '-' . $booking . '-' . strtoupper(bin2hex(random_bytes(3)));
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT b.* FROM bookings b WHERE b.booking_id=? AND (b.user_id=? OR ?) FOR UPDATE');
            $q->execute([$booking, current_user()['user_id'], current_user()['role'] === 'Staff']);
            $row = $q->fetch();
            if (! $row || ! in_array($method, $methods, true) || $row['status'] === 'Cancelled') {
                $pdo->rollBack();
                flash('Choose a valid booking and payment method.', 'error');
                go($paymentReturn);}
            $q = $pdo->prepare("SELECT COALESCE(SUM(amount-refund_amount),0) FROM payments WHERE booking_id=? AND status IN ('Paid','Partially Refunded')");
            $q->execute([$booking]);
            $paid = (float) $q->fetchColumn();
            $due = (float) $row['total_price'] - $paid;
            if ($due <= 0) {
                $pdo->rollBack();
                flash('This booking is already fully paid. No further payment is due.', 'success');
                go(current_user()['role'] === 'Staff' ? '?page=booking-detail&id=' . $booking : '?page=my-booking&id=' . $booking);}
            // 未付款的网上订单不占用日期；付款前再确认没有其他有效订单冲突。
            // Online pending bookings do not hold dates; recheck conflicts before recording payment.
            $homestayLock = $pdo->prepare('SELECT homestay_id FROM homestays WHERE homestay_id=? FOR UPDATE');
            $homestayLock->execute([(int) $row['homestay_id']]);
            $conflict = $pdo->prepare("SELECT booking_id FROM bookings WHERE homestay_id=? AND booking_id<>? AND (status IN ('Confirmed','Checked-in') OR (status='Pending' AND (created_by IS NOT NULL OR booking_source<>'Online'))) AND check_in < ? AND check_out > ? FOR UPDATE");
            $conflict->execute([(int) $row['homestay_id'], $booking, $row['check_out'], $row['check_in']]);
            $blocked = $pdo->prepare("SELECT block_id FROM blocked_dates WHERE homestay_id=? AND status='Active' AND start_date < ? AND end_date >= ? FOR UPDATE");
            $blocked->execute([(int) $row['homestay_id'], $row['check_out'], $row['check_in']]);
            if ($conflict->fetch() || $blocked->fetch()) {
                $pdo->prepare("UPDATE bookings SET status='Cancelled',cancel_reason='Dates became unavailable before payment was completed',cancelled_at=NOW() WHERE booking_id=? AND status='Pending'")->execute([$booking]);
                $pdo->prepare("UPDATE payments SET status='Void',remarks='Dates became unavailable before payment was completed.' WHERE booking_id=? AND status='Pending'")->execute([$booking]);
                $pdo->commit();
                flash('These dates became unavailable before payment was completed. This booking was cancelled; choose new dates.', 'error');
                go(current_user()['role'] === 'Staff' ? '?page=booking-detail&id=' . $booking : '?page=my-booking&id=' . $booking);
            }
            $pdo->prepare("UPDATE payments SET status='Void' WHERE booking_id=? AND status='Pending'")->execute([$booking]);
            $type = $paid > 0 ? 'Balance' : 'Full';
            $q = $pdo->prepare("INSERT INTO payments(booking_id,amount,payment_type,payment_method,reference_no,status,remarks,paid_at) VALUES(?,?,?,?,?,'Paid',?,NOW())");
            $q->execute([$booking, $due, $type, $method, $reference, $remarks]);
            $paymentId = (int) $pdo->lastInsertId();
            $pdo->prepare("UPDATE bookings SET status=IF(status='Pending','Confirmed',status) WHERE booking_id=?")->execute([$booking]);
            $pdo->commit();
            flash('Payment record saved. Your booking is confirmed.');
            go('?page=payment-success&id=' . $paymentId);
        }
        if ($action === 'reject_payment') {
            $paymentId = (int) ($_POST['payment_id'] ?? 0);
            $reason = trim((string) ($_POST['rejection_reason'] ?? ''));
            if ($paymentId < 1 || $reason === '' || strlen($reason) > 255) {
                flash('Enter a rejection reason of up to 255 characters.', 'error');
                go('?page=payment-detail&id=' . $paymentId);}
            $q = $pdo->prepare("UPDATE payments SET status='Rejected',remarks=? ,verified_by=? WHERE payment_id=? AND status='Pending'");
            $q->execute(['Rejected by staff: ' . $reason, current_user()['user_id'], $paymentId]);
            flash($q->rowCount() ? 'Payment rejected. The reason is saved in payment details.' : 'This payment is no longer pending.', $q->rowCount() ? 'success' : 'error');
            go('?page=payment-detail&id=' . $paymentId);}
        if ($action === 'cancel_payment') {
            $paymentId = (int) ($_POST['payment_id'] ?? 0);
            $q = $pdo->prepare("UPDATE payments p JOIN bookings b ON b.booking_id=p.booking_id SET p.status='Void' WHERE p.payment_id=? AND p.status='Pending' AND b.user_id=?");
            $q->execute([$paymentId, current_user()['user_id']]);
            flash($q->rowCount() ? 'Pending payment cancelled.' : 'This pending payment can no longer be cancelled.', $q->rowCount() ? 'success' : 'error');
            go('?page=payments-customer');}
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
            }$q = $pdo->prepare('INSERT INTO reviews(booking_id,rating,comment,status) VALUES(?,?,?,\'Visible\') ON DUPLICATE KEY UPDATE rating=VALUES(rating),comment=VALUES(comment)');
            $q->execute([$booking, $rating, $comment]);
            flash('Your review was saved.');
            go('?page=reviews-customer');}
        if ($action === 'delete_review') {
            $reviewId = (int) ($_POST['review_id'] ?? 0);
            $pdo->beginTransaction();
            $q = $pdo->prepare("DELETE l FROM review_moderation_log l JOIN reviews r ON r.review_id=l.review_id JOIN bookings b ON b.booking_id=r.booking_id WHERE r.review_id=? AND r.is_demo=0 AND b.user_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
            $q->execute([$reviewId, current_user()['user_id']]);
            $q = $pdo->prepare("DELETE r FROM reviews r JOIN bookings b ON b.booking_id=r.booking_id WHERE r.review_id=? AND r.is_demo=0 AND b.user_id=? AND (b.special_requests IS NULL OR b.special_requests NOT LIKE 'DEMO_ASSIGNMENT_REVIEW_FIXTURE%')");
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
    } catch (Throwable $e) {
        if ($pdo && $pdo->inTransaction())
            $pdo->rollBack();
        if ($action === 'save_homestay') {
            $formId = (int) ($_POST['homestay_id'] ?? 0);
            $_SESSION['homestay_form_values'][$formId] = array_intersect_key($_POST, array_flip(['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'extra_notes', 'tone']));
            $reference = bin2hex(random_bytes(4));
            error_log('[StayEase save_homestay] reference=' . $reference . ' ' . get_class($e) . ': ' . $e->getMessage());
            try {
                stage_homestay_ai_photos($_FILES['photos'] ?? [], $formId);
            } catch (Throwable $photoError) {
                error_log('[StayEase save_homestay] photo preservation failed for reference=' . $reference . ': ' . $photoError->getMessage());}
            $reason = $e instanceof PDOException ? 'The database rejected the save.' : 'The server could not finish saving the listing.';
            flash($reason . ' Your form details and staged photos have been kept. Reference ' . $reference . '.', 'error');
            go('?page=homestay-form' . ($formId ? '&id=' . $formId : ''));
        }
        if ($action === 'generate_ai_description' && ($_POST['ai_return_page'] ?? '') === 'homestay-form') {
            $inlineId = (int) ($_POST['homestay_id'] ?? 0);
            $_SESSION['homestay_form_values'][$inlineId] = array_intersect_key($_POST, array_flip(['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'extra_notes', 'tone']));
            $_SESSION['ai_description_errors'][$inlineId] = 'The description could not be generated, but your property details are still here. Check the message and try again.';
            try {
                stage_homestay_ai_photos($_FILES['photos'] ?? [], $inlineId);
            } catch (Throwable $photoError) {
                $_SESSION['ai_description_errors'][$inlineId] = 'Your property details are preserved, but the photos could not be kept. Please select the photos again and retry.';}
            go('?page=homestay-form' . ($inlineId ? '&id=' . $inlineId : '') . '#description-editor');
        }
        flash('Could not complete that action. Check the information and try again.', 'error');
        go('?page=' . match ($action) {
            'save_homestay','set_homestay_status','delete_homestay' => 'homestays-admin','save_description','generate_ai_description' => 'ai-description','save_promotion','set_promotion_status' => 'promotions','save_pricing_rule','set_pricing_rule_status' => 'pricing-rules','create_booking','change_booking_status','decide_cancel_request' => 'booking-history','cancel_booking' => 'bookings','staff_cancel_booking','record_offline_payment' => 'booking-history','create_block','update_block','remove_block' => 'availability-calendar','submit_payment','cancel_payment' => 'payments-customer','save_review','moderate_review','reply_review' => 'reviews-customer','save_profile','change_password','deactivate_account' => 'profile',default => 'home'});
    }
}
