<?php

use App\Models\Category;
use App\Models\InstagramConversation;
use App\Models\Product;
use App\Models\User;
use App\Services\Instagram\InstagramClient;
use App\Services\TelegramNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const IG_ACCOUNT = '17841400000000000';
const IG_USER = '9000000000000001';

beforeEach(function () {
    $this->withoutDefer();
    config([
        'instagram.user_id' => IG_ACCOUNT,
        'instagram.access_token' => 'token',
        'instagram.graph_url' => '',
        'instagram.app_secret' => 'app-secret',
        'instagram.webhook_verify_token' => 'verify-me',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        '*/messages' => fn () => Http::response(['recipient_id' => IG_USER, 'message_id' => 'bot-' . Str::random(8)]),
        '*/' . IG_USER . '?*' => Http::response(['username' => 'navoiylik']),
    ]);
    $this->notifier = $this->spy(TelegramNotifier::class);

    // Bot yuborgan xabarlar (matn + tugmalar)
    $this->sent = fn () => collect(Http::recorded())
        ->filter(fn (array $pair) => str_ends_with($pair[0]->url(), '/messages'))
        ->map(fn (array $pair) => $pair[0]->data())
        ->values();

    $this->deliver = function (array $event, ?string $secret = 'app-secret') {
        $body = json_encode(['object' => 'instagram', 'entry' => [[
            'id' => IG_ACCOUNT,
            'time' => now()->getTimestampMs(),
            'messaging' => [[
                'sender' => ['id' => IG_USER],
                'recipient' => ['id' => IG_ACCOUNT],
                'timestamp' => now()->getTimestampMs(),
                ...$event,
            ]],
        ]]]);
        $headers = ['CONTENT_TYPE' => 'application/json'];
        if ($secret) {
            $headers['HTTP_X_HUB_SIGNATURE_256'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', '/api/instagram/webhook', [], [], [], $headers, $body);
    };
    $this->text = fn (string $text, ?string $mid = null) => ($this->deliver)(['message' => ['mid' => $mid ?? Str::uuid()->toString(), 'text' => $text]]);
    $this->tap = fn (string $payload, string $title = 'Tugma') => ($this->deliver)(['message' => [
        'mid' => Str::uuid()->toString(), 'text' => $title, 'quick_reply' => ['payload' => $payload],
    ]]);
});

test('meta webhook verification needs the verify token', function () {
    $this->get('/api/instagram/webhook?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=12345')
        ->assertOk()
        ->assertSeeText('12345');

    $this->get('/api/instagram/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')
        ->assertForbidden();
});

test('requests without a valid X-Hub-Signature-256 are rejected', function () {
    ($this->deliver)(['message' => ['mid' => 'x1', 'text' => 'salom']], secret: 'wrong-secret')->assertForbidden();
    ($this->deliver)(['message' => ['mid' => 'x2', 'text' => 'salom']], secret: null)->assertForbidden();

    expect(($this->sent)())->toBeEmpty();
});

test('the first message gets the greeting with quick reply buttons', function () {
    ($this->text)('Assalomu alaykum')->assertOk();

    $message = ($this->sent)()->sole();
    expect($message['recipient'])->toBe(['id' => IG_USER])
        ->and($message['message']['text'])->toBe(config('instagram_bot.greeting'))
        ->and(collect($message['message']['quick_replies'])->pluck('payload')->all())
        ->toBe(['POST_AD', 'CAT:ish', 'CAT:ijara', 'CAT:sotuv', 'OTHER']);
    foreach ($message['message']['quick_replies'] as $button) {
        expect(mb_strlen($button['title']))->toBeLessThanOrEqual(20);
    }
});

test('a category button lists the latest ads with paging', function () {
    $owner = User::create(['name' => 'Sotuvchi', 'role' => 'user']);
    $category = Category::create(['name' => 'Kunlik ish', 'parent_id' => Category::create(['name' => 'Ish'])->id, 'is_page' => true]);
    $ads = collect(range(1, 4))->map(fn (int $i) => tap(
        Product::create(['title' => "Ishchi kerak {$i}", 'category_id' => $category->id, 'user_id' => $owner->id, 'price' => 100000 * $i]),
        fn (Product $ad) => $ad->forceFill(['published_at' => now()->subHours(10 - $i)])->save(),
    ));
    Product::create(['title' => 'Sotilgan', 'category_id' => $category->id, 'user_id' => $owner->id])->forceFill(['sold_at' => now()])->save();

    ($this->tap)('CAT:ish');
    $first = ($this->sent)()->last()['message'];
    expect($first['text'])
        ->toContain("Ish bo'limidagi oxirgi e'lonlar")
        ->toContain('1. Ishchi kerak 4')
        ->toContain('400 000')
        ->toContain('3. Ishchi kerak 2')
        ->toContain('startapp=product_' . $ads[3]->id)
        ->not->toContain('Ishchi kerak 1')
        ->not->toContain('Sotilgan')
        ->and(collect($first['quick_replies'])->pluck('payload')->all())->toBe(['CAT:ish:3', 'POST_AD', 'MENU']);

    ($this->tap)('CAT:ish:3');
    $second = ($this->sent)()->last()['message'];
    expect($second['text'])->toContain('4. Ishchi kerak 1')
        ->and(collect($second['quick_replies'])->pluck('payload')->all())->toBe(['POST_AD', 'MENU']);
});

test('post ad button sends the instructions with the mini app link', function () {
    ($this->tap)('POST_AD');

    expect(($this->sent)()->last()['message']['text'])->toContain(config('instagram_bot.link'));
});

test('free text hands the chat to the admin and the bot stays silent for 12 hours', function () {
    ($this->text)('Salom');                        // salom + menyu
    ($this->text)('Uy necha pul turadi?');         // erkin matn — admin

    expect(($this->sent)()->last()['message']['text'])->toBe(config('instagram_bot.handoff'))
        ->and(InstagramConversation::sole()->isMuted())->toBeTrue();
    $this->notifier->shouldHaveReceived('toAdminUsers')->once()
        ->withArgs(fn (string $html) => str_contains($html, 'Instagramda yangi savol')
            && str_contains($html, '@navoiylik')
            && str_contains($html, 'Uy necha pul turadi?'));

    // Jim: javob yo'q, admin esa xabarni oladi (bir marta)
    ($this->text)('Javob kutyapman');
    ($this->text)('Yana bir savol');
    expect(($this->sent)())->toHaveCount(2);
    $this->notifier->shouldHaveReceived('toAdminUsers')->twice();

    // 12 soatdan keyin bot yana javob beradi
    $this->travel(13)->hours();
    ($this->text)('Hali ham javob yo\'q');
    expect(($this->sent)())->toHaveCount(3);
});

test('other question and ad price buttons notify the admin', function () {
    ($this->tap)('OTHER');
    expect(($this->sent)()->last()['message']['text'])->toBe(config('instagram_bot.handoff'));

    ($this->deliver)(['postback' => ['mid' => 'ice-1', 'title' => 'Reklama narxi', 'payload' => 'ADS_PRICE']]);
    expect(($this->sent)()->last()['message']['text'])->toBe(config('instagram_bot.ads_price'));

    $this->notifier->shouldHaveReceived('toAdminUsers')->twice();
});

test('duplicate deliveries are answered once and stale messages are ignored', function () {
    ($this->text)('Salom', 'same-mid');
    ($this->text)('Salom', 'same-mid');
    expect(($this->sent)())->toHaveCount(1);

    ($this->deliver)([
        'timestamp' => now()->subHours(25)->getTimestampMs(),
        'message' => ['mid' => 'old', 'text' => 'Kecha yozgandim'],
    ]);
    expect(($this->sent)())->toHaveCount(1);
});

test('the bot never writes first and a manual admin reply mutes it', function () {
    // Echo: admin Instagram ilovasidan o'zi yozdi (bot yubormagan xabar)
    ($this->deliver)([
        'sender' => ['id' => IG_ACCOUNT],
        'recipient' => ['id' => IG_USER],
        'message' => ['mid' => 'admin-1', 'text' => 'Salom, yordam beraman', 'is_echo' => true],
    ]);

    expect(($this->sent)())->toBeEmpty()
        ->and(InstagramConversation::where('igsid', IG_USER)->sole()->isMuted())->toBeTrue();

    // Botning o'z xabari echo bo'lib qaytsa — jim qilmaydi
    $this->travel(13)->hours();
    ($this->text)('Salom');
    $botMid = collect(Http::recorded())->last()[1]->json('message_id');
    ($this->deliver)([
        'sender' => ['id' => IG_ACCOUNT],
        'recipient' => ['id' => IG_USER],
        'message' => ['mid' => $botMid, 'text' => 'echo', 'is_echo' => true],
    ]);
    expect(InstagramConversation::where('igsid', IG_USER)->sole()->isMuted())->toBeFalse();
});

test('quick replies are trimmed to meta limits', function () {
    $buttons = collect(range(1, 15))->map(fn (int $i) => ['title' => "Juda uzun tugma matni {$i}", 'payload' => "P{$i}"])->all();

    $replies = InstagramClient::quickReplies($buttons);

    expect($replies)->toHaveCount(13);
    foreach ($replies as $reply) {
        expect(mb_strlen($reply['title']))->toBeLessThanOrEqual(20)
            ->and($reply['content_type'])->toBe('text');
    }
});

test('setup command subscribes the webhook and installs ice breakers', function () {
    Http::fake([
        '*/' . IG_ACCOUNT . '/subscribed_apps*' => Http::response(['success' => true]),
        '*/' . IG_ACCOUNT . '/messenger_profile' => Http::response(['result' => 'success']),
    ]);

    $this->artisan('instagram:setup-profile')->assertSuccessful();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'subscribed_fields=messages,messaging_postbacks'));
    Http::assertSent(function (Request $request) {
        if (! str_ends_with($request->url(), '/' . IG_ACCOUNT . '/messenger_profile')) {
            return false;
        }
        $actions = $request['ice_breakers'][0]['call_to_actions'];

        return $request['platform'] === 'instagram'
            && collect($actions)->pluck('payload')->all() === ['POST_AD', 'CAT:ish', 'CAT:ijara', 'ADS_PRICE'];
    });
});

test('IG_ENABLED=false turns off the bot and the stories', function () {
    config(['instagram.enabled' => false]);

    ($this->text)('Salom')->assertOk();
    expect(($this->sent)())->toBeEmpty();

    $this->artisan('instagram:story --now')->expectsOutputToContain("o'chirilgan")->assertSuccessful();
    $this->artisan('instagram:refresh-token')->expectsOutputToContain("o'chirilgan")->assertSuccessful();
});
