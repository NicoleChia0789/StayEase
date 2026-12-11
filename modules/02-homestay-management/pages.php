<?php
/*
 * Project: StayEase
 * Module: 02 - Homestay Management
 * Assigned Student: Chia Koh Suan
 * File: pages.php
 * Purpose: Render this module’s existing route templates.
 * 中文说明：房源库存、编辑与 AI 描述页面。
 * Route names and form actions are preserved.
 */
require_once __DIR__ . '/functions.php';
?>
<?php if ($page === 'homestays-admin') : ?>
<div class="screen-title"><div><span class="eyebrow">HOMESTAY MANAGEMENT</span><h1>Homestay inventory</h1><p>Manage the listings customers can browse and book.</p></div><a class="mock-button primary" href="?page=homestay-form">＋ Add homestay</a></div>
<?php
    $listingCounts = array_count_values(array_column($homestays, 'status'));
    $inventoryStatusOptions = ['Active' => 'Available', 'Inactive' => 'Inactive', 'Maintenance' => 'Maintenance'];
    $inventoryStates = array_values(array_unique(array_map('stay_state_for_home', $homestays)));
    sort($inventoryStates, SORT_NATURAL | SORT_FLAG_CASE);
    $requestedState = $_GET['state'] ?? '';
    $inventoryStateFilter = is_string($requestedState) ? trim($requestedState) : '';
    $requestedStatus = $_GET['status'] ?? '';
    $inventoryStatusFilter = is_string($requestedStatus) && isset($inventoryStatusOptions[$requestedStatus]) ? $requestedStatus : '';
    $inventoryHasFilters = $inventoryStateFilter !== '' || $inventoryStatusFilter !== '';
    $inventoryHomestays = array_filter($homestays, static fn($item) =>
        ($inventoryStateFilter === '' || strcasecmp(stay_state_for_home($item), $inventoryStateFilter) === 0)
        && ($inventoryStatusFilter === '' || $item['status'] === $inventoryStatusFilter));
?>
<p class="listing-inventory-meta"><?= count($homestays)?> saved properties · <?= $listingCounts['Active'] ?? 0?> bookable · <?= $listingCounts['Inactive'] ?? 0?> inactive · <?= $listingCounts['Maintenance'] ?? 0?> under maintenance</p>
<form class="toolbar-row staff-listing-filter" method="get">
    <input type="hidden" name="page" value="homestays-admin">
    <label class="mock-field"><span>FILTER BY STATE / REGION</span><select name="state">
        <option value="">All regions</option>
        <?php foreach ($inventoryStates as $stateOption) : ?>
            <option value="<?= esc($stateOption)?>" <?= strcasecmp($inventoryStateFilter, $stateOption) === 0 ? 'selected' : ''?>><?= esc($stateOption)?></option>
        <?php endforeach;?>
    </select></label>
    <label class="mock-field"><span>FILTER BY STATUS</span><select name="status">
        <option value="">All statuses</option>
        <?php foreach ($inventoryStatusOptions as $statusValue => $statusLabel) : ?>
            <option value="<?= esc($statusValue)?>" <?= $inventoryStatusFilter === $statusValue ? 'selected' : ''?>><?= esc($statusLabel)?></option>
        <?php endforeach;?>
    </select></label>
    <button class="mock-button outline" type="submit">Apply filters</button>
    <?php if ($inventoryHasFilters) : ?><a class="mock-button outline" href="?page=homestays-admin">Clear</a><?php endif;?>
