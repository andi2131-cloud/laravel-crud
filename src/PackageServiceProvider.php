<?php

namespace Arbp\LaravelCrud;

use Arbp\LaravelCrud\Console\Commands\InstallPackageCommand;
use Arbp\LaravelCrud\Console\Commands\MakeFiturCommand;
use Arbp\LaravelCrud\Console\Commands\MakeFiturDeleteCommand;
use Arbp\LaravelCrud\Http\Middleware\MenuAccessMiddleware;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

class PackageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(self::draftPath('stubs/config/menu.php.stub'), 'menu');
    }

    public function boot(Router $router): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallPackageCommand::class,
                MakeFiturCommand::class,
                MakeFiturDeleteCommand::class,
            ]);
        }

        $router->aliasMiddleware('menu.access', MenuAccessMiddleware::class);

        $this->publishes(self::publishableFiles(), 'laravel-crud');
    }

    public static function publishableFiles(): array
    {
        return [
            self::draftPath('stubs/config/menu.php.stub') => config_path('menu.php'),
            self::draftPath('stubs/resources/views/layouts/app.blade.php.stub') => resource_path('views/layouts/app.blade.php'),
            self::draftPath('stubs/resources/views/layouts/app/sidebar.blade.php.stub') => resource_path('views/layouts/app/sidebar.blade.php'),
            self::draftPath('stubs/resources/views/layouts/app/menu-item.blade.php.stub') => resource_path('views/layouts/app/menu-item.blade.php'),
        ];
    }

    public static function authPublishableFiles(): array
    {
        return [
            self::draftPath('stubs/auth/app/Http/Controllers/Auth/GoogleAuthController.php.stub') => app_path('Http/Controllers/Auth/GoogleAuthController.php'),
            self::draftPath('stubs/auth/app/Http/Controllers/Auth/OtpVerificationController.php.stub') => app_path('Http/Controllers/Auth/OtpVerificationController.php'),
            self::draftPath('stubs/auth/app/Services/Auth/OtpVerificationService.php.stub') => app_path('Services/Auth/OtpVerificationService.php'),
            self::draftPath('stubs/auth/app/Models/AuthOtpCode.php.stub') => app_path('Models/AuthOtpCode.php'),
            self::draftPath('stubs/auth/app/Mail/OtpCodeMail.php.stub') => app_path('Mail/OtpCodeMail.php'),
            self::draftPath('stubs/auth/resources/views/livewire/auth/google-otp.blade.php.stub') => resource_path('views/livewire/auth/google-otp.blade.php'),
            self::draftPath('stubs/auth/resources/views/livewire/auth/verify-email-token.blade.php.stub') => resource_path('views/livewire/auth/verify-email-token.blade.php'),
            self::draftPath('stubs/auth/resources/views/livewire/auth/login.blade.php.stub') => resource_path('views/livewire/auth/login.blade.php'),
            self::draftPath('stubs/auth/resources/views/livewire/auth/register.blade.php.stub') => resource_path('views/livewire/auth/register.blade.php'),
            self::draftPath('stubs/auth/resources/views/emails/auth-otp.blade.php.stub') => resource_path('views/emails/auth-otp.blade.php'),
            self::draftPath('stubs/auth/resources/views/components/auth/otp-code-autofill.blade.php.stub') => resource_path('views/components/auth/otp-code-autofill.blade.php'),
            self::draftPath('stubs/auth/routes/laravel-crud-auth.php.stub') => base_path('routes/laravel-crud-auth.php'),
        ];
    }

    public static function authMigrationStubs(): array
    {
        return [
            self::draftPath('stubs/auth/database/migrations/create_auth_otp_codes_table.php.stub') => 'create_auth_otp_codes_table',
            self::draftPath('stubs/auth/database/migrations/add_google_id_to_users_table.php.stub') => 'add_google_id_to_users_table',
        ];
    }

    private static function draftPath(string $path): string
    {
        return dirname(__DIR__).'/'.$path;
    }
}
