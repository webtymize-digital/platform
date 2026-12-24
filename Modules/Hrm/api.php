<?php

use Illuminate\Support\Facades\Route;
use Modules\Hrm\Http\Controllers\ApiV1Controller;

// Salt-okunur API v1: GET /api/hrm/v1/…  (firma alt alan adında, Authorization: Bearer <anahtar>)
Route::get('/personel', [ApiV1Controller::class, 'personel'])->name('personel');
Route::get('/personel/{id}', [ApiV1Controller::class, 'personelDetay'])->whereNumber('id')->name('personel.show');
Route::get('/departmanlar', [ApiV1Controller::class, 'departmanlar'])->name('departmanlar');
Route::get('/pozisyonlar', [ApiV1Controller::class, 'pozisyonlar'])->name('pozisyonlar');
Route::get('/izinler', [ApiV1Controller::class, 'izinler'])->name('izinler');
Route::get('/devam', [ApiV1Controller::class, 'devam'])->name('devam');
Route::get('/rapor', [ApiV1Controller::class, 'raporlar'])->name('raporlar');
Route::get('/rapor/{kaynak}', [ApiV1Controller::class, 'rapor'])->where('kaynak', '[a-z_]+')->name('rapor');
