<?php

namespace Arbp\LaravelCrud\Console\Commands;

use Arbp\LaravelCrud\PackageServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class InstallPackageCommand extends Command
{
    protected $signature = 'laravel-crud:install {--force : Overwrite existing package and auth files} {--with-auth : Install the optional Google and email OTP auth stubs} {--no-auth : Skip the optional auth stubs} {--no-user : Skip User model changes}';

    protected $description = 'Install menu templates and optionally Google OAuth/email OTP auth stubs';

    public function handle(): int
    {
        if ($this->option('with-auth') && $this->option('no-auth')) {
            $this->error('Gunakan salah satu opsi saja: --with-auth atau --no-auth.');

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $targets = array_values(PackageServiceProvider::publishableFiles());
        $existingTargets = array_filter($targets, fn (string $target): bool => File::exists($target));

        if (! $force && $existingTargets !== [] && ! $this->confirm('Some menu and template files already exist. Overwrite them?')) {
            $this->info('File package tidak diubah.');

            return self::SUCCESS;
        }

        $publishForce = $force || $existingTargets !== [];

        $publishExitCode = $this->call('vendor:publish', [
            '--provider' => PackageServiceProvider::class,
            '--tag' => 'laravel-crud',
            '--force' => $publishForce,
        ]);

        if ($publishExitCode !== self::SUCCESS) {
            $this->error('Publikasi file package gagal.');

            return self::FAILURE;
        }

        $this->info('Konfigurasi menu, layout app, sidebar, dan partial menu berhasil dipublikasikan.');
        $this->line('Jalankan npm run build agar Tailwind memuat class dari template yang baru dipublikasikan.');

        $withAuth = $this->shouldInstallAuth();

        if ($withAuth && ! $this->installAuthStubs($force)) {
            return self::FAILURE;
        }

        if ($this->option('no-user')) {
            $this->line('Periksa app/Models/User.php secara manual untuk MustVerifyEmail dan relasi OTP jika auth dipilih.');

            return self::SUCCESS;
        }

        $this->updateUserModel($withAuth);

        return self::SUCCESS;
    }

    private function shouldInstallAuth(): bool
    {
        if ($this->option('with-auth')) {
            return true;
        }

        if ($this->option('no-auth')) {
            return false;
        }

        if (! $this->input->isInteractive()) {
            $this->line('Auth opsional dilewati; gunakan --with-auth untuk memasang Google OAuth dan OTP email.');

            return false;
        }

        return $this->confirm('Apakah ingin memasang fitur auth Google OAuth dan verifikasi email OTP?', false);
    }

    private function installAuthStubs(bool $force): bool
    {
        $files = PackageServiceProvider::authPublishableFiles();
        $existingFiles = array_filter(array_values($files), fn (string $target): bool => File::exists($target));
        $overwrite = $force;

        if (! $force && $existingFiles !== []) {
            $overwrite = $this->input->isInteractive()
                && $this->confirm('Sebagian file auth sudah ada. Timpa file yang dikelola fitur auth?', false);
        }

        foreach ($files as $stub => $target) {
            if (File::exists($target) && ! $overwrite) {
                $this->line("Dipertahankan (sudah ada): {$target}");

                continue;
            }

            if (! File::exists($stub)) {
                $this->error("Stub auth tidak ditemukan: {$stub}");

                return false;
            }

            $contents = str_replace('{{ namespace }}', trim($this->laravel->getNamespace(), '\\'), File::get($stub));
            File::ensureDirectoryExists(dirname($target));

            if (File::put($target, $contents) === false) {
                $this->error("Gagal menulis file auth: {$target}");

                return false;
            }
        }

        if (! $this->installAuthMigrations() || ! $this->includeAuthRoutes() || ! $this->addGoogleServicesConfig()) {
            return false;
        }

        $this->info('Stub Google OAuth dan verifikasi email OTP berhasil dipasang.');
        $this->line('Pastikan laravel/socialite terpasang, isi kredensial Google dan SMTP, lalu jalankan php artisan migrate.');

        return true;
    }

    private function installAuthMigrations(): bool
    {
        $migrationPath = database_path('migrations');
        File::ensureDirectoryExists($migrationPath);

        foreach (PackageServiceProvider::authMigrationStubs() as $stub => $migrationName) {
            $matches = File::glob($migrationPath.'/*_'.$migrationName.'.php');

            if ($matches !== []) {
                $this->line("Migration {$migrationName} sudah ada; tidak ditambahkan lagi.");

                continue;
            }

            if (! File::exists($stub)) {
                $this->error("Stub migration auth tidak ditemukan: {$stub}");

                return false;
            }

            $timestamp = now();
            $target = $migrationPath.'/'.$timestamp->format('Y_m_d_His').'_'.$migrationName.'.php';

            while (File::exists($target)) {
                $timestamp = $timestamp->addSecond();
                $target = $migrationPath.'/'.$timestamp->format('Y_m_d_His').'_'.$migrationName.'.php';
            }

            if (File::put($target, File::get($stub)) === false) {
                $this->error("Gagal menulis migration auth: {$target}");

                return false;
            }
        }

        return true;
    }

    private function includeAuthRoutes(): bool
    {
        $path = base_path('routes/web.php');
        $require = "require __DIR__.'/laravel-crud-auth.php';";
        $contents = File::exists($path) ? File::get($path) : "<?php\n";

        if (str_contains($contents, 'laravel-crud-auth.php')) {
            return true;
        }

        foreach (['google.redirect', 'google.register', 'google.callback', 'google.otp', 'verification.token.notice'] as $routeName) {
            if (preg_match('/->name\([\'\"]'.preg_quote($routeName, '/').'[\'\"]\)/', $contents) === 1) {
                $this->warn("Route auth sudah ditemukan di routes/web.php ({$routeName}); include otomatis dilewati untuk menghindari route duplikat.");
                $this->line('Gabungkan routes/laravel-crud-auth.php secara manual untuk route yang belum tersedia.');

                return true;
            }
        }

        if (preg_match('/\?>\s*$/', $contents) === 1) {
            $updated = preg_replace('/\?>\s*$/', "\n\n".$require."\n?>\n", $contents, 1);
        } else {
            $updated = rtrim($contents)."\n\n".$require."\n";
        }

        File::ensureDirectoryExists(dirname($path));

        if (File::put($path, $updated) === false) {
            $this->error('Gagal menambahkan include route auth ke routes/web.php.');

            return false;
        }

        return true;
    }

    private function addGoogleServicesConfig(): bool
    {
        $path = config_path('services.php');
        $google = "    'google' => [\n        'client_id' => env('GOOGLE_CLIENT_ID'),\n        'client_secret' => env('GOOGLE_CLIENT_SECRET'),\n        'redirect' => env('GOOGLE_REDIRECT_URI'),\n    ],\n";

        if (! File::exists($path)) {
            File::ensureDirectoryExists(dirname($path));

            return File::put($path, "<?php\n\nreturn [\n".$google.'];'."\n") !== false;
        }

        $contents = File::get($path);

        if (preg_match('/[\'\"]google[\'\"]\s*=>/', $contents) === 1) {
            return true;
        }

        $closingArray = strrpos($contents, '];');

        if ($closingArray === false) {
            $this->warn('config/services.php tidak dapat dipatch otomatis; tambahkan konfigurasi services.google secara manual.');

            return true;
        }

        $updated = substr($contents, 0, $closingArray).$google.substr($contents, $closingArray);

        if (File::put($path, $updated) === false) {
            $this->error('Gagal menambahkan konfigurasi Google ke config/services.php.');

            return false;
        }

        return true;
    }

    private function updateUserModel(bool $withAuth): void
    {
        $userPath = app_path('Models/User.php');

        if (! File::exists($userPath)) {
            $this->warn('app/Models/User.php tidak ditemukan; tambahkan MustVerifyEmail secara manual jika diperlukan.');

            return;
        }

        $contents = File::get($userPath);
        $updated = $this->withMustVerifyEmail($contents);

        if ($updated !== null && $withAuth) {
            $updated = $this->withOtpSupport($updated);
        }

        if ($updated === null) {
            $this->warn('Struktur User.php tidak dikenali dengan aman; tidak ada perubahan pada model.');
            $this->line('Tambahkan MustVerifyEmail dan, jika auth dipilih, relasi otpCodes serta sendEmailVerificationNotification secara manual.');

            return;
        }

        if ($updated === $contents) {
            $this->info($withAuth
                ? 'User.php sudah memiliki MustVerifyEmail dan dukungan OTP.'
                : 'User.php sudah mengimplementasikan MustVerifyEmail.');

            return;
        }

        $question = $withAuth
            ? 'Tambahkan MustVerifyEmail dan dukungan verifikasi OTP pada app/Models/User.php?'
            : 'Tambahkan MustVerifyEmail pada app/Models/User.php?';

        if (! $this->confirm($question, true)) {
            $this->line('User.php tidak diubah; tambahkan MustVerifyEmail secara manual jika diperlukan.');

            return;
        }

        if (File::put($userPath, $updated) === false) {
            $this->error('Gagal memperbarui User.php.');

            return;
        }

        $this->info($withAuth
            ? 'MustVerifyEmail dan dukungan OTP berhasil ditambahkan ke User.php.'
            : 'MustVerifyEmail berhasil ditambahkan ke User.php.');
    }

    private function withMustVerifyEmail(string $contents): ?string
    {
        if (preg_match('/^[\t ]*(?:(?:final|abstract|readonly)\s+)*class\s+User\b(?<header>[^{}]*)(?<brace>\{)/m', $contents, $classMatch) !== 1) {
            return null;
        }

        $contract = 'Illuminate\\Contracts\\Auth\\MustVerifyEmail';
        $targetImport = false;
        $importAlias = 'MustVerifyEmail';

        if (preg_match('/^use\s+[^;]*\{[^}]*\bMustVerifyEmail\b[^}]*\}\s*;/m', $contents) === 1) {
            return null;
        }

        if (preg_match_all('/^use\s+([^;]+);/m', $contents, $imports) > 0) {
            foreach ($imports[1] as $import) {
                $parts = preg_split('/\s+as\s+/i', trim($import), 2);
                $importedClass = ltrim(trim($parts[0]), '\\');
                $lastSeparator = strrpos($importedClass, '\\');
                $alias = $parts[1] ?? ($lastSeparator === false ? $importedClass : substr($importedClass, $lastSeparator + 1));

                if (strcasecmp($importedClass, $contract) === 0) {
                    $targetImport = true;
                    $importAlias = trim($alias);

                    continue;
                }

                if (strcasecmp(trim($alias), 'MustVerifyEmail') === 0) {
                    return null;
                }
            }
        }

        $implementedInterfaces = [];

        if (preg_match('/\bimplements\s+([^{}]+)/', $classMatch['header'], $implementsMatch) === 1) {
            $implementedInterfaces = array_map('trim', explode(',', $implementsMatch[1]));
        }

        foreach ($implementedInterfaces as $interface) {
            if (strcasecmp(ltrim($interface, '\\'), $contract) === 0
                || ($targetImport && strcasecmp($interface, $importAlias) === 0)) {
                return $contents;
            }
        }

        $hasUnqualifiedName = ! $targetImport && in_array('MustVerifyEmail', $implementedInterfaces, true);
        $header = $classMatch['header'];
        $symbol = $importAlias;

        if (! $hasUnqualifiedName) {
            $trimmedHeader = rtrim($header);
            $trailingWhitespace = substr($header, strlen($trimmedHeader));
            $hasImplements = preg_match('/\bimplements\b/', $trimmedHeader) === 1;
            $header = $trimmedHeader.($hasImplements ? ', ' : ' implements ').$symbol.$trailingWhitespace;
            $headerOffset = strpos($contents, $classMatch[0]) + strpos($classMatch[0], $classMatch['header']);
            $contents = substr_replace($contents, $header, $headerOffset, strlen($classMatch['header']));
        }

        if (! $targetImport) {
            $importStatement = 'use '.$contract.';';

            if (preg_match('/^namespace\s+[^;]+;/m', $contents) === 1) {
                $contents = preg_replace_callback('/^namespace\s+[^;]+;/m', fn (array $match): string => $match[0]."\n\n".$importStatement, $contents, 1);
            } elseif (preg_match('/^namespace\b/m', $contents) === 1) {
                return null;
            } elseif (preg_match('/^<\?php\s*/', $contents) === 1) {
                $contents = preg_replace('/^<\?php\s*/', "<?php\n\n".$importStatement."\n", $contents, 1);
            } else {
                return null;
            }
        }

        return $contents;
    }

    private function withOtpSupport(string $contents): ?string
    {
        $methods = [];
        $namespace = trim($this->laravel->getNamespace(), '\\');

        if (preg_match('/\bfunction\s+otpCodes\s*\(/', $contents) !== 1) {
            $methods[] = "    public function otpCodes(): \\Illuminate\\Database\\Eloquent\\Relations\\HasMany\n    {\n        return \$this->hasMany(\\{$namespace}\\Models\\AuthOtpCode::class);\n    }";
        }

        if (preg_match('/\bfunction\s+sendEmailVerificationNotification\s*\(/', $contents) !== 1) {
            $methods[] = "    public function sendEmailVerificationNotification(): void\n    {\n        app(\\{$namespace}\\Services\\Auth\\OtpVerificationService::class)\n            ->send(\$this, \\{$namespace}\\Models\\AuthOtpCode::PURPOSE_REGISTRATION);\n    }";
        }

        if ($methods === []) {
            return $contents;
        }

        $closingBrace = $this->userClassClosingBrace($contents);

        if ($closingBrace === null) {
            return null;
        }

        return substr_replace($contents, "\n\n".implode("\n\n", $methods)."\n", $closingBrace, 0);
    }

    private function userClassClosingBrace(string $contents): ?int
    {
        $tokens = token_get_all($contents);
        $offset = 0;
        $classFound = false;
        $insideClass = false;
        $braceDepth = 0;

        foreach ($tokens as $index => $token) {
            $text = is_array($token) ? $token[1] : $token;

            if (! $classFound && is_array($token) && $token[0] === T_CLASS) {
                $next = $index + 1;

                while (isset($tokens[$next]) && is_array($tokens[$next])
                    && in_array($tokens[$next][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $next++;
                }

                $classFound = isset($tokens[$next])
                    && is_array($tokens[$next])
                    && $tokens[$next][0] === T_STRING
                    && strcasecmp($tokens[$next][1], 'User') === 0;
            }

            if ($classFound && $text === '{') {
                $insideClass = true;
                $braceDepth++;
            } elseif ($insideClass && $text === '}') {
                $braceDepth--;

                if ($braceDepth === 0) {
                    return $offset;
                }
            }

            $offset += strlen($text);
        }

        return null;
    }
}
