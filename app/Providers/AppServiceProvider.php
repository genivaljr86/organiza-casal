<?php

namespace App\Providers;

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
    }
}