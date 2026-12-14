<?php
/*
 * Project: StayEase
 * Module: 04 - Promotion and Discount
 * Assigned Student: Edalene Tay Xin Lei
 * File: pages.php
 * Purpose: Render this module’s existing route templates.
 * 中文说明：优惠码与定价规则页面。
 * Route names and form actions are preserved.
 */
// live-modules.php supplies the page route and prepared data for this template.
// live-modules.php 提供当前页面名称和预先读取的资料。
/** @var string $page */
/** @var \PDO|null $pdo */
/** @var array $promos */
/** @var array $promotionOld */
/** @var array $homestays */
/** @var array $homestayFilterOptions */
?>
<?php if ($page === 'promotions') : ?>
<div class="screen-title"><div><span class="eyebrow">PROMOTION MANAGEMENT</span><h1>Promotions</h1><p>Manage public discount codes and redemption limits.</p></div><a class="mock-button primary" href="?page=promotion-form">＋ Create promotion</a></div><section class="mock-panel"><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>CODE</th><th>DISCOUNT</th><th>VALID DATES</th><th>REDEMPTIONS</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><?php foreach ($promos as $p) :
    ?><tr><td><b><?= esc($p['code'])?></b><small class="table-subtext"><?= esc(trim(preg_replace('/\s*\(expired\)/i', '', (string) $p['description'])))?></small></td><td><?= esc($p['discount_type'] === 'Percent' ? $p['discount_value'] . '%' : 'RM ' . number_format((float) $p['discount_value'], 2))?></td><td><?= esc($p['valid_from'])?> – <?= esc($p['valid_to'])?></td><td><?= (int) $p['used']?> / <?= (int) $p['usage_limit']?></td><td><?php $promoState = $p['status'];
    if ($promoState === 'Active' && (int) $p['used'] >= (int) $p['usage_limit'])
        $promoState = 'Fully redeemed';
    elseif ($promoState === 'Active' && $p['valid_to'] < date('Y-m-d'))
        $promoState = 'Expired';?><span class="status-chip status-<?= strtolower(str_replace(' ', '-', esc($promoState)))?>"><?= esc($promoState)?></span></td><td><a class="mock-button outline table-action-button" href="?page=promotion-form&id=<?= (int) $p['promo_id']?>">Edit</a><form class="inline-form" method="post"><input type="hidden" name="action" value="set_promotion_status"><input type="hidden" name="promo_id" value="<?= (int) $p['promo_id']?>"><input type="hidden" name="status" value="<?= $p['status'] === 'Active' ? 'Inactive' : 'Active'?>"><button class="text-link status-action <?= $p['status'] === 'Active' ? 'action-deactivate' : 'action-activate'?>"><?= $p['status'] === 'Active' ? 'Deactivate' : 'Activate'?></button></form><form class="inline-form" method="post" onsubmit="return confirm('Remove this promotion from the staff list? Existing bookings will keep their promotion history.')"><input type="hidden" name="action" value="delete_promotion"><input type="hidden" name="promo_id" value="<?= (int) $p['promo_id']?>"><button class="text-link danger-link">Delete</button></form></td></tr><?php endforeach;?><?php if (! $promos) :
        ?><tr><td colspan="6">No promotions created yet.</td></tr><?php endif;?></tbody></table></div></section>

<?php endif; ?>

<?php if ($page === 'promotion-form') :
    $p = $livePromo ?: ['promo_id' => 0, 'code' => '', 'description' => '', 'discount_type' => 'Percent', 'discount_value' => '', 'min_nights' => 1, 'min_amount' => 0, 'valid_from' => '', 'valid_to' => '', 'usage_limit' => 100, 'status' => 'Active'];
    $p = array_merge($p, $promotionOld);
    $promotionFirstDate = $p['promo_id'] ? '' : date('Y-m-d', strtotime('+1 day'));
