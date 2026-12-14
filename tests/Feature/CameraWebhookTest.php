<?php

declare(strict_types=1);

use App\Models\Car;
use App\Models\Region;
use App\Services\RegionService;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->region = Region::factory()->create(['camera_ip' => '127.0.0.1']);
});

test('camera plate is queued in cache and written to the database only on flush', function () {
    $this->postJson('/api/camera/anpr', ['plate' => ' 01 a 777 aa ', 'image' => 'ignored'])
        ->assertCreated()
        ->assertJsonPath('data.plate_number', '01A777AA')
        ->assertJsonPath('data.is_new', true);

    expect(Car::count())->toBe(0);

    $this->artisan('cars:flush-pending')->assertSuccessful();

    $car = Car::sole();
    expect($car->plate_number)->toBe('01A777AA')
        ->and($car->region_id)->toBe($this->region->id)
        ->and($car->order_id)->toBeNull();
    expect(Cache::store('camera')->get('pending_cars'))->toBeNull();
});

test('same plate within the dedupe window is stored once, before and after flush', function () {
    $this->postJson('/api/camera/anpr', ['plate_number' => '10B123BB'])->assertCreated();
    $this->postJson('/api/camera/anpr', ['plate_number' => '10b123bb'])->assertOk()->assertJsonPath('data.is_new', false);
    $this->artisan('cars:flush-pending');
    $this->postJson('/api/camera/anpr', ['plate_number' => '10B123BB'])->assertOk();
    $this->artisan('cars:flush-pending');

    expect(Car::count())->toBe(1);
});

test('plate with symbols other than latin letters and digits is rejected', function (string $plate) {
    $this->postJson('/api/camera/anpr', ['plate_number' => $plate])->assertUnprocessable();

    expect(Cache::store('camera')->get('pending_cars'))->toBeNull();
})->with(['01-A777AA', '01А777АА', '<b>']);

test('ip that is not attached to any region is forbidden', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
        ->postJson('/api/camera/anpr', ['plate_number' => '01A777AA'])
        ->assertForbidden();

    expect(Cache::store('camera')->get('pending_cars'))->toBeNull();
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
