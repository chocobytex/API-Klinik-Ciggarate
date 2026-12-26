<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|in:owner,admin,supervisor,kasir',
            'outlet_ids' => 'nullable|array',
            'outlet_ids.*' => 'integer|distinct|exists:outlets,id',
            'default_outlet_id' => 'nullable|integer|exists:outlets,id',
            'pin' => 'nullable|digits:6',
            'is_active' => 'sometimes|boolean',
        ]);

        if (isset($data['pin'])) {
            $data['pin_hash'] = $data['pin'];
            unset($data['pin']);
        }

        $outletIds = collect($data['outlet_ids'] ?? [])->map(fn ($id) => (int) $id)->values()->all();
        $defaultOutletId = isset($data['default_outlet_id']) ? (int) $data['default_outlet_id'] : null;
        unset($data['outlet_ids'], $data['default_outlet_id']);

        if ($defaultOutletId !== null && ! in_array($defaultOutletId, $outletIds, true)) {
            $outletIds[] = $defaultOutletId;
        }

        if ($defaultOutletId === null && ! empty($outletIds)) {
            $defaultOutletId = $outletIds[0];
        }

        $user = DB::transaction(function () use ($data, $outletIds, $defaultOutletId) {
            $user = User::create($data);

            if (! empty($outletIds)) {
                $syncData = [];
                foreach ($outletIds as $outletId) {
                    $syncData[$outletId] = ['is_default' => $outletId === $defaultOutletId];
                }
                $user->outlets()->sync($syncData);
            }

            return $user;
        });

        return response()->json([
            'message' => 'Register berhasil',
            'data' => $user->load('outlets'),
        ], 201);
    }

    public function me(Request $request)
    {
        return response()->json($this->userPayload($request->user()));
    }

    public function selectOutlet(Request $request)
    {
        $data = $request->validate([
            'outlet_id' => 'required|integer|exists:outlets,id',
        ]);

        $user = $request->user();
        $outletId = (int) $data['outlet_id'];

        if (! $user->canAccessOutlet($outletId)) {
            return response()->json(['message' => 'Outlet tidak aktif.'], 422);
        }

        $hasOpenShiftElsewhere = Shift::where('user_id', $user->id)
            ->where('status', 'open')
            ->where('outlet_id', '!=', $outletId)
            ->exists();

        if ($hasOpenShiftElsewhere) {
            return response()->json([
                'message' => 'Tutup shift yang sedang berjalan sebelum berpindah outlet.',
            ], 422);
        }

        $user->setDefaultOutlet($outletId);

        return response()->json([
            'message' => 'Outlet berhasil dipilih',
            ...$this->userPayload($user),
        ]);
    }

    public function switchOutlet(Request $request)
    {
        return $this->selectOutlet($request);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout berhasil',
        ]);
    }

    public function login(Request $request)
    {
        return $this->attemptLogin($request, ['owner', 'admin', 'supervisor', 'kasir'], 'user');
    }

    public function loginAdmin(Request $request)
    {
        return $this->attemptLogin($request, ['owner', 'admin', 'supervisor'], 'admin');
    }

    public function loginCashier(Request $request)
    {
        return $this->attemptLogin($request, ['kasir'], 'kasir');
    }

    private function attemptLogin(Request $request, array $allowedRoles, string $tokenName)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Email atau password salah'], 401);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Akun tidak aktif'], 403);
        }

        if (! in_array($user->role, $allowedRoles, true)) {
            return response()->json(['message' => "Akun ini tidak memiliki akses $tokenName"], 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'message' => "Login {$user->role} berhasil",
            'token' => $user->createToken($user->role)->plainTextToken,
            ...$this->userPayload($user),
        ]);
    }

    private function userPayload(User $user): array
    {
        $user->load([
            'outlets' => fn ($q) => $q->where('outlets.is_active', true)->orderBy('outlets.id'),
            'outlets.registers' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
            'outlets.setting',
        ]);

        $activeOutlet = $user->outlets->first(fn ($o) => (bool) $o->pivot->is_default);

        $availableOutlets = Outlet::query()
            ->where('is_active', true)
            ->with([
                'registers' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
                'setting',
            ])
            ->orderBy('id')
            ->get();

        $activeShift = Shift::where('user_id', $user->id)
            ->where('status', 'open')
            ->with(['outlet:id,code,name', 'register:id,code,name'])
            ->first();

        return [
            'active_outlet' => $activeOutlet,
            'active_shift' => $activeShift,
            'available_outlets' => $availableOutlets,
            'data' => $user,
        ];
    }
}
