<?php

namespace ME\MerchandisingSfl;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

class MerchandisingSflServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerNumberInputStyle();

        $this->loadRoutesFrom(__DIR__ . '/routes/web.php');
        $this->loadViewsFrom(__DIR__ . '/resources/views', 'merchandising-sfl');
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\Commands\Overview::class, Console\Commands\SewingHourlyMailCommand::class, Console\Commands\DailyProductionMailCommand::class]);
        }

        // Sewing Hourly Production Report mail: 30 minutes after every sewing hour (8-9 AM → 9:30 …, OT hours only
        // when they have output — the command decides). Needs the host cron: schedule:run.
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            // Daily Production report of the day, every evening.
            if (config('merchandising-sfl.daily_production_mail.enabled', true)) {
                $schedule->command('msfl:daily-production-mail')->dailyAt(config('merchandising-sfl.daily_production_mail.at', '21:00'))->withoutOverlapping();
            }
            if (! config('merchandising-sfl.sewing_hourly_mail.enabled', true)) {
                return;
            }
            $hours = collect(Services\SewingHourlyMail::mailSlots())->map(fn ($h) => $h + 1)->implode(',');
            $minute = (int) config('merchandising-sfl.sewing_hourly_mail.minute', 30);
            $schedule->command('msfl:sewing-hourly-mail')->cron("{$minute} {$hours} * * *")->withoutOverlapping();
        });

        $this->mergeSidebar();
        $this->mergePermissions();
        $this->registerApprovalModules();
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/Config/config.php', 'merchandising-sfl');
    }

    private function mergeSidebar(): void
    {
        if (! file_exists($sidebar = __DIR__ . '/Config/sidebar.php')) {
            return;
        }

        // Sidebar entries are a numeric array — must array_merge, not mergeConfigFrom.
        Config::set('sidebar', array_merge(
            config('sidebar', []),
            require $sidebar
        ));
    }

    /** Buyer and sample decisions on the host's central Approvals page. */
    private function registerApprovalModules(): void
    {
        if (! interface_exists(\App\Contracts\ApprovalHandlerInterface::class)) {
            return;
        }

        Config::set('approval.modules', array_merge([
            Models\Buyer::APPROVAL_MODULE => Approvals\BuyerApprovalHandler::class,
            Services\SampleDecision::MODULE => Approvals\SampleApprovalHandler::class,
        ], config('approval.modules', [])));
    }

    private function mergePermissions(): void
    {
        if (! file_exists($file = __DIR__ . '/Config/permission.php')) {
            return;
        }

        $permissions = require $file;
        $main = config('permission', []);
        $main['modules'] = $main['modules'] ?? [];

        // The host's config/permission.php nests every group under a top-level
        // 'modules' key — both the Roles Setup screen and hasPermission() read
        // it from there (same as ProductionTraceServiceProvider).
        foreach ($permissions as $group => $modules) {
            $main['modules'][$group] = $modules;
        }

        Config::set('permission', $main);
    }

    /**
     * Number inputs across the admin panel: no spinner arrows, text centered.
     * Pushed once per request into the admin layout's @stack('css'); every
     * SFL package registers this, the shared container flag keeps it single.
     */
    private function registerNumberInputStyle(): void
    {
        \Illuminate\Support\Facades\View::composer('*layouts.app', function ($view) {
            if ($this->app->bound('sfl.number-input-style')) {
                return;
            }
            $this->app->instance('sfl.number-input-style', true);

            $view->getFactory()->startPush('css', '<style>'
                . 'input[type="number"]::-webkit-outer-spin-button,'
                . 'input[type="number"]::-webkit-inner-spin-button{-webkit-appearance:none;margin:0;}'
                . 'input[type="number"]{-moz-appearance:textfield;appearance:textfield;text-align:center !important;}'
                . '</style>');
        });
    }
}
