<?php

namespace App\Http\Controllers;

use App\Models\Broadcast;
use App\Models\ScheduledPost;
use App\Services\BroadcastService;
use App\Services\ChannelLivePostService;
use App\Services\ChannelPostException;
use App\Services\ChannelPostService;
use App\Services\PostService;
use App\Services\TelegramProductService;
use App\Services\UserSegments;
use App\Support\TelegramMarkdown;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin: kanal va bot obunachilariga post (hozir yoki belgilangan vaqtda), kanaldagi "jonli" post */
class AdminPostController extends Controller
{
    /** Shundan uzoqqa rejalashtirilmaydi */
    private const MAX_DAYS_AHEAD = 60;

    /** Post formasi uchun standart qiymatlar */
    public function defaults()
    {
        return response()->json([
            'channels' => TelegramProductService::channels(),
            'button_text' => "E'lon joylash",
            'button_url' => rtrim(config('services.telegram.mini_app_url'), '/') . '?startapp=create',
            // Bot obunachilaridan kimga: bot yoza oladigan, bloklanmagan odamlar soni bilan
            'audiences' => collect(UserSegments::audiences())->map(fn (array $audience, string $key) => [
                'value' => $key,
                'label' => $audience[0],
                'count' => BroadcastService::audience($key)->count(),
            ])->values(),
        ]);
    }

