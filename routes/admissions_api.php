<?php

use App\Http\Controllers\Api\V1\WebsiteAdmissionController as C;
use Illuminate\Support\Facades\Route;

/* Admissions for the separate school website. Included inside the "website" group of api_v1.php (shared key). */
Route::prefix('admission')->name('admission.')->group(function () {
    Route::get('form', [C::class, 'form'])->name('form');
    Route::post('applications', [C::class, 'submit'])->name('submit');
    Route::post('lookup', [C::class, 'lookup'])->name('lookup');
    Route::get('applications/{token}', [C::class, 'show'])->name('show');
    Route::post('applications/{token}/respond', [C::class, 'respond'])->name('respond');
    Route::get('applications/{token}/letter', [C::class, 'letter'])->name('letter');
});
