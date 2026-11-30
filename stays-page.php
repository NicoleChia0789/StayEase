<?php
// 房源搜索结果及筛选选项。 / Homestay search results and filters.
$destinations=$locationOptions;
$facilityOptions=$facilityOptions??stay_facility_options($pdo??null);
?>
<main class="stay-search-page">
  <?php if(!empty($_GET['draft'])&&current_user()&&current_user()['role']==='User'&&$pdo):$draftLookup=$pdo->prepare('SELECT d.draft_id,h.name,h.status FROM booking_drafts d JOIN homestays h ON h.homestay_id=d.homestay_id WHERE d.draft_id=? AND d.user_id=?');$draftLookup->execute([(int)$_GET['draft'],current_user()['user_id']]);$resumeDraftNotice=$draftLookup->fetch();if($resumeDraftNotice&&$resumeDraftNotice['status']!=='Active'):?><div class="availability-note draft-listing-warning">“<?=esc($resumeDraftNotice['name'])?>” is no longer available. Your saved draft is kept. Choose an active homestay below to continue with it.</div><?php endif;endif;?>
  <header class="stay-search-heading">
    <span class="eyebrow">STAYEASE COLLECTION</span>
    <h1>Find your <em>perfect stay.</em></h1>
    <p>Search available homestays by location, dates, guests, budget and facilities.</p>
  </header>
  <form class="homestay-search-panel" method="get" action="">
    <input type="hidden" name="page" value="stays"><?php if(!empty($_GET['draft'])):?><input type="hidden" name="draft" value="<?=(int)$_GET['draft']?>"><?php endif;?>
    <div class="filter-panel-heading"><div><h2>Search homestays</h2><p>Availability and guest capacity are checked against current records.</p></div><?php if($search||$location||$checkIn||$checkOut||$facilityFilters||$guestFilter||$budgetChoice!=='0'):?><a class="clear-filters" href="?page=stays<?=!empty($_GET['draft'])?'&draft='.(int)$_GET['draft']:''?>">Clear filters</a><?php endif;?></div>
    <div class="homestay-filter-grid">
      <label class="filter-control"><span>LOCATION</span><select name="location"><option value="">All Malaysia</option><?php foreach($destinations as $destination):?><option value="<?=esc($destination)?>" <?=$location===$destination?'selected':''?>><?=esc($destination)?></option><?php endforeach;?></select></label>
      <label class="filter-control"><span>CHECK-IN</span><input type="date" name="check_in" min="<?=date('Y-m-d')?>" value="<?=esc($checkIn)?>"></label>
      <label class="filter-control"><span>CHECK-OUT</span><input type="date" name="check_out" min="<?=date('Y-m-d',strtotime('+1 day'))?>" value="<?=esc($checkOut)?>"></label>
      <label class="filter-control"><span>ADULTS</span><select name="adults"><?php for($n=1;$n<=8;$n++):?><option value="<?=$n?>" <?=$adults===$n?'selected':''?>><?=$n?> adult<?=$n===1?'':'s'?></option><?php endfor;?><option value="9" <?=$adults>=9?'selected':''?>>More than 8 adults</option></select></label>
      <label class="filter-control"><span>CHILDREN</span><select name="children"><?php for($n=0;$n<=8;$n++):?><option value="<?=$n?>" <?=$children===$n?'selected':''?>><?=$n===0?'No children':$n.' child'.($n===1?'':'ren')?></option><?php endfor;?><option value="9" <?=$children>=9?'selected':''?>>More than 8 children</option></select></label>
      <label class="filter-control"><span>BUDGET PER NIGHT</span><select name="budget"><option value="0" <?=$maxPrice===0?'selected':''?>>Any budget</option><?php foreach([300,500,800,1000,1400,2000] as $amount):?><option value="<?=$amount?>" <?=$maxPrice===$amount?'selected':''?>>Up to RM <?=number_format($amount)?></option><?php endforeach;?><option value="above-2000" <?=($_GET['budget']??'')==='above-2000'?'selected':''?>>Above RM 2,000</option></select></label>
    </div>
    <fieldset class="facility-filter"><legend>FACILITIES & STYLE</legend><div class="facility-options"><?php foreach($facilityOptions as $value=>$label):?><label class="facility-chip"><input type="checkbox" name="facilities[]" value="<?=esc($value)?>" <?=in_array($value,$facilityFilters,true)?'checked':''?>><span><?=esc($label)?></span></label><?php endforeach;?></div></fieldset>
    <div class="search-panel-footer"><p><span aria-hidden="true">✓</span> <?=count($filtered)?> homestay<?=count($filtered)===1?'':'s'?> match your search</p><button class="button button-amber" type="submit"><span aria-hidden="true">⌕</span> Search homestays</button></div>
  </form>
  <section class="stay-results-section"><div class="section-top"><div><span class="eyebrow">THE STAYEASE COLLECTION</span><h2>Available homestays</h2></div><span class="result-count"><?=count($filtered)?> results</span></div><div class="stay-grid listing-grid"><?php foreach($filtered as $s) echo stay_card($s,(int)($_GET['draft']??0),$checkIn,$checkOut,max(1,$adults+$children)); ?><?php if(!$filtered):?><div class="empty-state"><span>⌕</span><h2>No homestays found</h2><p>Try another location, budget or facility selection.</p><a class="button button-dark" href="?page=stays<?=!empty($_GET['draft'])?'&draft='.(int)$_GET['draft']:''?>">Clear filters</a></div><?php endif;?></div></section>
</main>