</form>
<section class="homestay-manager-list" aria-label="Homestay listings">
<?php foreach ($inventoryHomestays as $homestayIndex => $h) :
    $managerImage = (string) ($h['image'] ?? '');
    if (! preg_match('~^https?://~i', $managerImage) && ! is_file(dirname(__DIR__, 2) . '/' . ltrim($managerImage, '/')))
        $managerImage = 'assets/homestay-placeholder.svg';
    $managerImage = homestay_image_for_display($managerImage);?><article class="homestay-manager-card"><a class="manager-card-photo" href="?page=homestay-form&id=<?= (int) $h['homestay_id']?>"><img src="<?= esc($managerImage)?>" loading="<?= $homestayIndex === 0 ? 'eager' : 'lazy'?>" decoding="async" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?= esc($h['name'])?> property photo"></a><div class="manager-card-name"><span class="eyebrow"><?= esc(strtoupper(stay_state_for_home($h)))?></span><h2><?= esc($h['name'])?></h2><p><?= (int) $h['bedrooms'] > 0 ? (int) $h['bedrooms'] . ' ' . ((int) $h['bedrooms'] === 1 ? 'bedroom' : 'bedrooms') : 'Studio'?> · <?= (float) $h['bathrooms']?> <?= (float) $h['bathrooms'] === 1.0 ? 'bathroom' : 'bathrooms'?> · Up to <?= (int) $h['capacity']?> guests</p></div><div class="manager-card-price"><small>PRICE / NIGHT</small><b><?= money($h['base_price'])?></b><span><?= (int) $h['review_count'] > 0 ? '★ ' . number_format((float) $h['rating'], 1) . ' · ' . (int) $h['review_count'] . ' reviews' : 'New listing'?></span></div><span class="manager-status <?= strtolower(esc($h['status']))?>"><?= esc($h['status'] === 'Active' ? 'Available' : $h['status'])?></span><div class="manager-card-actions"><a class="mock-button outline" href="?page=homestay-form&id=<?= (int) $h['homestay_id']?>">View or edit details</a><form method="post" onsubmit="return confirm('Remove this homestay? Booking and draft history will be preserved; records with history will be marked unavailable.')"><input type="hidden" name="action" value="delete_homestay"><input type="hidden" name="homestay_id" value="<?= (int) $h['homestay_id']?>"><button type="submit" class="mock-button danger">Remove homestay</button></form></div></article><?php endforeach;?>
<?php if (! $inventoryHomestays) : ?>
    <div class="empty-state">
        <?php if ($inventoryHasFilters) : ?>
            <h2>No homestays match your filters</h2>
            <a class="mock-button outline" href="?page=homestays-admin">Clear filters</a>
        <?php else : ?>
            <h2>No homestays yet</h2>
            <a class="mock-button primary" href="?page=homestay-form">＋ Add your first homestay</a>
        <?php endif;?>
    </div>
<?php endif;?>
</section>

<?php endif; ?>

