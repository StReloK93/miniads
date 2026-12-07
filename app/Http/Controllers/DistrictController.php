<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Cache;

use Illuminate\Http\Request;
use App\Models\District;
use App\Models\Product;
use App\Models\Vitrina;
class DistrictController extends Controller
{

    public function index()
    {
        $districts = Cache::remember('districts:list', now()->addMinutes(15), fn () => District::query()
            ->orderBy('name')
            ->get());

        // "Barcha shaharlar" — keshdan tashqarida: so'rovchi tilida
        return $districts->toBase()->prepend((object) [
            'id' => 0,
            'name' => __('messages.all_cities'),
        ])->values();
    }

    /**
     * Shahar tanlash oynasi: har bir shahar bo'yicha faol e'lonlar va tasdiqlangan vitrinalar soni.
     * Butun viloyatga qo'yilganlar (district_id = null) har bir shaharda ko'rinadi — "0" kalitida alohida.
     */
    public function counts()
    {
        return Cache::remember('districts:counts:v' . Product::countsVersion(), now()->addMinutes(5), function () {
            $ads = Product::query()->setEagerLoads([])->active()
                ->selectRaw('COALESCE(district_id, 0) as district, COUNT(*) as total')
                ->groupBy('district')->pluck('total', 'district');
            $vitrinas = Vitrina::approved()->setEagerLoads([])
                ->selectRaw('COALESCE(district_id, 0) as district, COUNT(*) as total')
                ->groupBy('district')->pluck('total', 'district');

            $result = [];
            foreach ($ads->keys()->merge($vitrinas->keys())->unique() as $id) {
                $result[$id] = ['ads' => (int) ($ads[$id] ?? 0), 'vitrinas' => (int) ($vitrinas[$id] ?? 0)];
            }

            // Obyekt: kalitlar ketma-ket bo'lsa ham JSON massiv bo'lib ketmasin
            return (object) $result;
        });
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:districts,name'],
            ...District::translationRules(),
        ]);

        $district = new District($validated);
        $district->fillTranslations($request->all())->save();
        Cache::forget('districts:list');

        return response()->json($district, 201);
    }

    public function update(Request $request, int $id)
    {
        $district = District::findOrFail($id);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:districts,name,'.$district->id],
            ...District::translationRules(),
        ]);

        $district->fill($validated)->fillTranslations($request->all())->save();
        Cache::forget('districts:list');

        return response()->json($district);
    }

    public function destroy(int $id)
    {
        $district = District::findOrFail($id);
        $district->delete();
        Cache::forget('districts:list');

        return response()->json(null, 204);
    }
}
