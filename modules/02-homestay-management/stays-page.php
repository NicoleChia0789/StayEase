<?php
/*
 * Project: StayEase
 * Module: 02 - Homestay Management
 * Assigned Student: Chia Koh Suan
 * File: stays-page.php
 * Purpose: Public homestay search results and filters.
 * 中文说明：显示房源搜索结果、筛选选项与房源卡片。
 */

// 房源搜索结果及筛选选项。 / Homestay search results and filters.
// 搜索资料和筛选结果由 index.php 准备。 / index.php prepares the search values and filtered listings.
global $locationOptions, $pdo, $location, $checkIn, $checkOut, $search,
    $facilityFilters, $guestFilter, $budgetChoice, $maxPrice, $sortOrder,
    $filtered, $facilityCounts;
// 把州名作为筛选框的地点选项。 / Use state names as the location choices.
$destinations = $locationOptions;
// 若主路由未准备设施清单，就从数据库建立一份。 / Load facility choices if the router did not provide them.
$facilityOptions = $facilityOptions ?? stay_facility_options($pdo ?? null);
?>
<!-- 搜索表单把地点、日期、人数、预算和设施送回房源筛选流程。 / Send all chosen filters back to the listing route. -->
<main class="stay-search-page">
  <?php if (! empty($_GET['draft']) && current_user() && current_user()['role'] === 'User' && $pdo) :
      $draftLookup = $pdo->prepare('SELECT d.draft_id,h.name,h.status FROM booking_drafts d JOIN homestays h ON h.homestay_id=d.homestay_id WHERE d.draft_id=? AND d.user_id=?');
      $draftLookup->execute([(int) $_GET['draft'], current_user()['user_id']]);
      $resumeDraftNotice = $draftLookup->fetch();if ($resumeDraftNotice && $resumeDraftNotice['status'] !== 'Active') :
          ?><div class="availability-note draft-listing-warning">“<?= esc($resumeDraftNotice['name'])?>” is no longer available. Your saved draft is kept. Choose an active homestay below to continue with it.</div><?php endif;
  endif;?>
  <header class="stay-search-heading">
    <span class="eyebrow">STAYEASE COLLECTION</span>
    <h1>Find your <em>perfect stay.</em></h1>
    <p>Search available homestays by location, dates, guests, budget and facilities.</p>
  </header>
  <form class="homestay-search-panel" method="get" action="">
    <input type="hidden" name="page" value="stays"><input type="hidden" name="sort" value="<?= esc($sortOrder ?? 'recommended')?>"><?php if (! empty($_GET['draft'])) :
        ?><input type="hidden" name="draft" value="<?= (int) $_GET['draft']?>"><?php endif;?>
    <div class="filter-panel-heading"><div><h2>Search homestays</h2><p>Availability and guest capacity are checked against current records.</p></div><?php if ($search || $location || $checkIn || $checkOut || $facilityFilters || $guestFilter || $budgetChoice !== '0') :
        ?><a class="clear-filters" href="?page=stays<?= ! empty($_GET['draft']) ? '&draft=' . (int) $_GET['draft'] : ''?>">Clear filters</a><?php endif;?></div>
    <div class="homestay-filter-grid">
      <label class="filter-control"><span>LOCATION</span><select name="location"><option value="">All Malaysia</option><?php foreach ($destinations as $destination) :
          ?><option value="<?= esc($destination)?>" <?= $location === $destination ? 'selected' : ''?>><?= esc($destination)?></option><?php endforeach;?></select></label>
      <label class="filter-control"><span>CHECK-IN</span><input type="date" name="check_in" min="<?= date('Y-m-d')?>" value="<?= esc($checkIn)?>"></label>
      <label class="filter-control"><span>CHECK-OUT</span><input type="date" name="check_out" min="<?= date('Y-m-d', strtotime('+1 day'))?>" value="<?= esc($checkOut)?>"></label>
      <label class="filter-control"><span>GUESTS</span><select name="guests" aria-label="Number of guests"><?php for ($n = 1;$n <= 15;$n++) :
          ?><option value="<?= $n?>" <?= $guestFilter === $n ? 'selected' : ''?>><?= $n?> guest<?= $n === 1 ? '' : 's'?></option><?php endfor;?><option value="16" <?= $guestFilter > 15 ? 'selected' : ''?>>More than 15 guests</option></select></label>
      <label class="filter-control"><span>BUDGET PER NIGHT</span><select name="budget"><option value="0" <?= $maxPrice === 0 ? 'selected' : ''?>>Any budget</option><?php foreach ([300, 500, 800, 1000, 1400, 2000] as $amount) :
          ?><option value="<?= $amount?>" <?= $maxPrice === $amount ? 'selected' : ''?>>Up to RM <?= number_format($amount)?></option><?php endforeach;?><option value="above-2000" <?= ($_GET['budget'] ?? '') === 'above-2000' ? 'selected' : ''?>>Above RM 2,000</option></select></label>
    </div>
    <!-- 显示符合前面条件的设施数量；没有房源的选项会禁用。 / Show matching facility counts and disable unavailable choices. -->
    <fieldset class="facility-filter"><legend>FACILITIES & STYLE</legend><p class="facility-filter-hint">Options below are based on homes matching your location, dates, guests and budget. Select one or more to narrow the results.</p><div class="facility-options"><?php foreach ($facilityCounts as $value => $matchCount) :
        $label = $facilityLabels[$value] ?? ucwords(str_replace('_', ' ', $value));
        $checked = in_array($value, $facilityFilters, true);?><label class="facility-chip<?= $matchCount === 0 ? ' is-unavailable' : ''?>"><input type="checkbox" name="facilities[]" value="<?= esc($value)?>" <?= $checked ? 'checked' : ''?> <?= $matchCount === 0 && ! $checked ? 'disabled' : ''?>><span><?= esc($label)?><small><?= $matchCount?></small></span></label><?php endforeach;?><?php if (! $facilityCounts) :
            ?><p class="facility-empty-hint">No facilities are listed for the current search. Adjust your search or clear filters.</p><?php endif;?></div></fieldset>
    <div class="search-panel-footer"><p><span aria-hidden="true">✓</span> <?= count($filtered)?> homestay<?= count($filtered) === 1 ? '' : 's'?> match your search</p><button class="button button-amber" type="submit"><span aria-hidden="true">⌕</span> Search homestays</button></div>
  </form>
  <!-- 列出符合筛选条件的房源，并保留条件以便排序。 / Show matching listings and preserve search filters when sorting. -->
  <section class="stay-results-section"><div class="section-top"><div><span class="eyebrow">THE STAYEASE COLLECTION</span><h2>Available homestays</h2></div><div class="stay-results-tools"><span class="result-count"><?= count($filtered)?> results</span><form class="stay-sort-form" method="get"><input type="hidden" name="page" value="stays"><?php foreach (['q' => $search, 'location' => $location, 'check_in' => $checkIn, 'check_out' => $checkOut, 'guests' => $guestFilter, 'budget' => $budgetChoice] as $key => $value) :
      if ((string) $value !== '') :
          ?><input type="hidden" name="<?= esc($key)?>" value="<?= esc((string) $value)?>"><?php endif;
  endforeach;?><?php if (! empty($_GET['draft'])) :
      ?><input type="hidden" name="draft" value="<?= (int) $_GET['draft']?>"><?php endif;?><?php foreach ($facilityFilters as $facility) :
          ?><input type="hidden" name="facilities[]" value="<?= esc($facility)?>"><?php endforeach;?><label><span>Sort by</span><select name="sort" onchange="this.form.submit()"><option value="recommended" <?= $sortOrder === 'recommended' ? 'selected' : ''?>>Recommended</option><option value="price_asc" <?= $sortOrder === 'price_asc' ? 'selected' : ''?>>Price: low to high</option><option value="price_desc" <?= $sortOrder === 'price_desc' ? 'selected' : ''?>>Price: high to low</option></select></label></form></div></div><div class="stay-grid listing-grid"><?php foreach ($filtered as $s)
              echo stay_card($s, (int) ($_GET['draft'] ?? 0), $checkIn, $checkOut, $guestFilter); ?><?php if (! $filtered) :
              ?><div class="empty-state"><span>⌕</span><h2>No homestays found</h2><p>Try another location, budget or facility selection.</p><a class="button button-dark" href="?page=stays<?= ! empty($_GET['draft']) ? '&draft=' . (int) $_GET['draft'] : ''?>">Clear filters</a></div><?php endif;?></div></section>
</main>
