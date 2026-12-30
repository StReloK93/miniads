<?php

namespace App\Http\Controllers;

use App\Models\BlockedContact;
use App\Models\Product;
use App\Services\ModerationService;
use App\Support\Phone;
use Illuminate\Http\Request;

/** Admin: taqiqlangan raqam va @username'lar ro'yxati */
class AdminBlockedContactController extends Controller
{
    public function index()
    {
        return BlockedContact::with('author:id,name')->latest('id')->get()
            ->map(fn (BlockedContact $contact) => [
                ...$contact->only(['id', 'contact', 'reason']),
                'author' => $contact->author?->name,
                'created_at' => $contact->created_at?->toISOString(),
            ]);
    }

    /** Taqiqlash; archive_products — shu raqam bilan turgan e'lonlar ham arxivlanadi */
    public function store(Request $request, ModerationService $moderation)
    {
        $data = $request->validate([
            'contact' => ['required', 'string', 'max:64'],
            'reason' => ['nullable', 'string', 'max:200'],
            'archive_products' => ['nullable', 'boolean'],
        ]);

        $key = BlockedContact::keyFor($data['contact']);
        abort_unless($key, 422, "Raqam yoki @username noto'g'ri. Masalan: 93-123-45-67 yoki @username.");

        $contact = BlockedContact::updateOrCreate(['key' => $key], [
            'contact' => str_starts_with($key, '@') ? $key : Phone::format($key),
            'reason' => $data['reason'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        $archived = 0;
        if ($request->boolean('archive_products')) {
            $contact->products()->get()->each(function (Product $product) use ($moderation, &$archived): void {
                $moderation->archive($product);
                $archived++;
            });
        }

        return response()->json([
            'message' => "{$contact->contact} taqiqlandi" . ($archived ? ", {$archived} ta e'lon arxivlandi." : '.'),
        ]);
    }

    public function destroy(int $id)
    {
        $contact = BlockedContact::findOrFail($id);
        $contact->delete();

        return response()->json(['message' => "{$contact->contact} taqiqdan chiqarildi."]);
    }
}
