<?php

namespace Arbp\LaravelCrud;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Arbp\LaravelCrud\Console\Commands\InstallPackageCommand;
use Arbp\LaravelCrud\Console\Commands\MakeFiturCommand;
use Arbp\LaravelCrud\Console\Commands\MakeFiturDeleteCommand;
use Arbp\LaravelCrud\Http\Middleware\MenuAccessMiddleware;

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

    private static function draftPath(string $path): string
    {
        return dirname(__DIR__).'/'.$path;
    }
}