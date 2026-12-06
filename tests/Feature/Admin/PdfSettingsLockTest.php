<?php

use App\Models\Setting;
use App\Models\User;
use App\Providers\AppConfigProvider;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->withHeaders(['company' => $user->companies()->first()->id]);
    Sanctum::actingAs($user, ['*']);
});

function settingMenuNames(): Collection
{
    // Menus are built at boot only when the database exists, which is
    // before the test seeds it.
    (new AppServiceProvider(app()))->addMenus();

    return collect(getJson('api/v1/bootstrap')->assertOk()->json('setting_menu'))->pluck('name');
}

function configurePdfFromDatabase(): void
{
    $method = new ReflectionMethod(AppConfigProvider::class, 'configurePDFFromDatabase');
    $method->invoke(new AppConfigProvider(app()));
}

test('locked: a driver stored in the database is ignored', function () {
    config(['pdf.settings_locked' => true, 'pdf.driver' => 'dompdf']);
    Setting::setSettings(['pdf_driver' => 'gotenberg', 'gotenberg_host' => 'http://elsewhere:3000']);

    configurePdfFromDatabase();

    expect(config('pdf.driver'))->toBe('dompdf')
        ->and(config('pdf.connections.gotenberg.host'))->not->toBe('http://elsewhere:3000');
});

test('unlocked: a driver stored in the database still wins', function () {
    config(['pdf.settings_locked' => false, 'pdf.driver' => 'dompdf']);
    Setting::setSettings(['pdf_driver' => 'gotenberg']);

    configurePdfFromDatabase();

    expect(config('pdf.driver'))->toBe('gotenberg');
});

test('locked: the settings API refuses reading and saving', function () {
    config(['pdf.settings_locked' => true]);

    getJson('api/v1/pdf/config')->assertForbidden();
    getJson('api/v1/pdf/drivers')->assertForbidden();
    postJson('api/v1/pdf/config', ['pdf_driver' => 'dompdf'])->assertForbidden();

    expect(Setting::getSetting('pdf_driver'))->toBeNull();
});

test('locked: the settings menu has no PDF Generation entry', function () {
    config(['pdf.settings_locked' => true]);

    $names = settingMenuNames();

    expect($names)->not->toContain('PDF Generation')->and($names)->toContain('Notes');
});

test('unlocked: the settings menu keeps PDF Generation', function () {
    config(['pdf.settings_locked' => false]);

    $names = settingMenuNames();

    expect($names)->toContain('PDF Generation');
});
