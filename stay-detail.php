<?php
$detailPhoto = static function (string $path): string {
    if (preg_match('~^https?://~i', $path) || is_file(__DIR__.'/'.ltrim($path, '/'))) return $path;
    return 'assets/homestay-placeholder.svg';
};
$detailPhotos = array_slice($stayImages ?: [$stay['image']], 0, 5);
$detailGalleryClass = count($detailPhotos) <= 1 ? ' single-image' : '';
$detailSources = [
    1 => ['4Balance Homestay · OUG', 'https://4balancehomestay.com/units/'],
    2 => ['Bamboo Hospitality · Societe Suites Hartamas', 'https://bamboohospitality.com.my/societe-suites-hartamas'],
    3 => ['Bamboo Hospitality · The Ooak Suites', 'https://bamboohospitality.com.my/the-ooak-suites'],
    13 => ['4Balance Homestay · Seapark', 'https://4balancehomestay.com/units/'],
    25 => ['Masbro Village', 'https://masbrovillage.com/'],
    26 => ['Atlante Melaka Homestay', 'https://atlantehomestay.my.canva.site/'],
    27 => ['Adina Langkawi · Homestay De Adina', 'https://www.adinalangkawi.com/room/apartment'],
    28 => ['Adina Langkawi · Pool Villa', 'https://www.adinalangkawi.com/room/adina-pool-villa'],
    29 => ['Bamboo Hospitality · Societe Suites Hartamas', 'https://bamboohospitality.com.my/societe-suites-hartamas'],
    30 => ['Bamboo Hospitality · Societe Suites Hartamas', 'https://bamboohospitality.com.my/societe-suites-hartamas'],
    31 => ['Bamboo Hospitality · Societe Suites Hartamas', 'https://bamboohospitality.com.my/societe-suites-hartamas'],
    32 => ['Bamboo Hospitality · The Ooak Suites', 'https://bamboohospitality.com.my/the-ooak-suites'],
];
$detailSource = $detailSources[(int)$stay['homestay_id']] ?? null;
$homestays = $all;
$customers = [];
if (current_user() && current_user()['role'] === 'Staff' && $pdo) {
    $customers = $pdo->query("SELECT user_id,full_name,email FROM users WHERE role='User' AND status='Active' ORDER BY full_name")->fetchAll();
}
?>
<main class="detail-page">
  <?php if($activeDraft&&$stay&&(int)$activeDraft['homestay_id']!==(int)$stay['homestay_id']):?><div class="availability-note draft-resume-banner">You are choosing “<?=esc($stay['name'])?>” for your saved draft. Your original draft will be kept until you save this homestay or complete the booking.</div><?php endif;?>
  <header class="detail-title">
    <div><span class="eyebrow"><?=esc(strtoupper($stay['city'].', '.$stay['state']))?></span>
      <h1><?=esc($stay['name'])?></h1>
      <p><?= (int)$stay['review_count'] > 0 ? '★ '.esc($stay['rating']).' · '.(int)$stay['review_count'].' guest reviews' : 'StayEase collection' ?> <span>·</span> Up to <?= (int)$stay['capacity'] ?> guests</p>
    </div>
    <strong class="detail-price"><?=money($stay['base_price'])?><small> / night</small></strong>
  </header>
  <div class="detail-gallery<?=$detailGalleryClass?>">
    <div class="detail-gallery-main"><img src="<?=esc($detailPhoto((string)($detailPhotos[0]??'')))?>" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?=esc($stay['name'])?> homestay photo 1"><span>Property photos</span></div>
    <?php if(count($detailPhotos)>1):?><div class="detail-gallery-thumbs"><?php foreach(array_slice($detailPhotos,1,4) as $photoIndex=>$photo):?><img src="<?=esc($detailPhoto((string)$photo))?>" onerror="this.onerror=null;this.src='assets/homestay-placeholder.svg'" alt="<?=esc($stay['name'])?> homestay photo <?=$photoIndex+2?>"><?php endforeach;?></div><?php endif;?>
  </div>
  <section class="detail-overview">
    <article class="detail-copy"><span class="eyebrow">ABOUT THIS HOMESTAY</span><h2>Thoughtful details for your stay.</h2>
      <p><?=esc($stay['description'] ?: 'A thoughtfully appointed homestay with everything you need for a comfortable stay.')?></p>
      <div class="amenities"><span>⌂ <?= (int)$stay['bedrooms']>0?(int)$stay['bedrooms'].' bedrooms':'Studio' ?></span><span>◉ <?= (float)$stay['bathrooms']?> bathrooms</span><span>♙ Up to <?= (int)$stay['capacity']?> guests</span></div>
      <h3>Facilities and highlights</h3><ul class="tag-list"><?php foreach(($stay['tags']??[]) as $tag):?><li><span aria-hidden="true">✓</span><?=esc(ucwords(str_replace('_',' ',$tag)))?></li><?php endforeach;?></ul>
      <?php if($detailSource):?><a class="detail-source-link" href="<?=esc($detailSource[1])?>" target="_blank" rel="noopener noreferrer">View property details from <?=esc($detailSource[0])?> ↗</a><?php endif;?>
    </article>
      <aside class="detail-booking-card"><span class="eyebrow">PLAN YOUR STAY</span><p class="detail-booking-price"><?=money($stay['base_price'])?><small> / night</small></p><?php if($stay['status']==='Active'):?><p>Choose your dates to check availability and see the full price before you book.</p><a class="button button-dark" href="?page=booking-flow&amp;homestay_id=<?=(int)$stay['homestay_id']?>&amp;draft=<?=(int)($activeDraft['draft_id']??0)?>&amp;check_in=<?=esc($activeDraft['check_in']??$_GET['check_in']??'')?>&amp;check_out=<?=esc($activeDraft['check_out']??$_GET['check_out']??'')?>&amp;guests=<?=(int)($activeDraft['guests']??$_GET['guests']??2)?>">Check availability <span aria-hidden="true">→</span></a><small class="detail-booking-note">StayEase rates and availability are for demonstration. Confirm current rates with the property.</small><?php else:?><p class="detail-unavailable">This homestay is no longer available for new bookings. Your saved record is kept.</p><a class="button button-dark" href="?page=stays&amp;draft=<?=(int)($activeDraft['draft_id']??0)?>">Choose another homestay</a><?php endif;?></aside>
  </section>
</main>