?>
<div class="screen-title"><div><span class="eyebrow">PROMOTION MANAGEMENT</span><h1><?= $p['promo_id'] ? 'Edit promotion' : 'Create promotion'?></h1></div></div><form class="mock-panel form-narrow customer-form promotion-form" method="post"><input type="hidden" name="action" value="save_promotion"><input type="hidden" name="promo_id" value="<?= (int) $p['promo_id']?>"><div class="mock-form-grid"><label class="mock-field"><span>CODE</span><input name="code" value="<?= esc($p['code'])?>" maxlength="30" minlength="3" pattern="[A-Za-z0-9_-]{3,30}" required><small>3–30 letters or numbers, hyphen, underscore · e.g. STAY20</small><?php if (isset($promotionErrors['code'])) :
    ?><small class="field-error"><?= esc($promotionErrors['code'])?></small><?php endif;?></label><label class="mock-field"><span>DISCOUNT TYPE</span><select name="discount_type"><option value="Percent" <?= $p['discount_type'] === 'Percent' ? 'selected' : ''?>>Percentage</option><option value="Fixed" <?= $p['discount_type'] === 'Fixed' ? 'selected' : ''?>>Fixed RM</option></select><?php if (isset($promotionErrors['discount_type'])) :
        ?><small class="field-error"><?= esc($promotionErrors['discount_type'])?></small><?php endif;?></label><label class="mock-field"><span>DISCOUNT VALUE</span><input type="number" name="discount_value" min="0.01" max="<?= $p['discount_type'] === 'Percent' ? 100 : 1000?>" step="0.01" value="<?= esc($p['discount_value'])?>" required><small data-discount-help><?= $p['discount_type'] === 'Percent' ? 'Percentage: 1–100% (e.g. 20).' : 'Fixed amount: RM 0.01–RM 1,000 (e.g. 50).' ?></small><?php if (isset($promotionErrors['discount_value'])) :
            ?><small class="field-error"><?= esc($promotionErrors['discount_value'])?></small><?php endif;?></label><label class="mock-field"><span>MINIMUM NIGHTS</span><input type="number" name="min_nights" min="1" max="255" value="<?= (int) $p['min_nights']?>" required><small>Allowed: 1–255 nights.</small><?php if (isset($promotionErrors['min_nights'])) :
                ?><small class="field-error"><?= esc($promotionErrors['min_nights'])?></small><?php endif;?></label><label class="mock-field"><span>MINIMUM AMOUNT (RM)</span><input type="number" name="min_amount" min="0" max="100000" step="0.01" value="<?= esc($p['min_amount'])?>"><small>Allowed: RM 0–RM 100,000.</small><?php if (isset($promotionErrors['min_amount'])) :
                    ?><small class="field-error"><?= esc($promotionErrors['min_amount'])?></small><?php endif;?></label><label class="mock-field"><span>REDEMPTION LIMIT</span><input type="number" name="usage_limit" min="1" max="100000" value="<?= (int) $p['usage_limit']?>" required><small>Allowed: 1–100,000 uses.</small><?php if (isset($promotionErrors['usage_limit'])) :
                        ?><small class="field-error"><?= esc($promotionErrors['usage_limit'])?></small><?php endif;?></label>
    <label class="mock-field">
        <span>VALID FROM</span>
        <input type="date" name="valid_from" value="<?= esc($p['valid_from']) ?>"
            <?= $promotionFirstDate ? 'min="' . esc($promotionFirstDate) . '"' : '' ?>
            data-range-start data-required-message="Please choose a start date."
            data-min-message="Please choose a future start date." required
            <?= isset($promotionErrors['valid_from']) ? 'aria-invalid="true"' : '' ?>>
        <?php if (isset($promotionErrors['valid_from'])) : ?>
            <small class="field-error" data-validation-message role="alert"><?= esc($promotionErrors['valid_from']) ?></small>
        <?php endif; ?>
    </label>
    <label class="mock-field">
        <span>VALID UNTIL</span>
        <input type="date" name="valid_to" value="<?= esc($p['valid_to']) ?>"
            <?= $promotionFirstDate ? 'min="' . esc($promotionFirstDate) . '"' : '' ?>
            data-range-end data-required-message="Please choose an end date."
            data-min-message="Please choose a future end date." required
            <?= isset($promotionErrors['valid_to']) ? 'aria-invalid="true"' : '' ?>>
        <?php if (isset($promotionErrors['valid_to'])) : ?>
            <small class="field-error" data-validation-message role="alert"><?= esc($promotionErrors['valid_to']) ?></small>
        <?php endif; ?>
    </label>
</div><label class="mock-field"><span>DESCRIPTION</span><input name="description" value="<?= esc($p['description'])?>" maxlength="255"><small>Optional · maximum 255 characters.</small></label><label class="mock-field"><span>STATUS</span><select name="status"><option <?= $p['status'] === 'Active' ? 'selected' : ''?>>Active</option><option <?= $p['status'] === 'Inactive' ? 'selected' : ''?>>Inactive</option></select><?php if (isset($promotionErrors['status'])) :
                                    ?><small class="field-error"><?= esc($promotionErrors['status'])?></small><?php endif;?></label><button class="mock-button primary">Save promotion</button><a class="mock-button outline" href="?page=promotions">Cancel</a></form>

