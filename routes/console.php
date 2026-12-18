<?php

use Illuminate\Support\Facades\Schedule;

// Doğrulanmamış, süresi geçmiş self-service kayıt taleplerini kapatır.
Schedule::command('platform:expire-registrations')->hourly()->withoutOverlapping();
