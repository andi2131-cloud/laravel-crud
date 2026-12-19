<?php

namespace Arbp\LaravelCrud\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * @phpstan-type FeatureColumn array{name: string, type: 'string'|'integer'|'bigInteger'|'email'|'text'|'longText'|'boolean'|'date'|'decimal'}|array{name: string, type: 'enum', options: array<int, string>}
 */
class MakeFiturCommand extends Command
{
    protected $signature = 'make:fitur {nama? : Nama fitur yang akan dibuat}';

    protected $description = 'Membuat fitur beserta model, migration, menu, dan route';

    public function handle(): int
    {
        $featureInput = $this->argument('nama') ?: $this->ask('Nama fitur yang akan dibuat?');
        $feature = strtolower(trim((string) $featureInput));

        if (! preg_match('/^[a-z][a-z0-9]*$/', $feature)) {
            $this->error('Nama fitur harus diawali huruf dan hanya boleh berisi huruf atau angka.');

            return self::FAILURE;
        }

        $crud = $this->confirm('Apakah fitur ini menggunakan template CRUD?');
        $modelName = $this->askModelName($feature);
        $modelPath = base_path('app/Models/'.$modelName.'.php');
        $createModel = false;
        $primaryKey = 'id';
        $columns = [];

        if (File::exists($modelPath)) {
            $modelMetadata = $this->readModelMetadata($modelPath, $primaryKey);
            $primaryKey = $modelMetadata['primaryKey'];
            $columns = $modelMetadata['columns'];
        } else {
            $createModel = $this->confirm("Model {$modelName} belum ditemukan. Buat Model dan Migration baru?");

            if ($createModel) {
                $primaryKey = $this->askPrimaryKey();
                $columns = $this->askColumns($primaryKey);
            } elseif ($crud) {
                $this->error('Fitur CRUD membutuhkan Model yang sudah ada atau Model baru.');

                return self::FAILURE;
            }
        }

        $featureTitle = Str::headline($feature);
        $controllerName = Str::studly($feature).'C';
        $livewireName = Str::studly($feature).'Live';
        $baseViewPath = base_path('resources/views');
        $controllerPath = base_path('app/Http/Controllers/'.$controllerName.'.php');
        $livewirePath = base_path('app/Livewire/'.$livewireName.'.php');
        $livewireViewPath = $baseViewPath.'/livewire/'.$feature.'-live.blade.php';
        $mainViewPath = $baseViewPath.'/fitur/layout/'.$feature.'.blade.php';

        foreach ([$controllerPath, $livewirePath, $livewireViewPath, $mainViewPath] as $path) {
            if (File::exists($path)) {
                $this->error('File fitur sudah ada. Tidak ada file yang diubah.');

                return self::FAILURE;
            }
        }

        $menuPath = base_path('config/menu.php');
        $routesPath = base_path('routes/web.php');

        if (! File::exists($menuPath) || ! File::exists($routesPath)) {
            $this->error('File config/menu.php atau routes/web.php tidak ditemukan.');

            return self::FAILURE;
        }

        $menuContents = File::get($menuPath);
        $routesContents = File::get($routesPath);

        if ($this->menuHasRoute($menuContents, $feature) || $this->routesHaveName($routesContents, $feature)) {
            $this->error("Route fitur '{$feature}' sudah terdaftar di menu atau routing.");

            return self::FAILURE;
        }

        $menuDetails = $this->askMenuDetails($menuPath);
        $updatedMenu = $this->addMenuItem($menuContents, $featureTitle, $feature, $menuDetails);
        $updatedRoutes = $this->addRoute($routesContents, $controllerName, $feature);

        if ($createModel) {
            File::ensureDirectoryExists(dirname($modelPath));
            File::put($modelPath, $this->modelContents($modelName, $feature, $primaryKey, $columns));

            $migrationPath = base_path('database/migrations/'.date('Y_m_d_His').'_create_'.$feature.'_table.php');
            File::ensureDirectoryExists(dirname($migrationPath));
            File::put($migrationPath, $this->migrationContents($feature, $primaryKey, $columns));
        }

        File::ensureDirectoryExists(dirname($controllerPath));
        File::put($controllerPath, $this->controllerContents($controllerName, $feature, $featureTitle));

        File::ensureDirectoryExists(dirname($livewirePath));
        File::put($livewirePath, $this->livewireContents($livewireName, $modelName, $feature, $columns, $crud));

        File::ensureDirectoryExists(dirname($livewireViewPath));
        File::put($livewireViewPath, $this->livewireViewContents($feature, $featureTitle, $columns, $crud));

        File::ensureDirectoryExists(dirname($mainViewPath));
        File::put($mainViewPath, $this->mainViewContents($feature, $featureTitle));

        File::put($menuPath, $updatedMenu);
        File::put($routesPath, $updatedRoutes);

        $this->info("Fitur '{$feature}' berhasil dibuat.");

        return self::SUCCESS;
    }