<?php endif; ?>

<?php if (in_array($page, ['pricing-rules', 'pricing-rule-form'], true)) : ?>
<?php
    $pricingHomeFilter = max(0, (int) ($_GET['homestay_id'] ?? 0));
    $rules = [];
    if ($pdo) {
        if ($pricingHomeFilter > 0) {
            $ruleQuery = $pdo->prepare('SELECT r.*,h.name homestay FROM pricing_rules r LEFT JOIN homestays h ON h.homestay_id=r.homestay_id WHERE r.deleted_at IS NULL AND (r.homestay_id IS NULL OR r.homestay_id=0 OR r.homestay_id=?) ORDER BY r.created_at DESC');
            $ruleQuery->execute([$pricingHomeFilter]);
            $rules = $ruleQuery->fetchAll();
        } else {
            $rules = stayease_timed_query($pdo, 'SELECT r.*,h.name homestay FROM pricing_rules r LEFT JOIN homestays h ON h.homestay_id=r.homestay_id WHERE r.deleted_at IS NULL ORDER BY r.created_at DESC')->fetchAll();
        }
    }
    $pr = $liveRule ?: ['rule_id' => 0, 'homestay_id' => '', 'rule_name' => '', 'rule_type' => 'Seasonal', 'start_date' => '', 'end_date' => '', 'min_nights' => '', 'adjust_percent' => '', 'status' => 'Active'];?><div class="screen-title"><div><span class="eyebrow">PROMOTION MANAGEMENT</span><h1><?= $page === 'pricing-rule-form' ? ($pr['rule_id'] ? 'Edit pricing rule' : 'Add pricing rule') : 'Pricing rules'?></h1><p>Set seasonal and weekend prices or a long-stay discount used during booking estimates.</p></div><?php if ($page === 'pricing-rules') :
        ?><a class="mock-button primary" href="?page=pricing-rule-form"><?= $pr['rule_id'] ? '＋ Add pricing rule' : '＋ Add pricing rule'?></a><?php endif;?></div><?php if ($page === 'pricing-rules') :?>
<form class="toolbar-row staff-pricing-filter" method="get">
    <input type="hidden" name="page" value="pricing-rules">
    <label class="mock-field"><span>SHOW RULES FOR</span><select name="homestay_id">
        <option value="0">All homestays</option>
        <?php foreach ($homestayFilterOptions as $homeOption) : ?>
            <option value="<?= (int) $homeOption['homestay_id']?>" <?= (int) $homeOption['homestay_id'] === $pricingHomeFilter ? 'selected' : ''?>><?= esc($homeOption['name'])?></option>
        <?php endforeach;?>
    </select></label>
    <button class="mock-button outline" type="submit">Apply filter</button>
    <?php if ($pricingHomeFilter > 0) : ?><a class="mock-button outline" href="?page=pricing-rules">Clear</a><?php endif;?>
</form>
<section class="mock-panel"><div class="mock-table-wrap"><table class="mock-table"><thead><tr><th>RULE</th><th>HOMESTAY</th><th>TYPE / CONDITIONS</th><th>PRICE CHANGE</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><?php foreach ($rules as $r) :
    ?><tr><td><?= esc($r['rule_name'])?></td><td><?= esc($r['homestay'] ?: 'All homestays')?></td><td><?= esc($r['rule_type'] . ' · ' . ($r['rule_type'] === 'Seasonal' ? $r['start_date'] . ' – ' . $r['end_date'] : ($r['rule_type'] === 'Long Stay' ? 'Minimum ' . $r['min_nights'] . ' nights' : 'Saturday & Sunday')))?></td><td><?= ((float) $r['adjust_percent'] < 0 ? 'Discount ' : 'Surcharge ') . number_format(abs((float) $r['adjust_percent']), 2)?>%</td><td><span class="status-chip status-<?= strtolower(esc($r['status']))?>"><?= esc($r['status'])?></span></td><td><a class="text-link" href="?page=pricing-rule-form&amp;id=<?= (int) $r['rule_id']?>">Edit</a><form class="inline-form" method="post"><input type="hidden" name="action" value="set_pricing_rule_status"><input type="hidden" name="rule_id" value="<?= (int) $r['rule_id']?>"><input type="hidden" name="status" value="<?= $r['status'] === 'Active' ? 'Inactive' : 'Active'?>"><button class="text-link status-action <?= $r['status'] === 'Active' ? 'action-deactivate' : 'action-activate'?>"><?= $r['status'] === 'Active' ? 'Deactivate' : 'Activate'?></button></form><form class="inline-form" method="post" onsubmit="return confirm('Remove this pricing rule from the staff list?')"><input type="hidden" name="action" value="delete_pricing_rule"><input type="hidden" name="rule_id" value="<?= (int) $r['rule_id']?>"><button class="text-link danger-link">Delete</button></form></td></tr><?php endforeach;?><?php if (! $rules) :
        ?><tr><td colspan="6">No pricing rules yet.</td></tr><?php endif;?></tbody></table></div></section><?php endif;?>
