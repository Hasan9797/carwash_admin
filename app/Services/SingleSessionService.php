<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Bitta hisob - bitta qurilma: faqat oxirgi login qilgan qurilma tizimda qoladi.
 *
 * Qurilma sessiya ID'si bilan emas, sessiya ichidagi token bilan taniladi, chunki
 * Laravel sessiya ID'sini o'zi ham almashtiradi (masalan "Meni eslab qol" orqali kirganda).
 */
class SingleSessionService
{
    private const string CACHE_KEY_PREFIX = 'user_active_device:';

    private const string SESSION_KEY = 'device_token';

    /**
     * Joriy qurilmani yagona faol qurilma qiladi va boshqa qurilmalardagi
     * sessiya hamda "Meni eslab qol" cookie'larini yaroqsiz holga keltiradi.
     */
    public function activateCurrentDevice(User $user, Session $session, bool $remember): void
    {
        Auth::getProvider()->updateRememberToken($user, Str::random(60));
        Auth::login($user, $remember);

        $token = Str::random(40);
        $session->put(self::SESSION_KEY, $token);
        Cache::forever($this->cacheKey($user), $token);
    }

    public function isActiveDevice(User $user, Session $session): bool
    {
        $activeToken = Cache::get($this->cacheKey($user));

        if (! is_string($activeToken)) {
            return true;
        }

        // Remember cookie har loginda almashadi, demak u faqat oxirgi qurilmada yaroqli
        if (Auth::viaRemember()) {
            $session->put(self::SESSION_KEY, $activeToken);

            return true;
        }

        return hash_equals($activeToken, (string) $session->get(self::SESSION_KEY));
    }

    private function cacheKey(User $user): string
    {
        return self::CACHE_KEY_PREFIX.$user->id;
    }
}
