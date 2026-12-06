<?php

namespace App\Http\Controllers;

use App\Services\WeekCalendar;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CalendarController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        $date = now();

        $validator = Validator::make($request->query(), [
            'week' => ['required', 'date_format:Y-m-d'],
        ]);

        if (! $validator->fails()) {
            $date = Carbon::createFromFormat('Y-m-d', $request->query('week'))->startOfDay();
        }

        $tasks = $user->tasks()
            ->get(['id', 'title', 'estimated_minutes', 'importance', 'status', 'deadline']);

        $week = (new WeekCalendar())->build($tasks, (float) $user->available_hours, $date);

        return view('calendar', [
            'week' => $week,
            'baseUrl' => route('calendar.show'),
        ]);
    }
}