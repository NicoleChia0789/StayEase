<?php
/*
 * Project: StayEase
 * Module: 02 - Homestay Management
 * Assigned Student: Chia Koh Suan
 * File: home-search.php
 * Purpose: Public home page homestay search form.
 * 中文说明：首页的房源搜索表单，供顾客选择地点、日期和人数。
 */

// 首页搜索使用的共用变量由 index.php 准备。 / Shared search values are prepared by index.php.
global $locationOptions, $location, $checkIn, $checkOut, $guestFilter;
?>
<!-- 首页搜索栏。 / Search form shown on the public home page. -->
<section class="search-wrap" aria-label="Search for a homestay">
    <form class="search-bar" action="" method="get">
        <input type="hidden" name="page" value="stays">

        <label class="home-search-field">
            <span>WHERE</span>
            <div class="search-input-row">
                <i aria-hidden="true">⌖</i>
                <select name="location" aria-label="Choose a state">
                    <option value="">All Malaysia</option>
                    <?php foreach ($locationOptions as $state) : ?>
                        <option value="<?= esc($state) ?>" <?= $location === $state ? 'selected' : '' ?>>
                            <?= esc($state) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </label>

        <label class="home-search-field">
            <span>CHECK IN</span>
            <input type="date" name="check_in" min="<?= date('Y-m-d') ?>" value="<?= esc($checkIn) ?>">
        </label>

        <label class="home-search-field">
            <span>CHECK OUT</span>
            <input type="date" name="check_out" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= esc($checkOut) ?>">
        </label>

        <label class="home-search-field guests-field">
            <span>GUESTS</span>
            <div class="search-input-row">
                <i aria-hidden="true">♙</i>
                <select name="guests" aria-label="Number of guests">
                    <?php for ($guest = 1; $guest <= 15; $guest++) : ?>
                        <option value="<?= $guest ?>" <?= ($guestFilter === $guest ? 'selected' : '') ?>>
                            <?= $guest ?> guest<?= $guest === 1 ? '' : 's' ?>
                        </option>
                    <?php endfor; ?>
                    <option value="16" <?= $guestFilter > 15 ? 'selected' : '' ?>>More than 15 guests</option>
                </select>
            </div>
        </label>

        <button class="button button-amber search-submit" type="submit">
            Search <span aria-hidden="true">⌕</span>
        </button>
    </form>
</section>
