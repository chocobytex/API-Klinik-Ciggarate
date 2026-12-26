<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OutletController extends Controller
{
    public function index(Request $request)
    {
        $outlets = Outlet::query()
            ->with(['setting', 'registers'])
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")
                ->orWhere('code', 'like', "%{$s}%")))
            ->orderBy('id')
            ->get();

        return response()->json([
            'total' => $outlets->count(),
            'data' => $outlets,
        ]);
    }

    public function show(Outlet $outlet)
    {
        return response()->json([
            'data' => $outlet->load(['setting', 'registers']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', Rule::unique('outlets', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $outlet = DB::transaction(function () use ($data) {
            $outlet = Outlet::create($data);
            $outlet->setting()->create([
                'payment_methods' => [
                    'cash' => true,
                    'qris_static' => true,
                    'qris_dynamic' => false,
                    'card' => false,
                    'transfer' => true,
                ],
                'receipt_template' => [
                    'header' => $outlet->name,
                    'footer' => 'Terima kasih sudah berbelanja',
                    'show_logo' => true,
                    'paper_size' => 58,
                ],
            ]);

            return $outlet;
        });

        return response()->json([
            'data' => $outlet->load(['setting', 'registers']),
        ], 201);
    }

    public function update(Request $request, Outlet $outlet)
    {
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:10', Rule::unique('outlets', 'code')->ignore($outlet->id)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $outlet->update($data);

        return response()->json([
            'data' => $outlet->load(['setting', 'registers']),
        ]);
    }

    public function destroy(Outlet $outlet)
    {
        $outlet->delete();

        return response()->json(['message' => 'Outlet dihapus']);
    }
}
