<?php
namespace App\Http\Controllers\Api;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
class AuthController extends ApiController
{
 public function register(Request $request): JsonResponse
 {
  $data = $request->validate([
   'name' => ['required','string','max:100'],
   'email' => ['required','email','max:190','unique:users,email'],
   'password' => ['required', Password::min(8)],
  ]);
  $user = User::create($data);
  return $this->ok(['user' => $user, 'token' => $user->createToken('docmind')->plainTextToken], 'Account created', 201);
 }
 public function login(Request $request): JsonResponse
 {
  $data = $request->validate(['email' => ['required','email'], 'password' => ['required','string']]);
  $user = User::where('email', $data['email'])->first();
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