    private function askModelName(string $feature): string
    {
        while (true) {
            $modelName = trim((string) $this->ask('Nama Model yang akan digunakan', Str::studly($feature).'M'));

            if (preg_match('/^[A-Z][A-Za-z0-9_]*M$/', $modelName)) {
                return $modelName;
            }

            $this->error('Ketik nama Model dengan kapital awal dan akhiran M, contoh SiswaM.');
        }
    }

    private function askPrimaryKey(): string
    {
        while (true) {
            $primaryKey = strtolower(trim((string) $this->ask('Nama Primary Key', 'id')));

            if (preg_match('/^[a-z][a-z0-9_]*$/', $primaryKey)) {
                return $primaryKey;
            }

            $this->error('Nama Primary Key hanya boleh berisi huruf kecil, angka, dan garis bawah.');
        }
    }

    /** @return array<int, FeatureColumn> */
    private function askColumns(string $primaryKey): array
    {
        $columns = [];
        $types = ['string', 'integer', 'bigInteger', 'email', 'enum', 'text', 'longText', 'boolean', 'date', 'decimal'];

        while (true) {
            $column = strtolower(trim((string) $this->ask('Nama atribut/kolom (kosong untuk selesai)')));

            if ($column === '') {
                return $columns;
            }

            if (! preg_match('/^[a-z][a-z0-9_]*$/', $column)
                || $column === $primaryKey
                || in_array($column, ['created_at', 'updated_at'], true)
                || in_array($column, array_column($columns, 'name'), true)) {
                $this->error('Nama kolom tidak valid atau sudah digunakan.');

                continue;
            }

            while (true) {
                $type = trim((string) $this->ask("Tipe data untuk kolom '{$column}'", 'string'));
                $normalizedType = strtolower($type);
                $matchingType = match ($normalizedType) {
                    'string' => 'string',
                    'integer' => 'integer',
                    'biginteger' => 'bigInteger',
                    'email' => 'email',
                    'enum' => 'enum',
                    'text' => 'text',
                    'longtext' => 'longText',
                    'boolean' => 'boolean',
                    'date' => 'date',
                    'decimal' => 'decimal',
                    default => null,
                };

                if ($matchingType === 'enum') {
                    $columns[] = [
                        'name' => $column,
                        'type' => 'enum',
                        'options' => $this->askEnumOptions($column),
                    ];

                    break;
                }

                if ($matchingType !== null) {
                    $columns[] = ['name' => $column, 'type' => $matchingType];

                    break;
                }

                $this->error('Tipe data tidak didukung. Pilihan: '.implode(', ', $types).'.');
            }
        }
    }

    /** @return array<int, string> */
    private function askEnumOptions(string $column): array
    {
        while (true) {
            $input = trim((string) $this->ask("Pilihan enum untuk kolom '{$column}' (pisahkan dengan koma)"));
            $options = array_values(array_unique(array_filter(array_map('trim', explode(',', $input)), fn (string $option): bool => $option !== '')));

            if ($options !== [] && ! str_contains($input, '|')) {
                return $options;
            }

            $this->error('Pilihan enum harus berisi nilai yang dipisahkan dengan koma dan tidak boleh kosong.');
        }
    }

    /** @return array{primaryKey: string, columns: array<int, FeatureColumn>} */
    private function readModelMetadata(string $modelPath, string $defaultPrimaryKey): array
    {
        $contents = File::get($modelPath);
        $primaryKey = $defaultPrimaryKey;
        $fillable = [];

        if (preg_match('/^[ \t]*protected\s+\$primaryKey\s*=\s*([\'\"])(.*?)\1\s*;/m', $contents, $primaryKeyMatch) === 1) {
            $primaryKey = $primaryKeyMatch[2];
        }

        if (preg_match('/^[ \t]*protected\s+\$fillable\s*=\s*\[(.*?)\]\s*;/ms', $contents, $fillableMatch) === 1) {
            preg_match_all('/([\'\"])(.*?)\1/s', $fillableMatch[1], $fillableMatches);
            $fillable = array_values(array_unique($fillableMatches[2]));
        }

        $columns = array_map(fn (string $name): array => ['name' => $name, 'type' => 'string'], $fillable);

        return [
            'primaryKey' => $primaryKey,
            'columns' => array_values(array_filter($columns, fn (array $column): bool => $column['name'] !== $primaryKey)),
        ];
    }

