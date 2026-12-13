@extends('layouts.admin')

@section('title', 'Patterns')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight">Site patterns</h1>
        <p class="mt-1 text-sm text-ink-muted tabular-nums">{{ trans_choice(':count pattern|:count patterns', count($rows)) }}{{ $query ? ' matching “'.$query.'”' : '' }}</p>
    </div>
    <div class="flex flex-wrap items-end gap-3">
        <form method="get" action="{{ route('admin.patterns.index') }}" role="search" class="flex items-end gap-2">
            <x-field name="q" label="Search hosts" type="search" :value="$query" class="w-56" />
        </form>
        <a href="{{ route('admin.patterns.import') }}" class="inline-flex h-10 items-center rounded-md border border-line-strong px-3.5 text-sm font-semibold hover:border-ink-muted">Import upstream</a>
        <form method="get" action="{{ route('admin.patterns.create') }}" class="flex items-end gap-2">
            <x-field name="host" label="New pattern for host" placeholder="example.com" class="w-56" />
            <button type="submit" class="inline-flex h-10 items-center rounded-md bg-accent px-4 text-sm font-semibold text-on-accent hover:bg-accent-strong">Create</button>
        </form>
    </div>
</div>

@error('host')
    <p role="alert" class="text-sm text-danger">{{ $message }}</p>
@enderror

<div class="overflow-x-auto rounded-lg border border-line bg-surface shadow-raised">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-line bg-sunken text-ink-muted">
            <tr>
                <th scope="col" class="px-5 py-2.5 font-medium">Host</th>
                <th scope="col" class="px-5 py-2.5 font-medium">Source</th>
                <th scope="col" class="px-5 py-2.5 font-medium">Directives</th>
                <th scope="col" class="px-5 py-2.5 font-medium">Modified</th>
                <th scope="col" class="px-5 py-2.5"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-line">
            @forelse ($rows as $row)
                <tr class="hover:bg-sunken/60">
                    <td class="px-5 py-2.5 font-mono text-[0.8125rem]"><a href="{{ route('admin.patterns.edit', $row['info']->host) }}" class="text-ink hover:text-accent">{{ $row['info']->host }}</a></td>
                    <td class="px-5 py-2.5 text-ink-muted">{{ $row['info']->source() }}</td>
                    <td class="px-5 py-2.5 tabular-nums text-ink-muted">{{ trans_choice(':count directive|:count directives', $row['directives']) }}</td>
                    <td class="px-5 py-2.5 tabular-nums text-ink-muted">{{ $row['info']->modified?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="px-5 py-2.5 text-right"><a href="{{ route('admin.patterns.test', $row['info']->host) }}" class="text-accent hover:underline">Test</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-5 py-10 text-center text-ink-muted">No patterns{{ $query ? ' match this search' : ' yet. Import the upstream set or create one above' }}.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
