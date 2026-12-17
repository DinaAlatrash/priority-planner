<?php

namespace App\Services;

use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class WeekCalendar
{
    public const WEEK_STARTS_ON = Carbon::SUNDAY;

    private PriorityCalculator $calculator;

    public function __construct()
    {
        $this->calculator = new PriorityCalculator();
    }

    public function build(Collection $tasks, array $weeklyHours, Carbon $date): array
    {
        $weekStart = $date->copy()->startOfWeek(self::WEEK_STARTS_ON);
        $today = now()->startOfDay();

        $tasks = $tasks->map(fn (Task $task) => $this->withPriority($task));

        $overdue = $tasks
            ->filter(fn (Task $task) => $task->status !== 'done'
                && $task->deadline !== null
                && $task->deadline->lt($today))
            ->sort(fn (Task $a, Task $b) => $this->compare($a, $b))
            ->values();

        $noDeadline = $tasks
            ->filter(fn (Task $task) => $task->status !== 'done' && $task->deadline === null)
            ->sort(fn (Task $a, Task $b) => $this->compare($a, $b))
            ->values();

        $days = collect(range(0, 6))->map(function (int $offset) use ($tasks, $weekStart, $today, $weeklyHours) {
            $day = $weekStart->copy()->addDays($offset);

            $availableMinutes = (int) round(((float) ($weeklyHours[$day->dayOfWeek] ?? 0)) * 60);

            $dayTasks = $tasks
                ->filter(fn (Task $task) => $task->deadline !== null
                    && $task->deadline->isSameDay($day)
                    && ($task->status === 'done' || ! $day->lt($today)))
                ->sort(fn (Task $a, Task $b) => $this->compare($a, $b))
                ->values();

            $open = $dayTasks->filter(fn (Task $task) => $task->status !== 'done');
            $minutes = (int) $open->sum('estimated_minutes');

            return [
                'date' => $day->toDateString(),
                'name' => $day->format('D'),
                'number' => $day->day,
                'full' => $day->format('l j F'),
                'is_today' => $day->isSameDay($today),
                'is_past' => $day->lt($today),
                'tasks' => $dayTasks,
                'minutes' => $minutes,
                'open_count' => $open->count(),
                'available_minutes' => $availableMinutes,
                'load' => $this->load($minutes, $availableMinutes),
            ];
        });

        $busiest = $days->sortByDesc('minutes')->first();

        return [
            'days' => $days->all(),
            'overdue' => $overdue,
            'no_deadline' => $noDeadline,
            'summary' => [
                'tasks' => $days->sum('open_count'),
                'planned_minutes' => $days->sum('minutes'),
                'busiest' => ($busiest && $busiest['minutes'] > 0) ? $busiest['full'] : null,
            ],
            'week_start' => $weekStart->toDateString(),
            'week_end' => $weekStart->copy()->addDays(6)->toDateString(),
            'previous_week' => $weekStart->copy()->subWeek()->toDateString(),
            'next_week' => $weekStart->copy()->addWeek()->toDateString(),
            'is_current_week' => $weekStart->isSameDay(now()->startOfWeek(self::WEEK_STARTS_ON)),
        ];
    }

    private function withPriority(Task $task): Task
    {
        $priority = $this->calculator->calculate($task);

        $task->setAttribute('priority_score', $priority['score']);
        $task->setAttribute('priority_level', $priority['level']);
        $task->setAttribute('priority_reason', $priority['reason']);

        return $task;
    }

    private function compare(Task $a, Task $b): int
    {
        return [
            $a->status === 'done' ? 1 : 0,
            -$a->priority_score,
            $a->deadline?->timestamp ?? PHP_INT_MAX,
            $a->id,
        ] <=> [
            $b->status === 'done' ? 1 : 0,
            -$b->priority_score,
            $b->deadline?->timestamp ?? PHP_INT_MAX,
            $b->id,
        ];
    }

    private function load(int $minutes, int $availableMinutes): string
    {
        if ($availableMinutes <= 0) {
            return $minutes > 0 ? 'over' : 'rest';
        }

        if ($minutes === 0) {
            return 'free';
        }

        $ratio = $minutes / $availableMinutes;

        return match (true) {
            $ratio <= 0.5 => 'light',
            $ratio <= 0.85 => 'busy',
            $ratio <= 1 => 'almost',
            default => 'over',
        };
    }
}