@php
    $editing = isset($source) && $source->exists;
    $inputClass = 'mt-1.5 block w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2.5 text-sm text-white shadow-inner shadow-black/20 placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25';
@endphp

<div class="grid grid-cols-1 gap-5 md:grid-cols-2">
    <div>
        <label for="name" class="block text-xs font-medium text-slate-300">Source name</label>
        <input id="name" name="name" type="text" value="{{ old('name', $source->name ?? '') }}" required
               placeholder="Stripe Payments"
               class="{{ $inputClass }} @error('name') border-rose-400/60 @enderror">
    </div>

    <div>
        <label for="slug" class="block text-xs font-medium text-slate-300">URL slug</label>
        <input id="slug" name="slug" type="text" value="{{ old('slug', $source->slug ?? '') }}"
               placeholder="stripe"
               class="{{ $inputClass }} @error('slug') border-rose-400/60 @enderror">
        <p class="mt-1 text-[11px] text-slate-500">Used in <code class="font-mono text-slate-400">/api/webhooks/{slug}</code>. Leave blank to generate it.</p>
    </div>

    <div>
        <label for="provider" class="block text-xs font-medium text-slate-300">Provider</label>
        <input id="provider" name="provider" type="text" value="{{ old('provider', $source->provider ?? '') }}"
               placeholder="stripe, shopify, custom…"
               class="{{ $inputClass }} @error('provider') border-rose-400/60 @enderror">
    </div>

    <div>
        <label for="signature_header" class="block text-xs font-medium text-slate-300">Signature header</label>
        <input id="signature_header" name="signature_header" type="text" required
               value="{{ old('signature_header', $source->signature_header ?? 'X-Webhook-Signature') }}"
               class="{{ $inputClass }} @error('signature_header') border-rose-400/60 @enderror">
        <p class="mt-1 text-[11px] text-slate-500">The provider sends the HMAC signature in this header.</p>
    </div>

    <div class="md:col-span-2">
        <label for="secret" class="block text-xs font-medium text-slate-300">
            Signing secret
            @if ($editing)
                <span class="font-normal text-slate-500">(leave blank to keep the current secret)</span>
            @endif
        </label>
        <input id="secret" name="secret" type="password" autocomplete="new-password"
               placeholder="{{ $editing ? 'Enter a new value to rotate the secret' : 'Leave blank to generate a secure secret' }}"
               class="{{ $inputClass }} @error('secret') border-rose-400/60 @enderror">
        <p class="mt-1 text-[11px] text-slate-500">Stored encrypted. Used to verify <code class="font-mono text-slate-400">t=timestamp,v1=hmac</code> signatures.</p>
    </div>

    <div class="md:col-span-2">
        <label for="description" class="block text-xs font-medium text-slate-300">Description</label>
        <textarea id="description" name="description" rows="3"
                  placeholder="What does this source send us?"
                  class="{{ $inputClass }} @error('description') border-rose-400/60 @enderror">{{ old('description', $source->description ?? '') }}</textarea>
    </div>

    <div class="md:col-span-2">
        <label class="flex items-center gap-3 rounded-xl border border-white/5 bg-white/[0.02] px-4 py-3">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $source->is_active ?? true))
                   class="size-4 rounded border-white/15 bg-slate-950 text-indigo-500 focus:ring-indigo-500/30">
            <span>
                <span class="block text-sm font-medium text-slate-200">Accept inbound events</span>
                <span class="block text-[11px] text-slate-500">Paused sources reject requests with HTTP 403.</span>
            </span>
        </label>
    </div>
</div>

<div class="mt-6 flex items-center justify-between gap-3 border-t border-white/5 pt-5">
    <a href="{{ $editing ? route('sources.show', $source) : route('sources.index') }}" class="text-sm font-medium text-slate-400 transition hover:text-white">Cancel</a>
    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-4 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
        <x-ui.icon name="check" class="size-4" />
        {{ $editing ? 'Save changes' : 'Create source' }}
    </button>
</div>
