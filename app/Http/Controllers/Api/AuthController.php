<?php
namespace App\Http\Controllers\Api;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class AuthController extends ApiController
{
 public function register(RegisterRequest $request): JsonResponse
 {
  $user = User::create($request->validated());
  return $this->ok(['user' => $user, 'token' => $user->createToken('docmind')->plainTextToken], 'Account created', 201);
 }
 public function login(Request $request): JsonResponse
 {
  $data = $request->validate(['email' => ['required','email','max:190'], 'password' => ['required','string']]);
  // Same normalization as registration (RegisterRequest), so letter case
  // never locks a user out.
  $user = User::where('email', Str::lower(trim($data['email'])))->first();
  if (!$user || !Hash::check($data['password'], $user->password)) {
   throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
  }
  return $this->ok(['user' => $user, 'token' => $user->createToken('docmind')->plainTextToken], 'Welcome back');
 }
 public function me(Request $request): JsonResponse { return $this->ok($request->user()); }
 public function logout(Request $request): JsonResponse
 {
  $request->user()->currentAccessToken()->delete();
  return $this->ok(null, 'Logged out');
 }
}
