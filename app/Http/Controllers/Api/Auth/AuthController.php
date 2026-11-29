<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'account_type' => 'customer',
            'status' => 'pending',
        ]);

        try {
            $this->sendCode($user->email, 'email_verification', 'تأكيد البريد الإلكتروني');
        } catch (\Throwable $exception) {
            $user->delete();
            report($exception);
            return response()->json(['success' => false, 'message' => 'تعذر إرسال رمز التحقق. تحقق من إعدادات البريد وحاول مجدداً.'], 503);
        }

        return response()->json(['success' => true, 'message' => 'تم إنشاء الحساب. أرسلنا رمز التحقق إلى بريدك الإلكتروني.'], 201);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
        ]);

        $user = User::where('email', Str::lower($data['email']))->first();
        if (!$user || $user->email_verified_at || !$this->consumeCode($data['email'], 'email_verification', $data['code'])) {
            throw ValidationException::withMessages(['code' => ['رمز التحقق غير صحيح أو منتهي الصلاحية.']]);
        }

        $user->forceFill(['email_verified_at' => now(), 'status' => 'active'])->save();
        $token = $user->createToken('networkcards-mobile')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'تم تأكيد البريد وتفعيل الحساب.',
            'data' => ['user' => $this->userPayload($user), 'token' => $token],
        ]);
    }

    public function requestPasswordReset(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', Str::lower($data['email']))->whereNotNull('email_verified_at')->first();

        // Keep the response identical whether or not the address exists.
        if ($user) {
            try {
                $this->sendCode($user->email, 'password_reset', 'إعادة تعيين كلمة المرور');
            } catch (\Throwable $exception) {
                report($exception);
                return response()->json(['success' => false, 'message' => 'تعذر إرسال الرمز حالياً. حاول لاحقاً.'], 503);
            }
        }

        return response()->json(['success' => true, 'message' => 'إذا كان البريد مسجلاً ومفعلاً فسيصلك رمز إعادة التعيين.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::where('email', Str::lower($data['email']))->whereNotNull('email_verified_at')->first();
        if (!$user || !$this->consumeCode($data['email'], 'password_reset', $data['code'])) {
            throw ValidationException::withMessages(['code' => ['رمز إعادة التعيين غير صحيح أو منتهي الصلاحية.']]);
        }

        DB::transaction(function () use ($user, $data): void {
            $user->forceFill(['password' => $data['password']])->save();
            $user->tokens()->delete();
        });

        return response()->json(['success' => true, 'message' => 'تم تغيير كلمة المرور. سجل الدخول من جديد.']);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', Str::lower($credentials['email']))->first();
        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['بيانات تسجيل الدخول غير صحيحة.']]);
        }
        if (!$user->email_verified_at) {
            return response()->json(['success' => false, 'message' => 'يرجى تأكيد البريد الإلكتروني أولاً.'], 403);
        }
        if ($user->status !== 'active') {
            return response()->json(['success' => false, 'message' => 'الحساب غير نشط.'], 403);
        }

        $token = $user->createToken('networkcards-mobile')->plainTextToken;
        return response()->json(['success' => true, 'message' => 'تم تسجيل الدخول بنجاح.', 'data' => ['user' => $this->userPayload($user), 'token' => $token]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => ['user' => $this->userPayload($request->user())]]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['success' => true, 'message' => 'تم تسجيل الخروج.']);
    }

    private function sendCode(string $email, string $purpose, string $subject): void
    {
        $code = (string) random_int(100000, 999999);
        DB::table('auth_verification_codes')->where('email', $email)->where('purpose', $purpose)->delete();
        DB::table('auth_verification_codes')->insert([
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Mail::raw("رمز التحقق الخاص بك هو: {$code}\n\nصلاحية الرمز 10 دقائق. لا تشاركه مع أي شخص.", function ($message) use ($email, $subject): void {
            $message->to($email)->subject($subject);
        });
    }

    private function consumeCode(string $email, string $purpose, string $code): bool
    {
        return DB::transaction(function () use ($email, $purpose, $code): bool {
            $record = DB::table('auth_verification_codes')
                ->where('email', Str::lower($email))
                ->where('purpose', $purpose)
                ->lockForUpdate()
                ->first();

            if (!$record || now()->greaterThan($record->expires_at) || $record->attempts >= 5) return false;
            if (!Hash::check($code, $record->code_hash)) {
                DB::table('auth_verification_codes')->where('id', $record->id)->increment('attempts');
                return false;
            }
            DB::table('auth_verification_codes')->where('id', $record->id)->delete();
            return true;
        });
    }

    private function userPayload(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'account_type' => $user->account_type];
    }
}
