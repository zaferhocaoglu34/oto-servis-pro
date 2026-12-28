<?php

use Illuminate\Support\Facades\Schedule;

// Doğrulanmamış, süresi geçmiş self-service kayıt taleplerini kapatır.
Schedule::command('platform:expire-registrations')->hourly()->withoutOverlapping();

// Gece mutabakatı: stok, cari, kasa ve servis toplamları hareketlerle karşılaştırılır; fark düzeltilmez, uyarılır.
Schedule::command('tenant:reconcile --all')->dailyAt('03:30')->timezone('Europe/Istanbul')->withoutOverlapping();
