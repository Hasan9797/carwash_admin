<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Http\Requests\OrderCreateRequest;
use App\Http\Requests\OrderStatusUpdateRequest;
use App\Models\Car;
use App\Models\Category;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->region = Region::create([
        'name_uz' => 'Chilonzor Filial',
        'is_active' => true,
    ]);

    $this->admin = User::create([
        'name' => 'Bosh Admin',
        'email' => 'admin_perm@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::ADMIN,
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);

    $this->operator = User::create([
        'name' => 'Operator Bek',
        'email' => 'operator_perm@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::OPERATOR,
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);

    $this->washer = User::create([
        'name' => 'Yuvuvchi Jamshid',
        'email' => 'washer_perm@example.com',
        'password' => bcrypt('password'),
        'role' => UserRole::WASHER,
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);
});

test('admin can manage unique Telegram chat IDs and user views display them', function () {
    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Chat ID Washer',
        'role' => UserRole::WASHER->value,
        'phone' => '998901112288',
        'chat_id' => '123456789',
        'region_id' => $this->region->id,
    ])->assertRedirect(route('users.index'));

    $createdUser = User::query()->where('name', 'Chat ID Washer')->firstOrFail();
    expect($createdUser->chat_id)->toBe('123456789');

    $this->actingAs($this->admin)->put(route('users.update', $createdUser), [
        'name' => $createdUser->name,
        'role' => UserRole::WASHER->value,
        'phone' => $createdUser->phone,
        'chat_id' => '987654321',
        'region_id' => $this->region->id,
    ])->assertRedirect(route('users.index'));

    expect($createdUser->fresh()->chat_id)->toBe('987654321');

    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Duplicate Chat ID Washer',
        'role' => UserRole::WASHER->value,
        'chat_id' => '987654321',
        'region_id' => $this->region->id,
    ])->assertSessionHasErrors(['chat_id']);

    $this->actingAs($this->admin)->get(route('users.index'))
        ->assertOk()
        ->assertSee(__('users.chat_id'))
        ->assertSee('987654321');

    $this->actingAs($this->admin)->get(route('users.create'))
        ->assertOk()
        ->assertSee('name="chat_id"', false);

    $this->actingAs($this->admin)->get(route('users.edit', $createdUser))
        ->assertOk()
        ->assertSee('name="chat_id"', false);

    $this->actingAs($this->operator)->get(route('users.edit', $this->washer))
        ->assertOk()
        ->assertSee('name="chat_id"', false)
        ->assertSee('disabled', false);
});

