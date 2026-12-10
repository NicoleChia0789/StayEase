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
require_once __DIR__ . '/modules/02-homestay-management/functions.php';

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
$moduleActionFiles = [
    'save_profile' => '01-user-management',
    'change_password' => '01-user-management',
    'deactivate_account' => '01-user-management',
    'remove_staged_photo' => '02-homestay-management',
    'remove_homestay_photo' => '02-homestay-management',
    'add_facility' => '02-homestay-management',
    'save_homestay' => '02-homestay-management',
    'delete_homestay' => '02-homestay-management',
    'set_homestay_status' => '02-homestay-management',
    'generate_ai_description' => '02-homestay-management',
    'save_description' => '02-homestay-management',
    'save_promotion' => '04-promotion-discount',
    'set_promotion_status' => '04-promotion-discount',
    'delete_promotion' => '04-promotion-discount',
    'save_pricing_rule' => '04-promotion-discount',
    'set_pricing_rule_status' => '04-promotion-discount',
    'delete_pricing_rule' => '04-promotion-discount',
    'create_booking' => '03-booking-availability',
    'change_booking_status' => '03-booking-availability',
    'staff_cancel_booking' => '03-booking-availability',
    'decide_cancel_request' => '03-booking-availability',
    'cancel_booking' => '03-booking-availability',
    'create_block' => '03-booking-availability',
    'update_block' => '03-booking-availability',
    'remove_block' => '03-booking-availability',
    'record_offline_payment' => '05-payment-management',
    'decide_refund_request' => '05-payment-management',
    'close_refund_request' => '05-payment-management',
    'record_approved_refund' => '05-payment-management',
    'submit_payment' => '05-payment-management',
    'reject_payment' => '05-payment-management',
    'cancel_payment' => '05-payment-management',
    'save_review' => '06-rating-reviews',
    'delete_review' => '06-rating-reviews',
    'moderate_review' => '06-rating-reviews',
    'reply_review' => '06-rating-reviews',
];
$module = $moduleActionFiles[$action] ?? null;
if ($module !== null) {
    require __DIR__ . '/modules/' . $module . '/actions.php';
    return;
}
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