    private function menuHasRoute(string $contents, string $feature): bool
    {
        return (bool) preg_match(
            '/[\'\"]route[\'\"]\s*=>\s*[\'\"]fitur\.'.preg_quote($feature, '/').'[\'\"]/',
            $contents,
        );
    }

    private function routesHaveName(string $contents, string $feature): bool
    {
        return (bool) preg_match(
            '/->name\([\'\"]fitur\.'.preg_quote($feature, '/').'[\'\"]\)/',
            $contents,
        );
    }

    /** @return array{submenu: bool, icon: string, parentTitle: string|null, parentIcon: string|null, mobileBottom: bool, middleware: array<int, string>} */
    private function askMenuDetails(string $menuPath): array
    {
        $submenu = $this->confirm('Apakah fitur ini akan dimasukkan ke dalam Sub-menu?', false);

        if (! $submenu) {
            return [
                'submenu' => false,
                'icon' => $this->askIcon('Nama icon Heroicons yang akan digunakan?', 'home'),
                'parentTitle' => null,
                'parentIcon' => null,
                'mobileBottom' => false,
                'middleware' => ['verified'],
            ];
        }

        $menu = require $menuPath;
        $parentMenus = [];

        foreach ($menu as $section) {
            $items = $section['items'] ?? (isset($section['title']) ? [$section] : []);

            foreach ($items as $item) {
                if (is_array($item) && isset($item['title']) && is_string($item['title'])) {
                    $parentMenus[] = $item['title'];
                }
            }
        }

        $options = [];

        foreach ($parentMenus as $index => $parentTitle) {
            $options[] = sprintf('%d. %s', $index + 1, $parentTitle);
        }

        $newParentChoice = (count($options) + 1).'. + Buat Parent Menu Baru';
        $options[] = $newParentChoice;
        $selectedParent = $this->choice('Pilih parent menu untuk sub-menu', $options);
        $parentTitle = null;
        $parentIcon = null;

        if ($selectedParent === $newParentChoice) {
            do {
                $parentTitle = trim((string) $this->ask('Title untuk Parent Menu baru'));

                if ($parentTitle === '') {
                    $this->error('Title parent menu tidak boleh kosong.');
                }
            } while ($parentTitle === '');

            $parentIcon = $this->askIcon('Nama icon Heroicons untuk Parent Menu baru?', 'folder');
        } else {
            $parentIndex = (int) explode('.', $selectedParent, 2)[0] - 1;
            $parentTitle = $parentMenus[$parentIndex] ?? null;

            if ($parentTitle === null) {
                throw new \RuntimeException('Parent menu yang dipilih tidak ditemukan.');
            }
        }

        $icon = $this->askIcon('Nama icon Heroicons untuk Sub-menu fitur ini?', 'document-text');
        $mobileBottom = $this->confirm('Apakah sub-menu ditampilkan di mobile_bottom?', false);
        $middlewareInput = trim((string) $this->ask('Middleware untuk sub-menu (pisahkan dengan koma)', 'verified'));
        $middleware = array_values(array_filter(array_map('trim', explode(',', $middlewareInput)), fn (string $item): bool => $item !== ''));

        if ($middleware === []) {
            $middleware = ['verified'];
        }

        return [
            'submenu' => true,
            'icon' => $icon,
            'parentTitle' => $parentTitle,
            'parentIcon' => $parentIcon,
            'mobileBottom' => $mobileBottom,
            'middleware' => $middleware,
        ];
    }

    private function askIcon(string $question, string $default): string
    {
        while (true) {
            $icon = trim((string) $this->ask($question, $default));

            if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $icon)) {
                return $icon;
            }

