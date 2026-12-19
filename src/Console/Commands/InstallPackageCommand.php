<?php

namespace Arbp\LaravelCrud\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Arbp\LaravelCrud\PackageServiceProvider;

class InstallPackageCommand extends Command
{
    protected $signature = 'laravel-crud:install {--force : Overwrite existing menu and template files} {--no-user : Skip the MustVerifyEmail check for app/Models/User.php}';

    protected $description = 'Publish the current menu templates and optionally enable email verification on the User model';

    public function handle(): int
    {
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

        if ($this->option('no-user')) {
            $this->line('Periksa secara manual apakah app/Models/User.php perlu mengimplementasikan MustVerifyEmail.');

            return self::SUCCESS;
        }

        $this->updateUserModel();

        return self::SUCCESS;
    }

    private function updateUserModel(): void
    {
        $userPath = app_path('Models/User.php');

        if (! File::exists($userPath)) {
            $this->warn('app/Models/User.php tidak ditemukan; tambahkan MustVerifyEmail secara manual jika diperlukan.');

            return;
        }

        $contents = File::get($userPath);
        $updated = $this->withMustVerifyEmail($contents);

        if ($updated === null) {
            $this->warn('Struktur User.php tidak dikenali dengan aman; tidak ada perubahan pada model.');
            $this->line('Tambahkan use Illuminate\Contracts\Auth\MustVerifyEmail; dan implementasikan interface tersebut secara manual.');

            return;
        }

        if ($updated === $contents) {
            $this->info('User.php sudah mengimplementasikan MustVerifyEmail.');

            return;
        }

        if (! $this->confirm('Tambahkan MustVerifyEmail pada app/Models/User.php?', true)) {
            $this->line('User.php tidak diubah; tambahkan MustVerifyEmail secara manual jika diperlukan.');

            return;
        }

        if (File::put($userPath, $updated) === false) {
            $this->error('Gagal memperbarui User.php.');

            return;
        }

        $this->info('MustVerifyEmail berhasil ditambahkan ke User.php.');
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
}