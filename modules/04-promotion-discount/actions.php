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

// handle_module_action() supplies the form action and database connection.
// 表单动作名称和数据库连接由 handle_module_action() 提供。
/** @var string $action */
/** @var \PDO $pdo */

// 检查日期格式和日历日期。 / Check the date format and whether the date exists.
$validDate = static function ($date): bool {
    return is_string($date)
        && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
        && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
};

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
    // 新优惠最早明天开始。 / A new promotion can start tomorrow at the earliest.
    $firstAllowedDate = $id ? '' : date('Y-m-d', strtotime('+1 day'));
    if (! $validDate($from)) {
        $errors['valid_from'] = 'Please choose a start date.';
    } elseif ($from < $firstAllowedDate) {
        $errors['valid_from'] = 'Please choose a future start date.';
    }
    if (! $validDate($to)) {
        $errors['valid_to'] = 'Please choose an end date.';
    } elseif ($to < $firstAllowedDate) {
        $errors['valid_to'] = 'Please choose a future end date.';
    } elseif (! isset($errors['valid_from']) && $to < $from) {
        $errors['valid_to'] = 'End date must be on or after the start date.';
    }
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
    $values = array_filter(
        array_intersect_key($_POST, array_flip([
            'homestay_id', 'rule_name', 'rule_type', 'start_date', 'end_date',
            'min_nights', 'adjust_percent', 'status',
        ])),
        'is_string'
    );
    $name = $type === 'Weekend' ? 'Weekend Rate (Sat & Sun nights)' : trim($values['rule_name'] ?? '');
    $values['rule_name'] = $name;
    $type = $values['rule_type'] ?? '';
    $start = $values['start_date'] ?? '';
    $end = $values['end_date'] ?? '';
    $nights = filter_var($values['min_nights'] ?? '', FILTER_VALIDATE_INT);
    $adjust = filter_var($values['adjust_percent'] ?? '', FILTER_VALIDATE_FLOAT);
    $status = $values['status'] ?? 'Active';
    $errors = [];

    $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
    if ($name === '' || $nameLength > 100) {
        $errors['rule_name'] = 'Enter a rule name up to 100 characters.';
    }
    if (! in_array($type, ['Seasonal', 'Weekend', 'Long Stay'], true)) {
        $errors['rule_type'] = 'Choose a pricing rule type.';
    }
    if ($adjust === false || $adjust < -100 || $adjust > 300) {
        $errors['adjust_percent'] = 'Enter a percentage from -100 to 300.';
    }
    if (! in_array($status, ['Active', 'Inactive'], true)) {
        $errors['status'] = 'Choose Active or Inactive.';
    }

    // 季节规则最早明天开始。 / A seasonal rule can start tomorrow at the earliest.
    if ($type === 'Seasonal') {
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        if (! $validDate($start)) {
            $errors['start_date'] = 'Please choose a start date.';
        } elseif ($start < $tomorrow) {
            $errors['start_date'] = 'Please choose a future start date.';
        }
        if (! $validDate($end)) {
            $errors['end_date'] = 'Please choose an end date.';
        } elseif ($end < $tomorrow) {
            $errors['end_date'] = 'Please choose a future end date.';
        } elseif (! isset($errors['start_date']) && $end < $start) {
            $errors['end_date'] = 'End date must be on or after the start date.';
        }
    }
    if ($type === 'Long Stay' && ($nights === false || $nights < 1 || $nights > 255)) {
        $errors['min_nights'] = 'Enter a minimum stay of 1 to 255 nights.';
    }

    $homeExists = true;
    if ($home > 0) {
        $homeQuery = $pdo->prepare('SELECT 1 FROM homestays WHERE homestay_id=?');
        $homeQuery->execute([$home]);
        $homeExists = (bool) $homeQuery->fetchColumn();
    }
    if ($home < 0 || ! $homeExists) {
        $errors['homestay_id'] = 'Choose an existing homestay or All Homestays.';
    }
    if ($status === 'Active' && in_array($type, ['Weekend', 'Seasonal', 'Long Stay'], true) && ! isset($errors['rule_type'])) {
        $scopeSql = $home > 0 ? 'homestay_id=?' : 'homestay_id IS NULL';
        $params = $home > 0 ? [$type, $home, $id] : [$type, $id];
        $duplicateSql = "SELECT rule_id FROM pricing_rules WHERE status='Active' AND deleted_at IS NULL AND rule_type=? AND $scopeSql AND rule_id<>?";
        if ($type === 'Weekend') {
            $q = $pdo->prepare($duplicateSql . ' LIMIT 1');
            $q->execute($params);
            if ($q->fetchColumn()) $errors['rule_type'] = 'An active Weekend rule already exists for this scope. Edit it or deactivate it before adding another.';
        } elseif ($type === 'Long Stay' && $nights !== false) {
            $q = $pdo->prepare($duplicateSql . ' AND min_nights=? LIMIT 1');
            $q->execute(array_merge($params, [$nights]));
            if ($q->fetchColumn()) $errors['min_nights'] = 'An active Long Stay rule already uses this minimum-night requirement for this scope.';
        } elseif ($type === 'Seasonal' && ! isset($errors['start_date']) && ! isset($errors['end_date'])) {
            $q = $pdo->prepare($duplicateSql . ' AND start_date<=? AND end_date>=? LIMIT 1');
            $q->execute(array_merge($params, [$end, $start]));
            if ($q->fetchColumn()) $errors['start_date'] = 'These dates overlap another active Seasonal rule in this scope. Choose different dates or edit that rule.';
        }
    }

    // 返回同一个表单，并保留已填写的资料。 / Return to the same form with its entered values.
    if ($errors) {
        $_SESSION['pricing_rule_form'][$id] = ['errors' => $errors, 'values' => $values];
        go('?page=pricing-rule-form' . ($id ? '&id=' . $id : ''));
    }

    $start = $type === 'Seasonal' ? $start : null;
    $end = $type === 'Seasonal' ? $end : null;
    $nights = $type === 'Long Stay' ? $nights : null;
    $home = $home ?: null;
    if ($id) {
        $q = $pdo->prepare('UPDATE pricing_rules SET homestay_id=?,rule_name=?,rule_type=?,start_date=?,end_date=?,min_nights=?,adjust_percent=?,status=? WHERE rule_id=?');
        $q->execute([$home, $name, $type, $start, $end, $nights, $adjust, $status, $id]);
    } else {
        $q = $pdo->prepare('INSERT INTO pricing_rules(homestay_id,rule_name,rule_type,start_date,end_date,min_nights,adjust_percent,status) VALUES(?,?,?,?,?,?,?,?)');
        $q->execute([$home, $name, $type, $start, $end, $nights, $adjust, $status]);
    }

    flash('Pricing rule saved.');
    go('?page=pricing-rules');
}

