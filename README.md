# `arbp/laravel-crud`

Composer package untuk komponen menu, generator CRUD, serta stub opsional Google OAuth dan verifikasi email OTP. Installer memublikasikan stub ke aplikasi Laravel tujuan; tinjau file yang akan ditimpa sebelum memakai `--force`.

## Requirements

- PHP `^8.2` dan Laravel `10`–`13` (rentang `illuminate/*` yang didukung package).
- Layout sidebar dan generator CRUD membutuhkan Livewire (`livewire/livewire`) serta Flux UI (`livewire/flux`).
- Fitur notifikasi pada komponen CRUD yang dihasilkan membutuhkan `jantinnerezo/livewire-alert`.
- Auth opsional mengasumsikan Laravel Fortify (`laravel/fortify`) untuk login, registrasi, verifikasi email, dan tantangan 2FA; Google OAuth membutuhkan Laravel Socialite (`laravel/socialite`). View auth menggunakan Livewire dan Flux UI. Installer tidak menjalankan Composer atau mengubah `composer.json` aplikasi.
- Pengiriman kode OTP menggunakan mailer Laravel (`illuminate/mail`, sudah termasuk pada instalasi Laravel penuh).

## Penggunaan

Pasang package melalui Composer (pastikan package sudah tersedia pada repository Composer yang digunakan), lalu jalankan installer di project Laravel:

```bash
composer require arbp/laravel-crud
php artisan laravel-crud:install
```

Composer hanya memasang package; command `laravel-crud:install` yang memublikasikan konfigurasi menu dan template layout/sidebar. Untuk ikut memasang fitur Google OAuth dan OTP email, pilih `yes` saat ditanya atau jalankan `php artisan laravel-crud:install --with-auth`. Gunakan `--no-auth` untuk melewati auth, dan `--force` hanya setelah meninjau file yang akan ditimpa. Auth juga dapat dipasang bersamaan dengan opsi `--no-user` jika perubahan otomatis ke `app/Models/User.php` ingin dilewati.

## Isi package

