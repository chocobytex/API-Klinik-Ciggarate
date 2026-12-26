<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ShiftResource;
use App\Models\ActivityLog;
use App\Models\Outlet;
use App\Models\OutletSetting;
use App\Models\Register;
use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'outlet_id' => 'nullable|integer|exists:outlets,id',
            'register_id' => 'nullable|integer|exists:registers,id',
            'user_id' => 'nullable|integer|exists:users,id',
            'status' => 'nullable|in:open,closed',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $user = $request->user();
        $limit = $request->integer('limit', 50);

        $query = Shift::query()
            ->with(['outlet:id,code,name', 'register:id,code,name', 'user:id,name,role'])
            ->when($request->filled('outlet_id'), fn ($q) => $q->where('outlet_id', $request->integer('outlet_id')))
            ->when($request->filled('register_id'), fn ($q) => $q->where('register_id', $request->integer('register_id')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('id');

        if (! $user->isAdmin()) {
            $outletIds = $user->outlets()->pluck('outlets.id')->all();
            $query->where(fn ($w) => $w
                ->where('user_id', $user->id)
                ->when($outletIds, fn ($sq) => $sq->orWhereIn('outlet_id', $outletIds)));
        }

        return ShiftResource::collection($query->paginate($limit)->withQueryString());
    }

    public function current(Request $request)
    {
        $shift = Shift::where('user_id', $request->user()->id)
            ->where('status', 'open')
            ->with(['outlet:id,code,name', 'register:id,code,name', 'user:id,name,role'])
            ->first();

        if (! $shift) {
            return response()->json(['data' => null]);
        }

        return new ShiftResource($shift);
    }

    public function show(Request $request, Shift $shift)
    {
        $user = $request->user();
        $allowed = $shift->user_id === $user->id
            || $user->isAdmin()
            || ($user->role === 'supervisor' && $user->canAccessOutlet($shift->outlet_id));

        abort_unless($allowed, 403, 'Anda tidak memiliki akses ke shift ini');

        return new ShiftResource($shift->load(['outlet:id,code,name', 'register:id,code,name', 'user:id,name,role']));
    }

    public function open(Request $request)
    {
        $data = $request->validate([
            'outlet_id' => 'required|integer|exists:outlets,id',
            'register_id' => 'required|integer|exists:registers,id',
            'opening_cash' => 'nullable|integer|min:0',
        ]);

        $user = $request->user();
        $outletId = (int) $data['outlet_id'];

        abort_unless($user->canAccessOutlet($outletId), 403, 'Anda tidak memiliki akses ke outlet ini');

        $outlet = Outlet::with('setting')->where('is_active', true)->findOrFail($outletId);
        $register = Register::where('id', $data['register_id'])
            ->where('outlet_id', $outlet->id)
            ->where('is_active', true)
            ->first();

        if (! $register) {
            throw ValidationException::withMessages([
                'register_id' => 'Register tidak aktif atau tidak berada di outlet tersebut.',
            ]);
        }

        $requireOpeningCash = $outlet->setting?->require_opening_cash ?? true;
        if ($requireOpeningCash && ! $request->has('opening_cash')) {
            throw ValidationException::withMessages([
                'opening_cash' => 'Modal awal (opening_cash) wajib diisi untuk outlet ini.',
            ]);
        }

        $shift = DB::transaction(function () use ($user, $outlet, $register, $data, $request) {
            $userOpenShift = Shift::lockForUpdate()
                ->where('user_id', $user->id)
                ->where('status', 'open')
                ->exists();

            if ($userOpenShift) {
                throw ValidationException::withMessages([
                    'shift' => 'Anda masih memiliki shift yang sedang berjalan.',
                ]);
            }

            $registerOpenShift = Shift::lockForUpdate()
                ->where('register_id', $register->id)
                ->where('status', 'open')
                ->exists();

            if ($registerOpenShift) {
                throw ValidationException::withMessages([
                    'register_id' => 'Register ini sedang digunakan oleh shift lain.',
                ]);
            }

            $openingCash = (int) ($data['opening_cash'] ?? 0);

            $shift = Shift::create([
                'outlet_id' => $outlet->id,
                'register_id' => $register->id,
                'user_id' => $user->id,
                'status' => 'open',
                'opened_at' => now(),
                'opening_cash' => $openingCash,
            ]);

            $register->update([
                'is_online' => true,
                'last_synced_at' => now(),
            ]);

            $user->setDefaultOutlet($outlet->id);

            ActivityLog::create([
                'outlet_id' => $outlet->id,
                'user_id' => $user->id,
                'action' => 'shift.open',
                'subject_type' => Shift::class,
                'subject_id' => $shift->id,
                'description' => "Buka shift di {$outlet->name} ({$register->name})",
                'meta' => [
                    'register_id' => $register->id,
                    'opening_cash' => $openingCash,
                ],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            return $shift;
        });

        return (new ShiftResource($shift->load(['outlet:id,code,name', 'register:id,code,name', 'user:id,name,role'])))
            ->response()
            ->setStatusCode(201);
    }

    public function close(Request $request, Shift $shift)
    {
        $data = $request->validate([
            'actual_cash' => 'required|integer|min:0',
            'closing_note' => 'nullable|string',
        ]);

        $user = $request->user();
        $allowed = $shift->user_id === $user->id
            || $user->isAdmin()
            || ($user->role === 'supervisor' && $user->canAccessOutlet($shift->outlet_id));

        abort_unless($allowed, 403, 'Anda tidak memiliki akses untuk menutup shift ini');

        DB::transaction(function () use ($shift, $user, $data, $request) {
            $locked = Shift::lockForUpdate()->with(['outlet:id,code,name', 'register:id,code,name'])->findOrFail($shift->id);

            if ($locked->status !== 'open') {
                throw ValidationException::withMessages([
                    'shift' => 'Shift sudah ditutup.',
                ]);
            }

            $expectedCash = $locked->opening_cash + $locked->total_sales_cash - $locked->total_refund_cash;
            $actualCash = (int) $data['actual_cash'];
            $cashDifference = $actualCash - $expectedCash;

            $locked->update([
                'status' => 'closed',
                'closed_at' => now(),
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash,
                'cash_difference' => $cashDifference,
                'closing_note' => $data['closing_note'] ?? null,
            ]);

            Register::whereKey($locked->register_id)->update([
                'is_online' => false,
                'last_synced_at' => now(),
            ]);

            ActivityLog::create([
                'outlet_id' => $locked->outlet_id,
                'user_id' => $user->id,
                'action' => 'shift.close',
                'subject_type' => Shift::class,
                'subject_id' => $locked->id,
                'description' => "Tutup shift di {$locked->outlet?->name} ({$locked->register?->name})",
                'meta' => [
                    'expected_cash' => $expectedCash,
                    'actual_cash' => $actualCash,
                    'cash_difference' => $cashDifference,
                ],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            $tolerance = (int) (OutletSetting::where('outlet_id', $locked->outlet_id)->value('cash_diff_tolerance') ?? 0);

            if (abs($cashDifference) > $tolerance) {
                DB::table('notifications')->insert([
                    'outlet_id' => $locked->outlet_id,
                    'user_id' => null,
                    'type' => 'shift_diff',
                    'title' => 'Selisih kas saat tutup shift',
                    'body' => "Shift #{$locked->id} di {$locked->outlet?->name} memiliki selisih kas {$cashDifference}.",
                    'data' => json_encode([
                        'shift_id' => $locked->id,
                        'expected_cash' => $expectedCash,
                        'actual_cash' => $actualCash,
                        'cash_difference' => $cashDifference,
                        'tolerance' => $tolerance,
                    ]),
                    'created_at' => now(),
                ]);
            }
        });

        return new ShiftResource($shift->refresh()->load(['outlet:id,code,name', 'register:id,code,name', 'user:id,name,role']));
    }
}
