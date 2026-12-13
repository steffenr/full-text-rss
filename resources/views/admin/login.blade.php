@extends('layouts.admin')

@section('title', 'Log in')

@section('content')
<section aria-labelledby="login-heading" class="mx-auto w-full max-w-sm pt-6 sm:pt-12">
    <h1 id="login-heading" class="text-2xl font-semibold tracking-tight">Log in</h1>
    <p class="mt-2 text-sm text-ink-muted">Patterns, caches and diagnostics for this server.</p>

    @unless ($configured)
        <p role="alert" class="mt-6 rounded-md border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger">
            Admin access is not configured. Set <code class="font-mono">FTR_ADMIN_PASSWORD_HASH</code> in the environment.
        </p>
    @endunless

    <form method="post" action="{{ route('admin.login.attempt') }}" class="mt-8 grid gap-5">
        @csrf
        <x-field name="username" label="Username" autocomplete="username" required :value="old('username', config('admin.username'))" />
        <x-field name="password" label="Password" type="password" autocomplete="current-password" required />
        @error('username')
            <p role="alert" class="-mt-2 text-sm text-danger">{{ $message }}</p>
        @enderror
        <button type="submit" class="inline-flex h-10 items-center justify-center rounded-md bg-accent px-4.5 text-sm font-semibold text-on-accent shadow-raised transition-colors duration-150 hover:bg-accent-strong">
            Log in
        </button>
    </form>
</section>
@endsection
