<?php

use Illuminate\Support\Facades\Schedule;

// The public demo starts fresh every night.
Schedule::command('sift:reset-demo')->dailyAt('03:00')->timezone('UTC')->when(fn () => config('sift.demo.enabled'));
