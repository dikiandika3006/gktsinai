<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\GantiPassword;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class GantiPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_ganti_password_di_halaman_sendiri(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('is_active', true)->firstOrFail();
        $user->forceFill(['password' => Hash::make('password')])->save();
        $this->actingAs($user);

        $this->get('/admin/ganti-password')->assertOk()->assertSee('Password lama');
        $this->get('/admin/profile')->assertOk()->assertDontSee('Password baru');

        Livewire::test(GantiPassword::class)
            ->fillForm(['currentPassword' => 'salah', 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123'])
            ->call('save')->assertHasFormErrors(['currentPassword']);
        Livewire::test(GantiPassword::class)
            ->fillForm(['currentPassword' => 'password', 'password' => 'rahasia123', 'passwordConfirmation' => 'beda'])
            ->call('save')->assertHasFormErrors(['password']);
        Livewire::test(GantiPassword::class)
            ->fillForm(['currentPassword' => 'password', 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('rahasia123', $user->fresh()->password));
        Livewire::test(EditProfile::class)->assertOk();
    }
}
