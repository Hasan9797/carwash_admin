<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

test('operator and admin can login successfully', function () {
    $operator = User::factory()->operator()->create([
        'email' => 'op@example.com',
        'password' => Hash::make('secret123'),
        'is_active' => true,
    ]);

    $response = $this->post('/login', [
        'email' => 'op@example.com',
        'password' => 'secret123',
    ]);

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($operator);
});

test('operator and admin can login using a plain non-email login string', function () {
    $operator = User::factory()->operator()->create([
        'email' => 'anvar_op',
        'password' => Hash::make('secret123'),
        'is_active' => true,
    ]);

    $response = $this->post('/login', [
        'email' => 'anvar_op',
        'password' => 'secret123',
    ]);

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($operator);
});

test('login fails with invalid credentials', function () {
    User::factory()->admin()->create([
        'email' => 'adm@example.com',
        'password' => Hash::make('secret123'),
    ]);

    $response = $this->from('/login')->post('/login', [
        'email' => 'adm@example.com',
        'password' => 'wrong-pass',
    ]);

    $response->assertRedirect('/login');
    $this->assertGuest();
});

test('washer cannot login to the dashboard', function () {
    $washer = User::factory()->washer()->create([
        'email' => 'washer@example.com',
        'password' => Hash::make('secret123'),
    ]);

    $response = $this->from('/login')->post('/login', [
        'email' => 'washer@example.com',
        'password' => 'secret123',
    ]);

    $response->assertRedirect('/login');
    $this->assertGuest();
});

test('operator can access users list but cannot access admin-only categories crud', function () {
    $operator = User::factory()->operator()->create();

    $responseUsers = $this->actingAs($operator)->get('/users');
    $responseUsers->assertStatus(200);

    $responseCategories = $this->actingAs($operator)->get('/categories');
    $responseCategories->assertStatus(403);
});

test('admin can view users index page with breadcrumbs and title', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/users');

    $response->assertStatus(200)
        ->assertSee('Dashboard')
        ->assertSee("Tizim ma'muriyati")
        ->assertSee('Foydalanuvchilar')
        ->assertSee('Xodimlar va foydalanuvchilar')
        ->assertSee('<title>Foydalanuvchilar - ', false);
});

test('login page does not display test credentials or sinov hisoblari', function () {
    $response = $this->get('/login');

    $response->assertStatus(200)
        ->assertDontSee('Sinov hisoblari')
        ->assertDontSee('admin@example.com')
        ->assertDontSee('operator1@example.com');
});

test('login page renders split layout with banner image and localized texts', function () {
    $response = $this->get('/login');
    $response->assertStatus(200)
        ->assertSee('images/blue-car-wash-stockcake.jpg')
        ->assertSee(__('auth.banner_title', [], 'uz_Cyrl'))
        ->assertSee(__('auth.banner_badge', [], 'uz_Cyrl'))
        ->assertSee(__('auth.app_title', [], 'uz_Cyrl'))
        ->assertSee(__('auth.email', [], 'uz_Cyrl'))
        ->assertSee(__('auth.sign_in', [], 'uz_Cyrl'));

    foreach (['uz', 'uz_Cyrl', 'ru', 'en'] as $locale) {
        app()->setLocale($locale);
        $rendered = view('auth.login')->render();
        expect($rendered)
            ->toContain('images/blue-car-wash-stockcake.jpg')
            ->toContain(__('auth.banner_badge', [], $locale))
            ->toContain(__('auth.banner_title', [], $locale))
            ->toContain(__('auth.app_title', [], $locale));
    }
});

/**
 * So'rovni alohida qurilma (brauzer) nomidan yuboradi va uning cookie'larini yangilab boradi.
 *
 * @param  array<string, string>  $cookies
 * @param  array<string, mixed>  $data
 */
function requestFromDevice(array &$cookies, string $method, string $uri, array $data = [], string $accept = 'text/html'): TestResponse
{
    test()->flushSession();
    Auth::forgetGuards();

    $encryptedCookies = collect($cookies)
        ->map(fn (string $value, string $name): string => encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$value, false))
        ->all();

    $response = test()->call($method, $uri, $data, $encryptedCookies, [], ['HTTP_ACCEPT' => $accept]);

    foreach ($response->headers->getCookies() as $cookie) {
        $name = $cookie->getName();

        if ($cookie->isCleared()) {
            unset($cookies[$name]);
        } else {
            $cookies[$name] = (string) $response->getCookie($name, $name !== 'XSRF-TOKEN')->getValue();
        }
    }

    return $response;
}

/**
 * @return array<string, string>
 */
function loginFromNewDevice(User $user, bool $remember = false): array
{
    $cookies = [];
    requestFromDevice($cookies, 'POST', '/login', [
        'email' => $user->email,
        'password' => 'secret123',
        'remember' => $remember,
    ])->assertRedirect('/dashboard');

    return $cookies;
}

test('logging in from another device logs out the previous device', function () {
    $operator = User::factory()->operator()->create(['password' => 'secret123']);

    $firstDevice = loginFromNewDevice($operator);
    requestFromDevice($firstDevice, 'GET', '/dashboard')->assertOk();

    $secondDevice = loginFromNewDevice($operator);

    requestFromDevice($firstDevice, 'GET', '/dashboard')
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');
    requestFromDevice($firstDevice, 'GET', '/dashboard')->assertRedirect(route('login'));
    requestFromDevice($secondDevice, 'GET', '/dashboard')->assertOk();
});

test('the previous device stays logged out after the new device logs out', function () {
    $operator = User::factory()->operator()->create(['password' => 'secret123']);

    $firstDevice = loginFromNewDevice($operator);
    $secondDevice = loginFromNewDevice($operator);
    requestFromDevice($secondDevice, 'POST', '/logout')->assertRedirect(route('login'));

    requestFromDevice($firstDevice, 'GET', '/dashboard')->assertRedirect(route('login'));
});

test('a remembered device returns after its session expires while the previous device cannot', function (string $firstPage) {
    $operator = User::factory()->operator()->create(['password' => 'secret123']);

    $firstDevice = loginFromNewDevice($operator, remember: true);
    $secondDevice = loginFromNewDevice($operator, remember: true);

    // Chiqarib yuborilgan qurilma yangi qurilmaning remember cookie'siga ta'sir qilmasligi kerak
    $expiredFirstDevice = $firstDevice;
    requestFromDevice($firstDevice, 'GET', '/dashboard')->assertRedirect(route('login'));

    unset($expiredFirstDevice[config('session.cookie')], $secondDevice[config('session.cookie')]);

    requestFromDevice($expiredFirstDevice, 'GET', '/dashboard')->assertRedirect(route('login'));
    requestFromDevice($secondDevice, 'GET', $firstPage);
    requestFromDevice($secondDevice, 'GET', '/dashboard')->assertOk();
    requestFromDevice($secondDevice, 'GET', '/dashboard')->assertOk();
})->with(['/dashboard', '/login']);

test('session check tells an open page that its device was logged out', function () {
    $operator = User::factory()->operator()->create(['password' => 'secret123']);

    $firstDevice = loginFromNewDevice($operator);
    requestFromDevice($firstDevice, 'GET', '/session/check', accept: 'application/json')->assertNoContent();

    loginFromNewDevice($operator);

    requestFromDevice($firstDevice, 'GET', '/session/check', accept: 'application/json')->assertUnauthorized();
    requestFromDevice($firstDevice, 'GET', '/login')->assertSee(__('auth.logged_in_elsewhere', [], 'uz'));
});