<?php if ($page === 'pricing-rule-form') :?>
<?php
    $ruleFormId = (int) ($_GET['id'] ?? 0);
    $ruleForm = $_SESSION['pricing_rule_form'][$ruleFormId] ?? [];
    unset($_SESSION['pricing_rule_form'][$ruleFormId]);
    $ruleErrors = $ruleForm['errors'] ?? [];
    $seasonalUnavailable = [];
    if ($pdo) {
        $unavailableQuery = $pdo->prepare("SELECT rule_id,homestay_id,start_date,end_date FROM pricing_rules WHERE rule_type='Seasonal' AND status='Active' AND deleted_at IS NULL AND rule_id<>?");
        $unavailableQuery->execute([(int) $pr['rule_id']]);
        $seasonalUnavailable = $unavailableQuery->fetchAll();
    }
    if ($pr['rule_type'] === 'Weekend') {
        $pr['rule_name'] = 'Weekend Rate (Sat & Sun nights)';
    }
    $pr = array_replace($pr, $ruleForm['values'] ?? []);
    $firstAllowedDate = date('Y-m-d', strtotime('+1 day'));

    // 在栏位下方显示 PHP 校验讯息。 / Show the PHP validation message under its field.
    $showRuleError = static function (string $field) use ($ruleErrors): void {
        if (isset($ruleErrors[$field])) {
            ?><small class="field-error" data-validation-message role="alert"><?= esc($ruleErrors[$field]) ?></small><?php
        }
    };
