<?php

use Illuminate\Support\Facades\Route;

/*
 * İşletme paneli rotaları Aşama 4'te (tenant çözümleme ara katmanıyla) eklenecek.
 */
Route::get('/', fn () => response('OTO SERVİS PRO', 200));