- `composer.json` — nama package, autoload PSR-4 `Arbp\LaravelCrud\`, metadata lisensi MIT, dan auto-discovery `PackageServiceProvider`.
- `src/PackageServiceProvider.php` — merge konfigurasi menu, mendaftarkan command, alias middleware `menu.access`, serta manifest publikasi template/menu dan pemetaan file auth serta migration opsional.
- `src/Console/Commands/InstallPackageCommand.php` — command `laravel-crud:install`, publikasi file dengan konfirmasi atau `--force`, pilihan auth opsional, integrasi route/config secara additive, dan augmentasi idempotent `MustVerifyEmail` serta dukungan OTP pada model User. Daftar file menu/template untuk pemeriksaan overwrite berasal dari manifest publikasi yang sama.
- `src/Console/Commands/MakeFiturCommand.php` dan `MakeFiturDeleteCommand.php` — generator dan penghapus fitur CRUD yang ditemukan pada aplikasi.
- `src/Contracts/MenuAccessChecker.php`, `src/Support/MenuFilter.php`, dan `src/Http/Middleware/MenuAccessMiddleware.php` — kontrak pemeriksaan akses, pemfilter menu, dan middleware pendamping.
- `stubs/` — stub config, layout, sidebar, partial menu, command, middleware, dan contoh perubahan model User. Stub aplikasi menggunakan placeholder `{{ namespace }}` untuk namespace project tujuan.
- `stubs/auth/` — controller Google/OTP, service dan model OTP, mailable, migration, route tambahan, serta view login/register dan verifikasi yang dipublikasikan oleh `--with-auth`.

## Hasil scan aplikasi asal

- `app/Console/Commands/MakeFiturCommand.php` dan `MakeFiturDeleteCommand.php` adalah command custom yang ditemukan.
- `routes/console.php` tersedia, tetapi hanya mendaftarkan command bawaan `inspire`.
- Sidebar berada di `resources/views/layouts/app/sidebar.blade.php` dan memakai partial `menu-item.blade.php`; layout utama juga menggunakan `MenuFilter` untuk menu mobile.
- `config/menu.php` berisi menu, route, pola aktif, dan aturan middleware. Aplikasi asal menyediakan middleware dan kontrak `MenuAccessChecker` di bawah `app/Http`; alias asal terdaftar di `bootstrap/app.php`.
- `app/Models/User.php` sudah memakai `MustVerifyEmail`; command install menghindari deklarasi duplikat dan mempertahankan interface lain yang sudah ada.
- Auth asal memakai Fortify untuk autentikasi dasar, Socialite untuk Google, dan OTP email dengan masa berlaku 10 menit. Stub Google login juga meneruskan pengguna dengan 2FA aktif ke tantangan Fortify.

## Template dan menu mobile saat install

- `laravel-crud:install` memublikasikan `config/menu.php`, `resources/views/layouts/app.blade.php`, `resources/views/layouts/app/sidebar.blade.php`, dan `resources/views/layouts/app/menu-item.blade.php`. View app memuat navigasi bawah mobile, sementara sidebar dan partial menu memuat tampilan navigasi desktop.
- Saat file tujuan sudah ada, command meminta konfirmasi; gunakan `--force` untuk mengganti semua file yang dikelola package dengan versi template terkini.
- Menu mobile memakai utility Tailwind di Blade dan event toggle dari Flux/Alpine. Scan aplikasi tidak menemukan JavaScript atau CSS terpisah yang khusus untuk menu mobile; `resources/css/app.css` dan `resources/js/app.js` milik aplikasi tidak dipublikasikan atau ditimpa.
- Setelah publish, jalankan `npm run build` dan pastikan konfigurasi Tailwind project memindai `resources/views`, agar class dari view baru masuk ke asset CSS hasil build.

## Instalasi auth opsional

Pasang dependensi opsional yang dibutuhkan aplikasi sebelum mengaktifkan auth:

```bash
composer require laravel/fortify laravel/socialite
```

Pastikan Livewire dan Flux UI juga tersedia karena view auth menggunakan komponennya. Setelah publikasi menu/template, installer menanyakan apakah ingin memasang Google OAuth dan verifikasi email OTP. Pilih `yes` untuk menambahkan stub auth, migration, route, serta konfigurasi Google; pilih `no` untuk melewatinya. File auth yang belum ada akan dibuat. Jika file yang dikelola auth sudah ada, installer meminta izin sebelum menimpanya; `--force` menimpa file auth yang dikelola hanya jika pemasangan auth dipilih. Installer tidak mengganti seluruh `routes/web.php`, `config/services.php`, atau `app/Models/User.php`: route di-include (kecuali nama route auth sudah terdeteksi untuk menghindari duplikasi), konfigurasi Google ditambahkan jika belum ada, dan perubahan User dilakukan secara terkontrol serta dimintakan konfirmasi.

Untuk otomasi/non-interactive, gunakan salah satu opsi berikut:

```bash
php artisan laravel-crud:install --with-auth
php artisan laravel-crud:install --no-auth
```

`--no-user` melewati perubahan model User; jika dipakai, tambahkan `MustVerifyEmail`, relasi `otpCodes()`, dan method `sendEmailVerificationNotification()` sesuai stub secara manual. Installer hanya menyiapkan integrasi Google/OTP, bukan seluruh konfigurasi Fortify, action login/registrasi, atau layout dasar auth. Arahkan view Fortify ke view login/register yang dipublikasikan, misalnya pada `FortifyServiceProvider::boot()`:

```php
use Laravel\Fortify\Fortify;

Fortify::loginView(fn () => view('livewire.auth.login'));
Fortify::registerView(fn () => view('livewire.auth.register'));
```

Pastikan layout dan route tujuan `dashboard` serta `profile.edit` tersedia bila digunakan. Setelah pemasangan, jalankan `php artisan migrate`, `php artisan config:clear`, dan build asset frontend aplikasi. Migration OTP merujuk ke tabel dan primary key dari model pada auth provider default. Installer tidak menimpa migration yang sudah ada; jika migration dari versi sebelumnya digunakan dan primary key `User` bukan `id`, sesuaikan argumen kedua `constrained()` dengan nama kolom primary key yang sebenarnya. Kolom `user_id` pada migration OTP juga harus bertipe sama dengan primary key tersebut; `foreignId()` sesuai untuk primary key unsigned bigint.

Fitur yang ditambahkan menyediakan route `google.redirect`, `google.register`, `google.callback`, `google.otp`, `google.otp.verify`, `google.otp.resend`, `google.link`, `verification.token.notice`, dan `verification.token.verify`. Pendaftaran Google mengirim tautan verifikasi email; login dengan alamat yang belum terhubung dan penautan akun Google meminta OTP enam digit. Keduanya berlaku selama 10 menit. Penautan akun Google dari pengaturan memakai route `google.link` dan membutuhkan route `profile.edit` pada aplikasi.

### Google OAuth: key dan callback

1. Buat OAuth Client ID bertipe **Web application** di Google Cloud Console.
2. Tambahkan callback aplikasi sebagai **Authorized redirect URI**. Nilai ini harus sama persis dengan `GOOGLE_REDIRECT_URI` dan route callback package.
3. Simpan credential hanya pada `.env` (jangan commit atau menaruhnya di source code):

```dotenv
APP_URL=http://localhost:8000
GOOGLE_CLIENT_ID="client-id-anda.apps.googleusercontent.com"
GOOGLE_CLIENT_SECRET="secret-dari-google-cloud"
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

