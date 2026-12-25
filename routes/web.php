<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\BookingDetailsController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\EarningsController;
use App\Http\Controllers\EditParkingController;
use App\Http\Controllers\FindParkingController;
use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegisterParkingController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SigninController;
use App\Http\Controllers\SignupController;
use App\Http\Controllers\VerifyEmailController;
use App\Http\Controllers\YourParkingController;
use App\Support\Garage;
use Illuminate\Support\Facades\Route;

// Non-numeric ids are a 404, not a database error.
Route::patterns(['garage_id' => '[0-9]{1,18}', 'booking_id' => '[0-9]{1,18}', 'id' => '[0-9]{1,18}']);

Route::get('/', [FindParkingController::class, 'home']);
Route::get('/find-parking', [FindParkingController::class, 'index']);

Route::get('/signup', [SignupController::class, 'showForm']);
Route::post('/signup', [SignupController::class, 'register'])->middleware('throttle:forms');
Route::get('/signin', [SigninController::class, 'showForm']);
Route::post('/signin', [SigninController::class, 'login'])->middleware('throttle:signin');
Route::post('/logout', [SigninController::class, 'logout'])->name('logout');

Route::view('/forgot-password', 'forgot_password');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendLink'])->middleware('throttle:forms');
Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showReset'])->name('password.reset');
Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->middleware('throttle:forms')->name('password.update');

Route::get('/verify-email/{id}/{hash}', [VerifyEmailController::class, 'confirm'])->name('verification.verify');

Route::get('/auth/google', [GoogleController::class, 'redirectToGoogle'])->name('google.login');
Route::get('/auth/google/callback', [GoogleController::class, 'handleGoogleCallback']);

// The gateway posts here from its own site, without our session cookie. Skipping the web group skips the
// CSRF check and, just as important, avoids sending a fresh cookie that would sign the driver out.
Route::withoutMiddleware('web')->group(function () {
    Route::match(['get', 'post'], '/payment/{booking_id}/return', [PaymentController::class, 'finish'])->name('payment.return');
    Route::post('/payment/ipn', [PaymentController::class, 'ipn'])->name('payment.ipn');
});

Route::middleware('account')->group(function () {
    Route::get('/verify-email', [VerifyEmailController::class, 'notice']);
    Route::post('/verify-email', [VerifyEmailController::class, 'send'])->middleware('throttle:forms')->name('verification.send');

    Route::view('/profile', 'profile');
    Route::view('/profile/edit', 'profile_edit');
    Route::post('/profile/edit', [ProfileController::class, 'update']);
    Route::post('/profile/delete', [ProfileController::class, 'delete'])->name('profile.delete');

    Route::get('/booking-details/{garage_id}', [BookingDetailsController::class, 'show'])->name('booking-details');
    Route::post('/booking-details/{garage_id}', [BookingDetailsController::class, 'store'])->name('booking-details.store');
    Route::match(['get', 'post'], '/order-confirmation/{booking_id}', [BookingDetailsController::class, 'confirmation'])->name('order-confirmation');
    Route::post('/release/{booking_id}', [BookingDetailsController::class, 'release'])->name('booking.release');
    Route::post('/cancel/{booking_id}', [BookingDetailsController::class, 'cancel'])->name('booking.cancel');
    Route::post('/payment/{booking_id}', [PaymentController::class, 'start'])->name('payment.start');
    Route::post('/extend/{booking_id}', [BookingDetailsController::class, 'extend'])->name('booking.extend');
    Route::post('/review/{booking_id}', [ReviewController::class, 'store'])->name('review.store');
    Route::get('/previous-parking', [BookingDetailsController::class, 'previous'])->name('previous-parking');
});

Route::middleware('account:owner')->group(function () {
    Route::get('/owner/dashboard', [EarningsController::class, 'dashboard'])->name('owner.dashboard');
    Route::get('/owner/earnings.csv', [EarningsController::class, 'download'])->name('owner.download');
    Route::get('/owner/calendar', [CalendarController::class, 'show'])->name('owner.calendar');
    Route::post('/owner/calendar/{garage_id}/close', [CalendarController::class, 'close'])->name('owner.close');
    Route::post('/owner/calendar/{garage_id}/open', [CalendarController::class, 'open'])->name('owner.open');
    Route::get('/your-parking', [YourParkingController::class, 'index'])->name('your-parking');
    Route::view('/register-parking', 'register_parking');
    Route::post('/register-parking', [RegisterParkingController::class, 'register'])->name('register-parking');
});

// Owners edit their own garages, admins edit any.
Route::middleware('account:owner,admin')->group(function () {
    Route::get('/edit-parking/{garage_id}', [EditParkingController::class, 'edit'])->name('edit-parking');
    Route::post('/edit-parking/{garage_id}', [EditParkingController::class, 'update'])->name('update-parking');
    Route::post('/edit-parking/{garage_id}/remove-images', [EditParkingController::class, 'removeImages'])->name('edit-parking.remove-images');
    Route::post('/edit-parking/{garage_id}/delete', [EditParkingController::class, 'destroy'])->name('edit-parking.destroy');
});

Route::middleware('account:admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'overview'])->name('overview');
    Route::get('/log', [AdminController::class, 'log'])->name('log');
    Route::post('/reviews/{id}/delete', [ReviewController::class, 'destroy'])->name('reviews.delete');

    Route::get('/bookings', [BookingDetailsController::class, 'adminBookings'])->name('bookings');
    Route::get('/bookings/{booking_id}/edit', [BookingDetailsController::class, 'adminBookingForm'])->name('bookings.form');
    Route::post('/bookings/{booking_id}/edit', [BookingDetailsController::class, 'adminEditBooking'])->name('bookings.edit');
    Route::post('/bookings/{booking_id}/delete', [BookingDetailsController::class, 'adminDeleteBooking'])->name('bookings.delete');

    Route::get('/payouts', [EarningsController::class, 'adminPayouts'])->name('payouts');
    Route::post('/payouts/{garage_id}', [EarningsController::class, 'adminPay'])->name('payouts.pay');

    Route::get('/users', [ProfileController::class, 'adminIndex'])->name('users');
    Route::get('/users/{id}/edit', [ProfileController::class, 'adminEdit'])->name('users.edit');
    Route::post('/users/{id}/edit', [ProfileController::class, 'adminUpdate'])->name('users.update');
    Route::post('/users/{id}/suspend', [ProfileController::class, 'adminSuspend'])->name('users.suspend');
    Route::post('/users/{id}/delete', [ProfileController::class, 'adminDelete'])->name('users.delete');

    Route::get('/parking', [YourParkingController::class, 'adminIndex'])->name('parking');
    Route::post('/parking/{garage_id}/approve', [EditParkingController::class, 'approve'])->name('approve');
    Route::post('/parking/{garage_id}/reject', [EditParkingController::class, 'reject'])->name('reject');
    Route::get('/parking/{garage_id}/{document}', [EditParkingController::class, 'document'])
        ->whereIn('document', Garage::DOCUMENTS)->name('document');
    Route::redirect('/edit-parking/{garage_id}', '/edit-parking/{garage_id}');
});

// Runs unknown addresses through the web group, so the 404 page still knows who is signed in.
Route::fallback(fn () => abort(404));
