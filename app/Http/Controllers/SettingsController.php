<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingsController extends Controller
{
    public function show(Request $request)
    {
        return view('settings', [
            'weeklyHours' => array_values($request->user()->weeklyHours()),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'hours' => ['required', 'array', 'size:7'],
            'hours.*' => ['required', 'numeric', 'min:0', 'max:24'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user, $data) {
            foreach (array_values($data['hours']) as $weekday => $hours) {
                $user->availabilities()->updateOrCreate(
                    ['weekday' => $weekday],
                    ['hours' => round((float) $hours, 1)]
                );
            }
        });

        return response()->json([
            'hours' => array_values($user->weeklyHours()),
        ]);
    }
}