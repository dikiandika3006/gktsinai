<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\GantiPassword;
use App\Filament\Pages\Auth\Login;
use App\Http\Middleware\HanyaAbsensi;
use Filament\Actions\Action;
use Filament\FontProviders\GoogleFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->profile(EditProfile::class)
            ->userMenuItems([
                Action::make('ganti-password')
                    ->label('Ganti password')
                    ->icon(Heroicon::OutlinedKey)
                    ->url(fn () => GantiPassword::getUrl()),
            ])
            // Setelah simpan form tambah/ubah, kembali ke daftar (bukan tetap di form).
            ->resourceCreatePageRedirect('index')
            ->resourceEditPageRedirect('index')
            ->brandName('Sistem Informasi Jemaat')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('logo-gkt.png'))
            // Warna dari logo GKT: hijau (utama), emas (peringatan/aksen).
            ->colors([
                'primary' => Color::hex('#1f7a4d'),
                'warning' => Color::Amber,
                'info' => Color::Sky,
            ])
            ->font('Plus Jakarta Sans', provider: GoogleFontProvider::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.leaflet-assets'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.menu-search'))
            ->databaseNotifications()
            ->sidebarCollapsibleOnDesktop()
            // Konten memakai seluruh lebar layar (bawaan Filament dibatasi 7xl / ±1280px).
            ->maxContentWidth(Width::Full)
            ->navigationGroups([
                NavigationGroup::make('Jemaat'),
                NavigationGroup::make('Ibadah & Kehadiran'),
                NavigationGroup::make('Pelayanan'),
                NavigationGroup::make('Pastoral'),
                NavigationGroup::make('Laporan'),
                NavigationGroup::make('Pengaturan')->collapsed(),
                NavigationGroup::make('Perawatan Data')->collapsed(),
            ])
            ->navigationItems([
                NavigationItem::make('Keuangan')
                    ->url(fn () => config('sij.keuangan_url'), shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->sort(-5)
                    ->visible(fn () => (bool) auth()->user()?->aksesKeuangan()),
                NavigationItem::make('Absensi (HP petugas)')
                    ->url(fn () => route('absen.index'), shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedDevicePhoneMobile)
                    ->group('Ibadah & Kehadiran')
                    ->sort(0)
                    ->visible(fn () => (bool) auth()->user()?->kelolaKehadiran()),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
                GantiPassword::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                HanyaAbsensi::class,
            ]);
    }
}
