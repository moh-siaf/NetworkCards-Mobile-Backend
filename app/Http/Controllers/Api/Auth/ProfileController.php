<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'unique:users,phone,' . $user->id],
        ]);

        $user->fill($data)->save();

        return response()->json(['success' => true, 'message' => 'تم تحديث بيانات الحساب.', 'data' => ['user' => $this->userPayload($user->fresh())]]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['كلمة المرور الحالية غير صحيحة.']]);
        }

        DB::transaction(function () use ($user, $data): void {
            $user->forceFill(['password' => $data['password']])->save();
            $user->tokens()->where('id', '!=', $user->currentAccessToken()?->id)->delete();
        });

        return response()->json(['success' => true, 'message' => 'تم تغيير كلمة المرور بنجاح.']);
    }

    private function userPayload($user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'account_type' => $user->account_type];
    }
}
