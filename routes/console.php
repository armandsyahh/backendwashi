<?php

use Illuminate\Support\Facades\Schedule;

// Peringatan juga disinkronkan setiap kali notifikasi dibuka, jadi tetap berjalan tanpa cron.
Schedule::command('notifications:sync')->dailyAt('07:00');