test('operator can view only washers in users list and admin or operator users are excluded', function () {
    $colleagueOperator = User::create([
        'name' => 'Hamkasb Operator',
        'email' => 'colleague_op',
        'password' => bcrypt('password'),
        'role' => UserRole::OPERATOR,
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($this->operator)->get(route('users.index'));

    $response->assertOk()
        ->assertSee('Yuvuvchi Jamshid')
        ->assertDontSee('Bosh Admin')
        ->assertDontSee($colleagueOperator->name);
});

test('admin can see all users in users list including other admins', function () {
    $response = $this->actingAs($this->admin)->get(route('users.index'));

    $response->assertOk()
        ->assertSee('Bosh Admin')
        ->assertSee('Operator Bek')
        ->assertSee('Yuvuvchi Jamshid')
        ->assertSee('bg-danger-soft text-danger', false)
        ->assertSee('bg-success-soft text-success', false)
        ->assertSee('bg-primary-soft text-primary', false);
});

test('operator receives 403 when trying to edit an admin user', function () {
    $response = $this->actingAs($this->operator)->get(route('users.edit', $this->admin->id));

    $response->assertForbidden();
});

test('operator receives 403 when trying to update an admin user', function () {
    $response = $this->actingAs($this->operator)->put(route('users.update', $this->admin->id), [
        'name' => 'Hacked Admin',
        'email' => 'admin_perm@example.com',
        'role' => UserRole::ADMIN->value,
    ]);

    $response->assertForbidden();
});

test('operator receives 403 when trying to delete an admin user', function () {
    $response = $this->actingAs($this->operator)->delete(route('users.destroy', $this->admin->id));

    $response->assertForbidden();
});

test('operator cannot create a user with admin role', function () {
    $response = $this->actingAs($this->operator)->post(route('users.store'), [
        'name' => 'Yangi Admin',
        'email' => 'newadmin@example.com',
        'role' => UserRole::ADMIN->value,
        'password' => 'secret123',
    ]);

    $response->assertSessionHasErrors(['role']);
    $this->assertDatabaseMissing('users', ['email' => 'newadmin@example.com']);
});

test('operator cannot create, edit, update, or delete an operator user', function () {
    $colleagueOperator = User::create([
        'name' => 'Hamkasb Operator 2',
        'email' => 'colleague_op2',
        'password' => bcrypt('password'),
        'role' => UserRole::OPERATOR,
        'region_id' => $this->region->id,
        'is_active' => true,
    ]);

    $this->actingAs($this->operator)->post(route('users.store'), [
        'name' => 'Yangi Operator',
        'email' => 'new_op',
        'role' => UserRole::OPERATOR->value,
        'region_id' => $this->region->id,
        'password' => 'secret123',
    ])->assertSessionHasErrors(['role']);

    $this->actingAs($this->operator)->get(route('users.edit', $colleagueOperator->id))->assertForbidden();
    $this->actingAs($this->operator)->put(route('users.update', $colleagueOperator->id), [
        'name' => 'Hacked Op',
        'email' => 'colleague_op2',
        'role' => UserRole::WASHER->value,
    ])->assertForbidden();
    $this->actingAs($this->operator)->delete(route('users.destroy', $colleagueOperator->id))->assertForbidden();
});

test('operator can create, edit and delete a washer or operator', function () {
    // 1. Create washer
    $createResponse = $this->actingAs($this->operator)->post(route('users.store'), [
        'name' => 'Yangi Yuvuvchi',
        'email' => 'newwasher@example.com',
        'role' => UserRole::WASHER->value,
        'phone' => '+998901112233',
        'chat_id' => '99887766',
        'telegram_allowed' => true,
        'region_id' => $this->region->id,
        'password' => 'secret123',
    ]);

    $createResponse->assertRedirect(route('users.index'));
    $createdUser = User::where('email', 'newwasher@example.com')->first();
    expect($createdUser)->not->toBeNull()
        ->and($createdUser->role)->toBe(UserRole::WASHER)
        ->and($createdUser->phone)->toBe('998901112233')
        ->and($createdUser->chat_id)->toBeNull()
        ->and($createdUser->telegram_allowed)->toBeFalse();

    // 2. Edit washer
    $editResponse = $this->actingAs($this->operator)->get(route('users.edit', $createdUser->id));
    $editResponse->assertOk()
        ->assertSee('Yangi Yuvuvchi');

    $createdUser->update(['chat_id' => '99887766']);

    // 3. Update washer
    $updateResponse = $this->actingAs($this->operator)->put(route('users.update', $createdUser->id), [
        'name' => 'Yangi Yuvuvchi Yangilandi',
        'email' => 'newwasher@example.com',
        'role' => UserRole::WASHER->value,
        'phone' => '+998901112233',
        'chat_id' => '111222333',
        'telegram_allowed' => true,
        'region_id' => $this->region->id,
    ]);

    $updateResponse->assertRedirect(route('users.index'));
    expect($createdUser->fresh()->name)->toBe('Yangi Yuvuvchi Yangilandi');
    expect($createdUser->fresh()->chat_id)->toBe('99887766');

    // 4. Delete washer
    $deleteResponse = $this->actingAs($this->operator)->delete(route('users.destroy', $createdUser->id));
    $deleteResponse->assertRedirect(route('users.index'));
    $this->assertDatabaseMissing('users', ['id' => $createdUser->id]);
});

test('multiple washers can be created without email or password', function () {
    $this->actingAs($this->operator)->post(route('users.store'), [
        'name' => 'Yuvuvchi 1',
        'role' => UserRole::WASHER->value,
        'region_id' => $this->region->id,
    ])->assertRedirect(route('users.index'));

    $this->actingAs($this->operator)->post(route('users.store'), [
        'name' => 'Yuvuvchi 2',
        'role' => UserRole::WASHER->value,
        'region_id' => $this->region->id,
    ])->assertRedirect(route('users.index'));

    $washer1 = User::where('name', 'Yuvuvchi 1')->first();
    $washer2 = User::where('name', 'Yuvuvchi 2')->first();

    expect($washer1)->not->toBeNull()->and($washer1->email)->toBeNull()
        ->and($washer2)->not->toBeNull()->and($washer2->email)->toBeNull();
});

test('operator and admin require login but it does not need to be an email format', function () {
    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Loginsiz Operator',
        'role' => UserRole::OPERATOR->value,
        'region_id' => $this->region->id,
    ])->assertSessionHasErrors(['email']);

    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Loginsiz Admin',
        'role' => UserRole::ADMIN->value,
        'region_id' => $this->region->id,
    ])->assertSessionHasErrors(['email']);

    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Oddiy Loginli Operator',
        'email' => 'operator_login',
        'role' => UserRole::OPERATOR->value,
        'region_id' => $this->region->id,
        'password' => 'secret123',
    ])->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('users', [
        'name' => 'Oddiy Loginli Operator',
        'email' => 'operator_login',
    ]);
});

