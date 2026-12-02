<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function webhookMessage(string $text, string $language = 'uz'): array
{
    return ['message' => [
        'text' => $text,
        'chat' => ['id' => 555, 'type' => 'private'],
        'from' => ['id' => 555, 'language_code' => $language],
    ]];
}

function sentMarkup(Request $request): array
{
    $markup = $request->data()['reply_markup'] ?? [];

    return is_string($markup) ? json_decode($markup, true) : $markup;
}

beforeEach(function () {
    config([
        'services.telegram.channel_url' => 'https://t.me/navoiy_elonlaruz',
        'services.telegram.web_app_url' => 'https://elonlar.test',
    ]);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
});

/** @return \Illuminate\Support\Collection<int, Request> Telegram'ga yuborilgan sendMessage so'rovlari */
function sentMessages(): \Illuminate\Support\Collection
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (Request $request) => str_ends_with($request->url(), '/sendMessage'))->values();
}

test('/start mentions the channel, offers "post an ad" under the message and removes the old bottom keyboard', function () {
    $this->postJson('/api/telegram/webhook', webhookMessage('/start'))->assertOk();

    [$remove, $welcome] = sentMessages()->all();
    expect(sentMarkup($remove)['remove_keyboard'] ?? false)->toBeTrue()
        ->and($welcome->data()['text'])->toContain('@navoiy_elonlaruz')
        ->and(sentMarkup($welcome)['inline_keyboard'][0][0]['web_app']['url'])->toBe('https://elonlar.test/?open=create')
        ->and(sentMarkup($welcome))->not->toHaveKey('keyboard');
    // Klaviaturani yopgan xizmat xabari darhol o'chiriladi
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/deleteMessage') && (int) $request->data()['message_id'] === 1);
    expect(sentMessages())->toHaveCount(2);
});

test('the old bottom button (in any language) answers with a button that opens the create page', function () {
    $this->postJson('/api/telegram/webhook', webhookMessage('📢 Подать объявление', 'ru'))->assertOk();

    $prompt = sentMessages()->last();
    expect(sentMarkup($prompt)['inline_keyboard'][0][0]['web_app']['url'])->toBe('https://elonlar.test/?open=create');
});
