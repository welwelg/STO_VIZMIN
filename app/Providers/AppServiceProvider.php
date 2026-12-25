<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->allowLargerUploadsWhenServing();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * PHP reads upload limits only when it starts, so the development server is
     * told to also read config/php. On Windows it also needs the TEMP folder,
     * where PHP keeps a file while it is uploaded.
     */
    protected function allowLargerUploadsWhenServing(): void
    {
        if (! app()->runningConsoleCommand('serve')) {
            return;
        }

        // An empty first part keeps the folder PHP already reads by itself.
        $folders = (string) getenv('PHP_INI_SCAN_DIR').PATH_SEPARATOR.config_path('php');

        putenv("PHP_INI_SCAN_DIR={$folders}");
        $_ENV['PHP_INI_SCAN_DIR'] = $folders;

        array_push(ServeCommand::$passthroughVariables, 'TEMP', 'TMP');
    }
}
