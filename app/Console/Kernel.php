<?php

// app/Console/Kernel.php
protected function schedule(\Illuminate\Console\Scheduling\Schedule $schedule): void
{
    // roda a cada 10 minutos; ajuste se necessário
    $schedule->command('zoppy:sync-customers --limit=500')
        ->everyTenMinutes()
        ->withoutOverlapping()
        ->onOneServer()
        ->runInBackground()
        ->sendOutputTo(storage_path('logs/zoppy_sync.log'));

    // Products
    $schedule->command('zoppy:sync-products --limit=1000')
        ->hourlyAt(5)->withoutOverlapping()->onOneServer()->runInBackground()
        ->sendOutputTo(storage_path('logs/zoppy_sync_products.log'));

    // Orders
    $schedule->command('zoppy:sync-orders --limit=2000')
        ->everyFifteenMinutes()->withoutOverlapping()->onOneServer()->runInBackground()
        ->sendOutputTo(storage_path('logs/zoppy_sync_orders.log'));


}

