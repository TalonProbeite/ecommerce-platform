<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Http\Auth\AuthUser;
use App\Http\Responses\ProblemResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureRole
{
    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->attributes->get(AuthUser::ATTRIBUTE);
        $allowed = array_map(static fn (string $role): ?Role => Role::tryFrom($role), $roles);

        if (! $user instanceof AuthUser || ! in_array($user->role, $allowed, true)) {
            return ProblemResponse::make(
                Response::HTTP_FORBIDDEN,
                'Forbidden',
                'Only analyst and admin can access analytics.',
            );
        }

        return $next($request);
    }
}
