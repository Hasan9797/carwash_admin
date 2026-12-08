<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Services\RegionService;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        protected UserService $userService,
        protected RegionService $regionService,
    ) {}

    public function index(Request $request): View
    {
        $actor = $this->currentActor();
        $filters = [
            'search' => $request->input('search'),
            'role' => $request->input('role'),
            'region_id' => $request->input('region_id'),
        ];

        if ($actor?->isOperator()) {
            $filters['role'] = UserRole::WASHER->value;
            if ($actor->region_id) {
                $filters['region_id'] = $actor->region_id;
            } else {
                $filters['force_empty'] = true;
            }
        }

        $users = $this->userService->paginate($filters, 15);
        $regions = $actor?->isOperator()
            ? ($actor->region ? collect([$actor->region]) : collect())
            : $this->regionService->listActive();
        $roles = $actor?->isOperator()
            ? [UserRole::WASHER]
            : UserRole::cases();

        return view('users.index', [
            'users' => $users,
            'regions' => $regions,
            'roles' => $roles,
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        $actor = $this->currentActor();
        $roles = $actor?->isOperator()
            ? [UserRole::WASHER]
            : UserRole::cases();
        $regions = $this->regionService->listActive();

        return view('users.create', [
            'regions' => $regions,
            'roles' => $roles,
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $actor = $this->currentActor();
        if ($actor?->isOperator()) {
            $data['role'] = UserRole::WASHER->value;
            $data['region_id'] = $actor->region_id;
        }

        $this->userService->create($data);

        return redirect()->route('users.index')->with('success', __('common.user_created'));
    }

    public function edit(int $id): View|RedirectResponse
    {
        $user = $this->userService->getById($id);
        if (! $user) {
            return redirect()->route('users.index')->with('error', __('common.user_not_found'));
        }

        $this->authorizeTargetUserAccess($user);

        $actor = $this->currentActor();
        $roles = $actor?->isOperator()
            ? [UserRole::WASHER]
            : UserRole::cases();
        $regions = $this->regionService->listActive();

        return view('users.edit', [
            'user' => $user,
            'regions' => $regions,
            'roles' => $roles,
        ]);
    }

    public function update(UserRequest $request, int $id): RedirectResponse
    {
        $user = $this->userService->getById($id);
        if (! $user) {
            return redirect()->route('users.index')->with('error', __('common.user_not_found'));
        }

        $this->authorizeTargetUserAccess($user);

        $data = $request->validated();
        $actor = $this->currentActor();
        if ($actor?->isOperator()) {
            $data['role'] = UserRole::WASHER->value;
            $data['region_id'] = $actor->region_id;
        }

        $updated = $this->userService->update($id, $data);

        if (! $updated) {
            return back()->with('error', __('common.user_cannot_update'));
        }

        return redirect()->route('users.index')->with('success', __('common.user_updated'));
    }

    public function destroy(int $id): RedirectResponse
    {
        if (Auth::id() === $id) {
            return back()->with('error', __('common.user_cannot_delete_self'));
        }

        $user = $this->userService->getById($id);
        if (! $user) {
            return redirect()->route('users.index')->with('error', __('common.user_not_found'));
        }

        $this->authorizeTargetUserAccess($user);

        try {
            $deleted = $this->userService->delete($id);

            if (! $deleted) {
                return back()->with('error', __('common.user_cannot_delete'));
            }

            return redirect()->route('users.index')->with('success', __('common.user_deleted'));
        } catch (\Throwable) {
            return back()->with('error', __('common.user_cannot_delete'));
        }
    }

    public function toggleTelegramAccess(User $user): RedirectResponse
    {
        abort_unless($user->isAdmin(), 404);

        $allowed = ! $user->telegram_allowed;
        if (! $this->userService->setTelegramAccess($user->id, $allowed)) {
            return back()->with('error', __('common.user_cannot_update'));
        }

        return back()->with('success', __('users.telegram_access_updated'));
    }

    protected function authorizeTargetUserAccess(User $targetUser): void
    {
        $actor = $this->currentActor();
        if (! $actor?->isOperator()) {
            return;
        }

        if (! $targetUser->isWasher()) {
            abort(403, "Operator faqat yuvuvchi hodimlarni ko'rishi, o'zgartirishi yoki o'chirishi mumkin.");
        }

        if (! $actor->region_id || $targetUser->region_id !== $actor->region_id) {
            abort(403, "Operator faqat o'z filialiga tegishli yuvuvchilarni ko'rishi, o'zgartirishi yoki o'chirishi mumkin.");
        }
    }

    protected function currentActor(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
