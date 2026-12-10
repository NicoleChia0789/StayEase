<?php
/*
 * Project: StayEase
 * Module: 04 - Promotion and Discount
 * Assigned Student: Edalene Tay Xin Lei
 * File: actions.php
 * Purpose: Process this module’s current POST actions.
 * 中文说明：处理优惠码与定价规则。
 * Included within handle_module_action() to preserve its scope.
 */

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
    $q = $pdo->prepare("UPDATE promo_codes SET status='Inactive',deleted_at=CURRENT_TIMESTAMP WHERE promo_id=? AND deleted_at IS NULL");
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
    $q = $pdo->prepare("UPDATE pricing_rules SET status='Inactive',deleted_at=CURRENT_TIMESTAMP WHERE rule_id=? AND deleted_at IS NULL");
    $q->execute([$id]);
    flash($q->rowCount() ? 'Pricing rule removed from the active list.' : 'This pricing rule was already removed.', $q->rowCount() ? 'success' : 'error');
    go('?page=pricing-rules');}
