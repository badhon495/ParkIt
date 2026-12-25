<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireAccount;
use App\Models\User;
use App\Support\AdminLog;
use App\Support\Booking;
use App\Support\Contact;
use App\Support\Garage;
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
        if (Booking::active(DB::table('bookings')->where('user_id', session('user_id')))->where('booking_date', '>=', today()->toDateString())->exists()) {
            return back()->with('error', 'You have a booking coming up. Cancel it for a refund, or release it if you have not paid. Otherwise you can delete your account the day after it.');
        }

        if (! $this->deleteAccount(session('user_id'))) {
            return back()->with('error', 'Drivers have booked upcoming hours at your garages, a refund is due, or we have not sent you all your earnings yet. You can delete your account once that is settled.');
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Your account has been deleted.');
    }

    public function adminIndex(Request $request)
    {
        $users = DB::table('users')
            ->select('id', 'name', 'type', 'email', 'phone', 'suspended_at')
            ->when($request->filled('search_id'), fn ($query) => $query->where('id', $this->searchedId($request->search_id)))
            ->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('admin_users', compact('users'));
    }

    public function adminEdit($id)
    {
        $user = DB::table('users')->select('id', 'name', 'type', 'email', 'phone', 'suspended_at')->where('id', $id)->first();
        abort_if(! $user, 404);

        return view('profile_edit', ['admin_user' => $user]);
    }

    public function adminUpdate(Request $request, $id)
    {
        $user = DB::table('users')->find($id);
        abort_if(! $user, 404);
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

        AdminLog::add("Edited user {$id}, {$user->name}: ".AdminLog::changes($user, $data));

        return redirect()->route('admin.users')->with('success', 'User saved.');
    }

    /** A suspended person can only see and cancel their own bookings, and drivers cannot find their garages. Nothing is deleted, and bookings already made stay. */
    public function adminSuspend($id)
    {
        if ((int) $id === (int) session('user_id')) {
            return back()->with('error', 'You cannot suspend the account you are signed in with.');
        }
        $user = DB::table('users')->find($id);
        abort_if(! $user, 404);
        DB::table('users')->where('id', $id)->update(['suspended_at' => $user->suspended_at ? null : now()]);
        AdminLog::add(($user->suspended_at ? 'Lifted the suspension of' : 'Suspended')." user {$id}, {$user->name}");

        return redirect()->route('admin.users')->with('success', $user->suspended_at ? "{$user->name} can use the site again." : "{$user->name} is suspended.");
    }

    public function adminDelete($id)
    {
        if ((int) $id === (int) session('user_id')) {
            return back()->with('error', 'You cannot delete the account you are signed in with.');
        }
        $name = DB::table('users')->where('id', $id)->value('name');
        abort_if($name === null, 404);
        if (! $this->deleteAccount($id)) {
            return back()->with('error', 'Their garages have upcoming bookings, a refund to send, or earnings they have not been sent. Settle those first. To stop new bookings now, suspend them.');
        }
        AdminLog::add("Deleted user {$id}, {$name}");

        return redirect()->route('admin.users')->with('success', 'User deleted.');
    }

    /** False when the person's garages still have bookings or money to settle. */
    private function deleteAccount(int|string $id): bool
    {
        return DB::transaction(function () use ($id) {
            $garages = DB::table('parking_details')->where('usr_id', $id)->lockForUpdate()->pluck('garage_id'); // No booking can slip in meanwhile.
            if (Booking::owed($garages)) {
                return false;
            }
            Booking::forgetDriver($id);
            Garage::forgetOwner($id);

            return (bool) DB::table('users')->where('id', $id)->delete();
        }, 5);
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
