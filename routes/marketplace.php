<?php

use App\Http\Controllers\MarketplaceController;

Route::controller(MarketplaceController::class)->group(function () {
    Route::get('/marketplace/{slug}', 'index')->name('marketplace');
    Route::get('/marketplaces/market-theme', 'all_themes')->name('themes.all');
    // Route::post('/marketplace/section/featured', 'load_featured_section')->name('marketplace.section.featured');
    // Route::post('/marketplace/section/home_categories', 'load_home_categories_section')->name('marketplace.section.home_categories');
    // Route::post('/marketplace/section/best_selling', 'load_best_selling_section')->name('marketplace.section.best_selling');
    // Route::post('/marketplace/section/home_market', 'load_home_market_section')->name('marketplace.section.home_market');
    // Route::post('/marketplace/section/home_categories', 'load_home_categories_section')->name('marketplace.section.home_categories');
    // Route::post('/marketplace/section/best_sellers', 'load_best_sellers_section')->name('marketplace.section.best_sellers');
});