<?php if ($page === 'homestay-form') :
    $formId = (int) ($liveHomestay['homestay_id'] ?? 0);
    $h = $liveHomestay ?: ['homestay_id' => 0, 'name' => '', 'state' => '', 'city' => '', 'address' => '', 'description' => '', 'bedrooms' => '', 'bathrooms' => '', 'capacity' => '', 'base_price' => '', 'status' => 'Active', 'check_in_time' => '15:00:00', 'check_out_time' => '12:00:00', 'image' => ''];
    $formValues = $_SESSION['homestay_form_values'][$formId] ?? [];
    $h = array_merge($h, $formValues);
    $aiFormDraft = $_SESSION['ai_description_drafts'][$formId] ?? null;
    $aiFormError = $_SESSION['ai_description_errors'][$formId] ?? '';
    $formDescription = is_array($aiFormDraft) ? ($aiFormDraft['description'] ?? '') : ($aiFormDraft ?? ($h['description'] ?? ''));
    $pendingPhotos = $_SESSION['homestay_pending_photos'][$formId] ?? [];
    $formGeminiReady = app_setting('GEMINI_API_KEY') !== '';
    $formTone = $formValues['tone'] ?? 'Friendly';
    $aiFactSuggestions = is_array($aiFormDraft) ? $aiFormDraft : [];
    $stateCityOptions = ['Kedah' => ['Langkawi', 'Alor Setar'], 'Kuala Lumpur' => ['Kuala Lumpur', 'Desa Sri Hartamas', 'Mont Kiara', 'OUG'], 'Melaka' => ['Melaka City', 'Paya Rumput', 'Bertam'], 'Penang' => ['George Town', 'Bertam'], 'Selangor' => ['Petaling Jaya', 'Klang', 'Batu Caves', 'Shah Alam']];
    $knownState = isset($stateCityOptions[$h['state']]);
    $stateSelectValue = $knownState ? $h['state'] : '__other';
    $stateOtherValue = $knownState ? '' : (($h['state'] === '__other' && isset($formValues['state_other'])) ? $formValues['state_other'] : $h['state']);
    $knownCity = $knownState && in_array($h['city'], $stateCityOptions[$h['state']], true);
    $citySelectValue = $knownCity ? $h['city'] : '__other';
    $cityOtherValue = $knownCity ? '' : (($h['city'] === '__other' && isset($formValues['city_other'])) ? $formValues['city_other'] : $h['city']);
    $formPhotos = [];
    $selectedTags = [];
    $tagChoices = [];
    if ($pdo) {
        if ($formId) {
            $q = $pdo->prepare('SELECT image_id,image_path FROM homestay_images WHERE homestay_id=? ORDER BY is_cover DESC,sort_order,image_id LIMIT 5');
            $q->execute([$formId]);
            $formPhotos = $q->fetchAll();
            $q = $pdo->prepare('SELECT tag_id FROM homestay_tags WHERE homestay_id=?');
            $q->execute([$formId]);
            $selectedTags = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        }if (isset($formValues['tags']))
            $selectedTags = array_map('intval', (array) $formValues['tags']);
        $tagChoices = stayease_timed_query($pdo, 'SELECT DISTINCT t.tag_id,t.tag_name FROM tags t LEFT JOIN homestay_tags ht ON ht.tag_id=t.tag_id WHERE ht.homestay_id IS NOT NULL OR t.is_custom=TRUE ORDER BY t.tag_name')->fetchAll();
    }
    ?>
<div class="screen-title"><div><span class="eyebrow">HOMESTAY MANAGEMENT</span><h1><?= $formId ? 'Edit ' . esc($h['name']) : 'Add homestay'?></h1><p>One shared listing form for property details, photos, facilities and AI-assisted descriptions.</p></div></div>
<?php if ($aiFormError) :
    ?><div class="availability-result unavailable-result" role="alert"><?= esc($aiFormError)?></div><?php endif;?>
