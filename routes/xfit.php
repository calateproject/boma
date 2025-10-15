<?php

use App\Http\Controllers\Xfit\GymLocationController;
use App\Http\Controllers\Xfit\CategoryController;
use App\Http\Controllers\Xfit\PersonalTrainerController;

Route::group(['prefix' =>'admin', 'middleware' => ['auth', 'admin']], function(){
    //Gym Manager
    Route::resource('gym-location', GymLocationController::class);
    Route::controller(GymLocationController::class)->group(function () {
        Route::get('/gym-location/edit/{id}', 'edit')->name('gym.edit');
        Route::get('/gym-location/destroy/{id}', 'destroy')->name('gym.destroy');
        Route::post('/gym-location/featured', 'updateFeatured')->name('gym.featured');
    });
    // Classes Category
    Route::resource('classes-category', CategoryController::class);
    Route::controller(CategoryController::class)->group(function () {
        Route::post('/classes-category/featured', 'updateFeatured')->name('classes.featured');

    });
    // Trainer
    Route::resource('trainers', PersonalTrainerController::class);
    Route::controller(PersonalTrainerController::class)->group(function () {
        Route::get('trainers_ban/{trainer}', 'ban')->name('customers.ban');
        //Route::get('/trainners/login/{id}', 'login')->name('customers.login');
        Route::get('/trainners/destroy/{id}', 'destroy')->name('customers.destroy');
        Route::post('/bulk-trainner-delete', 'bulk_trainer_delete')->name('bulk-trainer-delete');
    });
});
// //personal trainer program history
// Route::group(['middleware' => ['customer', 'verified', 'unbanned']], function () {
//     Route::controller(GymLocationController::class)->group(function () {
//         Route::get('/workout-history', 'history')->name('workout.history');
//         Route::get('/workout_history/details/{id}', 'workout_history_details')->name('workout_history.details');
//         Route::post('/workout_access_gate', 'workout_qrcode_scan')->name('workout_qrcode.scan');
//     });
// });