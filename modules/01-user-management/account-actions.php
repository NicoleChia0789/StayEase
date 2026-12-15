<?php
/*
 * Project: StayEase
 * Module: 01 - User Management
 * Assigned Student: Chia Koh Suan
 * File: account-actions.php
 * Purpose: Register and manage customer accounts.
 * 中文说明：处理顾客注册、资料管理与密码重设动作。
 */

if ($action === 'register') {
    $name = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = normalize_signup_phone((string) ($_POST['phone'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (! $pdo || ! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $phone || strlen($password) < 8 || $password !== $confirm) {
        flash('Use a Malaysian mobile number in +6012-3456789 format and matching passwords of at least 8 characters.', 'error');
        go('?page=register');
    }
    try {
        $st = $pdo->prepare("INSERT INTO users(full_name,email,password_hash,phone,role,status) VALUES(?,?,?,?, 'User','Active')");
        $st->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone]);
        flash('Your account is ready. Sign in to start exploring.');
        go('?page=login' . (! empty($_POST['next']) ? '&next=' . rawurlencode((string) $_POST['next']) : ''));
    } catch (Throwable $e) {
        flash('That email is already registered.', 'error');
        go('?page=register');
    }
}
if ($action === 'forgot_password') {
    // 忘记密码时用邮箱找到顾客账号并更新密码。
    // Find the customer account by email and update its password.
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    if (! $pdo || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || $password !== $confirm) {
        flash('Enter a valid email and matching passwords with at least 8 characters.', 'error');
        go('?page=forgot-password');
    }

    $q = $pdo->prepare("SELECT user_id FROM users WHERE LOWER(email)=? AND role='User' AND status='Active' LIMIT 1");
    $q->execute([$email]);
    $account = $q->fetch();

    if ($account) {
        $save = $pdo->prepare('UPDATE users SET password_hash=? WHERE user_id=?');
        $save->execute([password_hash($password, PASSWORD_DEFAULT), (int) $account['user_id']]);
        $updated = $save->rowCount() > 0;
    } else {
        $updated = false;
    }

    flash($updated ? 'Password updated. You can sign in now.' : 'No active customer account was found for that email.', $updated ? 'success' : 'error');
    go('?page=login');
}
if ($action === 'reset_customer_password') {
    if (! current_user() || current_user()['role'] !== 'Staff') {
        http_response_code(403);
        exit('Staff access only.');}
    $id = (int) ($_POST['user_id'] ?? 0);
    $password = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (! $pdo || strlen($password) < 8 || $password !== $confirm) {
        flash('Use matching temporary passwords with at least 8 characters.', 'error');
        go('?page=customer-detail&id=' . $id);}
    $q = $pdo->prepare("UPDATE users SET password_hash=? WHERE user_id=? AND role='User'");
    $q->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    flash($q->rowCount() ? 'Customer password reset. Share the temporary password privately.' : 'Customer account not found.', 'error');
    go('?page=customer-detail&id=' . $id);
}
if (in_array($action, ['create_customer', 'update_customer', 'toggle_customer_status'], true)) {
    if (! current_user() || current_user()['role'] !== 'Staff') {
        http_response_code(403);
        exit('Staff access only.');
    }
    if (! $pdo) {
        flash('Customer management needs an available database.', 'error');
        go('?page=customers');
    }
    try {
        if ($action === 'create_customer') {
            $name = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $phone = normalize_malaysia_phone((string) ($_POST['phone'] ?? ''));
            $password = $_POST['password'] ?? '';
            if (! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $phone || strlen($password) < 8) {
                flash('Enter a valid name, email and Malaysian mobile number. The temporary password must be at least 8 characters.', 'error');
                go('?page=customer-form');
            }
            $q = $pdo->prepare("INSERT INTO users(full_name,email,password_hash,phone,role,status) VALUES(?,?,?,?, 'User','Active')");
            $q->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone]);
            flash('Customer account created. Share the temporary password with the customer securely.');
            go('?page=customer-detail&id=' . (int) $pdo->lastInsertId());
        }
        $id = (int) ($_POST['user_id'] ?? 0);
        $check = $pdo->prepare("SELECT user_id FROM users WHERE user_id=? AND role='User'");
        $check->execute([$id]);
        if (! $check->fetchColumn()) {
            flash('Customer account not found.', 'error');
            go('?page=customers');
        }
        if ($action === 'update_customer') {
            $name = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $phone = trim($_POST['phone'] ?? '');
            $phone = normalize_malaysia_phone((string) ($_POST['phone'] ?? ''));
            if (! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $phone) {
                flash('Enter a valid name, email and Malaysian mobile number.', 'error');
                go('?page=customer-detail&id=' . $id);
            }
            $q = $pdo->prepare('UPDATE users SET full_name=?,email=?,phone=? WHERE user_id=? AND role=\'User\'');
            $q->execute([$name, $email, $phone, $id]);
            flash('Customer details updated.');
            go('?page=customer-detail&id=' . $id);
        }
        $status = ($_POST['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active';
        if ($status === 'Inactive') {
            $staffPassword = $_POST['staff_password'] ?? '';
            $credentials = $pdo->prepare("SELECT password_hash FROM users WHERE user_id=? AND role='Staff' AND status='Active'");
            $credentials->execute([(int) current_user()['user_id']]);
            $staffHash = $credentials->fetchColumn();
            if (! is_string($staffPassword) || ! $staffHash || ! password_verify($staffPassword, $staffHash)) {
                flash('Enter your current staff password to deactivate this customer account.', 'error');
                go('?page=customer-detail&id=' . $id);
            }
        }
        $q = $pdo->prepare("UPDATE users SET status=? WHERE user_id=? AND role='User'");
        $q->execute([$status, $id]);
        flash($status === 'Inactive' ? 'Customer account deactivated. Existing booking history was kept.' : 'Customer account reactivated.');
        go('?page=customer-detail&id=' . $id);
    } catch (PDOException $e) {
        flash($e->getCode() === '23000' ? 'That email address is already used by another account.' : 'Could not save the customer account. Please try again.', 'error');
        go($action === 'create_customer' ? '?page=customer-form' : '?page=customer-detail&id=' . (int) ($_POST['user_id'] ?? 0));
    }
}
