<?php

namespace App\Http\Middleware;

use App\Models\Operator;
use App\Tenancy\OperatorDatabase;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An operator's admin (/sites/{operator}/…): only its team (or RaffleLabs staff) get in, and the request
 * runs in its database. Runs before route-model binding (see bootstrap/app.php), so tenant models in the
 * URL are looked up in the operator's database.
 */
class EnterOperatorAdmin
{
    public function __construct(private OperatorDatabase $database) {}

    public function handle(Request $request, Closure $next, string $minimumRole = 'staff'): Response
    {
        $param = $request->route('operator');
        $operator = $param instanceof Operator ? $param : Operator::where('slug', $param)->first();
        abort_if($operator === null, 404);

        $user = $request->user();
        $role = $user?->roleAt($operator);
        $ranks = array_flip(array_reverse(Operator::ROLES)); // staff 0, admin 1, owner 2
        abort_unless($user?->isPlatformAdmin() || ($role !== null && $ranks[$role] >= $ranks[$minimumRole]), 403);
        abort_unless($operator->hasDatabase(), 409, 'This site is still being set up.');

        $request->route()->setParameter('operator', $operator);
        $this->database->enter($operator);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->database->leaveAll();
    }
}
