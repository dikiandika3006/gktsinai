<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;

/** Halaman khusus ganti password (menu akun → Ganti password). Memakai logika simpan EditProfile Filament. */
class GantiPassword extends BaseEditProfile
{
    protected static ?string $title = 'Ganti Password';

    protected static ?string $slug = 'ganti-password';

    protected static bool $shouldRegisterNavigation = false;

    public static function isSimple(): bool
    {
        return true;
    }

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'ganti-password';
    }

    public static function getRouteName(?Panel $panel = null): string
    {
        $panel ??= Filament::getCurrentOrDefaultPanel();

        return $panel->generateRouteName(static::getRelativeRouteName($panel));
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        return parent::getCurrentPasswordFormComponent()
            ->label('Password lama')
            ->belowContent(null)
            ->visible(true);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->label('Password baru')->required();
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        return parent::getPasswordConfirmationFormComponent()->label('Ulangi password baru')->visible(true);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getCurrentPasswordFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
        ]);
    }

    protected function afterSave(): void
    {
        $this->data['currentPassword'] = null;
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title('Password berhasil diganti.');
    }
}
