<form method="POST" action="{{ route('staff.password.update') }}">
    @csrf
    <p class="small">Signed-in account: <strong>{{ auth()->user()->username }}</strong></p>
    @foreach (['current_password' => 'Current password', 'password' => 'New password', 'password_confirmation' => 'Confirm password'] as $field => $label)
    <div class="mb-3"><label class="form-label" for="{{ $field }}">{{ $label }}</label><div class="input-group input-group-sm"><input id="{{ $field }}" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" type="password" autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}" required><button class="btn btn-outline-secondary" type="button" data-staff-password-toggle="{{ $field }}" aria-controls="{{ $field }}" aria-pressed="false">Show</button></div>@error($field)<p class="small text-danger">{{ $message }}</p>@enderror</div>
    @endforeach
    <p class="small text-secondary">At least 12 characters; passphrases are welcome. Password safety verification must succeed.</p>
    <button class="btn btn-primary mb-3" type="submit">Change Password</button>
</form>
