<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Models\Car;
use Illuminate\Http\Request;

trait NormalizesPlateSearch
{
    /**
     * Normalizes the `search` plate in the request itself, so the input value
     * and pagination links show the same value that was searched.
     */
    protected function normalizePlateSearch(Request $request): ?string
    {
        $search = $request->input('search');
        $search = is_string($search) ? Car::normalizePlateNumber($search) : '';
        $search = $search !== '' ? $search : null;

        if ($request->has('search')) {
            $request->merge(['search' => $search]);
        }

        return $search;
    }
}
