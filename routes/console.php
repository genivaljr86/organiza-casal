<?php
use Illuminate\Support\Facades\Schedule;

Schedule::command('finance:check-bills --notify')
    ->dailyAt('08:00')
    ->timezone('America/Sao_Paulo');

Schedule::command('notifications:send-daily-summary')
    ->dailyAt('09:00')
    ->timezone('America/Sao_Paulo');