test('active washers are cached and automatically invalidated on user create, update, and delete', function () {
    $otherRegion = Region::create([
        'name_uz' => 'Yunusobod Filiali',
        'is_active' => true,
    ]);

    // 1. Bazadan olib keshlaydi
    $this->actingAs($this->operator)->get(route('orders.create'))
        ->assertOk()
        ->assertSee('Yuvuvchi Jamshid');

    expect(Cache::has(User::CACHE_KEY_ACTIVE_WASHERS))->toBeTrue();

    // 2. Yangi yuvuvchi qo'shilganda kesh tozalanadi va faqat shu userning region_id siga mos yuvuvchilar ko'rinadi
    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Yangi Yuvuvchi Boshqa Filial',
        'role' => UserRole::WASHER->value,
        'region_id' => $otherRegion->id,
    ])->assertRedirect(route('users.index'));

    expect(Cache::has(User::CACHE_KEY_ACTIVE_WASHERS))->toBeFalse();

    $this->actingAs($this->operator)->get(route('orders.create'))
        ->assertOk()
        ->assertSee('Yuvuvchi Jamshid')
        ->assertDontSee('Yangi Yuvuvchi Boshqa Filial');

    // Operator ham o'z filialidagi yangi yuvuvchini ko'radi
    $this->actingAs($this->operator)->post(route('users.store'), [
        'name' => 'Chilonzor Yangi Yuvuvchi',
        'role' => UserRole::WASHER->value,
        'region_id' => $this->region->id,
    ])->assertRedirect(route('users.index'));

    $this->actingAs($this->operator)->get(route('orders.create'))
        ->assertOk()
        ->assertSee('Chilonzor Yangi Yuvuvchi')
        ->assertDontSee('Yangi Yuvuvchi Boshqa Filial');

    // 3. Update va Delete da ham kesh tozalanadi
    $createdWasher = User::where('name', 'Chilonzor Yangi Yuvuvchi')->firstOrFail();
    expect(Cache::has(User::CACHE_KEY_ACTIVE_WASHERS))->toBeTrue();

    $createdWasher->update(['name' => 'Yangilangan Yuvuvchi']);
    expect(Cache::has(User::CACHE_KEY_ACTIVE_WASHERS))->toBeFalse();

    $this->actingAs($this->operator)->get(route('orders.create'))
        ->assertOk()
        ->assertSee('Yangilangan Yuvuvchi');

    expect(Cache::has(User::CACHE_KEY_ACTIVE_WASHERS))->toBeTrue();

    $createdWasher->delete();
    expect(Cache::has(User::CACHE_KEY_ACTIVE_WASHERS))->toBeFalse();
});

test('active washers cache works with serialized cache store when serializable_classes is false', function () {
    config()->set('cache.default', 'file');
    Cache::forgetDriver('file');
    User::clearWashersCache();

    $first = $this->actingAs($this->operator)->get(route('orders.create'));
    $first->assertOk()->assertSee('Yuvuvchi Jamshid');

    $second = $this->actingAs($this->operator)->get(route('orders.create'));
    $second->assertOk()->assertSee('Yuvuvchi Jamshid');

    User::clearWashersCache();
});