<form class="mock-panel homestay-form-layout customer-form" method="post" enctype="multipart/form-data" data-homestay-editor <?= $formId ? 'data-current-status="' . esc($h['status']) . '"' : ''?>>
<input type="hidden" name="action" value="save_homestay"><input type="hidden" name="homestay_id" value="<?= $formId?>"><input type="hidden" name="ai_reused_saved_photos" value="" data-ai-reused-saved-photos><input type="hidden" name="ai_return_page" value="homestay-form">
<section class="form-section property-details-section" id="property-details"><h2>Homestay details</h2><p class="form-section-intro">Name, address and nightly price are entered by staff. Leave photo-detectable details blank while generating if needed; review AI suggestions before saving.</p><div class="mock-form-grid"><label class="mock-field"><span>NAME</span><input name="name" data-ai-source="name" value="<?= esc($h['name'])?>" maxlength="100" required></label><label class="mock-field property-address-field"><span>FULL ADDRESS</span><input name="address" data-ai-source="address" value="<?= esc($h['address'])?>" maxlength="255" required></label><label class="mock-field"><span>STATE / TERRITORY</span><select name="state" data-state-select data-ai-source="state" required><?php foreach ($stateCityOptions as $stateName => $cityNames) :
    ?><option value="<?= esc($stateName)?>" <?= $stateSelectValue === $stateName ? 'selected' : ''?>><?= esc($stateName)?></option><?php endforeach;?><option value="__other" <?= $stateSelectValue === '__other' ? 'selected' : ''?>>Other state / territory</option></select><input name="state_other" data-state-other data-ai-source="state_other" value="<?= esc($stateOtherValue)?>" maxlength="80" placeholder="Enter state or territory" <?= $stateSelectValue === '__other' ? 'required' : 'hidden'?>></label><label class="mock-field"><span>CITY</span><select name="city" data-location-city-select data-ai-source="city" required><option value="__other" <?= $citySelectValue === '__other' ? 'selected' : ''?>>Other city / area</option><?php foreach ($stateCityOptions as $stateName => $cityNames) :
        foreach ($cityNames as $cityName) :
            ?><option value="<?= esc($cityName)?>" data-state="<?= esc($stateName)?>" <?= ($knownCity && $h['city'] === $cityName) ? 'selected' : ''?>><?= esc($cityName)?></option><?php endforeach;
    endforeach;?></select><input name="city_other" data-city-other data-ai-source="city_other" value="<?= esc($cityOtherValue)?>" maxlength="50" placeholder="Enter area name" <?= $citySelectValue === '__other' ? 'required' : ''?>></label><label class="mock-field"><span>BEDROOMS · VERIFY BEFORE SAVE</span><input type="number" name="bedrooms" data-ai-source="bedrooms" min="0" max="255" value="<?= esc($h['bedrooms'])?>" required></label><label class="mock-field"><span>BATHROOMS · VERIFY BEFORE SAVE</span><input type="number" name="bathrooms" data-ai-source="bathrooms" min="1" max="255" step="1" value="<?= esc($h['bathrooms'])?>" required></label><label class="mock-field"><span>GUEST CAPACITY · VERIFY BEFORE SAVE</span><input type="number" name="capacity" data-ai-source="capacity" min="1" max="255" value="<?= esc($h['capacity'])?>" required></label><label class="mock-field"><span>PRICE PER NIGHT (RM)</span><input type="number" name="base_price" min="1" step="0.01" value="<?= esc($h['base_price'])?>" required></label><label class="mock-field"><span>LISTING STATUS</span><select name="status"><?php foreach (['Active', 'Maintenance', 'Inactive'] as $status) :
        ?><option <?= $h['status'] === $status ? 'selected' : ''?>><?= $status?></option><?php endforeach;?></select></label><label class="mock-field"><span>CHECK-IN TIME</span><input type="time" name="check_in_time" value="<?= esc(substr((string) ($h['check_in_time'] ?? '15:00:00'), 0, 5))?>" required></label><label class="mock-field"><span>CHECK-OUT TIME</span><input type="time" name="check_out_time" value="<?= esc(substr((string) ($h['check_out_time'] ?? '12:00:00'), 0, 5))?>" required></label></div><div class="details-facilities-editor"><h3>Facilities</h3><p>Check verified facilities yourself. AI may suggest visible items; confirm them before they become listing facts.</p><div class="facility-check-grid"><?php foreach ($tagChoices as $tag) :
            ?><label><input type="checkbox" name="tags[]" data-ai-facility data-facility-name="<?= esc(str_replace('_', ' ', $tag['tag_name']))?>" value="<?= (int) $tag['tag_id']?>" <?= in_array((int) $tag['tag_id'], $selectedTags, true) ? 'checked' : ''?>><span><?= esc(ucwords(str_replace('_', ' ', $tag['tag_name'])))?></span></label><?php endforeach;?></div><div class="facility-create-row"><label class="mock-field"><span>ADD A FACILITY</span><input name="new_facility" maxlength="30" placeholder="For example, Outdoor shower"></label><button class="mock-button outline" type="submit" name="action" value="add_facility" formnovalidate>＋ Add facility</button></div></div></section>
