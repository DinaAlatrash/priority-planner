<?php

namespace App\Http\Controllers;

use App\Ai\Agents\SubtaskSuggester;
use App\Models\Task;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Enums\Lab;
use Throwable;

class SubtaskSuggestionController extends Controller
{
    public function suggest(Request $request, Task $task): JsonResponse
    {
        $this->ensureOwner($request, $task);

        $prompt = "Task: {$task->title}\n";

        if (filled($task->description)) {
            $prompt .= "Description: {$task->description}\n";
        }

        $prompt .= "Estimated time: {$task->estimated_minutes} minutes";

        try {
            $response = (new SubtaskSuggester())->prompt(
                $prompt,
                provider: Lab::Gemini,
                model: config('assistant.model'),
                timeout: 30,
            );

            $raw = $response['subtasks'] ?? [];
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'The assistant is busy or unavailable right now. Please try again in a minute.',
            ], 503);
        }

        return response()->json(['suggestions' => $this->clean($raw)]);
    }

    public function store(Request $request, Task $task): JsonResponse
    {
        $this->ensureOwner($request, $task);

        $data = $request->validate([
            'subtasks' => ['required', 'array', 'min:1', 'max:10'],
            'subtasks.*.title' => ['required', 'string', 'max:255'],
            'subtasks.*.estimated_minutes' => ['nullable', 'integer', 'min:1', 'max:480'],
        ]);

        $created = DB::transaction(function () use ($task, $data) {
            return collect($data['subtasks'])
                ->map(fn (array $item) => $task->subtasks()->create([
                    'title' => trim($item['title']),
                    'estimated_minutes' => $item['estimated_minutes'] ?? null,
                ]))
                ->all();
        });

        return response()->json(['subtasks' => $created], 201);
    }

    private function clean(mixed $raw): array
    {
        if ($raw instanceof Arrayable) {
            $raw = $raw->toArray();
        }

        if (! is_array($raw)) {
            return [];
        }

        return collect($raw)
            ->filter(fn ($item) => is_array($item) && isset($item['title']))
            ->map(function (array $item) {
                $title = Str::limit(trim(strip_tags((string) $item['title'])), 255, '');
                $minutes = isset($item['minutes']) ? (int) $item['minutes'] : null;

                return [
                    'title' => $title,
                    'estimated_minutes' => $minutes === null ? null : max(5, min(480, $minutes)),
                ];
            })
            ->filter(fn (array $item) => $item['title'] !== '')
            ->take(6)
            ->values()
            ->all();
    }

    private function ensureOwner(Request $request, Task $task): void
    {
        abort_unless($task->user_id === $request->user()->id, 404);
    }
}