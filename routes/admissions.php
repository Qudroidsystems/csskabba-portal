<?php

use App\Http\Controllers\Admission\AdmissionAdminController as AD;
use App\Http\Controllers\Website\AdmissionSiteController as AS_;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Online admissions
|--------------------------------------------------------------------------
| Public: the application form is on /admissions (website.php); these handle
| sending it and the applicant's own page. Admin: portal › Admissions.
| Included from routes/web.php.
*/

Route::prefix('admissions')->name('site.admission.')->group(function () {
    Route::post('/application', [AS_::class, 'submit'])->middleware('throttle:30,10')->name('submit');
    Route::get('/track', [AS_::class, 'trackForm'])->name('track');
    Route::post('/track', [AS_::class, 'track'])->middleware('throttle:10,10')->name('track.find');
    Route::get('/application/{token}', [AS_::class, 'show'])->where('token', '[A-Za-z0-9]{40,64}')->name('show');
    Route::post('/application/{token}', [AS_::class, 'respond'])->where('token', '[A-Za-z0-9]{40,64}')->middleware('throttle:20,10')->name('respond');
    Route::get('/application/{token}/letter', [AS_::class, 'letter'])->where('token', '[A-Za-z0-9]{40,64}')->name('letter');
});

Route::middleware('auth')->prefix('admin/admissions')->name('admissions.admin.')->group(function () {
    Route::get('/', [AD::class, 'index'])->name('index');
    Route::get('/export.csv', [AD::class, 'export'])->name('export');
    Route::post('/bulk', [AD::class, 'bulk'])->name('bulk');

    Route::get('/form', [AD::class, 'form'])->name('form');
    Route::post('/form/sections', [AD::class, 'saveSection'])->name('sections.store');
    Route::post('/form/sections/{section}', [AD::class, 'saveSection'])->whereNumber('section')->name('sections.save');
    Route::delete('/form/sections/{section}', [AD::class, 'deleteSection'])->whereNumber('section')->name('sections.delete');
    Route::post('/form/fields', [AD::class, 'saveField'])->name('fields.store');
    Route::post('/form/fields/{field}', [AD::class, 'saveField'])->whereNumber('field')->name('fields.save');
    Route::post('/form/fields/{field}/toggle', [AD::class, 'toggleField'])->whereNumber('field')->name('fields.toggle');
    Route::delete('/form/fields/{field}', [AD::class, 'deleteField'])->whereNumber('field')->name('fields.delete');
    Route::post('/form/order', [AD::class, 'order'])->name('order');

    Route::get('/settings', [AD::class, 'settings'])->name('settings');
    Route::post('/settings', [AD::class, 'saveSettings'])->name('settings.save');
    Route::get('/emails', [AD::class, 'emails'])->name('emails');
    Route::post('/emails', [AD::class, 'saveEmails'])->name('emails.save');
    Route::post('/emails/test', [AD::class, 'testEmail'])->middleware('throttle:6,10')->name('emails.test');

    Route::get('/{application}', [AD::class, 'show'])->whereNumber('application')->name('show');
    Route::delete('/{application}', [AD::class, 'destroy'])->whereNumber('application')->name('delete');
    Route::post('/{application}/status', [AD::class, 'status'])->whereNumber('application')->name('status');
    Route::post('/{application}/score', [AD::class, 'score'])->whereNumber('application')->name('score');
    Route::post('/{application}/note', [AD::class, 'note'])->whereNumber('application')->name('note');
    Route::post('/{application}/email', [AD::class, 'email'])->whereNumber('application')->name('email');
    Route::post('/{application}/payment', [AD::class, 'payment'])->whereNumber('application')->name('payment');
    Route::post('/{application}/enrol', [AD::class, 'enrol'])->whereNumber('application')->name('enrol');
    Route::get('/{application}/letter', [AD::class, 'letter'])->whereNumber('application')->name('letter');
    Route::get('/files/{file}', [AD::class, 'file'])->whereNumber('file')->name('file');
});
