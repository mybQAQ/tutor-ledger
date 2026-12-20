<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

final class AuthController
{
    public function __construct(private AuthService $auth)
    {
    }

    /** POST /api/auth/register */
    public function register(Request $request): Response
    {
        $user = $this->auth->register($request->body);
        return Response::json(['user' => $user], 201);
    }

    /** POST /api/auth/login */
    public function login(Request $request): Response
    {
        $user = $this->auth->login($request->body);
        return Response::json(['user' => $user]);
    }

    /** POST /api/auth/logout */
    public function logout(Request $request): Response
    {
        $this->auth->logout();
        return Response::json(['ok' => true]);
    }

    /** POST /api/auth/password —— 修改当前用户密码 */
    public function changePassword(Request $request): Response
    {
        $this->auth->changePassword($request->body);
        return Response::json(['ok' => true]);
    }

    /** GET /api/auth/me */
    public function me(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            throw HttpException::unauthenticated();
        }
        return Response::json(['user' => $user]);
    }
}