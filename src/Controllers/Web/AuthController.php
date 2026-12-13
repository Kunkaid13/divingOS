<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\AuthException;
use DivingOS\Core\Auth\AuthService;
use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Auth\UnverifiedEmailException;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;

final class AuthController
{
    public function showRegister(Request $request): Response
    {
        if ($request->isAuthenticated()) {
            return Response::redirect(app_url('dashboard'));
        }

        return Response::view('auth/register', ['title' => 'Create your account']);
    }

    public function register(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::view('auth/register', ['title' => 'Create your account', 'error' => 'Your session expired, please try again.']);
        }

        try {
            AuthService::register(
                (string) $request->input('email', ''),
                (string) $request->input('password', ''),
                (string) $request->input('name', ''),
            );
        } catch (AuthException $e) {
            return Response::view('auth/register', [
                'title' => 'Create your account',
                'error' => $e->getMessage(),
                'old' => $request->all(),
            ]);
        }

        return Response::view('auth/registered', ['title' => 'Check your email']);
    }

    public function showLogin(Request $request): Response
    {
        if ($request->isAuthenticated()) {
            return Response::redirect(app_url('dashboard'));
        }

        return Response::view('auth/login', [
            'title' => 'Log in',
            'redirect' => (string) $request->query('redirect', ''),
        ]);
    }

    public function login(Request $request): Response
    {
        $redirect = (string) $request->input('redirect', '');

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::view('auth/login', ['title' => 'Log in', 'error' => 'Your session expired, please try again.', 'redirect' => $redirect]);
        }

        $email = (string) $request->input('email', '');

        try {
            AuthService::login($email, (string) $request->input('password', ''));
        } catch (UnverifiedEmailException $e) {
            return Response::view('auth/login', [
                'title' => 'Log in',
                'error' => $e->getMessage(),
                'redirect' => $redirect,
                'unverified' => true,
                'unverifiedEmail' => $email,
            ]);
        } catch (AuthException $e) {
            return Response::view('auth/login', ['title' => 'Log in', 'error' => $e->getMessage(), 'redirect' => $redirect]);
        }

        return Response::redirect(app_url($redirect !== '' ? $redirect : 'dashboard'));
    }

    public function resendVerification(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            AuthService::resendVerification((string) $request->input('email', ''));
        }

        return Response::view('auth/registered', ['title' => 'Check your email']);
    }

    public function logout(Request $request): Response
    {
        AuthService::logout($request->user['id'] ?? null);

        return Response::redirect(app_url('login'));
    }

    public function showForgotPassword(Request $request): Response
    {
        return Response::view('auth/forgot-password', ['title' => 'Forgot password']);
    }

    public function forgotPassword(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            AuthService::requestPasswordReset((string) $request->input('email', ''));
        }

        return Response::view('auth/forgot-password-sent', ['title' => 'Check your email']);
    }

    public function showResetPassword(Request $request): Response
    {
        return Response::view('auth/reset-password', [
            'title' => 'Reset password',
            'token' => (string) $request->query('token', ''),
        ]);
    }

    public function resetPassword(Request $request): Response
    {
        $token = (string) $request->input('token', '');

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::view('auth/reset-password', ['title' => 'Reset password', 'token' => $token, 'error' => 'Your session expired, please try again.']);
        }

        try {
            AuthService::resetPassword($token, (string) $request->input('password', ''));
        } catch (AuthException $e) {
            return Response::view('auth/reset-password', ['title' => 'Reset password', 'token' => $token, 'error' => $e->getMessage()]);
        }

        return Response::view('auth/reset-password-done', ['title' => 'Password updated']);
    }

    public function verifyEmail(Request $request): Response
    {
        $token = (string) $request->query('token', '');

        try {
            AuthService::verifyEmailToken($token);
            $status = 'success';
            $message = 'Your email address has been verified. You can now log in.';
        } catch (AuthException $e) {
            $status = 'error';
            $message = $e->getMessage();
        }

        return Response::view('auth/verify-email', ['title' => 'Verify email', 'status' => $status, 'message' => $message]);
    }
}
