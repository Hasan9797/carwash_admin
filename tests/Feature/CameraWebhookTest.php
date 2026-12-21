<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Car;
use App\Models\Region;
use App\Models\User;
use App\Services\PendingCarStore;
use App\Services\RegionService;
use App\Services\UserService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->region = Region::factory()->create(['camera_ip' => '127.0.0.1']);
});

test('camera plate is kept in redis and not written to the database', function () {
    $this->postJson('/api/camera/anpr', ['plate' => ' 01 a 777 aa ', 'image' => 'ignored'])
        ->assertCreated()
        ->assertJsonPath('data.plate_number', '01A777AA')
        ->assertJsonPath('data.is_new', true);

    expect(Car::count())->toBe(0)
        ->and(app(PendingCarStore::class)->all($this->region->id))->toHaveCount(1);
});

test('repeated plate is stored once and moves to the top of the list', function () {
    $this->travelTo(now()->setTime(10, 0));
    $this->postJson('/api/camera/anpr', ['plate_number' => '10B123BB'])->assertCreated();
    $this->travel(1)->minutes();
    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])->assertCreated();
    $this->travel(1)->minutes();
    $this->postJson('/api/camera/anpr', ['plate_number' => '10b123bb'])->assertOk()->assertJsonPath('data.is_new', false);

    $cars = app(PendingCarStore::class)->all($this->region->id);

    expect(array_column($cars, 'plate_number'))->toBe(['10B123BB', '01A777AA'])
        ->and($cars[0]['first_seen'])->toBeLessThan($cars[0]['last_seen']);
});

test('pending plates expire at midnight', function () {
    $this->travelTo(now()->setTime(23, 0));
    $this->postJson('/api/camera/anpr', ['plate_number' => '10B123BB'])->assertCreated();

    $this->travelTo(now()->addDay()->startOfDay());

    expect(app(PendingCarStore::class)->all($this->region->id))->toBeEmpty();
});
test('plate with symbols other than latin letters and digits is rejected', function (string $plate) {
    $this->postJson('/api/camera/anpr', ['plate_number' => $plate])->assertUnprocessable();

    expect(app(PendingCarStore::class)->all($this->region->id))->toBeEmpty();
})->with(['01-A777AA', '01А777АА', '<b>']);

test('ip that is not attached to any region is forbidden', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
        ->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])
        ->assertForbidden()
        ->assertExactJson([
            'status' => 'error',
            'message' => 'Kamera IP manzili (8.8.8.8) hech bir regionga biriktirilmagan.',
        ]);

    expect(app(PendingCarStore::class)->all($this->region->id))->toBeEmpty();
});

test('cached camera ips are refreshed on create, camera ip change and delete', function () {
    $ips = fn (): array => app(RegionService::class)->regionsGetCameraIps();

    expect($ips())->toBe(['127.0.0.1' => $this->region->id]);

    $other = Region::factory()->create(['camera_ip' => '10.0.0.7']);
    expect($ips())->toHaveKey('10.0.0.7');

    $this->region->update(['camera_ip' => '10.0.0.5']);
    expect(array_keys($ips()))->toEqualCanonicalizing(['10.0.0.5', '10.0.0.7']);

    $other->delete();
    expect(array_keys($ips()))->toBe(['10.0.0.5']);
});

test('updating other region columns keeps the cached camera ips', function () {
    app(RegionService::class)->regionsGetCameraIps();

    $this->region->update(['name_uz' => 'Yangi nom']);

    expect(Cache::has(Region::CACHE_KEY_CAMERA_IPS))->toBeTrue();
});

test('new camera plate is sent to telegram-allowed admins only', function () {
    config()->set('telegram.bot_token', 'test_dummy_token_12345');
    Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true], 200)]);

    User::factory()->create(['role' => UserRole::ADMIN, 'chat_id' => '111', 'telegram_allowed' => true, 'is_active' => true]);
    User::factory()->create(['role' => UserRole::ADMIN, 'chat_id' => '222', 'telegram_allowed' => false, 'is_active' => true]);

    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])->assertCreated();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['chat_id'] === '111' && str_contains($request['text'], '01A777AA'));
});

test('plate that is already queued is not sent to telegram again', function () {
    config()->set('telegram.bot_token', 'test_dummy_token_12345');
    Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true], 200)]);

    User::factory()->create(['role' => UserRole::ADMIN, 'chat_id' => '111', 'telegram_allowed' => true, 'is_active' => true]);
    app(PendingCarStore::class)->remember('01A777AA', $this->region->id, null, now());

    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])->assertOk();

    Http::assertNothingSent();
});

test('telegram admin chat ids are cached and cleared only when an admin changes', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN, 'chat_id' => '111', 'telegram_allowed' => true, 'is_active' => true]);
    $operator = User::factory()->create(['role' => UserRole::OPERATOR]);
    $service = app(UserService::class);

    expect($service->getTelegramAdminChatIds())->toBe(['111'])
        ->and(Cache::has(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS))->toBeTrue();

    $operator->update(['name' => 'Boshqa']);
    expect(Cache::has(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS))->toBeTrue();

    $admin->delete();
    expect(Cache::has(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS))->toBeFalse()
        ->and($service->getTelegramAdminChatIds())->toBe([]);
});

test('server error on the api is returned without exception details', function () {
    config(['app.debug' => true]);
    $this->mock(RegionService::class)
        ->shouldReceive('regionsGetCameraIps')
        ->andThrow(new RuntimeException('Connection refused [tcp://127.0.0.1:6379]'));

    $this->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])
        ->assertInternalServerError()
        ->assertExactJson(['status' => 'error', 'message' => 'Serverda xatolik yuz berdi.']);
});

test('cars page lists pending plates from redis for the user region', function () {
    $other = Region::factory()->create(['camera_ip' => '10.0.0.7']);
    app(PendingCarStore::class)->remember('01K123LM', $this->region->id, null, now());
    app(PendingCarStore::class)->remember('01B888BB', $other->id, null, now());

    $this->actingAs(User::factory()->operator()->create(['region_id' => $this->region->id]))
        ->get(route('cars.index'))
        ->assertSee('01K123LM')
        ->assertDontSee('01B888BB');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('cars.index', ['search' => '888']))
        ->assertSee('01B888BB')
        ->assertDontSee('01K123LM');
});

test('operator opens the order form with the plate chosen on the cars page', function () {
    app(PendingCarStore::class)->remember('01K123LM', $this->region->id, null, now());
    $operator = User::factory()->operator()->create(['region_id' => $this->region->id]);
    $link = route('orders.create', ['plate' => '01K123LM']);

    $this->actingAs($operator)->get(route('cars.index'))->assertSee($link, false);
    $this->actingAs($operator)->get($link)->assertOk()->assertSee('selectedPlate: "01K123LM"', false);
    $this->actingAs($operator)->get(route('orders.create', ['plate' => '<b>']))->assertOk()->assertViewHas('requestedPlate', '');
    $this->actingAs(User::factory()->admin()->create())->get(route('cars.index'))->assertDontSee($link, false);
});