?>
<form id="pricing-rule-form" class="mock-panel customer-form pricing-rule-form-page" method="post">
    <input type="hidden" name="action" value="save_pricing_rule">
    <input type="hidden" name="rule_id" value="<?= (int) $pr['rule_id'] ?>">
    <h2><?= $pr['rule_id'] ? 'Edit rule' : 'Add pricing rule' ?></h2>

    <div class="mock-form-grid">
        <label class="mock-field">
            <span>RULE NAME</span>
            <input name="rule_name" value="<?= esc($pr['rule_name']) ?>" maxlength="100" required
                <?= $pr['rule_type'] === 'Weekend' ? 'readonly' : '' ?>
                <?= isset($ruleErrors['rule_name']) ? 'aria-invalid="true"' : '' ?>>
            <?php $showRuleError('rule_name'); ?>
        </label>

        <label class="mock-field">
            <span>HOMESTAY</span>
            <select name="homestay_id">
                <option value="0">All homestays</option>
                <?php foreach ($homestays as $h) : ?>
                    <option value="<?= (int) $h['homestay_id'] ?>"
                        <?= (int) $pr['homestay_id'] === (int) $h['homestay_id'] ? 'selected' : '' ?>>
                        <?= esc($h['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="mock-field">
            <span>RULE TYPE</span>
            <select name="rule_type" <?= isset($ruleErrors['rule_type']) ? 'aria-invalid="true"' : '' ?>>
                <?php foreach (['Seasonal', 'Weekend', 'Long Stay'] as $type) : ?>
                    <option <?= $pr['rule_type'] === $type ? 'selected' : '' ?>><?= $type ?></option>
                <?php endforeach; ?>
            </select>
            <?php $showRuleError('rule_type'); ?>
        </label>

        <label class="mock-field">
            <span>ADJUSTMENT PERCENT</span>
            <input type="number" name="adjust_percent" min="-100" max="300" step="0.01"
                value="<?= esc($pr['adjust_percent']) ?>" required
                <?= isset($ruleErrors['adjust_percent']) ? 'aria-invalid="true"' : '' ?>>
            <small>Negative values apply discounts; positive values increase prices.</small>
            <?php $showRuleError('adjust_percent'); ?>
        </label>

        <label class="mock-field">
            <span>SEASON START DATE</span>
            <input type="date" name="start_date" min="<?= esc($firstAllowedDate) ?>" readonly tabindex="-1"
                value="<?= esc($pr['start_date'] ?? '') ?>"
                data-range-start data-required-message="Please choose a start date."
                data-min-message="Please choose a future start date."
                <?= isset($ruleErrors['start_date']) ? 'aria-invalid="true"' : '' ?>>
            <?php $showRuleError('start_date'); ?>
        </label>

        <label class="mock-field">
            <span>SEASON END DATE</span>
            <input type="date" name="end_date" min="<?= esc($firstAllowedDate) ?>" readonly tabindex="-1"
                value="<?= esc($pr['end_date'] ?? '') ?>"
                data-range-end data-required-message="Please choose an end date."
                data-min-message="Please choose a future end date."
                <?= isset($ruleErrors['end_date']) ? 'aria-invalid="true"' : '' ?>>
            <?php $showRuleError('end_date'); ?>
        </label>

        <div class="seasonal-rule-calendar" data-seasonal-rule-calendar hidden
            data-unavailable-rules="<?= esc(json_encode($seasonalUnavailable, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>"
            data-min-date="<?= esc($firstAllowedDate) ?>" data-rule-id="<?= (int) $pr['rule_id'] ?>">
            <div class="seasonal-rule-calendar-head">
                <strong data-seasonal-calendar-title>Unavailable Seasonal dates</strong>
                <div><button type="button" class="mock-button outline" data-seasonal-calendar-prev aria-label="Previous month">‹</button>
                    <button type="button" class="mock-button outline" data-seasonal-calendar-next aria-label="Next month">›</button></div>
            </div>
            <p data-seasonal-calendar-hint>Select a start date, then an end date. Grey dates are unavailable for this scope.</p>
            <div class="seasonal-rule-calendar-grid" data-seasonal-calendar-grid></div>
        </div>

        <label class="mock-field">
            <span>LONG-STAY MINIMUM NIGHTS</span>
            <input type="number" name="min_nights" min="1" max="255"
                value="<?= esc($pr['min_nights'] ?? '') ?>"
                data-required-message="Enter a minimum stay of 1 to 255 nights."
                <?= isset($ruleErrors['min_nights']) ? 'aria-invalid="true"' : '' ?>>
            <?php $showRuleError('min_nights'); ?>
        </label>

        <label class="mock-field">
            <span>STATUS</span>
            <select name="status" <?= isset($ruleErrors['status']) ? 'aria-invalid="true"' : '' ?>>
                <option <?= $pr['status'] === 'Active' ? 'selected' : '' ?>>Active</option>
                <option <?= $pr['status'] === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <?php $showRuleError('status'); ?>
        </label>
    </div>

    <div class="panel-actions">
        <button class="mock-button primary">Save pricing rule</button>
        <a class="mock-button outline" href="?page=pricing-rules">Cancel</a>
    </div>
</form>
<?php endif; ?>

<?php endif; ?>

<?php if ($page === 'promotions-public') : ?>
<div class="screen-title"><div><span class="eyebrow">STAYEASE OFFERS</span><h1>Current promotions</h1><p>Enter an available code when you request a booking.</p></div></div><div class="promo-card-grid"><?php foreach ($promos as $p) :
    if ($p['status'] !== 'Active' || $p['valid_from'] > date('Y-m-d') || $p['valid_to'] < date('Y-m-d') || (int) $p['used'] >= (int) $p['usage_limit'])
        continue;?><article class="promo-feature"><span><?= esc($p['valid_to'])?> · UNTIL FULLY REDEEMED</span><b><?= esc($p['discount_type'] === 'Percent' ? $p['discount_value'] . '% OFF' : 'RM ' . number_format((float) $p['discount_value'], 0) . ' OFF')?></b><p><?= esc($p['description'] ?: 'A StayEase offer for your next trip.')?></p><code><?= esc($p['code'])?></code><small>Minimum <?= $p['min_nights']?> night<?= (int) $p['min_nights'] === 1 ? '' : 's' ?><?= (float) $p['min_amount'] > 0 ? ' · RM ' . number_format((float) $p['min_amount'], 0) . ' minimum' : '' ?></small></article><?php endforeach;?></div>

<?php endif; ?>
