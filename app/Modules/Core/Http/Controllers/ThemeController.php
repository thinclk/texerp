<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\Account\UpdatePreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ThemeController extends Controller
{
    public function update(Request $request, UpdatePreferences $action): JsonResponse
    {
        $action->execute($request->user(), theme: (string) $request->input('theme'));

        return response()->json(['theme' => $request->user()->preferred_theme->value]);
    }
}