            $this->error('Nama icon tidak valid. Gunakan nama icon Heroicons seperti home atau folder-open.');
        }
    }

    /** @param array{submenu: bool, icon: string, parentTitle: string|null, parentIcon: string|null, mobileBottom: bool, middleware: array<int, string>} $details */
    private function addMenuItem(string $contents, string $title, string $feature, array $details): string
    {
        [$tokens, $pairs] = $this->menuTokens($contents);

        if (! $details['submenu']) {
            $itemsOpen = $this->platformItemsArray($tokens, $pairs);
            $item = $this->formatMenuEntry($title, $details['icon'], $feature, false, false, ['verified'], '            ');

            return $this->insertAtArrayStart($contents, $tokens, $itemsOpen, $item);
        }

        if ($details['parentIcon'] !== null) {
            $itemsOpen = $this->platformItemsArray($tokens, $pairs);
            $child = $this->formatMenuEntry($title, $details['icon'], $feature, true, $details['mobileBottom'], $details['middleware'], '                    ');
            $parent = "            [\n".
                "                'title' => ".var_export($details['parentTitle'], true).",\n".
                "                'icon' => ".var_export($details['parentIcon'], true).",\n".
                "                'children' => [\n".$child."\n".
                "                ],\n".
                '            ],';

            return $this->insertAtArrayStart($contents, $tokens, $itemsOpen, $parent);
        }

        foreach ($this->menuItemsArrays($tokens, $pairs) as [$itemOpen, $itemClose]) {
            if ($this->menuArrayStringValue($tokens, $pairs, $itemOpen, $itemClose, 'title') !== $details['parentTitle']) {
                continue;
            }

            $childrenOpen = $this->menuArrayValueArray($tokens, $pairs, $itemOpen, $itemClose, 'children');
            $child = $this->formatMenuEntry($title, $details['icon'], $feature, true, $details['mobileBottom'], $details['middleware'], '                    ');

            if ($childrenOpen !== null) {
                return $this->insertAtArrayStart($contents, $tokens, $childrenOpen, $child);
            }

            $itemCloseOffset = $tokens[$itemClose]['offset'];
            $lineStart = strrpos(substr($contents, 0, $itemCloseOffset), "\n");
            $lineStart = $lineStart === false ? 0 : $lineStart + 1;
            $parentIndent = substr($contents, $lineStart, $itemCloseOffset - $lineStart);

            if (trim($parentIndent) === '') {
                $children = "                'children' => [\n".$child."\n                ],\n";

                return substr($contents, 0, $lineStart).$children.substr($contents, $lineStart);
            }

            $children = ", 'children' => [\n".$child."\n                ]";

            return substr($contents, 0, $itemCloseOffset).$children.substr($contents, $itemCloseOffset);
        }

        throw new \RuntimeException("Parent menu '{$details['parentTitle']}' tidak ditemukan di config/menu.php.");
    }

    /** @return array{array<int, array{id: int|null, text: string, offset: int}>, array<int, int>} */
    private function menuTokens(string $contents): array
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

        return [$tokens, $pairs];
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens
     * @param  array<int, int>  $pairs
     */
    private function platformItemsArray(array $tokens, array $pairs): int
    {
        foreach ($pairs as $open => $close) {
            if ($this->menuArrayStringValue($tokens, $pairs, $open, $close, 'group') !== 'Platform') {
                continue;
            }

            $itemsOpen = $this->menuArrayValueArray($tokens, $pairs, $open, $close, 'items');

            if ($itemsOpen !== null) {
                return $itemsOpen;
            }
        }

        throw new \RuntimeException('Group Platform pada config/menu.php tidak ditemukan.');
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens
     * @param  array<int, int>  $pairs
     * @return array<int, array{int, int}>
     */
    private function menuItemsArrays(array $tokens, array $pairs): array
    {
        $items = [];

        foreach ($pairs as $open => $close) {
            $itemsOpen = $this->menuArrayValueArray($tokens, $pairs, $open, $close, 'items');

            if ($itemsOpen === null || ! isset($pairs[$itemsOpen])) {
                continue;
            }

            foreach ($this->directArrayChildren($tokens, $pairs, $itemsOpen, $pairs[$itemsOpen]) as $childOpen) {
                $items[] = [$childOpen, $pairs[$childOpen]];
            }
        }

        return $items;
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
    private function menuArrayStringValue(array $tokens, array $pairs, int $open, int $close, string $key): ?string
    {
        $value = $this->menuArrayValueToken($tokens, $pairs, $open, $close, $key);

        return $value !== null && $tokens[$value]['id'] === T_CONSTANT_ENCAPSED_STRING
            ? $this->menuStringValue($tokens[$value]['text'])
            : null;
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens
     * @param  array<int, int>  $pairs
     */
    private function menuArrayValueArray(array $tokens, array $pairs, int $open, int $close, string $key): ?int
    {
        $value = $this->menuArrayValueToken($tokens, $pairs, $open, $close, $key);

        return $value !== null && $tokens[$value]['text'] === '[' ? $value : null;
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens
     * @param  array<int, int>  $pairs
     */
    private function menuArrayValueToken(array $tokens, array $pairs, int $open, int $close, string $key): ?int
    {
        for ($index = $open + 1; $index < $close; $index++) {
            if ($tokens[$index]['text'] === '[' && isset($pairs[$index])) {
                $index = $pairs[$index];

                continue;
            }

            if ($tokens[$index]['id'] !== T_CONSTANT_ENCAPSED_STRING
                || $this->menuStringValue($tokens[$index]['text']) !== $key) {
                continue;
            }

            $arrow = $this->nextMenuToken($tokens, $index + 1, $close);
            $value = $arrow === null ? null : $this->nextMenuToken($tokens, $arrow + 1, $close);

            if ($arrow !== null && $tokens[$arrow]['text'] === '=>' && $value !== null) {
                return $value;
            }
        }

        return null;
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens */
    private function nextMenuToken(array $tokens, int $index, int $limit): ?int
    {
        while ($index < $limit) {
            if (! in_array($tokens[$index]['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $index;
            }

            $index++;
        }

        return null;
    }

    private function menuStringValue(string $literal): string
    {
        return stripcslashes(substr($literal, 1, -1));
    }

    /** @param array<int, array{id: int|null, text: string, offset: int}> $tokens */
    private function insertAtArrayStart(string $contents, array $tokens, int $open, string $entry): string
    {
        $offset = $tokens[$open]['offset'] + strlen($tokens[$open]['text']);

        return substr($contents, 0, $offset)."\n".$entry.substr($contents, $offset);
    }

    /** @param array<int, string> $middleware */
    private function formatMenuEntry(string $title, string $icon, string $feature, bool $submenu, bool $mobileBottom, array $middleware, string $indent): string
    {
        $entry = $indent."[\n".
            $indent."    'title' => ".var_export($title, true).",\n";

        if (! $submenu) {
            $entry .= $indent."    'label' => ".var_export($title, true).",\n";
        }

        $entry .= $indent."    'icon' => ".var_export($icon, true).",\n";

        return $entry.
            $indent."    'route' => ".var_export('fitur.'.$feature, true).",\n".
            $indent."    'pattern' => ".var_export('fitur.'.$feature, true).",\n".
            $indent."    'mobile_bottom' => ".($mobileBottom ? 'true' : 'false').",\n".
            $indent."    'middleware' => ".$this->formatStringArray($middleware).",\n".
            $indent.'],';
    }

    /** @param array<int, string> $values */
    private function formatStringArray(array $values): string
    {
        return '['.implode(', ', array_map(fn (string $value): string => var_export($value, true), $values)).']';
    }

    private function addRoute(string $contents, string $controllerName, string $feature): string
    {
        $import = 'use '.$this->applicationNamespace().'\\Http\\Controllers\\'.$controllerName.';';
        $routeImport = 'use Illuminate\\Support\\Facades\\Route;';

        if (! str_contains($contents, $import)) {
            if (! str_contains($contents, $routeImport)) {
                throw new \RuntimeException('Import Route pada routes/web.php tidak ditemukan.');
            }

            $contents = str_replace($routeImport, $import."\n".$routeImport, $contents);
        }

        $marker = '    // new fitur';
        $markerPosition = strpos($contents, $marker);

        if ($markerPosition === false) {
            throw new \RuntimeException('Penanda fitur baru pada routes/web.php tidak ditemukan.');
        }

        $lineEnd = strpos($contents, "\n", $markerPosition);

        if ($lineEnd === false) {
            throw new \RuntimeException('Struktur routes/web.php tidak valid.');
        }

        $route = "    Route::get('{$feature}', [{$controllerName}::class, 'index'])->name('fitur.{$feature}');\n";

        return substr($contents, 0, $lineEnd + 1).$route.substr($contents, $lineEnd + 1);
    }

    /** @param array<int, FeatureColumn> $columns */
    private function modelContents(string $modelName, string $feature, string $primaryKey, array $columns): string
    {
        $fillable = implode(', ', array_map(fn (array $column): string => var_export($column['name'], true), $columns));
        $template = <<<'PHP'
<?php

namespace {{APP_NAMESPACE}}\Models;

use Illuminate\Database\Eloquent\Model;

class {{MODEL}} extends Model
{
    protected $table = '{{TABLE}}';

    protected $primaryKey = '{{PRIMARY_KEY}}';

    protected $fillable = [{{FILLABLE}}];

    // Contoh relasi, sesuaikan sebelum digunakan.
    // public function model()
    // {
    //     return $this->belongsTo(ModelM::class, 'idmodel', 'idmodel');
    // }
    //
    // public function models()
    // {
    //     return $this->hasMany(ModelM::class, 'idmodel', 'idmodel');
    // }
}
PHP;

        return strtr($template, [
            '{{APP_NAMESPACE}}' => $this->applicationNamespace(),
            '{{MODEL}}' => $modelName,
            '{{TABLE}}' => $feature,
            '{{PRIMARY_KEY}}' => $primaryKey,
            '{{FILLABLE}}' => $fillable,
        ])."\n";
    }

    /** @param array<int, FeatureColumn> $columns */
    private function migrationContents(string $feature, string $primaryKey, array $columns): string
    {
        $columnDefinitions = implode("\n", array_map(fn (array $column): string => '            '.$this->migrationColumn($column), $columns));
        $template = <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{{TABLE}}', function (Blueprint $table): void {
            $table->id('{{PRIMARY_KEY}}');
{{COLUMNS}}
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{{TABLE}}');
    }
};
PHP;

        return strtr($template, [
            '{{TABLE}}' => $feature,
            '{{PRIMARY_KEY}}' => $primaryKey,
            '{{COLUMNS}}' => $columnDefinitions,
        ])."\n";
    }

    /** @param FeatureColumn $column */
    private function migrationColumn(array $column): string
    {
        $name = var_export($column['name'], true);

        return match ($column['type']) {
            'string' => "\$table->string({$name});",
            'email' => "\$table->string({$name});",
            'enum' => "\$table->enum({$name}, [".implode(', ', array_map(fn (string $option): string => var_export($option, true), $column['options'])).']);',
            'text' => "\$table->text({$name});",
            'longText' => "\$table->longText({$name});",
            'integer' => "\$table->integer({$name});",
            'bigInteger' => "\$table->bigInteger({$name});",
            'boolean' => "\$table->boolean({$name});",
            'date' => "\$table->date({$name});",
            'decimal' => "\$table->decimal({$name}, 8, 2);",
        };
    }

    private function controllerContents(string $controllerName, string $feature, string $title): string
    {
        $template = <<<'PHP'
<?php

namespace {{APP_NAMESPACE}}\Http\Controllers;

use Illuminate\Contracts\View\View;

class {{CONTROLLER}} extends Controller
{
    public function index(): View
    {
        $judul = '{{TITLE}}';

        return view('fitur.layout.{{FEATURE}}', compact('judul'));
    }
}
PHP;

        return strtr($template, [
            '{{APP_NAMESPACE}}' => $this->applicationNamespace(),
            '{{CONTROLLER}}' => $controllerName,
            '{{TITLE}}' => $title,
            '{{FEATURE}}' => $feature,
        ])."\n";
    }

    /** @param array<int, FeatureColumn> $columns */
    private function livewireContents(string $livewireName, string $modelName, string $feature, array $columns, bool $crud): string
    {
        if (! $crud) {
            $appNamespace = $this->applicationNamespace();

            return <<<PHP
<?php

namespace {$appNamespace}\\Livewire;

use Illuminate\\Contracts\\View\\View;
use Livewire\\Component;

class {$livewireName} extends Component
{
    public function mount(): void
    {
    }

    public function render(): View
    {
        return view('livewire.{$feature}-live');
    }
}
PHP."\n";
        }

        $methods = Str::studly($feature);
        $idProperty = 'id'.$feature;
        $fillable = '['.implode(', ', array_map(fn (array $column): string => var_export($column['name'], true), $columns)).']';
        $dataDefaults = '['.implode(', ', array_map(fn (array $column): string => var_export($column['name'], true)." => ''", $columns)).']';
        $rules = [];
        $searchClauses = [];

        foreach ($columns as $column) {
            $field = $column['name'];
            $rule = match ($column['type']) {
                'email' => 'required|email',
                'enum' => 'required|in:'.implode(',', $column['options']),
                'boolean' => 'boolean',
                default => 'required',
            };
            $rules[] = '            '.var_export('data.'.$field, true).' => '.var_export($rule, true).',';

            if (! in_array($column['type'], ['boolean', 'date'], true)) {
                $queryMethod = $searchClauses === [] ? 'where' : 'orWhere';
                $searchClauses[] = "            \$query->{$queryMethod}(".var_export($field, true).", 'like', '%' . \$this->search . '%');";
            }
        }

        $searchQuery = $searchClauses === []
            ? "return {$modelName}::query()->paginate(10);"
            : "return {$modelName}::where(function (\$query): void {\n".implode("\n", $searchClauses)."\n        })->paginate(10);";

        return strtr(<<<'PHP'
<?php

namespace {{APP_NAMESPACE}}\Livewire;

use {{MODEL_CLASS}};
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Flux;
use Jantinnerezo\LivewireAlert\Facades\LivewireAlert;

// Aktifkan jika digunakan
//use Auth;
//use Illuminate\Support\Facades\Storage;
//use Livewire\WithFileUploads;
//use Livewire\Attributes\Validate;

class {{LIVEWIRE}} extends Component
{
    use WithPagination;

    public string $search = '';

    #[Locked]
    public ?int $ID_PROPERTY = null;

    /** @var array<string, mixed> */
    public array $data = {{DATA_DEFAULTS}};

    public function mount(): void
    {
        $this->resetFormState();
    }

    public function render(): View
    {
        return view('livewire.{{FEATURE}}-live');
    }

    /** @return LengthAwarePaginator<int, {{MODEL}}> */
    public function get{{METHODS}}Property(): LengthAwarePaginator
    {
        {{SEARCH_QUERY}}
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function resetFormState(): void
    {
        $this->ID_PROPERTY = null;
        $this->data = {{DATA_DEFAULTS}};
        $this->resetValidation();
    }

    public function formTambah{{METHODS}}(): void
    {
        $this->resetFormState();
        Flux::modal('form{{METHODS}}')->show();
    }

    public function tambah{{METHODS}}(): void
    {
        $this->validate([
{{RULES}}
        ], [
            "required" => "Field wajib di isi.",
        ]);

        $saveData = Arr::only($this->data, {{FILLABLE}});

        {{MODEL}}::create($saveData);
        $this->resetFormState();
        Flux::modals()->close();
        LivewireAlert::title('Success')->success()->show();
    }

    public function formUpdate{{METHODS}}(int $ID_PROPERTY): void
    {
        $this->resetFormState();
        $model = {{MODEL}}::findOrFail($ID_PROPERTY);
        $this->ID_PROPERTY = (int) $model->getKey();
        $this->data = $model->only({{FILLABLE}});

        Flux::modal('form{{METHODS}}')->show();
    }

    public function update{{METHODS}}(): void
    {
        $this->validate([
{{RULES}}
        ], [
            "required" => "Field wajib di isi.",
        ]);

        $saveData = Arr::only($this->data, {{FILLABLE}});

        {{MODEL}}::findOrFail($this->ID_PROPERTY)->update($saveData);
        $this->resetFormState();
        Flux::modals()->close();
        LivewireAlert::title('Success')->success()->show();
    }

    public function confirmDelete{{METHODS}}(int $id): void
    {
        LivewireAlert::title('Hapus data?')
            ->withConfirmButton('Delete')
            ->question()
            ->withCancelButton('Cancel')
            ->onConfirm('deleteItem', ['ID_PROPERTY' => $id])
            ->show();
    }

    /** @param array{ID_PROPERTY: int} $data */
    public function deleteItem(array $data): void
    {
        {{MODEL}}::whereKey($data['ID_PROPERTY'])->delete();
        $this->resetFormState();
        LivewireAlert::title('Success')->success()->show();
    }
}
PHP, [
            '{{APP_NAMESPACE}}' => $this->applicationNamespace(),
            '{{MODEL_CLASS}}' => $this->applicationNamespace().'\\Models\\'.$modelName,
            '{{LIVEWIRE}}' => $livewireName,
            '{{FEATURE}}' => $feature,
            '{{METHODS}}' => $methods,
            'ID_PROPERTY' => $idProperty,
            '{{SEARCH_QUERY}}' => $searchQuery,
            '{{RULES}}' => implode("\n", $rules),
            '{{FILLABLE}}' => $fillable,
            '{{DATA_DEFAULTS}}' => $dataDefaults,
            '{{MODEL}}' => $modelName,
        ])."\n";
    }

    /** @param array<int, FeatureColumn> $columns */
    private function livewireViewContents(string $feature, string $title, array $columns, bool $crud): string
    {
        if (! $crud) {
            return "<div></div>\n";
        }

        $methods = Str::studly($feature);
        $idProperty = 'id'.$feature;
        $safeTitle = e($title);
        $formFields = [];
        $tableHeaders = [];
        $tableCells = [];

        foreach ($columns as $column) {
            $name = $column['name'];
            $field = e($name);
            $label = e(Str::headline($name));
            $error = ':error="$errors->first(\'data.'.$field.'\')"';

            $formFields[] = match ($column['type']) {
                'email' => "            <flux:input type=\"email\" wire:model=\"data.{$field}\" label=\"{$label}\" {$error} />",
                'date' => "            <flux:input type=\"date\" wire:model=\"data.{$field}\" label=\"{$label}\" {$error} />",
                'integer', 'bigInteger' => "            <flux:input type=\"number\" wire:model=\"data.{$field}\" label=\"{$label}\" {$error} />",
                'decimal' => "            <flux:input type=\"number\" step=\"any\" wire:model=\"data.{$field}\" label=\"{$label}\" {$error} />",
                'text', 'longText' => "            <flux:textarea wire:model=\"data.{$field}\" label=\"{$label}\" {$error} />",
                'boolean' => "            <flux:switch wire:model=\"data.{$field}\" label=\"{$label}\" />",
                'enum' => "            <flux:radio.group wire:model=\"data.{$field}\" label=\"{$label}\">\n".implode("\n", array_map(fn (string $option): string => '                <flux:radio value="'.e($option).'" label="'.e($option).'" />', $column['options']))."\n            </flux:radio.group>",
                default => "            <flux:input wire:model=\"data.{$field}\" label=\"{$label}\" {$error} />",
            };

            $tableHeaders[] = "                <flux:table.column>{$label}</flux:table.column>";
            $cellValue = $column['type'] === 'boolean'
                ? "{{ \$item->{$name} ? 'Ya' : 'Tidak' }}"
                : "{{ \$item->{$name} }}";
            $tableCells[] = "                    <flux:table.cell>{$cellValue}</flux:table.cell>";
        }

        $formFieldsMarkup = $formFields === []
            ? '            <flux:text>Model ini belum memiliki kolom yang dapat diubah.</flux:text>'
            : implode("\n", $formFields);

        return strtr(<<<'BLADE'
<div>
    <flux:modal name="form{{METHODS}}" class="md:w-lg">
        <form wire:submit="{{ $this->ID_PROPERTY ? 'update{{METHODS}}' : 'tambah{{METHODS}}' }}" class="space-y-6">
            <div>
                <flux:heading size="lg">@if (!empty($this->ID_PROPERTY)) Edit @else Tambah @endif {{TITLE}}</flux:heading>
                <flux:text class="mt-2">Silahkan lengkapi form dibawah ini.</flux:text>
            </div>

{{FORM_FIELDS}}

            <div class="flex">
                <flux:spacer />
                <flux:button type="submit" variant="primary">Simpan</flux:button>
            </div>
        </form>
    </flux:modal>

    <div class="space-y-5 mt-5">
        <div class="grid grid-cols-1 gap-3 sm:flex sm:items-center">
            <flux:button variant="primary" color="blue" class="w-full sm:w-auto" wire:click="formTambah{{METHODS}}">Tambah {{TITLE}}</flux:button>
            <div class="w-full sm:ml-auto sm:w-md">
                <flux:input icon="magnifying-glass" placeholder="Search {{TITLE}}" class="w-full" wire:model.live.debounce.500ms="search" />
            </div>
        </div>

        <flux:table :paginate="$this->{{FEATURE}}">
            <flux:table.columns>
                <flux:table.column width="5px">No</flux:table.column>
{{TABLE_HEADERS}}
                <flux:table.column>Actions</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->{{FEATURE}} as $item)
                    <flux:table.row>
                        <flux:table.cell>{{ $loop->iteration + $this->{{FEATURE}}->firstItem() - 1 }}</flux:table.cell>
{{TABLE_CELLS}}
                        <flux:table.cell>
                            <flux:badge as="button" variant="pill" size="sm" icon="pencil-square" color="sky" wire:click="formUpdate{{METHODS}}(@js($item->getKey()))">Edit</flux:badge>
                            <flux:badge as="button" variant="pill" size="sm" icon="trash" color="red" wire:click="confirmDelete{{METHODS}}(@js($item->getKey()))">Delete</flux:badge>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
        {{ $this->{{FEATURE}}->links() }}
    </div>
</div>
BLADE, [
            '{{METHODS}}' => $methods,
            '{{FEATURE}}' => $feature,
            '{{TITLE}}' => $safeTitle,
            '{{FORM_FIELDS}}' => $formFieldsMarkup,
            '{{TABLE_HEADERS}}' => implode("\n", $tableHeaders),
            '{{TABLE_CELLS}}' => implode("\n", $tableCells),
            'ID_PROPERTY' => $idProperty,
        ])."\n";
    }

    private function applicationNamespace(): string
    {
        return trim(app()->getNamespace(), '\\');
    }

    private function mainViewContents(string $feature, string $title): string
    {
        $safeTitle = e($title);

        return <<<BLADE
<x-layouts::app :title="\$judul">
    <div class="space-y-4">
        <flux:heading size="xl" level="1">{{ strtoupper(\$judul) }}</flux:heading>
        <flux:breadcrumbs>
            <flux:breadcrumbs.item href="{{ route('dashboard') }}">Dashboard</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ \$judul }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <flux:separator variant="subtle" />
    </div>

    <livewire:{$feature}-live />
</x-layouts::app>
BLADE."\n";
    }
}