<section class="form-section ai-inline-panel" id="description-editor"><div class="ai-panel-heading"><div><h2>Photos & AI description</h2><p>Upload 1–5 photos. Gemini uses the photos and details below to prepare a draft description that you can edit.</p></div><span class="ai-powered-badge">✧ AI powered</span></div>
  <?php if ($formPhotos) :
      ?><div class="saved-property-photos"><span class="field-kicker">SAVED PROPERTY PHOTOS · USED BY AI</span><div class="homestay-photo-grid"><?php foreach ($formPhotos as $index => $photo) :
          ?><figure class="saved-photo-item" data-saved-photo-id="<?= (int) $photo['image_id']?>"><img src="<?= esc(homestay_image_for_display((string) $photo['image_path']))?>" alt="<?= esc($h['name'])?> saved photo <?= $index + 1?>"><figcaption><?= $index === 0 ? 'Cover photo' : 'Photo ' . ($index + 1)?></figcaption><input type="hidden" name="remove_homestay_photo_id" value="<?= (int) $photo['image_id']?>" disabled data-photo-remove-id><button type="submit" class="saved-photo-remove" name="action" value="remove_homestay_photo" formnovalidate aria-label="Delete saved photo <?= $index + 1?>" title="Delete this saved photo" data-remove-saved-photo data-image-id="<?= (int) $photo['image_id']?>">×</button></figure><?php endforeach;?></div></div><?php endif;?>
  <?php if ($pendingPhotos) :
      ?><div class="staged-photo-list"><b><?= count($pendingPhotos)?> photos kept for this form</b><small>They are still available to retry Gemini generation or save with the listing; you do not need to upload them again.</small><div><?php foreach ($pendingPhotos as $photoIndex => $photo) :
          ?><span class="staged-photo-item"><?= esc($photo['name'])?><button type="submit" class="photo-remove-button" name="action" value="remove_staged_photo" data-staged-photo-index="<?= $photoIndex?>" formnovalidate>Remove</button></span><?php endforeach;?></div><input type="hidden" name="remove_staged_index" value="" data-staged-photo-remove-index></div><?php endif;?>
  <input id="homestay-ai-photos" class="visually-hidden" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-pending-count="<?= count($pendingPhotos)?>" data-saved-count="<?= count($formPhotos)?>" data-homestay-photo-input aria-describedby="homestay-photo-help">
  <label class="ai-photo-dropzone" for="homestay-ai-photos"><span class="upload-icon">↑</span><strong>Drag photos here or click to upload</strong><small id="homestay-photo-help">JPG, PNG or WebP · max 5 MB each · up to 5 photos</small></label>
  <div class="ai-photo-preview" aria-live="polite"></div>
  <div class="ai-generator-box"><div><span class="ai-generator-title">✧ AI Photo Description & Property Suggestions</span><p>Gemini reviews the photos and suggests a description and clearly visible room or facility details. Address and price are never guessed.</p></div><label class="mock-field ai-tone-field"><span>TONE</span><select name="tone"><?php foreach (['Friendly', 'Professional', 'Relaxed'] as $tone) :
      ?><option value="<?= esc($tone)?>" <?= $formTone === $tone ? 'selected' : ''?>><?= esc($tone)?></option><?php endforeach;?></select></label><p class="ai-generator-status" role="status">AI service: <?= $formGeminiReady ? 'Gemini configured. Suggestions remain editable and are not saved until you save the homestay.' : 'not configured. You can still enter and save the description manually.'?></p><button class="mock-button primary ai-generate-button" type="submit" name="action" value="generate_ai_description" formnovalidate <?= $formGeminiReady ? '' : 'disabled title="Configure GEMINI_API_KEY to enable generation."'?>>✧ Generate description & suggestions</button></div>
  <?php if ($aiFactSuggestions) :
      ?><div class="ai-suggestion-review"><h3>AI property suggestions · verify before saving</h3><p>Photo recognition can be wrong. Details you already entered are not overwritten.</p><div class="ai-suggestion-values" data-ai-suggestions="<?= esc(json_encode(['bedrooms' => $aiFactSuggestions['bedrooms'] ?? null, 'bathrooms' => $aiFactSuggestions['bathrooms'] ?? null, 'capacity' => $aiFactSuggestions['capacity'] ?? null, 'facilities' => $aiFactSuggestions['facilities'] ?? []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')?>"><span>Bedrooms: <b><?= isset($aiFactSuggestions['bedrooms']) && $aiFactSuggestions['bedrooms'] !== null ? esc($aiFactSuggestions['bedrooms']) : 'Not clear from photos'?></b></span><span>Bathrooms: <b><?= isset($aiFactSuggestions['bathrooms']) && $aiFactSuggestions['bathrooms'] !== null ? esc($aiFactSuggestions['bathrooms']) : 'Not clear from photos'?></b></span><span>Guest capacity: <b><?= isset($aiFactSuggestions['capacity']) && $aiFactSuggestions['capacity'] !== null ? esc($aiFactSuggestions['capacity']) : 'Cannot be reliably estimated'?></b></span><span>Facilities: <b><?= esc($aiFactSuggestions['facilities'] ? implode(', ', $aiFactSuggestions['facilities']) : 'No clear facilities detected')?></b></span></div><?php if (! empty($aiFactSuggestions['observations'])) :
          ?><p><?= esc($aiFactSuggestions['observations'])?></p><?php endif;?><button type="button" class="mock-button outline" data-apply-ai-suggestions>Use suggestions in blank fields</button></div><?php endif;?>
  <label class="mock-field ai-description-field"><span><?= $aiFormDraft ? 'GENERATED DESCRIPTION · EDITABLE' : 'HOMESTAY DESCRIPTION · EDITABLE'?></span><textarea id="description-text" name="description" maxlength="5000" rows="7" required><?= esc($formDescription)?></textarea><small><span data-description-count>0</span> / 5,000 characters</small></label>
  <?php if (! $formGeminiReady) :
      ?><div class="availability-note">Add the Gemini API key on the server to enable AI generation. You can still enter and save a description manually.</div><?php endif;?>
