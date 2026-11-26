<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffRegistrationController extends Controller
{
    /**
     * Show the admin-only staff account registration form.
     */
    public function create(): View
    {
        return view('pages::auth.register');
    }

    /**
     * Create a new staff account without signing the admin out.
     */
    public function store(Request $request, CreateNewUser $creator): RedirectResponse
    {
        $user = $creator->create($request->all());

        event(new Registered($user));

        return redirect()
            ->route('register')
            ->with('status', __('Staff account for :name created successfully.', ['name' => $user->name]));
    }
}