`GOOGLE_CLIENT_ID` dan `GOOGLE_CLIENT_SECRET` adalah kredensial OAuth dari Google Cloud Console; `GOOGLE_REDIRECT_URI` harus cocok persis dengan Authorized redirect URI dan callback `/auth/google/callback`. Untuk produksi, gunakan URL HTTPS publik, misalnya `https://contoh.domain/auth/google/callback`. Jangan commit, membagikan, atau mencatat `GOOGLE_CLIENT_SECRET` pada log. Setelah mengubah `.env`, jalankan `php artisan config:clear`.

### SMTP Gmail dan port

Contoh Gmail menggunakan TLS/STARTTLS pada port `587`. Gunakan akun Gmail sebagai username dan Google App Password sebagai password, bukan password login Gmail biasa:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME="akun@gmail.com"
MAIL_PASSWORD="app-password-16-karakter"
MAIL_FROM_ADDRESS="akun@gmail.com"
MAIL_FROM_NAME="${APP_NAME}"
```

Tambahkan pengaturan keamanan yang sesuai dengan versi Laravel:

```dotenv
# Laravel 10
MAIL_ENCRYPTION=tls

# Laravel 11+
MAIL_SCHEME=smtp
```

Akun Gmail perlu mengaktifkan 2-Step Verification agar dapat membuat App Password; salin App Password ke `MAIL_PASSWORD` tanpa spasi dan jangan commit rahasia itu. Samakan `MAIL_FROM_ADDRESS` dengan akun SMTP. Gmail juga mendukung implicit TLS port `465`: gunakan `MAIL_ENCRYPTION=ssl` pada Laravel 10 atau `MAIL_SCHEME=smtps` pada Laravel 11+. Periksa `config/mail.php` jika aplikasi memiliki konfigurasi mail yang telah diubah. Untuk Google Workspace, administrator domain mungkin menetapkan kebijakan SMTP sendiri. Referensi: [Gmail SMTP settings](https://support.google.com/mail/answer/7104828) dan [Google App Passwords](https://support.google.com/accounts/answer/185833).

Tes pengiriman setelah konfigurasi dengan command/test mailer aplikasi Anda. Jika gagal, periksa `storage/logs/laravel.log`, kredensial, port yang diizinkan host, redirect URI, dan cache konfigurasi.

## Template dan menu mobile saat install

- `laravel-crud:install` memublikasikan `config/menu.php`, `resources/views/layouts/app.blade.php`, `resources/views/layouts/app/sidebar.blade.php`, dan `resources/views/layouts/app/menu-item.blade.php`. View app memuat navigasi bawah mobile, sementara sidebar dan partial menu memuat tampilan navigasi desktop.
- Saat file tujuan sudah ada, command meminta konfirmasi; gunakan `--force` untuk mengganti semua file yang dikelola package dengan versi template terkini.
- Menu mobile memakai utility Tailwind di Blade dan event toggle dari Flux/Alpine. Scan aplikasi tidak menemukan JavaScript atau CSS terpisah yang khusus untuk menu mobile; `resources/css/app.css` dan `resources/js/app.js` milik aplikasi tidak dipublikasikan atau ditimpa.
- Setelah publish, jalankan `npm run build` dan pastikan konfigurasi Tailwind project memindai `resources/views`, agar class dari view baru masuk ke asset CSS hasil build.

## Pemeriksaan sebelum publikasi

- Pastikan rentang versi PHP dan Laravel sesuai target distribusi serta uji Composer pada aplikasi Laravel bersih.
- Tinjau hasil publikasi `resources/views/layouts/app.blade.php`, sidebar, dan partial karena publikasi paksa menggantikan file pada project tujuan.
- Pastikan project tujuan menyediakan route, komponen layout, helper, dan view yang dirujuk oleh stub, serta memasang dependensi UI yang diperlukan.
- Pastikan `User` memakai trait Fortify TwoFactorAuthenticatable bila fitur 2FA dipakai; uji login Google, verifikasi OTP, dan tantangan 2FA pada aplikasi Laravel bersih.
- Tinjau migration `add_google_id_to_users_table`: migration sengaja tidak menghapus kolom saat rollback agar kolom/ID yang mungkin telah ada sebelumnya tidak terhapus. Verifikasi kolom/indeks `google_id` pada schema aplikasi.
- Uji `laravel-crud:install` dalam mode interaktif dan `--with-auth`/`--no-auth`, kedua generator, alias `menu.access`, dan kasus User yang sudah memiliki interface atau method terkait.
- Tinjau perilaku generator dan command penghapus fitur sebelum digunakan pada data atau source project produksi.