</section>
<div class="panel-actions"><button class="mock-button primary" type="submit" value="save_homestay">Save homestay</button><a class="mock-button outline" href="?page=homestays-admin">Cancel</a></div></form><?php elseif ($page === 'homestay-status') : ?>
<div class="screen-title"><div><span class="eyebrow">HOMESTAY MANAGEMENT</span><h1>Listing status</h1><p>Inactive and maintenance listings will not appear in customer search.</p></div></div><?php if ($liveHomestay) :
    ?><form class="mock-panel form-narrow customer-form" method="post" data-current-status="<?= esc($liveHomestay['status'])?>"><input type="hidden" name="action" value="set_homestay_status"><input type="hidden" name="homestay_id" value="<?= $id?>"><h2><?= esc($liveHomestay['name'])?></h2><label class="mock-field"><span>STATUS</span><select name="status"><?php foreach (['Active', 'Maintenance', 'Inactive'] as $s) :
        ?><option <?= $liveHomestay['status'] === $s ? 'selected' : ''?>><?= $s?></option><?php endforeach;?></select></label><button class="mock-button primary">Save status</button></form><?php else :
            ?><p>Homestay not found.</p><?php endif;?>

<?php endif; ?>

<?php if ($page === 'ai-description') : ?>
<?php $descriptionHome = $liveHomestay ?: ($homestays[0] ?? null);
                $descriptionId = (int) ($descriptionHome['homestay_id'] ?? 0);
                $aiDraft = $_SESSION['ai_description_drafts'][$descriptionId] ?? null;
                $aiError = $_SESSION['ai_description_errors'][$descriptionId] ?? '';
                $geminiReady = app_setting('GEMINI_API_KEY') !== ''; ?>
