<?php

namespace App\Services;

use App\Models\ScheduledPost;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Admin posti: kanal(lar)ga va/yoki bot obunachilariga — hozir yoki belgilangan vaqtda.
 * Ikkala holatda ham yuborish bitta yo'ldan o'tadi (deliver).
 */
class PostService
{
    /** Server to'xtab turgan bo'lsa: shundan ko'p kechikkan post yuborilmaydi (ertalabki post kechasi chiqib ketmasin) */
    private const MAX_LATE_MINUTES = 60;

    /** Shuncha vaqt "yuborilmoqda" bo'lib turgan post — jarayon uzilib qolgan */
    private const STUCK_MINUTES = 10;

    public function __construct(private ChannelPostService $channels, private BroadcastService $broadcasts)
    {
    }

    /**
     * @param  array{text: string, html: string, button_text: ?string, button_url: ?string, targets: string[], audience: string}  $post
     * @param  string|null  $photoPath  tayyor JPEG; o'chirish chaqiruvchining ishi (botga alohida nusxa olinadi)
     * @return array{message: string, sent: array<string, int>}
     *
     * @throws ChannelPostException kanal postni qabul qilmadi (bunda botga ham yuborilmaydi)
     */
    public function deliver(?User $author, array $post, ?string $photoPath): array
    {
        $messages = [];
        $sent = [];

        if (in_array('channel', $post['targets'], true)) {
            try {
                $sent = $this->channels->send($post['html'], $photoPath, $post['button_text'], $post['button_url']);
            } catch (\Throwable $e) {
                throw new ChannelPostException(ErrorAlert::maskSecrets($e->getMessage()), previous: $e);
            }
            $messages[] = count($sent) > 1 ? count($sent) . ' ta kanalga yuborildi' : 'Kanalga yuborildi';
        }

        if (in_array('bot', $post['targets'], true)) {
            $broadcast = $this->broadcasts->start(
                $author,
                $post['text'],
                $post['html'],
                $photoPath ? $this->keepPhoto($photoPath) : null,
                $post['button_text'],
                $post['button_url'],
                $post['audience'],
            );
            $messages[] = $broadcast->total
                ? "bot orqali {$broadcast->total} kishiga yuborilmoqda (bir necha daqiqa)"
                : "botda bunday odam hozircha yo'q";
        }

        return ['message' => ucfirst(implode('; ', $messages)) . '.', 'sent' => $sent];
    }

    /** @param  array{text: string, html: string, button_text: ?string, button_url: ?string, targets: string[], audience: string}  $post */
    public function schedule(User $author, array $post, ?string $photoPath, Carbon $publishAt): ScheduledPost
    {
        return ScheduledPost::create([
            ...$post,
            'created_by' => $author->id,
            'photo_path' => $photoPath ? $this->keepPhoto($photoPath) : null,
            'publish_at' => $publishAt,
        ]);
    }

    /** Vaqti kelgan postlarni yuboradi */
    public function sendDue(): int
    {
        ScheduledPost::where('status', ScheduledPost::SENDING)
            ->where('updated_at', '<', now()->subMinutes(self::STUCK_MINUTES))
            ->get()
            ->each(fn (ScheduledPost $post) => $this->fail($post, 'Yuborish uzilib qoldi. Kanalga chiqqan-chiqmaganini tekshiring.'));

        $sent = 0;
        $due = ScheduledPost::where('status', ScheduledPost::WAITING)->where('publish_at', '<=', now())->orderBy('publish_at')->get();
        foreach ($due as $post) {
            // Shu orada admin bekor qilgan yoki boshqa jarayon olib ketgan bo'lishi mumkin
            if (! ScheduledPost::whereKey($post->id)->where('status', ScheduledPost::WAITING)->update(['status' => ScheduledPost::SENDING])) {
                continue;
            }
            $sent += (int) $this->sendScheduled($post);
        }

        return $sent;
    }

    private function sendScheduled(ScheduledPost $post): bool
    {
        if ($post->publish_at->lt(now()->subMinutes(self::MAX_LATE_MINUTES))) {
            $this->fail($post, "Belgilangan vaqtda server ishlamagan, post kech bo'lgani uchun yuborilmadi.");

            return false;
        }
        if ($post->photo_path && ! is_file($post->photo_path)) {
            $this->fail($post, 'Post rasmi serverda topilmadi.');

            return false;
        }

        try {
            $result = $this->deliver($post->author, $post->only(['text', 'html', 'button_text', 'button_url', 'targets', 'audience']), $post->photo_path);
        } catch (ChannelPostException $e) {
            $this->fail($post, "Telegram postni qabul qilmadi: {$e->getMessage()}");

            return false;
        } catch (\Throwable $e) {
            report($e);
            $this->fail($post, 'Yuborishda ichki xato. Kanalga chiqqan-chiqmaganini tekshiring.');

            return false;
        }
        $post->finish(ScheduledPost::SENT, $result['message']);

        return true;
    }

    private function fail(ScheduledPost $post, string $reason): void
    {
        $post->finish(ScheduledPost::FAILED, $reason);
        ErrorAlert::send("scheduled-post:{$post->id}", 'Belgilangan post yuborilmadi', [
            'Post' => Str::limit($post->text, 100),
            'Vaqti' => $post->publish_at->format('d.m.Y H:i'),
            'Sabab' => $reason,
        ]);
    }

    /** Rasm keyinroq ham kerak: vaqtinchalik papkadan alohida joyga nusxa (ishlatib bo'lingach o'chiriladi) */
    private function keepPhoto(string $photoPath): string
    {
        $kept = storage_path('app/broadcasts/' . Str::uuid() . '.jpg');
        File::ensureDirectoryExists(dirname($kept));
        if (! File::copy($photoPath, $kept)) {
            throw new RuntimeException('Rasmni saqlab bo\'lmadi.');
        }

        return $kept;
    }
}
