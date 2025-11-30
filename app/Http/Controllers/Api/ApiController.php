<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

/**
 * @OA\Info(
 *     version="1.0.0",
 *     title="AI Test Generator API",
 *     description="RESTful API for generating unit tests from code files using AI (Gemini)",
 *     @OA\Contact(
 *         email="support@aitestgen.com"
 *     ),
 * )
 * @OA\Server(
 *     url=L5_SWAGGER_CONST_HOST,
 *     description="API Server"
 * )
 * @OA\SecurityScheme(
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="Sanctum",
 *     securityScheme="sanctum",
 *     description="Laravel Sanctum token authentication"
 * )
 */
class ApiController extends Controller
{
    //
}
