<?php
/*
 * Project: StayEase
 * Module: 01 - User Management
 * Assigned Student: Chia Koh Suan
 * File: pages.php
 * Purpose: Render this module’s existing route templates.
 * 中文说明：用户账号、个人资料与账号状态页面。
 * Route names and form actions are preserved.
 */
?>
<?php if ($page === 'profile') :
    $q = $pdo ? $pdo->prepare('SELECT full_name,email,phone,travel_preference,created_at,status FROM users WHERE user_id=?') : null;
    $profile = null;
    if ($q) {
        $q->execute([current_user()['user_id']]);
        $profile = $q->fetch();
    }
    ?>
<div class="screen-title profile-page-title"><div><span class="eyebrow">STAYEASE MEMBER</span><h1><?= esc(explode(' ', trim($profile['full_name'] ?? 'Member'))[0])?>’s profile</h1><p>Personal details, password and account controls.</p></div></div>
<?php if ($profile) :
    ?><section class="mock-panel profile-member-card"><span class="profile-member-avatar"><?= esc(strtoupper(substr(preg_replace('/\s+/', '', $profile['full_name']), 0, 2)))?></span><div><h2><?= esc($profile['full_name'])?></h2><p>StayEase member · <?= esc($profile['email'])?></p></div><a class="mock-button outline" href="#profile-details">Edit profile</a></section><section class="mock-panel spaced" id="profile-details"><div class="panel-heading"><div><h2>Personal details</h2><p>Customer ID <?= display_public_id('USR', current_user()['user_id'])?> · Member since <?= esc(date('j M Y', strtotime($profile['created_at'])))?></p></div><span class="pill <?= $profile['status'] === 'Active' ? 'active' : 'inactive' ?>"><?= esc($profile['status'])?></span></div><form class="customer-form profile-details-grid" method="post"><input type="hidden" name="action" value="save_profile"><label class="mock-field"><span>FULL NAME</span><input name="full_name" autocomplete="name" value="<?= esc($profile['full_name'])?>" maxlength="100" required></label><label class="mock-field"><span>EMAIL</span><input type="email" name="email" autocomplete="email" value="<?= esc($profile['email'])?>" maxlength="100" required></label><label class="mock-field"><span>PHONE</span><input name="phone" autocomplete="tel" value="<?= esc(display_malaysia_phone((string) $profile['phone']))?>" maxlength="20" required></label><label class="mock-field"><span>TRAVEL PREFERENCE</span><input name="travel_preference" value="<?= esc($profile['travel_preference'] ?? '')?>" maxlength="255" placeholder="Beachfront · Relaxing"></label><button class="mock-button primary profile-save-button">Save profile</button></form></section>
<section class="mock-panel form-narrow spaced" id="password">
    <h2>Change password</h2>
    <p class="panel-copy">Use your current password to set a new one. Passwords need at least 8 characters.</p>
    <form class="customer-form" method="post">
        <input type="hidden" name="action" value="change_password">
        <label class="mock-field">
            <span>CURRENT PASSWORD</span>
            <input type="password" name="current_password" autocomplete="current-password" data-password-toggle required>
        </label>
        <label class="mock-field">
            <span>NEW PASSWORD</span>
            <input type="password" name="new_password" minlength="8" autocomplete="new-password" data-password-toggle required>
        </label>
        <label class="mock-field">
            <span>CONFIRM NEW PASSWORD</span>
            <input type="password" name="confirm_password" minlength="8" autocomplete="new-password" data-password-toggle required>
        </label>
        <button class="mock-button primary">Change password</button>
    </form>
</section>
<?php if (current_user()['role'] === 'User') :
    ?><section class="mock-panel form-narrow spaced account-danger-zone" id="deactivate"><h2>Deactivate customer account</h2><p class="panel-copy">You will be signed out and will no longer be able to book. Your existing booking history will be retained.</p><form class="customer-form" method="post" onsubmit="return confirm('Deactivate your StayEase account? You can contact staff to reactivate it.')"><input type="hidden" name="action" value="deactivate_account"><label class="mock-field"><span>CONFIRM WITH YOUR CURRENT PASSWORD</span><input type="password" name="current_password" autocomplete="current-password" data-password-toggle required></label><button class="mock-button danger">Deactivate my account</button></form></section><?php endif;?><?php endif;?>

<?php endif; ?>