if ($action === 'set_pricing_rule_status') {
    $id = (int) ($_POST['rule_id'] ?? 0);
    $status = ($_POST['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active';
    if ($status === 'Active') {
        $q = $pdo->prepare('SELECT * FROM pricing_rules WHERE rule_id=? AND deleted_at IS NULL');
        $q->execute([$id]);
        $rule = $q->fetch();
        if ($rule) {
            $home = (int) ($rule['homestay_id'] ?? 0);
            $scope = $home > 0 ? 'homestay_id=?' : 'homestay_id IS NULL';
            $params = [$rule['rule_type']];
            if ($home > 0) $params[] = $home;
            $params[] = $id;
            $duplicate = "SELECT rule_id FROM pricing_rules WHERE status='Active' AND deleted_at IS NULL AND rule_type=? AND $scope AND rule_id<>?";
            if ($rule['rule_type'] === 'Weekend') $duplicate .= ' LIMIT 1';
            if ($rule['rule_type'] === 'Seasonal') { $duplicate .= ' AND start_date<=? AND end_date>=? LIMIT 1'; $params[] = $rule['end_date']; $params[] = $rule['start_date']; }
            if ($rule['rule_type'] === 'Long Stay') { $duplicate .= ' AND min_nights=? LIMIT 1'; $params[] = $rule['min_nights']; }
            $check = $pdo->prepare($duplicate);
            $check->execute($params);
            if ($check->fetchColumn()) {
                flash('This rule cannot be activated because an active rule already conflicts in the same scope.', 'error');
                go('?page=pricing-rules');
            }
        }
    }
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
