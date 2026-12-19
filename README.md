# `arbp/laravel-crud`

Draft Composer package untuk komponen menu dan generator CRUD Laravel. Seluruh draft package berada di `_package_draft/`; file aplikasi utama tidak diubah.

## Requirements

- PHP `^8.2` dan Laravel `10` atau lebih baru.
- Layout sidebar dan generator CRUD membutuhkan Livewire (`livewire/livewire`) serta Flux UI (`livewire/flux`).
- Fitur notifikasi pada komponen CRUD yang dihasilkan membutuhkan `jantinnerezo/livewire-alert`.

## Isi package

- `composer.json` — nama package, autoload PSR-4 `Arbp\LaravelCrud\`, metadata lisensi MIT, dan auto-discovery `PackageServiceProvider`.
- `src/PackageServiceProvider.php` — merge konfigurasi menu, mendaftarkan command, alias middleware `menu.access`, dan satu manifest publikasi config serta view dengan tag `laravel-crud`.
- `src/Console/Commands/InstallPackageCommand.php` — command `laravel-crud:install`, publikasi file dengan konfirmasi atau `--force`, serta augmentasi idempotent untuk `MustVerifyEmail` pada model User. Daftar file yang diperiksa untuk overwrite berasal dari manifest publikasi yang sama.
- `src/Console/Commands/MakeFiturCommand.php` dan `MakeFiturDeleteCommand.php` — generator dan penghapus fitur CRUD yang ditemukan pada aplikasi.
- `src/Contracts/MenuAccessChecker.php`, `src/Support/MenuFilter.php`, dan `src/Http/Middleware/MenuAccessMiddleware.php` — kontrak pemeriksaan akses, pemfilter menu, dan middleware pendamping.
- `stubs/` — stub config, layout, sidebar, partial menu, command, middleware, dan contoh perubahan model User. Stub aplikasi menggunakan placeholder `{{ namespace }}` untuk namespace project tujuan.

## Hasil scan aplikasi asal

- `app/Console/Commands/MakeFiturCommand.php` dan `MakeFiturDeleteCommand.php` adalah command custom yang ditemukan.
- `routes/console.php` tersedia, tetapi hanya mendaftarkan command bawaan `inspire`.
- Sidebar berada di `resources/views/layouts/app/sidebar.blade.php` dan memakai partial `menu-item.blade.php`; layout utama juga menggunakan `MenuFilter` untuk menu mobile.
- `config/menu.php` berisi menu, route, pola aktif, dan aturan middleware. Aplikasi asal menyediakan middleware dan kontrak `MenuAccessChecker` di bawah `app/Http`; alias asal terdaftar di `bootstrap/app.php`.
- `app/Models/User.php` sudah memakai `MustVerifyEmail`; command install menghindari deklarasi duplikat dan mempertahankan interface lain yang sudah ada.

## Template dan menu mobile saat install

- `laravel-crud:install` memublikasikan `config/menu.php`, `resources/views/layouts/app.blade.php`, `resources/views/layouts/app/sidebar.blade.php`, dan `resources/views/layouts/app/menu-item.blade.php`. View app memuat navigasi bawah mobile, sementara sidebar dan partial menu memuat tampilan navigasi desktop.
- Saat file tujuan sudah ada, command meminta konfirmasi; gunakan `--force` untuk mengganti semua file yang dikelola package dengan versi template terkini.
- Menu mobile memakai utility Tailwind di Blade dan event toggle dari Flux/Alpine. Scan aplikasi tidak menemukan JavaScript atau CSS terpisah yang khusus untuk menu mobile; `resources/css/app.css` dan `resources/js/app.js` milik aplikasi tidak dipublikasikan atau ditimpa.
- Setelah publish, jalankan `npm run build` dan pastikan konfigurasi Tailwind project memindai `resources/views`, agar class dari view baru masuk ke asset CSS hasil build.

## Pemeriksaan sebelum publikasi

- Pastikan rentang versi PHP dan Laravel sesuai target distribusi serta uji Composer pada aplikasi Laravel bersih.
- Tinjau hasil publikasi `resources/views/layouts/app.blade.php`, sidebar, dan partial karena publikasi paksa menggantikan file pada project tujuan.
- Pastikan project tujuan menyediakan route, komponen layout, helper, dan view yang dirujuk oleh stub, serta memasang dependensi UI yang diperlukan.
- Uji `laravel-crud:install`, kedua generator, alias `menu.access`, dan kasus User yang sudah memiliki interface atau import alias lain.
- Tinjau perilaku generator dan command penghapus fitur sebelum digunakan pada data atau source project produksi.