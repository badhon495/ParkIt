<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireAccount;
use App\Models\User;
use App\Support\Booking;
use App\Support\Contact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $userId = session('user_id');
        $this->tidyContact($request);
        $data = $request->validate($this->rules($userId));

        if ($request->anyFilled(['current_password', 'new_password', 'new_password_confirmation'])) {
            $request->validate([
                'current_password' => 'required',
                'new_password' => 'required|string|min:8|confirmed',
            ]);
            $current = DB::table('users')->where('id', $userId)->value('password');
            if (! is_string($request->current_password) || ! Hash::check($request->current_password, $current)) {
                return back()->withErrors(['current_password' => 'Current password is incorrect.'])->withInput();
            }
            $data['password'] = Hash::make($request->new_password);
        }

        $newEmail = $data['email'] !== DB::table('users')->where('id', $userId)->value('email');
        if ($newEmail) {
            $data['email_verified_at'] = null;
        }
        DB::table('users')->where('id', $userId)->update([...$data, 'updated_at' => now()]);
        $user = DB::table('users')->find($userId);
        RequireAccount::remember($user); // Keeps this device signed in after a new password.

        if ($newEmail && User::mustConfirm($user)) {
            User::sendConfirmation($userId);

            return redirect('/verify-email')->with('success', 'Profile saved.');
        }

        return redirect('/profile/edit')->with('success', 'Profile saved.');
    }

    public function delete(Request $request)
    {
        if (session('user_type') === 'admin') {
            return back()->with('error', 'Admin accounts cannot be deleted here. Another admin can do it from the user list.');
        }
        if (DB::table('bookings')->where('user_id', session('user_id'))->whereNotNull('refund_ref')->exists()) {
            return back()->with('error', 'We owe you a refund. Call '.config('parkit.support_phone').' to get it before you delete your account.');
        }

        $deleted = DB::transaction(function () {
            $garages = DB::table('parking_details')->where('usr_id', session('user_id'))->lockForUpdate()->pluck('garage_id');

            return ! Booking::owed($garages) && DB::table('users')->where('id', session('user_id'))->delete();
        }, 5);
        if (! $deleted) {
            return back()->with('error', 'Drivers have booked upcoming hours at your garages or are owed a refund. You can delete your account once that is settled.');
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Your account has been deleted.');
    }

    public function adminIndex(Request $request)
    {
        $users = DB::table('users')
            ->select('id', 'name', 'type', 'email', 'phone')
            ->when($request->filled('search_id'), fn ($query) => $query->where('id', $this->searchedId($request->search_id)))
            ->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('admin_users', compact('users'));
    }

    public function adminEdit($id)
    {
        $user = DB::table('users')->select('id', 'name', 'type', 'email', 'phone')->where('id', $id)->first();
        abort_if(! $user, 404);

        return view('profile_edit', ['admin_user' => $user]);
    }

    public function adminUpdate(Request $request, $id)
    {
        abort_if(DB::table('users')->where('id', $id)->doesntExist(), 404);
        $this->tidyContact($request);
        // Changing your own role could leave the site without an admin.
        $roles = (int) $id === (int) session('user_id') ? 'admin' : 'user,owner,admin';
        // A driver account cannot open its garages, but other drivers could still book them.
        if ($request->type === 'user' && DB::table('parking_details')->where('usr_id', $id)->exists()) {
            throw ValidationException::withMessages(['type' => 'This person still has garages. Delete those first.']);
        }
        $data = $request->validate([...$this->rules($id), 'type' => "required|in:{$roles}"], ['type.in' => 'You cannot change your own role.']);

        if ($request->filled('new_password')) {
            $request->validate(['new_password' => 'string|min:8|confirmed']);
            $data['password'] = Hash::make($request->new_password);
        }

        DB::table('users')->where('id', $id)->update([...$data, 'updated_at' => now()]);

        if ((int) $id === (int) session('user_id')) {
            RequireAccount::remember(DB::table('users')->find($id));
        }

        return redirect()->route('admin.users')->with('success', 'User saved.');
    }

    public function adminDelete($id)
    {
        if ((int) $id === (int) session('user_id')) {
            return back()->with('error', 'You cannot delete the account you are signed in with.');
        }
        abort_if(! DB::table('users')->where('id', $id)->delete(), 404);

        return redirect()->route('admin.users')->with('success', 'User deleted.');
    }

    private function tidyContact(Request $request): void
    {
        $request->merge(['email' => Contact::email($request->email), 'phone' => Contact::phone($request->phone)]);
    }

    private function rules($userId): array
    {
        return [
            'name' => 'required|string|max:100',
            'phone' => ['required', 'string', Contact::PHONE_RULE, Rule::unique('users')->ignore($userId)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($userId)],
        ];
    }
}