test('order create form renders fixed creator region and shows empty message when region has no washers', function () {
    $emptyRegion = Region::create([
        'name_uz' => 'Yuvuvchisiz Filial',
        'is_active' => true,
    ]);

    $operatorInEmptyRegion = User::create([
        'name' => 'Empty Region Operator',
        'email' => 'empty_reg_operator',
        'password' => bcrypt('password'),
        'role' => UserRole::OPERATOR,
        'region_id' => $emptyRegion->id,
        'is_active' => true,
        'locale' => 'uz',
    ]);

    // Filial select bo'lmaydi, o'z filiali chiqadi va yuvuvchi bo'lmasa xabar ko'rinadi
    $response = $this->actingAs($operatorInEmptyRegion)
        ->withSession(['locale' => 'uz'])
        ->get(route('orders.create'));

    $response->assertOk()
        ->assertSee('Yuvuvchisiz Filial')
        ->assertSee("Sizda hodimlar yo'q")
        ->assertDontSee('<select name="region_id"', false)
        ->assertDontSee('name="washer_id"', false);

    // O'z filialida yuvuvchi bor bo'lganda ham region select chiqmaydi, faqat o'z yuvuvchilari chiqadi
    $responseWithWasher = $this->actingAs($this->operator)
        ->withSession(['locale' => 'uz'])
        ->get(route('orders.create'));

    $responseWithWasher->assertOk()
        ->assertSee('Chilonzor Filial')
        ->assertSee('Yuvuvchi Jamshid')
        ->assertSee('name="washer_id"', false)
        ->assertDontSee('<select name="region_id"', false);
});

test('admin cannot see create order button and cannot access or submit order creation', function () {
    $category = Category::factory()->create();
    $car = Car::factory()->create(['plate_number' => '01C123CC']);

    // Admin sahifalarida zakas yaratish tugmasi ko'rinmaydi
    $this->actingAs($this->admin)->get(route('orders.index'))
        ->assertOk()
        ->assertDontSee(route('orders.create'), false);

    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee(route('orders.create'), false);

    $this->actingAs($this->admin)->get(route('cars.index'))
        ->assertOk()
        ->assertDontSee(route('orders.create'), false);

    $this->actingAs($this->admin)->get(route('cars.show', $car->id))
        ->assertOk()
        ->assertDontSee(route('orders.create'), false);

    // Operator sahifalarida esa ko'rinadi
    $this->actingAs($this->operator)->get(route('orders.index'))
        ->assertOk()
        ->assertSee(route('orders.create'), false);

    // Admin to'g'ridan-to'g'ri GET /orders/create va POST /orders yuborsa ham 403 oladi
    $this->actingAs($this->admin)->get(route('orders.create'))->assertForbidden();

    $this->actingAs($this->admin)->post(route('orders.store'), [
        'plate_mode' => 'manual',
        'plate_number' => '01A777AA',
        'category_id' => $category->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
    ])->assertForbidden();

    $this->assertDatabaseMissing('orders', ['plate_number' => '01A777AA']);

    // FormRequest authorize() darajasida ham faqat operator ruxsat oladi
    $adminRequest = OrderCreateRequest::create('/orders', 'POST');
    $adminRequest->setUserResolver(fn () => $this->admin);
    expect($adminRequest->authorize())->toBeFalse();

    $operatorRequest = OrderCreateRequest::create('/orders', 'POST');
    $operatorRequest->setUserResolver(fn () => $this->operator);
    expect($operatorRequest->authorize())->toBeTrue();
});

