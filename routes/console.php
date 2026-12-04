<?php

use Illuminate\Support\Facades\Schedule;

// Runs from the host's cron: * * * * * php artisan schedule:run
Schedule::command('cms:sweep')->daily();
