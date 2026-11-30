<div>
    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight">E-Commerce API Keys</h1>
                <p class="text-xs text-slate-500 mt-1">Manage API credentials for external online storefronts, mobile apps, and marketplace integrations.</p>
            </div>
            @if(auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE'))
                <button type="button" wire:click="openCreateModal" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-rmsc-red hover:bg-red-700 shadow-xs transition" style="background:#ED1C24;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Generate API Key</span>
                </button>
            @endif
        </div>
    </x-slot>

    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold text-slate-900">E-Commerce API Keys</h2>
        </div>
        @if(session('success'))
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between">
                <span>{{ session('success') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center justify-between">
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <!-- Filter bar -->
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="w-full sm:w-80">
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search by key name or prefix..." class="w-full h-9 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-slate-900 focus:outline-hidden transition">
            </div>
            <div class="flex items-center gap-2 w-full sm:w-auto">
                <select wire:model.live="statusFilter" class="h-9 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-700 focus:bg-white focus:outline-hidden">
                    <option value="ALL">All Statuses</option>
                    <option value="ACTIVE">Active Only</option>
                    <option value="REVOKED">Revoked Only</option>
                </select>
            </div>
        </div>

        <!-- Keys Table -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/75 border-b border-slate-200/80 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                        <th class="py-3 px-4">Key Name</th>
                        <th class="py-3 px-4">Prefix</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4">Last Used</th>
                        <th class="py-3 px-4">Created By</th>
                        <th class="py-3 px-4">Created Date</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($keys as $key)
                        <tr class="hover:bg-slate-50/50 transition">
                            <td class="py-3 px-4 font-bold text-slate-900">{{ $key->key_name }}</td>
                            <td class="py-3 px-4 font-mono font-bold text-slate-700">
                                <span>{{ $key->key_prefix }}</span><span class="text-slate-400">••••••••••••••••••••••••••••••••</span>
                            </td>
                            <td class="py-3 px-4">
                                @if($key->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">Active</span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">Revoked</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-slate-600">
                                {{ $key->last_used_at ? $key->last_used_at->diffForHumans() : 'Never used' }}
                            </td>
                            <td class="py-3 px-4 text-slate-600">
                                {{ $key->creator?->name ?? 'System' }}
                            </td>
                            <td class="py-3 px-4 text-slate-500">
                                {{ $key->created_at ? $key->created_at->format('d/m/Y H:i') : '-' }}
                            </td>
                            <td class="py-3 px-4 text-right">
                                <div class="inline-flex items-center gap-1.5 justify-end">
                                    @if(auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                        <button type="button" wire:click="toggleStatus({{ $key->api_key_id }})" class="px-2.5 py-1 text-[11px] font-bold rounded-lg border transition {{ $key->is_active ? 'border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100' : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                                            {{ $key->is_active ? 'Revoke' : 'Activate' }}
                                        </button>
                                    @endif
                                    @if(auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'DELETE'))
                                        <button type="button" wire:click="deleteKey({{ $key->api_key_id }})" wire:confirm="Are you sure you want to permanently delete this API key?" class="px-2 py-1 text-[11px] font-bold rounded-lg text-rose-600 hover:bg-rose-50 transition">
                                            Delete
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400">
                                <p class="font-bold text-slate-600">No API keys found.</p>
                                <p class="text-[11px] mt-1">Generate an API key to allow external storefronts to submit orders.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if($keys->hasPages())
                <div class="p-3 border-t border-slate-100">
                    {{ $keys->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- Create API Key Modal -->
    @if($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
                <h3 class="text-base font-bold text-slate-900">Generate E-Commerce API Key</h3>
                <p class="text-xs text-slate-500 mt-1">Provide a descriptive label for the external store or platform using this key.</p>

                <div class="mt-4">
                    <label class="block text-xs font-bold text-slate-700 mb-1">Key Name / Client Description *</label>
                    <input type="text" wire:model="keyName" placeholder="e.g. WooCommerce Muscat Store, Shopify App" class="w-full h-10 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-slate-900 focus:outline-hidden transition">
                    @error('keyName') <span class="text-rose-600 text-[11px] font-bold mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('showCreateModal', false)" class="px-4 py-2 text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition">Cancel</button>
                    <button type="button" wire:click="generateKey" class="px-4 py-2 text-xs font-bold text-white bg-rmsc-red hover:bg-red-700 rounded-xl transition" style="background:#ED1C24;">Generate Key</button>
                </div>
            </div>
        </div>
    @endif

    <!-- Plain Key Display Modal (Shown Once) -->
    @if($showPlainKeyModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/70 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200" x-data="{ copied: false }">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Save Your API Key Now</h3>
                        <p class="text-xs text-slate-500">For security reasons, this key will <strong>never be shown again</strong>.</p>
                    </div>
                </div>

                <div class="mt-4 p-3 rounded-xl bg-slate-900 text-slate-100">
                    <div class="text-[10px] text-slate-400 font-bold uppercase tracking-wider mb-1">API Key for: {{ $generatedKeyName }}</div>
                    <div class="font-mono text-xs break-all select-all font-semibold text-emerald-400" id="apiKeyDisplay">
                        {{ $generatedPlainKey }}
                    </div>
                </div>

                <div class="mt-4 p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-2">
                    <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Store this key securely in your external store's environment settings. It cannot be recovered once you close this window.</span>
                </div>

                <div class="mt-6 flex justify-between items-center">
                    <button type="button" @click="navigator.clipboard.writeText('{{ $generatedPlainKey }}'); copied = true; setTimeout(() => copied = false, 2500)" class="px-4 py-2 text-xs font-bold text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-xl transition inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                        <span x-text="copied ? 'Copied to Clipboard!' : 'Copy Key'"></span>
                    </button>
                    <button type="button" wire:click="closePlainKeyModal" class="px-4 py-2 text-xs font-bold text-white bg-slate-900 hover:bg-black rounded-xl transition">Done</button>
                </div>
            </div>
        </div>
    @endif
</div>
