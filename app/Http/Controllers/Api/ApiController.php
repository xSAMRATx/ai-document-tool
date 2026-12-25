<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
abstract class ApiController extends Controller
{
 protected function ok(mixed $data, string $message = 'Success', int $status = 200): JsonResponse
 {
   return response()->json(['message'=>$message,'data'=>$data], $status);
 }
}
