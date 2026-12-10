<?php
/*
 * Project: StayEase
 * Module: 02 - Homestay Management
 * Assigned Student: Chia Koh Suan
 * File: actions.php
 * Purpose: Process this module’s current POST actions.
 * 中文说明：处理房源资料、设施、照片与 AI 描述。
 * Included within handle_module_action() to preserve its scope.
 */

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
    $q = $pdo->prepare('SELECT COUNT(*) FROM homestay_images WHERE homestay_id=? AND is_cover=TRUE');
    $q->execute([$id]);
    if ((int) $q->fetchColumn() === 0) {
        $q = $pdo->prepare('SELECT image_id FROM homestay_images WHERE homestay_id=? ORDER BY sort_order,image_id LIMIT 1');
        $q->execute([$id]);
        if ($nextCover = $q->fetchColumn())
            $pdo->prepare('UPDATE homestay_images SET is_cover=TRUE WHERE image_id=?')->execute([$nextCover]);}
    $pdo->commit();
    $path = (string) $relative;
    if (str_starts_with($path, 'uploads/homestays/' . $id . '/')) {
        $file = dirname(__DIR__, 2) . '/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        if (is_file($file))
            @unlink($file);}
    flash('Property photo removed.');
    go('?page=homestay-form&id=' . $id . '#description-editor');
}

if ($action === 'add_facility') {
    $id = (int) ($_POST['homestay_id'] ?? 0);
    $labels = array_values(array_filter(array_map('trim', (array) ($_POST['new_facilities'] ?? []))));
    if (! $labels) {
        $singleLabel = trim((string) ($_POST['new_facility'] ?? ''));
        if ($singleLabel !== '')
            $labels[] = $singleLabel;
    }
    $formFields = ['name', 'state', 'state_other', 'city', 'city_other', 'address', 'description', 'bedrooms', 'bathrooms', 'capacity', 'base_price', 'status', 'check_in_time', 'check_out_time', 'tags', 'tone'];
    $_SESSION['homestay_form_values'][$id] = array_intersect_key($_POST, array_flip($formFields));
    try {
        stage_homestay_ai_photos($_FILES['photos'] ?? [], $id);} catch (Throwable $e) {
        }
    if (! $labels) {
        flash('Enter a facility name up to 30 characters. Your form entries are kept.', 'error');
        go('?page=homestay-form' . ($id ? '&id=' . $id : '') . '#property-details');}
    $tagIds = [];
    foreach ($labels as $label) {
        $tag = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '_', $label), '_'));
        if ($tag === '' || strlen($tag) > 30) {
            flash('Each facility name must be between 1 and 30 characters. Your form entries are kept.', 'error');
            go('?page=homestay-form' . ($id ? '&id=' . $id : '') . '#property-details');
        }
        if (db_driver($pdo) === 'pgsql') {
            $pdo->prepare('INSERT INTO tags(tag_name,is_custom) VALUES(?,TRUE) ON CONFLICT (tag_name) DO UPDATE SET is_custom=TRUE')->execute([$tag]);
        } else {
            $pdo->prepare('INSERT INTO tags(tag_name,is_custom) VALUES(?,1) ON DUPLICATE KEY UPDATE is_custom=1')->execute([$tag]);
        }
        $q = $pdo->prepare('SELECT tag_id FROM tags WHERE tag_name=?');
        $q->execute([$tag]);
        $tagIds[] = (int) $q->fetchColumn();
    }
    $values = $_SESSION['homestay_form_values'][$id];
    $values['tags'] = array_values(array_unique(array_merge(array_map('intval', (array) ($values['tags'] ?? [])), $tagIds)));
    $_SESSION['homestay_form_values'][$id] = $values;
    flash(count($tagIds) === 1 ? 'Facility added and selected. It is now available in homestay filters.' : count($tagIds) . ' facilities added and selected. They are now available in homestay filters.');
    go('?page=homestay-form' . ($id ? '&id=' . $id : '') . '#property-details');
}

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
            $id = db_last_insert_id($pdo, 'homestays', 'homestay_id');}
    if ($removePhotoIds) {
        $marks = implode(',', array_fill(0, count($removePhotoIds), '?'));
        $q = $pdo->prepare("SELECT image_path FROM homestay_images WHERE homestay_id=? AND image_id IN ($marks)");
        $q->execute(array_merge([$id], $removePhotoIds));
        $removedPhotoPaths = $q->fetchAll(PDO::FETCH_COLUMN);
        $q = $pdo->prepare("DELETE FROM homestay_images WHERE homestay_id=? AND image_id IN ($marks)");
        $q->execute(array_merge([$id], $removePhotoIds));
        $q = $pdo->prepare('SELECT COUNT(*) FROM homestay_images WHERE homestay_id=? AND is_cover=TRUE');
        $q->execute([$id]);
        if ((int) $q->fetchColumn() === 0) {
            $q = $pdo->prepare('SELECT image_id FROM homestay_images WHERE homestay_id=? ORDER BY sort_order,image_id LIMIT 1');
            $q->execute([$id]);
            $nextCover = $q->fetchColumn();
            if ($nextCover)
                $pdo->prepare('UPDATE homestay_images SET is_cover=TRUE WHERE image_id=?')->execute([$nextCover]);}}
    $image = trim($_POST['image_path'] ?? '');
    if (! $photos && $image !== '') {
        $q = $pdo->prepare('SELECT image_id FROM homestay_images WHERE homestay_id=? AND is_cover=TRUE LIMIT 1');
        $q->execute([$id]);
        $imgId = $q->fetchColumn();
        if ($imgId) {
            $u = $pdo->prepare('UPDATE homestay_images SET image_path=? WHERE image_id=?');
            $u->execute([$image, $imgId]);
        } else {
            $u = $pdo->prepare('INSERT INTO homestay_images(homestay_id,image_path,is_cover,sort_order) VALUES(?,?,TRUE,0)');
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
            $file = dirname(__DIR__, 2) . '/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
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