    /**
     * Matn Telegram uslubidagi belgilar bilan (**qalin**, __qiya__, ||spoiler||, [havola](url), "> " iqtibos) —
     * TelegramMarkdown uni Telegram HTML'ga aylantiradi. test=1 — faqat adminning o'ziga sinov uchun.
     * publish_at berilsa — post shu vaqtda chiqadi (Toshkent vaqti).
     */
    public function store(Request $request, ChannelPostService $photos, BroadcastService $broadcasts, PostService $posts)
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:8000'],
            // Sinovda (faqat o'ziga) qayerga tanlash shart emas
            'targets' => [Rule::requiredIf(fn () => ! $request->boolean('test')), 'array'],
            'targets.*' => [Rule::in(['channel', 'bot'])],
            'audience' => ['nullable', Rule::in(array_keys(UserSegments::audiences()))],
            'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now', 'before:' . now()->addDays(self::MAX_DAYS_AHEAD)->toDateTimeString()],
            'test' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:20480'],
            'button_text' => ['nullable', 'required_with:button_url', 'string', 'max:64'],
            'button_url' => ['nullable', 'required_with:button_text', 'string', 'max:512', 'regex:/^(https?:\/\/|tg:\/\/)\S+$/i'],
        ], [
            'button_url.regex' => "Havola https://, http:// yoki tg:// bilan boshlanishi kerak.",
            'targets.required' => "Qayerga yuborishni tanlang: kanal yoki bot obunachilari.",
            'publish_at.date_format' => 'Kun va soatni tanlang.',
            'publish_at.after' => "Bu vaqt o'tib ketgan. Kelajakdagi vaqtni tanlang.",
            'publish_at.before' => self::MAX_DAYS_AHEAD . ' kundan uzoqqa belgilab bo\'lmaydi.',
        ]);

        $html = TelegramMarkdown::toHtml($validated['text']);
        // Telegram cheklovi ko'rinadigan matnga: rasm izohi 1024, oddiy xabar 4096 belgi
        $limit = $request->hasFile('photo') ? 1024 : 4096;
        if (TelegramMarkdown::visibleLength($html) > $limit) {
            return response()->json([
                'message' => "Matn juda uzun: Telegram {$limit} belgidan ko'pini qabul qilmaydi.",
                'errors' => ['text' => ["Matn {$limit} belgidan oshmasin."]],
            ], 422);
        }

        $post = [
            'text' => $validated['text'],
            'html' => $html,
            'button_text' => $validated['button_text'] ?? null,
            'button_url' => $validated['button_url'] ?? null,
            'targets' => $validated['targets'] ?? [],
            'audience' => $validated['audience'] ?? UserSegments::EVERYONE,
        ];
        $photoPath = $request->hasFile('photo') ? $photos->preparePhoto($request->file('photo')) : null;

        try {
            if ($request->boolean('test')) {
                $ok = $broadcasts->sendTest($request->user(), $html, $photoPath, $post['button_text'], $post['button_url']);

                return $ok
                    ? response()->json(['message' => "Sinov posti sizga botda yuborildi — Telegram'da tekshiring."])
                    : response()->json(['message' => "Sizga yuborib bo'lmadi: botni ishga tushirganingizni (/start) tekshiring yoki matndagi formatlashni ko'ring."], 422);
            }

            if (filled($validated['publish_at'] ?? null)) {
                $publishAt = Carbon::createFromFormat('Y-m-d\TH:i', $validated['publish_at'])->startOfMinute();
                $posts->schedule($request->user(), $post, $photoPath, $publishAt);

                return response()->json(['message' => "Post {$publishAt->format('d.m.Y H:i')} da yuboriladi."]);
            }

            return response()->json($posts->deliver($request->user(), $post, $photoPath));
        } catch (ChannelPostException $e) {
            return response()->json(['message' => "Telegram postni qabul qilmadi: {$e->getMessage()}"], 422);
        } finally {
            if ($photoPath) {
                File::delete($photoPath);
            }
        }
    }

    /** Oldindan ko'rish: yuborishda ishlatiladigan o'sha HTML (ko'rinish va natija bir xil bo'lsin) */
    public function preview(Request $request)
    {
        $text = (string) $request->validate(['text' => ['nullable', 'string', 'max:8000']])['text'];
        $html = TelegramMarkdown::toHtml($text);

        return response()->json(['html' => $html, 'length' => TelegramMarkdown::visibleLength($html)]);
    }

    /** Rejalashtirilgan postlar: kutayotganlari va oxirgi haftada chiqqan/chiqmaganlari */
    public function scheduled()
    {
        $waiting = ScheduledPost::whereIn('status', [ScheduledPost::WAITING, ScheduledPost::SENDING])->orderBy('publish_at')->get();
        $done = ScheduledPost::whereIn('status', [ScheduledPost::SENT, ScheduledPost::FAILED])
            ->where('publish_at', '>=', now()->subWeek())
            ->latest('publish_at')
            ->take(5)
            ->get();

        return $waiting->concat($done)->map(fn (ScheduledPost $post) => [
            ...$post->only(['id', 'text', 'button_text', 'button_url', 'targets', 'audience', 'status', 'result']),
            'has_photo' => $post->photo_path !== null,
            'publish_at' => $post->publish_at->toISOString(),
        ])->values();
    }

    /** Bekor qilish (yoki chiqmagan postni ro'yxatdan olish). Yuborish boshlangan bo'lsa — kech */
    public function cancel(int $id)
    {
        $post = ScheduledPost::findOrFail($id);
        $deleted = ScheduledPost::whereKey($id)->whereIn('status', [ScheduledPost::WAITING, ScheduledPost::FAILED])->delete();
        abort_unless($deleted, 422, "Bu post yuborilib bo'lgan.");
        if ($post->photo_path) {
            File::delete($post->photo_path);
        }

        return response()->json(['message' => 'Post bekor qilindi.']);
    }

    /** Bot obunachilariga yuborilgan oxirgi postlar va ularning hisobi */
    public function broadcasts()
    {
        $audiences = UserSegments::audiences();

        return Broadcast::with('author:id,name')->latest('id')->take(10)->get()
            ->map(fn (Broadcast $broadcast) => [
                'id' => $broadcast->id,
                'text' => Str::limit($broadcast->text, 140),
                // Hammaga yuborilgan bo'lsa aytib o'tirilmaydi
                'audience' => $broadcast->audience === UserSegments::EVERYONE ? null : ($audiences[$broadcast->audience][0] ?? null),
                'total' => $broadcast->total,
                'sent' => $broadcast->sent,
                'failed' => $broadcast->failed,
                'author' => $broadcast->author?->name,
                'created_at' => $broadcast->created_at?->toISOString(),
                'finished_at' => $broadcast->finished_at?->toISOString(),
            ]);
    }

    /** Kanaldagi qadalgan "jonli" post: holati va oldindan ko'rish */
    public function live(ChannelLivePostService $service)
    {
        $content = $service->content();

        return response()->json([
            'enabled' => ChannelLivePostService::enabled(),
            'posted' => ChannelLivePostService::isPosted(),
            'channels' => TelegramProductService::channels(),
            'preview' => $content['body'],
            'buttons' => array_map(fn (array $button) => $button[0], $content['buttons']),
        ]);
    }

    /** Yoqish: post darhol yoziladi/yangilanadi va qadaladi. O'chirish: post kanaldan olib tashlanadi */
    public function updateLive(Request $request, ChannelLivePostService $service)
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);

        if (empty(TelegramProductService::channels())) {
            return response()->json(['message' => "Kanal sozlanmagan: .env faylida TELEGRAM_CHANNELS bo'sh."], 422);
        }

        ChannelLivePostService::setEnabled($validated['enabled']);

        if (! $validated['enabled']) {
            $service->remove();

            return response()->json(['message' => "Jonli post o'chirildi va kanaldan olib tashlandi."]);
        }

        $results = $service->sync(force: true);
        if (in_array('failed', $results, true)) {
            return response()->json([
                'message' => "Kanalga yozib bo'lmadi. Bot kanalda admin ekanini (xabar yozish, tahrirlash va qadash huquqi) tekshiring.",
            ], 422);
        }

        return response()->json(['message' => "Jonli post kanalda turibdi va har 15 daqiqada yangilanadi."]);
    }
}
