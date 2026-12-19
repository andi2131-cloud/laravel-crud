<?php

namespace Arbp\LaravelCrud\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

use function Laravel\Prompts\text;

class MakeFiturDeleteCommand extends Command
{
    protected $signature = 'make:fitur-delete {nama? : Nama fitur yang akan dihapus}';

    protected $description = 'Menghapus file, menu, route, dan migration sebuah fitur';

    public function handle(): int
    {
        $featureInput = $this->argument('nama') ?: text('Nama fitur yang akan dihapus?', required: true);
        $feature = strtolower(trim((string) $featureInput));

        if (! preg_match('/^[a-z][a-z0-9]*$/', $feature)) {
            $this->error('Nama fitur harus diawali huruf dan hanya boleh berisi huruf atau angka.');

            return self::FAILURE;
        }

        $featureTitle = Str::studly($feature);
        $controllerNames = array_values(array_unique([Str::studly($feature).'C', $feature.'C']));
        $livewireName = Str::studly($feature).'Live';
        $modelNames = array_values(array_unique([Str::studly($feature).'M', $feature.'M']));
        $modelPaths = array_map(fn (string $name): string => base_path('app/Models/'.$name.'.php'), $modelNames);
        $modelPath = collect($modelPaths)->first(fn (string $path): bool => File::exists($path)) ?? $modelPaths[0];
        $controllerPaths = array_map(fn (string $name): string => base_path('app/Http/Controllers/'.$name.'.php'), $controllerNames);
        $featureFiles = [
            'Model' => $modelPaths,
            'Controller' => $controllerPaths,
            'Livewire Class' => base_path('app/Livewire/'.$livewireName.'.php'),
            'Livewire View' => base_path('resources/views/livewire/'.$feature.'-live.blade.php'),
            'Main View' => base_path('resources/views/fitur/layout/'.$feature.'.blade.php'),
        ];
        $table = $this->modelTable($modelPath, $feature);
        $migrations = $this->relatedMigrations($feature, $table);
        $menuPath = base_path('config/menu.php');
        $routesPath = base_path('routes/web.php');

        $this->line('Target penghapusan untuk fitur '.$featureTitle.':');

        foreach ($featureFiles as $label => $paths) {
            foreach ((array) $paths as $path) {
                $status = File::exists($path) ? 'ditemukan' : 'tidak ditemukan';
                $this->line("- {$label}: {$path} ({$status})");
            }
        }

        $this->line('- Menu: entri dengan route atau pattern fitur.'.$feature);
        $this->line('- Route: deklarasi Route::get yang menggunakan '.implode(' atau ', $controllerNames).' serta import-nya.');
        $this->line('- Migration terkait tabel '.$table.':');

        if ($migrations === []) {
            $this->line('  Tidak ditemukan.');
        } else {
            foreach ($migrations as $migration) {
                $this->line('  '.basename($migration));
            }
        }

        if (! $this->confirm("Apakah Anda yakin ingin menghapus seluruh file dan konfigurasi fitur {$featureTitle}? Tindakan ini tidak dapat dibatalkan.", false)) {
            $this->info('Penghapusan dibatalkan.');

            return self::SUCCESS;
        }

        $deleteMigrations = $migrations !== []
            && $this->confirm('Apakah Anda ingin menghapus file migration dan menghilangkan tabelnya dari database?', false);
        $existingModelNames = array_values(array_filter($modelNames, fn (string $name, int $index): bool => File::exists($modelPaths[$index]), ARRAY_FILTER_USE_BOTH));
        $deleteModel = $existingModelNames !== []
            && $this->confirm('Apakah Anda yakin ingin menghapus Model '.implode(' dan ', $existingModelNames).'?', false);

        if ($deleteMigrations) {
            foreach ($migrations as $migrationPath) {
                $relativePath = 'database/migrations/'.basename($migrationPath);
                $migrationName = basename($migrationPath, '.php');

                try {
                    $migrationBatch = $this->migrationBatch($migrationName);

                    if ($migrationBatch === null) {
                        $this->line('Migration belum tercatat sebagai dijalankan; rollback dilewati: '.$relativePath);

                        continue;
                    }

                    $exitCode = Artisan::call('migrate:rollback', [
                        '--path' => $relativePath,
                        '--batch' => $migrationBatch,
                        '--force' => true,
                    ]);
                } catch (Throwable $exception) {
                    $this->error('Rollback gagal untuk '.$relativePath.': '.$exception->getMessage());

                    return self::FAILURE;
                }

                if ($exitCode !== self::SUCCESS) {
                    $this->error('Rollback gagal untuk '.$relativePath.': '.trim(Artisan::output()));

                    return self::FAILURE;
                }

                if ($this->migrationHasRun($migrationName)) {
                    $this->error('Rollback tidak menghapus record migration '.$migrationName.'. File tidak dihapus.');

                    return self::FAILURE;
                }
            }

            try {
                Schema::dropIfExists($table);

                if (Schema::hasTable($table)) {
                    $this->error('Tabel '.$table.' masih ada setelah proses penghapusan. File migration tidak dihapus.');

                    return self::FAILURE;
                }
            } catch (Throwable $exception) {
                $this->error('Gagal menghapus tabel '.$table.': '.$exception->getMessage());

                return self::FAILURE;
            }

            foreach ($migrations as $migrationPath) {
                if (File::delete($migrationPath)) {
                    $this->info('File migration berhasil dihapus: '.$migrationPath);
                } else {
                    $this->error('Tabel sudah dihapus, tetapi file migration gagal dihapus: '.$migrationPath);

                    return self::FAILURE;
                }
            }

            $this->info('Tabel fitur berhasil dihapus: '.$table);
        } else {
            foreach ($migrations as $migrationPath) {
                $this->line('Dilewati: '.$migrationPath.' (tidak dikonfirmasi)');
            }
        }

        $failed = false;

        foreach ($featureFiles as $label => $path) {
            if ($label === 'Model') {
                foreach ($path as $modelFile) {
                    if (! File::exists($modelFile)) {
                        $this->line('Dilewati (tidak ditemukan): '.$modelFile);
                    } elseif (! $deleteModel) {
                        $this->line('Dilewati (tidak dikonfirmasi): '.$modelFile);
                    } else {
                        $failed = ! $this->deleteFile($modelFile) || $failed;
                    }
                }

                continue;
            }

            foreach ((array) $path as $featureFile) {
                $failed = ! $this->deleteFile($featureFile) || $failed;
            }
        }

        $failed = ! $this->cleanMenu($menuPath, $feature) || $failed;
        $failed = ! $this->cleanRoutes($routesPath, $controllerNames) || $failed;

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function migrationBatch(string $migrationName): ?int
    {
        if (! Schema::hasTable('migrations')) {
            return null;
        }

        $batch = DB::table('migrations')->where('migration', $migrationName)->value('batch');

        return $batch === null ? null : (int) $batch;
    }

    private function migrationHasRun(string $migrationName): bool
    {
        return $this->migrationBatch($migrationName) !== null;
    }

    private function deleteFile(string $path): bool
    {
        if (! File::exists($path)) {
            $this->line('Dilewati (tidak ditemukan): '.$path);

            return true;
        }

        if (File::delete($path)) {
            $this->info('Berhasil dihapus: '.$path);

            return true;
        }

        $this->error('Gagal menghapus: '.$path);

        return false;
    }

    private function modelTable(string $modelPath, string $defaultTable): string
    {
        if (! File::exists($modelPath)) {
            return $defaultTable;
        }

        $contents = File::get($modelPath);

        if (preg_match('/^[ \t]*(?:protected|public)\s+\$table\s*=\s*([\'"])(.*?)\1\s*;/m', $contents, $matches) === 1) {
            return $matches[2];
        }

        return $defaultTable;
    }

    /** @return array<int, string> */
    private function relatedMigrations(string $feature, string $table): array
    {
        $directory = base_path('database/migrations');

        if (! File::isDirectory($directory)) {
            return [];
        }

        $featurePattern = '/_create_'.preg_quote($feature, '/').'.*_table\.php$/';
        $tablePattern = '/_create_'.preg_quote($table, '/').'.*_table\.php$/';
        $schemaPattern = '/Schema::(?:create|table)\s*\(\s*([\'"])'.preg_quote($table, '/').'\1/';
        $migrations = [];

        foreach (File::files($directory) as $file) {
            $path = $file->getPathname();
            $filename = $file->getFilename();

            if ($filename === '0001_01_01_000000_create_users_table.php') {
                continue;
            }

            $contents = File::get($path);

            if (preg_match($featurePattern, $filename) === 1
                || preg_match($tablePattern, $filename) === 1
                || preg_match($schemaPattern, $contents) === 1) {
                $migrations[] = $path;
            }
        }

        rsort($migrations);

        return $migrations;
    }

    private function cleanMenu(string $path, string $feature): bool
    {
        if (! File::exists($path)) {
            $this->line('Dilewati (tidak ditemukan): '.$path);

            return true;
        }

        $contents = File::get($path);
        [$updated, $removed] = $this->removeMenuItems($contents, $feature);

        if ($removed === 0) {
            $this->line('Dilewati (entri menu tidak ditemukan): '.$path);

            return true;
        }

        if (File::put($path, $updated) === false) {
            $this->error('Gagal membersihkan menu fitur dari: '.$path);

            return false;
        }

        $this->info('Entri menu fitur berhasil dibersihkan: '.$path);

        return true;
    }

    /** @return array{string, int} */
    private function removeMenuItems(string $contents, string $feature): array
    {
        $tokens = [];
        $offset = 0;

        foreach (token_get_all($contents) as $token) {
            $text = is_array($token) ? $token[1] : $token;
            $tokens[] = [
                'id' => is_array($token) ? $token[0] : null,
                'text' => $text,
                'offset' => $offset,
            ];
            $offset += strlen($text);
        }

        $stack = [];
        $pairs = [];

        foreach ($tokens as $index => $token) {
            if ($token['text'] === '[') {
                $stack[] = $index;
            } elseif ($token['text'] === ']' && $stack !== []) {
                $pairs[array_pop($stack)] = $index;
            }
        }

        $featureArrays = [];

        foreach ($pairs as $open => $close) {
            if ($this->arrayHasFeatureRoute($tokens, $open, $close, $feature)) {
                $featureArrays[$open] = $close;
            }
        }

        if ($featureArrays === []) {
            return [$contents, 0];
        }

        $parentRanges = [];

        foreach ($pairs as $open => $close) {
            $childrenOpen = $this->arrayValueArray($tokens, $pairs, $open, $close, 'children');

            if ($childrenOpen === null || ! isset($pairs[$childrenOpen])) {
                continue;
            }

            $children = $this->directArrayChildren($tokens, $pairs, $childrenOpen, $pairs[$childrenOpen]);

            if ($children === [] || array_diff($children, array_keys($featureArrays)) !== []) {
                continue;
            }

            $parentTitle = $this->arrayStringValue($tokens, $pairs, $open, $close, 'title') ?? 'tanpa judul';

            if ($this->confirm("Sub-menu pada parent '{$parentTitle}' akan kosong. Apakah parent menu tersebut ikut dihapus?", false)) {
                $parentRanges[] = [$open, $close];
            }
        }

        $arrayRanges = [];

        foreach ($featureArrays as $open => $close) {
            $arrayRanges[] = [$open, $close];
        }

        foreach ($parentRanges as [$open, $close]) {
            $arrayRanges[] = [$open, $close];
        }

        $featureCount = count($featureArrays);
        $ranges = [];

        foreach ($arrayRanges as [$open, $close]) {
            $start = $tokens[$open]['offset'];
            $lineStart = strrpos(substr($contents, 0, $start), "\n");
            $lineStart = $lineStart === false ? 0 : $lineStart + 1;

            if (trim(substr($contents, $lineStart, $start - $lineStart)) === '') {
                $start = $lineStart;
            }

            $end = $tokens[$close]['offset'] + strlen($tokens[$close]['text']);
            $remaining = substr($contents, $end);

            if (preg_match('/^[ \t]*,?[ \t]*(?:\r\n|\n|\r|$)/', $remaining, $match) === 1) {
                $end += strlen($match[0]);
            }

            $ranges[] = [$start, $end];
        }

        $outerRanges = [];

        foreach ($ranges as $range) {
            $isNested = false;

            foreach ($ranges as $otherRange) {
                if ($otherRange[0] <= $range[0]
                    && $otherRange[1] >= $range[1]
                    && ($otherRange[0] < $range[0] || $otherRange[1] > $range[1])) {
                    $isNested = true;

                    break;
                }
            }

            if (! $isNested) {
                $outerRanges[] = $range;
            }
        }

        $ranges = $outerRanges;
        usort($ranges, fn (array $left, array $right): int => $right[0] <=> $left[0]);

        foreach ($ranges as [$start, $end]) {
            $contents = substr($contents, 0, $start).substr($contents, $end);
        }

        return [$contents, $featureCount];
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens
     * @param  array<int, int>  $pairs
     */
    private function arrayValueArray(array $tokens, array $pairs, int $open, int $close, string $key): ?int
    {
        for ($index = $open + 1; $index < $close; $index++) {
            if ($tokens[$index]['text'] === '[' && isset($pairs[$index])) {
                $index = $pairs[$index];

                continue;
            }

            if ($tokens[$index]['id'] !== T_CONSTANT_ENCAPSED_STRING
                || $this->stringValue($tokens[$index]['text']) !== $key) {
                continue;
            }

            $arrow = $this->nextSignificantToken($tokens, $index + 1, $close);
            $value = $arrow === null ? null : $this->nextSignificantToken($tokens, $arrow + 1, $close);

            if ($arrow !== null && $tokens[$arrow]['text'] === '=>' && $value !== null && $tokens[$value]['text'] === '[') {
                return $value;
            }
        }

        return null;
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens
     * @param  array<int, int>  $pairs
     * @return array<int, int>
     */
    private function directArrayChildren(array $tokens, array $pairs, int $open, int $close): array
    {
        $children = [];

        for ($index = $open + 1; $index < $close; $index++) {
            if ($tokens[$index]['text'] !== '[' || ! isset($pairs[$index])) {
                continue;
            }

            $children[] = $index;
            $index = $pairs[$index];
        }

        return $children;
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens
     * @param  array<int, int>  $pairs
     */
    private function arrayStringValue(array $tokens, array $pairs, int $open, int $close, string $key): ?string
    {
        for ($index = $open + 1; $index < $close; $index++) {
            if ($tokens[$index]['text'] === '[' && isset($pairs[$index])) {
                $index = $pairs[$index];

                continue;
            }

            if ($tokens[$index]['id'] !== T_CONSTANT_ENCAPSED_STRING
                || $this->stringValue($tokens[$index]['text']) !== $key) {
                continue;
            }

            $arrow = $this->nextSignificantToken($tokens, $index + 1, $close);
            $value = $arrow === null ? null : $this->nextSignificantToken($tokens, $arrow + 1, $close);

            if ($arrow !== null
                && $tokens[$arrow]['text'] === '=>'
                && $value !== null
                && $tokens[$value]['id'] === T_CONSTANT_ENCAPSED_STRING) {
                return $this->stringValue($tokens[$value]['text']);
            }
        }

        return null;
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens */
    private function arrayHasFeatureRoute(array $tokens, int $open, int $close, string $feature): bool
    {
        $depth = 0;

        for ($index = $open + 1; $index < $close; $index++) {
            if ($tokens[$index]['text'] === '[') {
                $depth++;

                continue;
            }

            if ($tokens[$index]['text'] === ']') {
                $depth--;

                continue;
            }

            if ($depth !== 0 || $tokens[$index]['id'] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }

            $key = $this->stringValue($tokens[$index]['text']);

            if (! in_array($key, ['route', 'pattern'], true)) {
                continue;
            }

            $arrow = $this->nextSignificantToken($tokens, $index + 1, $close);
            $value = $arrow === null ? null : $this->nextSignificantToken($tokens, $arrow + 1, $close);

            if ($arrow !== null
                && $tokens[$arrow]['text'] === '=>'
                && $value !== null
                && $tokens[$value]['id'] === T_CONSTANT_ENCAPSED_STRING
                && $this->isFeatureReference($this->stringValue($tokens[$value]['text']), $feature)) {
                return true;
            }
        }

        return false;
    }

    private function isFeatureReference(string $value, string $feature): bool
    {
        foreach (['fitur.'.$feature, $feature] as $prefix) {
            if ($value === $prefix
                || str_starts_with($value, $prefix.'.')
                || str_starts_with($value, $prefix.'*')
                || str_starts_with($value, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens */
    private function nextSignificantToken(array $tokens, int $index, int $limit): ?int
    {
        while ($index < $limit) {
            if (! in_array($tokens[$index]['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $index;
            }

            $index++;
        }

        return null;
    }

    private function stringValue(string $literal): string
    {
        return stripcslashes(substr($literal, 1, -1));
    }

    private function applicationNamespace(): string
    {
        return trim(app()->getNamespace(), '\\');
    }

    /** @param array<int, string> $controllerNames */
    private function cleanRoutes(string $path, array $controllerNames): bool
    {
        if (! File::exists($path)) {
            $this->line('Dilewati (tidak ditemukan): '.$path);

            return true;
        }

        $contents = File::get($path);
        $controllerPattern = implode('|', array_map(fn (string $controllerName): string => preg_quote($controllerName, '/'), $controllerNames));
        $routePattern = '/^[ \t]*Route::get\((?:(?!;)[\s\S])*?\b(?:'.$controllerPattern.')::class\b(?:(?!;)[\s\S])*?;[ \t]*(?:\r?\n|$)/m';
        $updated = preg_replace($routePattern, '', $contents, -1, $removedRoutes);
        $controllerImports = implode('|', array_map(fn (string $controllerName): string => preg_quote($this->applicationNamespace().'\\Http\\Controllers\\'.$controllerName, '/'), $controllerNames));
        $importPattern = '/^[ \t]*use\s+(?:'.$controllerImports.')(?:\s+as\s+[A-Za-z_][A-Za-z0-9_]*)?;[ \t]*(?:\r?\n|$)/m';
        $updated = preg_replace($importPattern, '', $updated ?? $contents, -1, $removedImports);

        if ($removedRoutes === 0 && $removedImports === 0) {
            $this->line('Dilewati (route dan import tidak ditemukan): '.$path);

            return true;
        }

        if (File::put($path, $updated ?? $contents) === false) {
            $this->error('Gagal membersihkan route fitur dari: '.$path);

            return false;
        }

        $this->info('Route dan import fitur berhasil dibersihkan: '.$path);

        return true;
    }
}
