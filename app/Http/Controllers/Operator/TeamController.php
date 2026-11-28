<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Who can work on the site. Owners manage the team; there is always at least one owner. */
class TeamController extends Controller
{
    public function index(Request $request, Operator $operator): Response
    {
        return Inertia::render('operator/settings/team', [
            'members' => $operator->users()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role, 'you' => $u->id === $request->user()->id,
            ]),
            'canManage' => $request->user()->isPlatformAdmin() || $request->user()->roleAt($operator) === 'owner',
        ]);
    }

    public function store(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(Operator::ROLES)],
        ]);
        $email = Str::lower($data['email']);
        $user = User::where('email', $email)->first();
        if ($user && $operator->users()->whereKey($user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'They’re already on the team.']);
        }
        $isNew = $user === null;
        $user ??= User::create(['name' => $data['name'], 'email' => $email, 'password' => Str::password(32)]);
        $operator->users()->attach($user->id, ['role' => $data['role']]);
        if ($isNew) {
            Password::broker()->sendResetLink(['email' => $email]);
        }

        return back()->with('success', $isNew ? "{$data['name']} has been emailed a link to set their password." : "{$user->name} can now work on this site.");
    }

    public function update(Request $request, Operator $operator, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(Operator::ROLES)]]);
        $this->keepAnOwner($operator, $user, $data['role']);
        $operator->users()->updateExistingPivot($user->id, ['role' => $data['role']]);

        return back()->with('success', 'Role updated.');
    }

    public function destroy(Operator $operator, User $user): RedirectResponse
    {
        $this->keepAnOwner($operator, $user, null);
        $operator->users()->detach($user->id);

        return back()->with('success', 'Removed from the team.');
    }

    private function keepAnOwner(Operator $operator, User $user, ?string $newRole): void
    {
        $owners = $operator->users()->wherePivot('role', 'owner')->pluck('users.id');
        if ($newRole !== 'owner' && $owners->count() === 1 && $owners->first() === $user->id) {
            throw ValidationException::withMessages(['role' => 'A site needs at least one owner. Make someone else an owner first.']);
        }
    }
}
