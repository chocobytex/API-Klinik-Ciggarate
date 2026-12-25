<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CollectionController extends Controller
{
    public function index(Request $request)
    {
        $query = ProductCollection::query();

        if ($search = $request->query('search')) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        $data = $query->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['total' => $data->count(), 'data' => $data]);
    }

    public function show(int $id)
    {
        return response()->json(['data' => $this->detail(ProductCollection::findOrFail($id))]);
    }

    public function store(Request $request)
    {
        $input = $this->validated($request);

        $collection = DB::transaction(function () use ($input) {
            $input['sort_order'] = (int) ProductCollection::max('sort_order') + 1;
            $collection = ProductCollection::create($input);
            $this->saveSkus($collection, $input['skus'] ?? []);

            return $collection;
        });

        return response()->json(['data' => $this->detail($collection->refresh())], 201);
    }

    public function update(Request $request, int $id)
    {
        $collection = ProductCollection::findOrFail($id);
        $input = $this->validated($request, $collection);

        DB::transaction(function () use ($collection, $input) {
            $collection->update($input);

            // skus hanya diganti kalau dikirim
            if (array_key_exists('skus', $input)) {
                $this->saveSkus($collection, $input['skus']);
            }
        });

        return response()->json(['data' => $this->detail($collection)]);
    }

    public function active(Request $request, int $id)
    {
        $input = $request->validate(['is_active' => 'required|boolean']);
        $collection = ProductCollection::findOrFail($id);
        $collection->update($input);

        return response()->json(['data' => $collection]);
    }

    public function bulkActive(Request $request)
    {
        $input = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:collections,id',
            'is_active' => 'required|boolean',
        ]);

        $updated = ProductCollection::whereIn('id', $input['ids'])
            ->update(['is_active' => $request->boolean('is_active')]);

        return response()->json(['updated' => $updated]);
    }

    public function reorder(Request $request)
    {
        $input = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|distinct|exists:collections,id',
        ]);

        DB::transaction(function () use ($input) {
            foreach (array_values($input['ids']) as $position => $id) {
                ProductCollection::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(['message' => 'Urutan koleksi disimpan']);
    }

    public function destroy(int $id)
    {
        ProductCollection::findOrFail($id)->delete();

        return response()->json(['message' => 'Koleksi dihapus']);
    }

    private function validated(Request $request, ?ProductCollection $collection = null): array
    {
        $required = $collection ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:255', Rule::unique('collections', 'name')->ignore($collection?->id)],
            'visible_online' => 'sometimes|boolean',
            'visible_all_outlets' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
            'product_conditions' => 'nullable|array',
            'skus' => 'sometimes|array',
            'skus.*' => 'required|string|max:255|distinct',
        ]);
    }

    private function saveSkus(ProductCollection $collection, array $skus): void
    {
        DB::table('collection_product')->where('collection_id', $collection->id)->delete();

        DB::table('collection_product')->insert(array_map(
            fn ($sku) => ['collection_id' => $collection->id, 'sku' => $sku],
            array_values($skus)
        ));
    }

    private function detail(ProductCollection $collection): array
    {
        return $collection->toArray() + [
            'skus' => DB::table('collection_product')
                ->where('collection_id', $collection->id)
                ->pluck('sku'),
        ];
    }
}
