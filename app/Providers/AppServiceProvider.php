<?php

namespace App\Providers;

use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Observers\BillObserver;
use App\Modules\Finance\Observers\ExpenseObserver;
use Carbon\Carbon;
use Illuminate\Support\ServiceProvider;
use App\Core\Support\TextFormatter;
use Illuminate\Support\Facades\Blade;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Carbon::setLocale(config('app.locale'));

        Blade::directive('linkify', function ($expression) {
            return "<?php echo \\App\\Core\\Support\\TextFormatter::linkify({$expression}); ?>";
        });

        Bill::observe(BillObserver::class);
        Expense::observe(ExpenseObserver::class);

        \Illuminate\Support\Facades\View::composer('layouts.app', function ($view) {
            $profileId = (int) session('active_profile_id');
            if ($profileId > 0) {
                $activeProfile = \App\Core\Models\Profile::find($profileId);
                if ($activeProfile) {
                    $feed = app(\App\Core\Services\NotificationCenterService::class)->getFeedForProfile($profileId);

                    $view->with([
                        'activeProfile' => $activeProfile,
                        'notificationFeed' => $feed,
                    ]);
                }
            }
        });
    }
}