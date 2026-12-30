<?php

namespace App\Http\Controllers;

use App\Models\InstagramStory;
use App\Services\Instagram\CategoryGroups;
use App\Services\Instagram\InstagramClient;
use App\Services\Instagram\InstagramSettings;
use App\Services\Instagram\StoryScheduler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Admin: Instagram storylari — holati, sozlamalari va chiqqanlari. Kalitlar bu yerda ko'rinmaydi (.env) */
class AdminInstagramController extends Controller
{
    private const HISTORY = 20;

    /** Chiqarish odatda bir daqiqadan kam; shundan ko'p turgani uzilib qolgan */
    private const STUCK_MINUTES = 10;

    public function show(InstagramClient $client)
    {
        $dryRun = (bool) config('instagram.dry_run');
        $scheduler = new StoryScheduler($dryRun);

        return response()->json([
            // IG_ENABLED=false — serverda butunlay o'chirilgan, paneldan yoqilmaydi
            'available' => (bool) config('instagram.enabled'),
            'configured' => $client->configured(),
            'dry_run' => $dryRun,
            'token_expires_at' => $client->configured() ? $client->tokenExpiresAt()?->toISOString() : null,
            'settings' => InstagramSettings::all(),
            'jitter_minutes' => (int) config('instagram.stories.jitter_minutes'),
            'today' => $scheduler->countToday(),
            'next_at' => InstagramSettings::storiesEnabled() ? $scheduler->nextPossible()->toISOString() : null,
            'stories' => $this->stories(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'stories_enabled' => ['required', 'boolean'],
            'bot_enabled' => ['required', 'boolean'],
            // Instagram 24 soatda 50 ta ruxsat beradi, storylar esa quota_stop (23) da to'xtaydi
            'daily_limit' => ['required', 'integer', 'min:1', 'max:20'],
            'window_start' => ['required', 'date_format:H:i'],
            'window_end' => ['required', 'date_format:H:i', 'after:window_start'],
            'interval_minutes' => ['required', 'integer', 'min:15', 'max:720'],
        ], [
            'daily_limit.*' => 'Kuniga 1 tadan 20 tagacha story chiqarish mumkin.',
            'window_end.after' => 'Tugash vaqti boshlanishidan keyin bo\'lsin.',
            'interval_minutes.*' => "Oraliq 15 daqiqadan 720 daqiqagacha bo'lsin.",
        ]);

        $before = InstagramSettings::all();
        InstagramSettings::save([
            ...$data,
            'stories_enabled' => $request->boolean('stories_enabled'),
            'bot_enabled' => $request->boolean('bot_enabled'),
            'daily_limit' => (int) $data['daily_limit'],
            'interval_minutes' => (int) $data['interval_minutes'],
        ]);

        // Vaqtlar o'zgarsa, eski jadval bo'yicha belgilangan keyingi story ham yangilanadi
        $timing = ['window_start', 'window_end', 'interval_minutes'];
        if (array_intersect_key($before, array_flip($timing)) != array_intersect_key(InstagramSettings::all(), array_flip($timing))) {
            (new StoryScheduler((bool) config('instagram.dry_run')))->reschedule();
        }

        return response()->json(['message' => 'Saqlandi.']);
    }

    private function stories(): array
    {
        $disk = Storage::disk('public');

        return InstagramStory::with(['product' => fn ($query) => $query->withTrashed()->withoutEagerLoads()->select(['id', 'title'])])
            ->latest('id')
            ->take(self::HISTORY)
            ->get()
            ->map(function (InstagramStory $story) use ($disk) {
                $stuck = $story->status === InstagramStory::PENDING && $story->created_at->lt(now()->subMinutes(self::STUCK_MINUTES));

                return [
                    'id' => $story->id,
                    'status' => $stuck ? InstagramStory::FAILED : $story->status,
                    'error' => $stuck ? 'Chiqarish uzilib qolgan. Instagramda chiqqan-chiqmaganini tekshiring.' : $story->error,
                    'dry_run' => $story->dry_run,
                    'category' => CategoryGroups::label($story->category_key),
                    'product' => $story->product?->only(['id', 'title']),
                    // Rasm 14 kundan keyin o'chiriladi
                    'image' => $story->image_path && $disk->exists($story->image_path) ? $disk->url($story->image_path) : null,
                    'created_at' => $story->created_at->toISOString(),
                ];
            })
            ->all();
    }
}