<div class="screen-title"><div><span class="eyebrow">HOMESTAY MANAGEMENT · HM-10–12</span><h1>AI description generator</h1><p>Use 1–5 property photos, verified facilities and optional notes to prepare an editable listing draft.</p></div></div>
<?php if ($homestays) : ?>
<form class="mock-panel description-home-picker" method="get"><input type="hidden" name="page" value="ai-description"><label class="mock-field"><span>CHOOSE HOMESTAY</span><select name="id" onchange="this.form.submit()"><?php foreach ($homestays as $h) :
    ?><option value="<?= (int) $h['homestay_id']?>" <?= (int) $descriptionId === (int) $h['homestay_id'] ? 'selected' : ''?>><?= esc($h['name'] . ' · ' . $h['city'] . ', ' . $h['state'])?></option><?php endforeach;?></select></label><noscript><button class="mock-button outline">Load homestay</button></noscript></form>
<?php if (! $geminiReady) :
    ?><div class="availability-note">Gemini is not configured. Set <code>GEMINI_API_KEY</code> in the server environment or protected .env file. You can still write and save the description manually.</div><?php endif;?>
<section class="mock-panel ai-generator-panel"><div class="panel-heading"><div><h2>HM-10 · Generate a draft</h2><p>Photos are resized before being sent to Gemini. The generated text is not saved until you choose Save description.</p></div></div>
<form id="ai-photo-form" class="customer-form" method="post" enctype="multipart/form-data"><input type="hidden" name="action" value="generate_ai_description"><input type="hidden" name="homestay_id" value="<?= $descriptionId?>">
  <label class="mock-field"><span>HOMESTAY PHOTOS · 1 TO 5</span><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required data-ai-photo-input><small>JPG, PNG or WebP · maximum 5 MB each and 25 MB total. Images are resized to a 1,280 px maximum edge.</small></label><div class="ai-photo-preview" aria-live="polite"></div>
  <label class="mock-field"><span>FACILITIES LIST</span><textarea name="facilities" rows="3" maxlength="1000" placeholder="Swimming pool, Wi-Fi, kitchen, parking" required></textarea><small>List only facilities that are actually available at this property.</small></label>
  <p class="admin-note">AI service: <?= $geminiReady ? 'Gemini configured' : 'not configured' ?>. If generation fails, the saved property description remains unchanged; retry or continue with manual editing below.</p><button class="mock-button primary ai-generate-button" type="submit" <?= $geminiReady ? '' : 'disabled'?>><?= $aiError ? 'Retry AI generation' : 'Generate description with AI'?></button>
</form></section>
<?php if ($aiError) :
    ?><div class="availability-result unavailable-result" role="alert"><?= esc($aiError)?></div><?php endif;?>
<section class="mock-panel description-editor-panel" id="description-editor"><div class="panel-heading"><div><h2>HM-11 · Review and save</h2><p><?= esc($descriptionHome['name'])?> · <?= esc($descriptionHome['city'] . ', ' . $descriptionHome['state'])?> · <?= (int) $descriptionHome['bedrooms']?> bedrooms · up to <?= (int) $descriptionHome['capacity']?> guests</p></div><?php if ($aiDraft) :
    ?><span class="pill active">AI draft ready to edit</span><?php else :
        ?><span class="status-chip">Current saved description</span><?php endif;?></div>
<form class="customer-form" method="post"><input type="hidden" name="action" value="save_description"><input type="hidden" name="homestay_id" value="<?= $descriptionId?>"><label class="mock-field"><span>EDITABLE DESCRIPTION · MAX 5,000 CHARACTERS</span><textarea id="description-text" name="description" maxlength="5000" rows="9" required><?= esc(is_array($aiDraft) ? ($aiDraft['description'] ?? '') : ($aiDraft ?? $descriptionHome['description'] ?? ''))?></textarea><small><span data-description-count>0</span> / 5,000 characters</small></label><button class="mock-button primary">Save description</button></form>
</section>
<?php else :
    ?><div class="empty-state"><h2>Create a homestay listing first</h2></div><?php endif;?>

<?php endif; ?>
