<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-serif text-2xl font-semibold text-[#1E1E1E]">Database Backups</h1>
            <p class="mt-1 text-sm text-[#6B6459]">
                Single compressed <code class="rounded bg-[#FAF6EF] px-1.5 py-0.5 text-xs">.sql.gz</code> archive of all accessible databases, uploaded to Dropbox (keeps newest {{ $keepCount }}).
            </p>
        </div>

        <button
            type="button"
            wire:click="runBackup"
            wire:loading.attr="disabled"
            wire:target="runBackup"
            class="inline-flex items-center gap-2 rounded-xl bg-[#C9A227] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#b59020] disabled:opacity-60"
        >
            <span wire:loading.remove wire:target="runBackup">Run Backup Now</span>
            <span wire:loading wire:target="runBackup">Backing up &amp; uploading…</span>
        </button>
    </div>

    @if ($statusMessage)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($error)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
            {{ $error }}
        </div>
    @endif

    {{-- Status summary cards --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-[#E7DFCF] bg-white p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-[#8C8474]">Dropbox Sync</p>
            <p class="mt-1 text-base font-semibold {{ $dropboxConfigured ? 'text-emerald-700' : 'text-amber-700' }}">
                {{ $dropboxConfigured ? 'Configured' : 'Not configured' }}
            </p>
            <p class="mt-1 text-xs text-[#6B6459]">
                Folder: <code class="rounded bg-[#FAF6EF] px-1 py-0.5">{{ $dropboxFolder }}</code>
            </p>
        </div>

        <div class="rounded-2xl border border-[#E7DFCF] bg-white p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-[#8C8474]">Daily Schedule</p>
            <p class="mt-1 text-base font-semibold {{ $scheduleEnabled ? 'text-emerald-700' : 'text-[#6B6459]' }}">
                {{ $scheduleEnabled ? 'Active (Daily at '.$scheduleTime.')' : 'Disabled in .env' }}
            </p>
            <p class="mt-1 text-xs text-[#6B6459]">
                Command: <code class="rounded bg-[#FAF6EF] px-1 py-0.5">php artisan db:backup</code>
            </p>
        </div>

        <div class="rounded-2xl border border-[#E7DFCF] bg-white p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-[#8C8474]">Retention Policy</p>
            <p class="mt-1 text-base font-semibold text-[#1E1E1E]">
                Keep {{ $keepCount }} on Dropbox
            </p>
            <p class="mt-1 text-xs text-[#6B6459]">
                Local cache: newest {{ $localKeepCount }} file(s)
            </p>
        </div>
    </div>

    {{-- Dropbox Backups --}}
    <div class="rounded-2xl border border-[#E7DFCF] bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold text-[#1E1E1E]">Dropbox Backups</h2>
                <p class="text-xs text-[#8C8474]">Older files beyond the newest {{ $keepCount }} are deleted automatically after each upload.</p>
            </div>
            @if ($dropboxConfigured)
                <button
                    type="button"
                    wire:click="refreshDropboxList"
                    wire:loading.attr="disabled"
                    wire:target="refreshDropboxList"
                    class="rounded-lg border border-[#E0D6C2] bg-[#FAF6EF] px-3 py-1.5 text-xs font-semibold text-[#1E1E1E] hover:bg-[#f2eadb]"
                >
                    <span wire:loading.remove wire:target="refreshDropboxList">{{ $dropboxLoaded ? 'Refresh Dropbox list' : 'Load Dropbox list' }}</span>
                    <span wire:loading wire:target="refreshDropboxList">Loading…</span>
                </button>
            @endif
        </div>

        @if (! $dropboxConfigured)
            <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                Set <code class="font-semibold">DROPBOX_APP_KEY</code>, <code class="font-semibold">DROPBOX_APP_SECRET</code>, <code class="font-semibold">DROPBOX_REFRESH_TOKEN</code>, and <code class="font-semibold">DB_BACKUP_ENABLED=true</code> in <code class="font-semibold">.env</code> to enable automatic Dropbox uploads.
            </div>
        @elseif ($dropboxListError)
            <div class="mt-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-900">
                {{ $dropboxListError }}
            </div>
        @elseif (! $dropboxLoaded)
            <p class="mt-3 text-sm text-[#8C8474]">Click “Load Dropbox list” to inspect files currently stored in <code class="rounded bg-[#FAF6EF] px-1">{{ $dropboxFolder }}</code>.</p>
        @elseif ($dropboxBackups === [])
            <p class="mt-3 text-sm text-[#8C8474]">No backup files found in Dropbox yet.</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-[#E7DFCF] text-xs uppercase text-[#8C8474]">
                        <tr>
                            <th class="py-2 pr-4">File</th>
                            <th class="py-2 pr-4">Size</th>
                            <th class="py-2">Uploaded</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F2ECE0]">
                        @foreach ($dropboxBackups as $file)
                            <tr>
                                <td class="py-2 pr-4 font-mono text-xs text-[#1E1E1E]">{{ $file['name'] }}</td>
                                <td class="py-2 pr-4 tabular-nums text-[#6B6459]">{{ number_format($file['size'] / 1048576, 2) }} MB</td>
                                <td class="py-2 tabular-nums text-[#6B6459]">{{ $file['server_modified'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Local Backups --}}
    <div class="rounded-2xl border border-[#E7DFCF] bg-white p-5">
        <h2 class="text-base font-semibold text-[#1E1E1E]">Local Backups</h2>
        <p class="text-xs text-[#8C8474]">Stored privately in <code class="rounded bg-[#FAF6EF] px-1">storage/app/private/backups</code> (not publicly accessible).</p>

        @if ($localBackups === [])
            <p class="mt-3 text-sm text-[#8C8474]">No local backup files yet.</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-[#E7DFCF] text-xs uppercase text-[#8C8474]">
                        <tr>
                            <th class="py-2 pr-4">File</th>
                            <th class="py-2 pr-4">Size</th>
                            <th class="py-2 pr-4">Created</th>
                            <th class="py-2 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F2ECE0]">
                        @foreach ($localBackups as $file)
                            <tr>
                                <td class="py-2 pr-4 font-mono text-xs text-[#1E1E1E]">{{ $file['filename'] }}</td>
                                <td class="py-2 pr-4 tabular-nums text-[#6B6459]">{{ number_format($file['size_bytes'] / 1048576, 2) }} MB</td>
                                <td class="py-2 pr-4 tabular-nums text-[#6B6459]">{{ \Illuminate\Support\Carbon::createFromTimestamp($file['modified_at'])->timezone('Asia/Dhaka')->format('Y-m-d h:i A') }}</td>
                                <td class="py-2 text-right space-x-2">
                                    <a
                                        href="{{ route('admin.backups.download', ['filename' => $file['filename']]) }}"
                                        class="inline-flex rounded-lg border border-[#E0D6C2] bg-[#FAF6EF] px-2.5 py-1 text-xs font-semibold text-[#1E1E1E] hover:bg-[#f2eadb]"
                                    >
                                        Download
                                    </a>
                                    <button
                                        type="button"
                                        wire:click="deleteLocalBackup(@js($file['filename']))"
                                        wire:confirm="Delete local backup {{ $file['filename'] }}?"
                                        class="inline-flex rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                                    >
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
