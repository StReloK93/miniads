<?php

namespace App\Http\Controllers;

use App\Services\Instagram\DirectBot;
use App\Services\Instagram\InstagramSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Instagram Messaging webhooki. GET — Meta ulashda tekshiradi (verify token), POST — yangi xabarlar.
 * Har bir POST imzosi (X-Hub-Signature-256, ilova siri bilan HMAC) tekshiriladi.
 * Javob Meta'ga darhol qaytariladi, xabarlar undan keyin qayta ishlanadi (defer).
 */
class InstagramWebhookController extends Controller
{
    public function verify(Request $request)
    {
        $token = (string) config('instagram.webhook_verify_token');

        // PHP so'rovdagi "hub.mode" ni "hub_mode" qilib o'qiydi
        if ($token !== '' && $request->query('hub_mode') === 'subscribe'
            && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, DirectBot $bot)
    {
        if (! $this->validSignature($request)) {
            Log::warning('Instagram webhook: imzo noto\'g\'ri', ['ip' => $request->ip()]);

            return response('Invalid signature', 403);
        }

        $payload = $request->json()->all();
        // O'chirilgan: Meta'ga "qabul qilindi" qaytadi (qayta yubormasin), bot javob bermaydi
        if (! InstagramSettings::botEnabled() || ($payload['object'] ?? null) !== 'instagram') {
            return response('EVENT_RECEIVED', 200);
        }

        defer(function () use ($payload, $bot) {
            foreach ((array) ($payload['entry'] ?? []) as $entry) {
                foreach ((array) ($entry['messaging'] ?? []) as $event) {
                    try {
                        $bot->handle((array) $event, (string) ($entry['id'] ?? ''));
                    } catch (\Throwable $e) {
                        // Bitta xabar xatosi qolganlarini to'xtatmasin (xato adminlarga ErrorAlert orqali boradi)
                        report($e);
                    }
                }
            }
        });

        return response('EVENT_RECEIVED', 200);
    }

    private function validSignature(Request $request): bool
    {
        $secret = (string) config('instagram.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256');
        if ($secret === '' || ! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256=' . hash_hmac('sha256', $request->getContent(), $secret), $signature);
    }
}