test('operator only sees and manages users in their own region and never sees or deletes admins', function () {
    $otherRegion = Region::create([
        'name_uz' => 'Mirzo Ulugbek Filiali',
        'is_active' => true,
    ]);

    $otherRegionWasher = User::create([
        'name' => 'Boshqa Filial Yuvuvchisi',
        'email' => null,
        'password' => bcrypt('password'),
        'role' => UserRole::WASHER,
        'region_id' => $otherRegion->id,
        'is_active' => true,
    ]);

    $unassignedWasher = User::create([
        'name' => 'Filialsiz Yuvuvchi',
        'email' => null,
        'password' => bcrypt('password'),
        'role' => UserRole::WASHER,
        'region_id' => null,
        'is_active' => true,
    ]);

    // Operator faqat o'z filialidagi yuvuvchilarni ko'radi (boshqa filial, operator va adminni ko'rmaydi, hatto ?region_id= yoki ?role= yuborilsa ham)
    $this->actingAs($this->operator)
        ->get(route('users.index', ['region_id' => $otherRegion->id, 'role' => UserRole::ADMIN->value]))
        ->assertOk()
        ->assertSee('Yuvuvchi Jamshid')
        ->assertDontSee('Bosh Admin')
        ->assertDontSee('Boshqa Filial Yuvuvchisi')
        ->assertDontSee('Filialsiz Yuvuvchi');

    // Boshqa filial userini edit, update va delete qila olmaydi (403)
    $this->actingAs($this->operator)->get(route('users.edit', $otherRegionWasher->id))->assertForbidden();
    $this->actingAs($this->operator)->put(route('users.update', $otherRegionWasher->id), [
        'name' => 'Hacked',
        'role' => UserRole::WASHER->value,
    ])->assertForbidden();
    $this->actingAs($this->operator)->delete(route('users.destroy', $otherRegionWasher->id))->assertForbidden();

    // Filialsiz userga ham ruxsat yo'q (403)
    $this->actingAs($this->operator)->get(route('users.edit', $unassignedWasher->id))->assertForbidden();
    $this->actingAs($this->operator)->delete(route('users.destroy', $unassignedWasher->id))->assertForbidden();

    // Operator user yaratganda boshqa region_id yuborsa ham o'zining region_id si saqlanadi
    $this->actingAs($this->operator)->post(route('users.store'), [
        'name' => 'Majburiy Filial Yuvuvchi',
        'role' => UserRole::WASHER->value,
        'region_id' => $otherRegion->id,
    ])->assertRedirect(route('users.index'));

    $created = User::where('name', 'Majburiy Filial Yuvuvchi')->firstOrFail();
    expect($created->region_id)->toBe($this->operator->region_id);

    // Operator o'z userini tahrirlaganda boshqa region_id ga o'tkaza olmaydi
    $this->actingAs($this->operator)->put(route('users.update', $created->id), [
        'name' => 'Majburiy Filial Yuvuvchi',
        'role' => UserRole::WASHER->value,
        'region_id' => $otherRegion->id,
    ])->assertRedirect(route('users.index'));

    expect($created->fresh()->region_id)->toBe($this->operator->region_id);

    // Operator zakaslar va hisobotlar sahifalariga kira oladi
    $this->actingAs($this->operator)->get(route('orders.index'))->assertOk();
    $this->actingAs($this->operator)->get(route('orders.create'))->assertOk();
    $this->actingAs($this->operator)->get(route('reports.category'))->assertOk();
});

test('user edit form displays all fields including login and deactivating user updates status and badge color', function () {
    $this->actingAs($this->admin)->get(route('users.edit', $this->washer->id))
        ->assertOk()
        ->assertSee('name="name"', false)
        ->assertSee('name="email"', false)
        ->assertSee('name="role"', false)
        ->assertSee('name="phone"', false)
        ->assertSee('name="chat_id"', false)
        ->assertSee('name="region_id"', false)
        ->assertSee('name="telegram_allowed"', false)
        ->assertSee('name="password"', false)
        ->assertSee('name="is_active"', false);

    // Yuvuvchini nofaol qilish
    $this->actingAs($this->admin)->put(route('users.update', $this->washer->id), [
        'name' => $this->washer->name,
        'email' => '',
        'role' => UserRole::WASHER->value,
        'region_id' => $this->region->id,
        'is_active' => '0',
    ])->assertRedirect(route('users.index'));

    expect($this->washer->fresh()->is_active)->toBeFalse();

    // Jadvalda nofaol user qizil status badge bilan chiqishi kerak
    $this->actingAs($this->admin)->get(route('users.index'))
        ->assertOk()
        ->assertSee('bg-danger-soft text-danger border-danger/30', false)
        ->assertSee('bg-success-soft text-success border-success/30', false);
});

