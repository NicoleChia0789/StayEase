<?php
/*
 * Project: StayEase
 * Module: 01 - User Management
 * Assigned Student: Chia Koh Suan
 * File: actions.php
 * Purpose: Process this module’s current POST actions.
 * 中文说明：处理顾客个人资料、密码和账号状态。
 * Included within handle_module_action() to preserve its scope.
 */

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