test('operator sees and updates status only for orders belonging to their own region', function () {
    $category = Category::factory()->create();
    $otherRegion = Region::create([
        'name_uz' => 'Yakkasaroy Filiali',
        'is_active' => true,
    ]);

    $ownOrder = Order::create([
        'plate_number' => '01O111AA',
        'category_id' => $category->id,
        'operator_id' => $this->operator->id,
        'washer_id' => $this->washer->id,
        'region_id' => $this->region->id,
        'price' => $category->price,
        'status' => OrderStatus::NEW,
    ]);

    $otherOrder = Order::create([
        'plate_number' => '01X999BB',
        'category_id' => $category->id,
        'operator_id' => $this->admin->id,
        'washer_id' => $this->washer->id,
        'region_id' => $otherRegion->id,
        'price' => $category->price,
        'status' => OrderStatus::NEW,
    ]);

    // Operator faqat o'z filialidagi zakasni ko'radi
    $this->actingAs($this->operator)
        ->get(route('orders.index', ['region_id' => $otherRegion->id]))
        ->assertOk()
        ->assertSee('01O111AA')
        ->assertDontSee('01X999BB');

    // Admin esa barcha filiallardagi zakaslarni ko'radi, lekin o'zgartirish tugmalari ko'rinmaydi
    $this->actingAs($this->admin)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('01O111AA')
        ->assertSee('01X999BB')
        ->assertDontSee(route('orders.status', $ownOrder->id), false);

    // Admin zakas statusini o'zgartira olmaydi (403)
    $this->actingAs($this->admin)
        ->patch(route('orders.status', $ownOrder->id), [
            'status' => OrderStatus::IN_PROGRESS->value,
        ])
        ->assertForbidden();

    expect($ownOrder->fresh()->status)->toBe(OrderStatus::NEW);

    $adminStatusRequest = OrderStatusUpdateRequest::create("/orders/{$ownOrder->id}/status", 'PATCH');
    $adminStatusRequest->setUserResolver(fn () => $this->admin);
    expect($adminStatusRequest->authorize())->toBeFalse();

    $operatorStatusRequest = OrderStatusUpdateRequest::create("/orders/{$ownOrder->id}/status", 'PATCH');
    $operatorStatusRequest->setUserResolver(fn () => $this->operator);
    expect($operatorStatusRequest->authorize())->toBeTrue();

    // Operator boshqa filial zakasini statusini o'zgartira olmaydi (403)
    $this->actingAs($this->operator)
        ->patch(route('orders.status', $otherOrder->id), [
            'status' => OrderStatus::IN_PROGRESS->value,
        ])
        ->assertForbidden();

    // O'z filialidagi zakasni esa o'zgartira oladi
    $this->actingAs($this->operator)
        ->patch(route('orders.status', $ownOrder->id), [
            'status' => OrderStatus::IN_PROGRESS->value,
        ])
        ->assertRedirect();

    expect($ownOrder->fresh()->status)->toBe(OrderStatus::IN_PROGRESS);
});

test('only admins can see and toggle Telegram bot access', function () {
    $this->admin->update([
        'chat_id' => '1122334455',
        'telegram_allowed' => false,
    ]);

    $this->actingAs($this->operator)
        ->get(route('users.index'))
        ->assertOk()
        ->assertDontSee(__('users.telegram_access'));

    $this->actingAs($this->operator)
        ->patch(route('users.telegram-access', $this->admin))
        ->assertForbidden();

    Cache::forget(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS);
    expect(User::getTelegramAllowedAdminChatIds())->toBe([]);
    expect(Cache::has(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS))->toBeTrue();

    $this->actingAs($this->admin)
        ->patch(route('users.telegram-access', $this->admin))
        ->assertRedirect();

    expect($this->admin->fresh()->telegram_allowed)->toBeTrue()
        ->and(Cache::has(User::CACHE_KEY_TELEGRAM_ALLOWED_ADMINS))->toBeFalse()
        ->and(User::getTelegramAllowedAdminChatIds())->toBe(['1122334455']);
});

test('admin can set Telegram access on admin users while operator-supplied values are ignored', function () {
    $this->actingAs($this->admin)->post(route('users.store'), [
        'name' => 'Allowed Telegram Admin',
        'email' => 'allowed_telegram_admin',
        'role' => UserRole::ADMIN->value,
        'telegram_allowed' => true,
        'is_active' => true,
    ])->assertRedirect(route('users.index'));

    $createdAdmin = User::query()->where('email', 'allowed_telegram_admin')->firstOrFail();
    expect($createdAdmin->telegram_allowed)->toBeTrue();

    $this->actingAs($this->admin)->put(route('users.update', $createdAdmin), [
        'name' => $createdAdmin->name,
        'email' => $createdAdmin->email,
        'role' => UserRole::ADMIN->value,
        'telegram_allowed' => false,
        'is_active' => true,
    ])->assertRedirect(route('users.index'));

    expect($createdAdmin->fresh()->telegram_allowed)->toBeFalse();

    $this->actingAs($this->operator)->get(route('users.create'))
        ->assertOk()
        ->assertDontSee('name="telegram_allowed"', false);

    $this->actingAs($this->admin)->get(route('users.create'))
        ->assertOk()
        ->assertSee('name="telegram_allowed"', false);
});
