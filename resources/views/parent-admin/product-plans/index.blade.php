@extends('parent-admin.layouts.app')

@section('title', 'Product plans')
@section('heading', 'Manage product plans')

@section('content')
@php
    $workspacePlans = $plans->getCollection()->mapWithKeys(function ($plan) use ($levels) {
        $primaryRoute = $plan->providerRoutes->firstWhere('priority', 1);
        $knownRoutes = $plan->providerRoutes->map(fn ($route) => [
            'connection_id' => (string) $route->parent_provider_connection_id,
            'connection_name' => $route->parentProviderConnection?->name ?: 'Unavailable connection',
            'provider_plan_id' => $route->provider_plan_id,
            'current' => (int) $route->priority === 1,
            'last_used_at' => optional($route->updated_at)->toIso8601String(),
        ])->values();
        $history = $plan->routeSwitches->map(fn ($event) => [
            'from' => $event->fromConnection?->name ?: 'Initial route',
            'to' => $event->toConnection?->name ?: 'Unavailable connection',
            'provider_plan_id' => $event->provider_plan_id,
            'admin' => $event->parentAdmin?->name ?: 'System',
            'created_at' => optional($event->created_at)->toIso8601String(),
            'created_at_label' => optional($event->created_at)->format('d M Y, H:i'),
        ])->values();

        return [(string) $plan->id => [
            'id' => $plan->id,
            'product_plan_name' => $plan->product_plan_name,
            'category_name' => $plan->product_plan_category?->product_plan_category_name ?: '—',
            'product_plan_category_id' => $plan->product_plan_category_id,
            'api_id' => $plan->api_id,
            'cost_price' => $plan->cost_price,
            'admin_cost_price' => $plan->admin_cost_price,
            'data_size_in_mb' => $plan->data_size_in_mb,
            'validity_in_days' => $plan->validity_in_days,
            'profit_category' => $plan->profit_category ?: 'flat',
            'visibility' => (bool) $plan->visibility,
            'affiliate_visibility' => (bool) $plan->affiliate_visibility,
            'public_visibility' => (bool) $plan->public_visibility,
            'commission_feature' => (int) $plan->commission_feature,
            'upline_commission_option' => $plan->upline_commission_option ?: 'flat',
            'upline_flat_commission' => $plan->upline_flat_commission ?: 0,
            'upline_percentage_commission' => $plan->upline_percentage_commission ?: 0,
            'upline_commission_cap' => $plan->upline_commission_cap ?: 1000,
            'route' => ['parent_provider_connection_id' => $primaryRoute?->parent_provider_connection_id, 'provider_plan_id' => $primaryRoute?->provider_plan_id],
            'known_routes' => $knownRoutes,
            'connection_history' => $history,
            'prices' => $levels->map(fn($level) => ['parent_reseller_level_id' => $level->id, 'name' => $level->name, 'selling_price' => $plan->parentPrices->firstWhere('parent_reseller_level_id', $level->id)?->selling_price, 'max_profit' => $plan->parentPrices->firstWhere('parent_reseller_level_id', $level->id)?->max_profit])->values(),
            'configuration_url' => route('parent-admin.product-plans.configuration.update', $plan),
            'edit_url' => route('parent-admin.product-plans.edit', $plan),
        ]];
    });
@endphp
<div class="space-y-5" x-data="productPlanWorkspace" @keydown.escape.window="closeOverlays()">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900"><span>Only plans owned by <strong>{{ auth('parent_admin')->user()->parentBusiness->name }}</strong> appear here. Global categories are shared; provider routing and reseller prices belong to this parent.</span><button type="button" @click="syncAllAffiliates()" :disabled="syncingAll" class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white disabled:opacity-50" x-text="syncingAll ? 'Syncing affiliates…' : 'Sync all affiliates'"></button></div>
    @if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><p class="font-semibold">Please correct the following:</p><ul class="mt-2 list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div x-show="notice" x-cloak class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800" x-text="notice"></div>
    <div x-show="error" x-cloak class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" x-text="error"></div>

    <section class="rounded-2xl border-2 border-emerald-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div><p class="text-xs font-bold uppercase tracking-wider text-emerald-700">Provider API ID update</p><h2 class="mt-1 text-lg font-semibold">Add or update provider plans</h2><p class="mt-1 max-w-3xl text-sm text-slate-500">Choose whether the provider records are existing plans or new plans, then review every detail in one editable preview.</p></div>
            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Up to 100 IDs</span>
        </div>
        <form class="mt-5 space-y-4" @submit.prevent="lookupProviderPlans()">
            <div class="inline-flex rounded-xl bg-slate-100 p-1"><button type="button" @click="setProviderMode('existing')" class="rounded-lg px-4 py-2 text-sm font-semibold" :class="providerLookup.mode==='existing'?'bg-white text-slate-950 shadow-sm':'text-slate-500'">Existing plans</button><button type="button" @click="setProviderMode('new')" class="rounded-lg px-4 py-2 text-sm font-semibold" :class="providerLookup.mode==='new'?'bg-white text-slate-950 shadow-sm':'text-slate-500'">New plans</button></div>
            <div class="grid gap-4 lg:grid-cols-[minmax(220px,0.65fr)_minmax(220px,0.65fr)_minmax(320px,1.3fr)_auto] lg:items-end">
            <label class="text-sm font-medium">Provider connection<select x-model="providerLookup.connectionId" required class="mt-1 w-full rounded-xl border-slate-200"><option value="">Select provider</option>@foreach($connections as $connection)<option value="{{ $connection->id }}">{{ $connection->name }} · {{ $connection->providerConnection?->name }}</option>@endforeach</select></label>
            <label x-show="providerLookup.mode==='new'" class="text-sm font-medium">Product plan category<select x-model="providerLookup.categoryId" :required="providerLookup.mode==='new'" class="mt-1 w-full rounded-xl border-slate-200"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->product_plan_category_name }} · {{ $category->network?->network_name ?: ($category->product?->product_name ?: 'General') }}</option>@endforeach</select></label>
            <div x-show="providerLookup.mode==='existing'" class="hidden lg:block"></div>
            <label class="text-sm font-medium"><span x-text="providerLookup.mode==='existing'?'Provider external API IDs':'New plan records'"></span><textarea x-model="providerLookup.apiIds" required :rows="providerLookup.mode==='new'?7:3" class="mt-1 w-full rounded-xl border-slate-200 font-mono text-xs" :placeholder="providerLookup.mode==='existing'?'25\n35\n190':'1GB MTN SME | 25 | 1000 | 30 | 320 | 10'"></textarea><span x-show="providerLookup.mode==='existing'" class="mt-1 block text-xs font-normal text-slate-400">Enter only IDs, one per line or separated with commas/spaces.</span><span x-show="providerLookup.mode==='new'" class="mt-1 block text-xs font-normal text-slate-500">Format: title | provider_api_id | size_mb | validity_days | cost_price | profit.</span></label>
            <button :disabled="providerLookup.loading" class="rounded-xl bg-emerald-600 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50" x-text="providerLookup.loading ? 'Loading...' : 'Load plans'"></button>
            </div>
        </form>
    </section>

    <section class="rounded-2xl border-2 border-blue-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div><p class="text-xs font-bold uppercase tracking-wider text-blue-600">Bulk migration</p><h2 class="mt-1 text-lg font-semibold">Import product plans from Excel</h2><p class="mt-1 max-w-2xl text-sm text-slate-500">Download your parent-specific workbook. It contains dropdowns for your approved connections, global categories and visibility settings. Existing provider-plan matches are safely shown as updates.</p></div>
            <a href="{{ route('parent-admin.product-plans.import.template') }}" class="rounded-xl border border-blue-300 bg-blue-50 px-4 py-2.5 text-sm font-semibold text-blue-800">1. Download Excel template</a>
        </div>
        <form method="POST" enctype="multipart/form-data" action="{{ route('parent-admin.product-plans.import.preview') }}" class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5">@csrf
            <label for="plans_file" class="block text-sm font-bold text-slate-800">2. Upload completed workbook</label>
            <p class="mt-1 text-xs text-slate-500">Accepted: .xlsx (recommended) or compatible .csv · Maximum size: 10 MB · Nothing is saved until you confirm the preview.</p>
            <div class="mt-4 flex flex-wrap items-center gap-3"><input id="plans_file" type="file" name="plans_file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required class="block min-w-0 flex-1 rounded-xl border border-slate-300 bg-white p-3 text-sm file:mr-4 file:rounded-lg file:border-0 file:bg-slate-900 file:px-4 file:py-2 file:font-semibold file:text-white"><button class="rounded-xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white">3. Upload and preview</button></div>
        </form>
        @if(session('import_errors'))<div class="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">@foreach(session('import_errors') as $line=>$error)<p>Row {{ $line }}: {{ $error }}</p>@endforeach</div>@endif
    </section>

    <section class="rounded-2xl border border-amber-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Quick price update</p>
                <h2 class="mt-1 text-lg font-semibold">Paste provider price text</h2>
                <p class="mt-1 max-w-3xl text-sm text-slate-500">The pasted <strong>api_id</strong> is the provider external plan ID. Existing IDs for the selected provider are updated; missing IDs are created after preview. Cost becomes both cost price and admin cost.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('parent-admin.product-plans.paste-prices.preview') }}" class="mt-5 space-y-4">@csrf
            <div class="grid gap-4 lg:grid-cols-4">
                <label class="text-sm font-medium">Product<select name="product_id" class="mt-1 w-full rounded-xl border-slate-200"><option value="">Any product</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>{{ $product->product_name }}</option>@endforeach</select></label>
                <label class="text-sm font-medium">Network<select name="network_id" class="mt-1 w-full rounded-xl border-slate-200"><option value="">Any network</option>@foreach($networks as $network)<option value="{{ $network->id }}" @selected((string) old('network_id') === (string) $network->id)>{{ $network->network_name }}</option>@endforeach</select></label>
                <label class="text-sm font-medium lg:col-span-2">Product plan category<select name="product_plan_category_id" required class="mt-1 w-full rounded-xl border-slate-200"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string) old('product_plan_category_id') === (string) $category->id)>{{ $category->product_plan_category_name }} · {{ $category->network?->network_name ?: 'No network' }} · {{ $category->product?->product_name ?: 'No product' }}</option>@endforeach</select></label>
            </div>
            <label class="block text-sm font-medium">Provider connection<select name="parent_provider_connection_id" required class="mt-1 w-full rounded-xl border-slate-200"><option value="">Select provider</option>@foreach($connections as $connection)<option value="{{ $connection->id }}" @selected((string) old('parent_provider_connection_id') === (string) $connection->id)>{{ $connection->name }} · {{ $connection->providerConnection?->name }}</option>@endforeach</select><span class="mt-1 block text-xs font-normal text-slate-500">Each pasted API ID will be saved as this provider's external plan ID.</span></label>
            <input type="hidden" name="metadata_only" value="0">
            <label class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm"><input name="metadata_only" value="1" type="checkbox" @checked(old('metadata_only')) class="mt-1"><span><strong>Correction only: update size and validity</strong><span class="mt-1 block text-xs text-slate-600">Existing plans receive only size and validity changes. Missing provider IDs are shown as new plans and created after confirmation.</span></span></label>
            <div class="grid gap-4 lg:grid-cols-3">
                <label class="text-sm font-medium">Add to pasted selling price<input name="selling_margin" value="{{ old('selling_margin', '2.00') }}" required type="number" min="0.01" step="0.01" class="mt-1 w-full rounded-xl border-slate-200"></label>
                <label class="flex items-center gap-2 rounded-xl border border-slate-200 p-4 text-sm"><input type="hidden" name="affiliate_visibility" value="0"><input name="affiliate_visibility" value="1" type="checkbox" @checked(old('affiliate_visibility', true))> Make available to affiliates</label>
                <label class="flex items-center gap-2 rounded-xl border border-slate-200 p-4 text-sm"><input type="hidden" name="public_visibility" value="0"><input name="public_visibility" value="1" type="checkbox" @checked(old('public_visibility', true))> Publicly visible</label>
            </div>
            <label class="block text-sm font-medium">Paste raw records<textarea name="raw_text" rows="9" required class="mt-1 w-full rounded-xl border-slate-200 font-mono text-xs" placeholder="Plan name | api_id | cost price | selling price | data size MB | validity days&#10;MTN SME 1GB (30 DAYS) | 101 | 318 | 320 | 1000 | 30">{{ old('raw_text') }}</textarea></label>
            <div class="rounded-xl bg-slate-50 p-3 text-xs text-slate-500">Accepted: the copied provider table, or columns <strong>Plan name</strong>, <strong>api_id (provider external plan ID)</strong>, <strong>cost price</strong>, <strong>selling price</strong>, optional <strong>data size MB</strong> and <strong>validity days</strong>. Size and validity are derived from the plan name when omitted.</div>
            <button class="rounded-xl bg-amber-600 px-5 py-3 text-sm font-semibold text-white">Preview price changes</button>
        </form>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4"><div><h2 class="text-lg font-semibold">Add product plan</h2><p class="text-sm text-slate-500">Create one complete plan or submit several plans atomically.</p></div><div class="flex rounded-xl bg-slate-100 p-1"><button type="button" @click="mode='single'" class="rounded-lg px-4 py-2 text-sm font-semibold" :class="mode==='single'?'bg-white shadow-sm':'text-slate-500'">Single plan</button><button type="button" @click="mode='bulk'" class="rounded-lg px-4 py-2 text-sm font-semibold" :class="mode==='bulk'?'bg-white shadow-sm':'text-slate-500'">Bulk addition</button></div></div>
        @if($connections->isEmpty())<div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">No approved provider connection is available. You can save hidden drafts, but an external parent cannot activate a plan until a connection is approved.</div>@endif

        <form method="POST" action="{{ route('parent-admin.product-plans.store') }}" x-show="mode==='single'" @submit.prevent="submitAjax($event)" class="mt-6 space-y-6">
            @csrf
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <label class="text-sm font-medium">Plan name<input name="product_plan_name" value="{{ old('product_plan_name') }}" required class="mt-1 w-full rounded-xl border-slate-200" placeholder="MTN SME 1GB"></label>
                <label class="text-sm font-medium">Global category<select name="product_plan_category_id" required class="mt-1 w-full rounded-xl border-slate-200"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string) old('product_plan_category_id') === (string) $category->id)>{{ $category->product_plan_category_name }} · {{ $category->network?->network_name ?: ($category->product?->product_name ?: 'General') }}</option>@endforeach</select></label>
                <label class="text-sm font-medium">Internal reference (optional)<input name="api_id" value="{{ old('api_id') }}" class="mt-1 w-full rounded-xl border-slate-200" placeholder="PAUL-MTN-1GB"></label>
                <label class="text-sm font-medium">Provider cost<input name="cost_price" value="{{ old('cost_price') }}" required type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl border-slate-200"></label>
                <label class="text-sm font-medium">Admin/reference cost<input name="admin_cost_price" value="{{ old('admin_cost_price') }}" type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl border-slate-200"></label>
                <label class="text-sm font-medium">Data size in MB<input name="data_size_in_mb" value="{{ old('data_size_in_mb') }}" type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl border-slate-200"></label>
                <label class="text-sm font-medium">Validity in days<input name="validity_in_days" value="{{ old('validity_in_days') }}" type="number" min="0" class="mt-1 w-full rounded-xl border-slate-200"></label>
                <label class="text-sm font-medium">Profit mode<select name="profit_category" class="mt-1 w-full rounded-xl border-slate-200"><option value="flat" @selected(old('profit_category', 'flat') === 'flat')>Flat profit</option><option value="percent" @selected(old('profit_category') === 'percent')>Percentage profit</option></select></label>
            </div>

            <div class="rounded-2xl border border-slate-200 p-5"><h3 class="font-semibold">Primary provider mapping</h3><p class="mt-1 text-sm text-slate-500">The external plan ID is the value the selected provider expects during processing.</p><div class="mt-4 grid gap-4 md:grid-cols-2"><label class="text-sm font-medium">Approved provider connection<select name="route[parent_provider_connection_id]" class="mt-1 w-full rounded-xl border-slate-200"><option value="">No route — save as draft</option>@foreach($connections as $connection)<option value="{{ $connection->id }}" @selected((string) old('route.parent_provider_connection_id') === (string) $connection->id)>{{ $connection->name }} · {{ $connection->providerConnection?->name }}</option>@endforeach</select></label><label class="text-sm font-medium">Provider external plan ID<input name="route[provider_plan_id]" value="{{ old('route.provider_plan_id') }}" class="mt-1 w-full rounded-xl border-slate-200" placeholder="111"></label></div></div>

            <div class="rounded-2xl border border-slate-200 p-5"><h3 class="font-semibold">Reseller acquisition prices</h3><div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">@forelse($levels as $index => $level)<div class="rounded-xl bg-slate-50 p-4"><p class="text-sm font-semibold">{{ $level->name }}</p><input type="hidden" name="prices[{{ $index }}][parent_reseller_level_id]" value="{{ $level->id }}"><div class="mt-3 grid grid-cols-2 gap-2"><label class="text-xs text-slate-500">Selling price<input name="prices[{{ $index }}][selling_price]" value="{{ old("prices.{$index}.selling_price") }}" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border-slate-200"></label><label class="text-xs text-slate-500">Maximum profit<input name="prices[{{ $index }}][max_profit]" value="{{ old("prices.{$index}.max_profit") }}" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border-slate-200"></label></div></div>@empty<p class="text-sm text-slate-500">Create reseller levels from the pricing workspace.</p>@endforelse</div></div>

            <details class="rounded-2xl border border-slate-200 p-5"><summary class="cursor-pointer font-semibold">Commission settings</summary><input type="hidden" name="commission_feature" value="0"><div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4"><label class="text-sm">Mode<select name="upline_commission_option" class="mt-1 w-full rounded-xl border-slate-200"><option value="flat">Flat</option><option value="percent">Percentage</option></select></label><label class="text-sm">Flat commission<input name="upline_flat_commission" value="{{ old('upline_flat_commission', 0) }}" type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl border-slate-200"></label><label class="text-sm">Percentage<input name="upline_percentage_commission" value="{{ old('upline_percentage_commission', 0) }}" type="number" min="0" max="100" step="0.01" class="mt-1 w-full rounded-xl border-slate-200"></label><label class="text-sm">Cap<input name="upline_commission_cap" value="{{ old('upline_commission_cap', 1000) }}" type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl border-slate-200"></label></div><label class="mt-4 flex gap-2 text-sm"><input name="commission_feature" value="1" type="checkbox" @checked(old('commission_feature', true))> Enable commission</label></details>

            <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-slate-50 p-4"><div class="flex flex-wrap gap-5 text-sm">@foreach(['visibility'=>'Active','affiliate_visibility'=>'Visible to affiliates','public_visibility'=>'Publicly visible'] as $field=>$label)<input type="hidden" name="{{ $field }}" value="0"><label><input name="{{ $field }}" value="1" type="checkbox" @checked(old($field, false))> {{ $label }}</label>@endforeach</div><button :disabled="submitting" class="rounded-xl bg-blue-600 px-5 py-3 font-semibold text-white disabled:opacity-50" x-text="submitting ? 'Saving...' : 'Add product plan'"></button></div>
        </form>

        <form method="POST" action="{{ route('parent-admin.product-plans.bulk-store') }}" x-show="mode==='bulk'" x-data="bulkProductPlans(@js($categories), @js($connections), @js($levels))" @submit.prevent="submitAjax($event)" class="mt-6 space-y-4">@csrf
            <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">Every row is validated before saving. If one row is invalid, no plan is created.</div>
            <template x-for="(row,i) in rows" :key="row.id"><article class="rounded-2xl border p-4"><div class="flex justify-between"><strong x-text="`Plan ${i+1}`"></strong><button type="button" x-show="rows.length>1" @click="rows.splice(i,1)" class="text-sm text-red-600">Remove</button></div><div class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-4"><input :name="`plans[${i}][product_plan_name]`" required placeholder="Plan name" class="rounded-xl border-slate-200"><select :name="`plans[${i}][product_plan_category_id]`" required class="rounded-xl border-slate-200"><option value="">Category</option><template x-for="category in categories"><option :value="category.id" x-text="category.product_plan_category_name"></option></template></select><input :name="`plans[${i}][cost_price]`" required type="number" min="0" step=".01" placeholder="Provider cost" class="rounded-xl border-slate-200"><select :name="`plans[${i}][route][parent_provider_connection_id]`" class="rounded-xl border-slate-200"><option value="">Provider route</option><template x-for="connection in connections"><option :value="connection.id" x-text="connection.name"></option></template></select><input :name="`plans[${i}][route][provider_plan_id]`" placeholder="External plan ID" class="rounded-xl border-slate-200"><input :name="`plans[${i}][api_id]`" placeholder="Internal reference" class="rounded-xl border-slate-200"><input :name="`plans[${i}][data_size_in_mb]`" type="number" min="0" placeholder="Data MB" class="rounded-xl border-slate-200"><input :name="`plans[${i}][validity_in_days]`" type="number" min="0" placeholder="Validity days" class="rounded-xl border-slate-200"></div><input type="hidden" :name="`plans[${i}][profit_category]`" value="flat"><input type="hidden" :name="`plans[${i}][visibility]`" :value="row.visibility?1:0"><input type="hidden" :name="`plans[${i}][affiliate_visibility]`" :value="row.affiliate_visibility?1:0"><input type="hidden" :name="`plans[${i}][public_visibility]`" :value="row.public_visibility?1:0"><div class="mt-3 flex gap-4 text-xs"><label><input type="checkbox" x-model="row.visibility"> Active</label><label><input type="checkbox" x-model="row.affiliate_visibility"> Affiliates</label><label><input type="checkbox" x-model="row.public_visibility"> Public</label></div><div class="mt-3 grid gap-2 md:grid-cols-3"><template x-for="(level,j) in levels"><label class="text-xs"><span x-text="level.name"></span><input type="hidden" :name="`plans[${i}][prices][${j}][parent_reseller_level_id]`" :value="level.id"><input :name="`plans[${i}][prices][${j}][selling_price]`" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200"></label></template></div></article></template>
            <div class="flex justify-between"><button type="button" @click="rows.push({id:crypto.randomUUID()})" class="rounded-xl border px-4 py-2">Add another row</button><button :disabled="submitting" class="rounded-xl bg-blue-600 px-5 py-3 font-semibold text-white disabled:opacity-50">Create plans</button></div>
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b p-4">
            <div><h2 class="font-semibold">Parent product plans</h2><p class="text-xs text-slate-500">{{ $plans->total() }} plans · {{ $pageSize === 'all' ? 'Showing all' : $pageSize.' per page' }}</p></div>
            <form method="GET" action="{{ route('parent-admin.product-plans.index') }}" class="flex flex-1 flex-wrap justify-end gap-2">
                <input name="search" value="{{ request('search') }}" placeholder="Search name, category or network" class="min-w-48 flex-1 rounded-lg border-slate-200 text-sm md:max-w-xs">
                <select name="category_id" class="max-w-56 rounded-lg border-slate-200 text-sm"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>{{ $category->product_plan_category_name }}</option>@endforeach</select>
                <select name="per_page" class="rounded-lg border-slate-200 text-sm" aria-label="Plans per page">@foreach($pageSizes as $size)<option value="{{ $size }}" @selected($pageSize === $size)>{{ $size === 'all' ? 'All plans' : $size.' per page' }}</option>@endforeach</select>
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Filter</button>
                @if(request()->hasAny(['search','category_id']))<a href="{{ route('parent-admin.product-plans.index') }}" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold">Clear</a>@endif
            </form>
        </div>

        <form method="POST" action="{{ route('parent-admin.product-plans.bulk-update') }}" @submit.prevent="submitBulk($event)">@csrf @method('PATCH')
            <input type="hidden" name="selection_scope" :value="selectionScope">
            <input type="hidden" name="search" value="{{ request('search') }}">
            <input type="hidden" name="category_id" value="{{ request('category_id') }}">
            <div class="flex flex-wrap items-center gap-2 border-b bg-slate-50 px-4 py-2.5">
                <button type="button" class="text-xs font-semibold text-blue-700" @click="selectionScope='selected'; selectedIds = @js($plans->pluck('id')->map(fn($id)=>(string)$id)->values())">Select this page</button>
                <button type="button" class="text-xs font-semibold text-blue-700" @click="selectionScope='all'; selectedIds=[]">Select all {{ $plans->total() }}{{ request()->hasAny(['search','category_id']) ? ' filtered plans' : ' plans' }}</button>
                <button type="button" class="text-xs font-semibold text-slate-500" @click="selectionScope='selected'; selectedIds = []">Clear selection</button>
                <span class="text-xs text-slate-400" x-text="selectionScope === 'all' ? 'All {{ $plans->total() }} matching plans selected' : `${selectedIds.length} selected`"></span>
                <div class="ml-auto flex flex-wrap gap-2">
                    <button type="button" @click="openBulkEdit()" :disabled="selectionScope !== 'selected' || selectedIds.length === 0 || selectedIds.length > 30" class="rounded-lg border border-blue-200 bg-white px-3 py-1.5 text-xs font-semibold text-blue-700 disabled:cursor-not-allowed disabled:opacity-40">Bulk edit selected</button>
                    <select name="action" x-model="bulkAction" required class="rounded-lg border-slate-200 py-1.5 text-xs"><option value="">Bulk action</option><option value="switch_connection">Switch connection</option><option value="activate">Activate</option><option value="deactivate">Deactivate</option><option value="show_affiliates">Show for affiliates</option><option value="hide_affiliates">Hide from affiliates</option><option value="show_public">Show publicly</option><option value="hide_public">Hide publicly</option></select>
                    <button :disabled="selectionScope === 'selected' && selectedIds.length === 0" class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white disabled:cursor-not-allowed disabled:opacity-40">Apply</button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-left text-sm">
                    <thead class="bg-white text-[10px] uppercase tracking-wider text-slate-400"><tr><th class="w-10 px-3 py-2"></th><th class="px-3 py-2">Plan</th><th class="px-3 py-2">Category</th><th class="px-3 py-2">Cost</th><th class="px-3 py-2">Route</th><th class="px-3 py-2">Status</th><th class="w-20 px-3 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse($plans as $plan)
                        @php $primaryRoute = $plan->providerRoutes->firstWhere('priority', 1); @endphp
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-3 py-2"><input type="checkbox" name="plan_ids[]" value="{{ $plan->id }}" x-model="selectedIds" @change="selectionScope='selected'" class="rounded border-slate-300"></td>
                            <td class="max-w-64 px-3 py-2"><p class="truncate text-xs font-semibold text-slate-900" title="{{ $plan->product_plan_name }}">{{ $plan->product_plan_name }}</p><p class="truncate text-[10px] text-slate-400">{{ $plan->api_id ?: 'No internal reference' }}</p></td>
                            <td class="max-w-48 px-3 py-2"><p class="truncate text-xs text-slate-600" title="{{ $plan->product_plan_category?->product_plan_category_name }}">{{ $plan->product_plan_category?->product_plan_category_name ?: '—' }}</p></td>
                            <td class="whitespace-nowrap px-3 py-2 text-xs font-semibold">₦{{ number_format((float)$plan->cost_price, 2) }}</td>
                            <td class="max-w-44 px-3 py-2"><p class="truncate text-xs text-slate-600" title="{{ $primaryRoute?->provider_plan_id }}">{{ $primaryRoute?->provider_plan_id ?: 'Draft — no route' }}</p><p class="truncate text-[10px] text-slate-400">{{ $primaryRoute?->parentProviderConnection?->name }}</p></td>
                            <td class="px-3 py-2"><div class="flex flex-wrap gap-1">@foreach(['visibility'=>'Active','affiliate_visibility'=>'Affiliates','public_visibility'=>'Public'] as $field=>$label)<span class="rounded-full px-2 py-0.5 text-[9px] font-bold {{ $plan->{$field} ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-400' }}">{{ $label }}</span>@endforeach</div></td>
                            <td class="px-3 py-2 text-right"><button type="button" data-testid="open-plan-drawer-{{ $plan->id }}" @click="openDrawer('{{ $plan->id }}')" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700">Edit</button></td>
                        </tr>
                    @empty<tr><td colspan="7" class="p-8 text-center text-slate-500">No product plans found.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        </form>
        <div class="border-t p-3">{{ $plans->links() }}</div>
    </section>

    <div x-cloak x-show="drawerOpen" x-transition.opacity class="fixed inset-0 z-[70] bg-slate-950/50" @click="closeDrawer()"></div>
    <aside data-testid="product-plan-drawer" x-cloak :class="drawerOpen ? 'translate-x-0' : 'translate-x-full'" class="fixed inset-y-0 right-0 z-[80] flex w-full max-w-2xl flex-col bg-slate-50 shadow-2xl transition-transform duration-200" role="dialog" aria-modal="true" aria-label="Edit product plan">
        <div class="flex items-center justify-between border-b bg-white px-5 py-4"><div class="min-w-0"><p class="text-[10px] font-bold uppercase tracking-wider text-blue-600">Full configuration editor</p><h2 class="truncate font-semibold" x-text="selectedPlan?.product_plan_name || 'Product plan'"></h2></div><button type="button" @click="closeDrawer()" class="rounded-lg border px-3 py-2 text-sm">Close</button></div>
        <form x-show="selectedPlan" :action="selectedPlan?.configuration_url" method="POST" @submit.prevent="submitAjax($event)" class="flex min-h-0 flex-1 flex-col">@csrf @method('PUT')
            <input type="hidden" name="editing_plan_id" :value="selectedPlan?.id">
            <div class="flex-1 space-y-5 overflow-y-auto p-5">
                <details class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-950"><summary class="cursor-pointer font-semibold">Airtime setup guide</summary><p class="mt-2">For airtime, enter costs and reseller prices per ₦1,000 face value and use Percentage mode. Fixed-value data and cable plans use their actual naira costs.</p></details>
                <section class="rounded-xl border bg-white p-4"><h3 class="text-sm font-semibold">Plan details</h3><div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <label class="text-xs">Name<input name="product_plan_name" x-model="selectedPlan.product_plan_name" required class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                    <label class="text-xs">Category<select name="product_plan_category_id" x-model.number="selectedPlan.product_plan_category_id" required class="mt-1 w-full rounded-lg border-slate-200 text-sm">@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->product_plan_category_name }}</option>@endforeach</select></label>
                    <label class="text-xs">Internal reference<input name="api_id" x-model="selectedPlan.api_id" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                    <label class="text-xs">Provider cost<input name="cost_price" x-model="selectedPlan.cost_price" required type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                    <label class="text-xs">Admin/reference cost<input name="admin_cost_price" x-model="selectedPlan.admin_cost_price" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                    <label class="text-xs">Data size MB<input name="data_size_in_mb" x-model="selectedPlan.data_size_in_mb" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                    <label class="text-xs">Validity days<input name="validity_in_days" x-model="selectedPlan.validity_in_days" type="number" min="0" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                    <label class="text-xs">Profit mode<select name="profit_category" x-model="selectedPlan.profit_category" class="mt-1 w-full rounded-lg border-slate-200 text-sm"><option value="flat">Flat</option><option value="percent">Percentage</option></select></label>
                </div></section>
                <section class="rounded-xl border bg-white p-4"><h3 class="text-sm font-semibold">Primary provider route</h3><div class="mt-3 grid gap-3 sm:grid-cols-2"><label class="text-xs">Connection<select name="route[parent_provider_connection_id]" x-model="selectedPlan.route.parent_provider_connection_id" class="mt-1 w-full rounded-lg border-slate-200 text-sm"><option value="">No route</option>@foreach($connections as $connection)<option value="{{ $connection->id }}">{{ $connection->name }}</option>@endforeach</select></label><label class="text-xs">Provider external plan ID<input name="route[provider_plan_id]" x-model="selectedPlan.route.provider_plan_id" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label></div></section>
                <section class="rounded-xl border bg-white p-4"><div class="flex items-center justify-between"><div><h3 class="text-sm font-semibold">Connection history</h3><p class="mt-1 text-[11px] text-slate-500">Previous routes remain remembered for faster switching.</p></div></div><div class="mt-3 space-y-2"><template x-if="(selectedPlan?.connection_history || []).length === 0"><p class="rounded-lg bg-slate-50 p-3 text-xs text-slate-500">No recorded switches yet. Existing remembered mappings appear below.</p></template><template x-for="event in selectedPlan?.connection_history || []" :key="`${event.created_at}-${event.to}`"><div class="rounded-lg border border-slate-100 p-3 text-xs"><div class="flex justify-between gap-3"><strong x-text="`${event.from} → ${event.to}`"></strong><span class="text-slate-400" x-text="event.created_at_label"></span></div><p class="mt-1 text-slate-500"><span x-text="event.provider_plan_id"></span> · <span x-text="event.admin"></span></p></div></template><div class="border-t pt-2"><template x-for="route in selectedPlan?.known_routes || []" :key="route.connection_id"><div class="flex items-center justify-between gap-3 py-1.5 text-xs"><span><strong x-text="route.connection_name"></strong> <span class="text-slate-400" x-text="route.provider_plan_id"></span></span><span class="rounded-full px-2 py-0.5 text-[10px] font-semibold" :class="route.current ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'" x-text="route.current ? 'Current' : 'Remembered'"></span></div></template></div></div></section>
                <section class="rounded-xl border bg-white p-4"><div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="text-sm font-semibold">Reseller prices</h3><p class="mt-1 text-[11px] text-slate-500">Use the first level as a template when all reseller levels should share one price and profit.</p></div><button type="button" @click="copyFirstPriceToAll()" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700">Apply first price to all</button></div><div class="mt-3 grid gap-3 sm:grid-cols-2"><template x-for="(price,index) in selectedPlan?.prices || []" :key="price.parent_reseller_level_id"><div class="rounded-lg bg-slate-50 p-3"><strong class="text-xs" x-text="price.name"></strong><input type="hidden" :name="`prices[${index}][parent_reseller_level_id]`" :value="price.parent_reseller_level_id"><div class="mt-2 grid grid-cols-2 gap-2"><label class="text-[10px]">Selling price<input :name="`prices[${index}][selling_price]`" x-model="price.selling_price" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label><label class="text-[10px]">Maximum profit<input :name="`prices[${index}][max_profit]`" x-model="price.max_profit" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label></div></div></template></div></section>
                <input type="hidden" name="commission_feature" :value="selectedPlan?.commission_feature || 0"><input type="hidden" name="upline_commission_option" :value="selectedPlan?.upline_commission_option || 'flat'"><input type="hidden" name="upline_flat_commission" :value="selectedPlan?.upline_flat_commission || 0"><input type="hidden" name="upline_percentage_commission" :value="selectedPlan?.upline_percentage_commission || 0"><input type="hidden" name="upline_commission_cap" :value="selectedPlan?.upline_commission_cap || 1000">
                <section class="rounded-xl border bg-white p-4"><div class="flex flex-wrap gap-4 text-xs">@foreach(['visibility'=>'Active','affiliate_visibility'=>'Affiliates','public_visibility'=>'Public'] as $field=>$label)<input type="hidden" name="{{ $field }}" :value="selectedPlan?.{{ $field }} ? 1 : 0"><label><input type="checkbox" x-model="selectedPlan.{{ $field }}"> {{ $label }}</label>@endforeach</div></section>
            </div>
            <div class="flex items-center justify-between gap-3 border-t bg-white p-4"><a :href="selectedPlan?.edit_url" class="text-xs font-semibold text-slate-500">Open fallback page</a><button :disabled="submitting" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50" x-text="submitting ? 'Saving...' : 'Save full configuration'"></button></div>
        </form>
    </aside>

    <div x-cloak x-show="bulkEditOpen" class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/60 p-4" @click.self="closeBulkEdit()">
        <section class="flex max-h-[92vh] w-full max-w-6xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-label="Bulk edit product plans">
            <div class="flex items-start justify-between border-b p-5"><div><p class="text-xs font-bold uppercase tracking-wider text-blue-600">Bulk edit</p><h2 class="mt-1 text-lg font-semibold">Edit selected product plans</h2><p class="mt-1 text-sm text-slate-500">Up to 30 plans at once. Keep each row compact and save everything together.</p></div><button type="button" @click="closeBulkEdit()" class="rounded-lg border px-3 py-2 text-sm">Close</button></div>
            <form method="POST" action="{{ route('parent-admin.product-plans.bulk-configurations.update') }}" class="flex min-h-0 flex-1 flex-col" @submit.prevent="submitAjax($event)">@csrf @method('PATCH')
                <div class="flex-1 space-y-4 overflow-y-auto bg-slate-50 p-5">
                    <template x-for="(row,index) in bulkEditRows" :key="row.id">
                        <article class="rounded-xl border bg-white p-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <strong class="text-sm" x-text="row.product_plan_name"></strong>
                                <div class="flex flex-wrap gap-3 text-xs">
                                    <input type="hidden" :name="`plans[${index}][id]`" :value="row.id">
                                    <input type="hidden" :name="`plans[${index}][product_plan_category_id]`" :value="row.product_plan_category_id">
                                    <input type="hidden" :name="`plans[${index}][visibility]`" :value="row.visibility ? 1 : 0">
                                    <input type="hidden" :name="`plans[${index}][affiliate_visibility]`" :value="row.affiliate_visibility ? 1 : 0">
                                    <input type="hidden" :name="`plans[${index}][public_visibility]`" :value="row.public_visibility ? 1 : 0">
                                    <label><input type="checkbox" x-model="row.visibility"> Active</label>
                                    <label><input type="checkbox" x-model="row.affiliate_visibility"> Affiliates</label>
                                    <label><input type="checkbox" x-model="row.public_visibility"> Public</label>
                                </div>
                            </div>
                            <div class="mt-3 grid gap-3 md:grid-cols-4">
                                <label class="text-[11px]">Name<input :name="`plans[${index}][product_plan_name]`" x-model="row.product_plan_name" required class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                                <label class="text-[11px]">Internal ref<input :name="`plans[${index}][api_id]`" x-model="row.api_id" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                                <label class="text-[11px]">Provider cost<input :name="`plans[${index}][cost_price]`" x-model="row.cost_price" required type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                                <label class="text-[11px]">Admin cost<input :name="`plans[${index}][admin_cost_price]`" x-model="row.admin_cost_price" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                                <label class="text-[11px]">Data MB<input :name="`plans[${index}][data_size_in_mb]`" x-model="row.data_size_in_mb" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                                <label class="text-[11px]">Validity<input :name="`plans[${index}][validity_in_days]`" x-model="row.validity_in_days" type="number" min="0" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                                <label class="text-[11px]">Profit mode<select :name="`plans[${index}][profit_category]`" x-model="row.profit_category" class="mt-1 w-full rounded-lg border-slate-200 text-xs"><option value="flat">Flat</option><option value="percent">Percentage</option></select></label>
                                <label class="text-[11px]">Connection<select :name="`plans[${index}][route][parent_provider_connection_id]`" x-model="row.route.parent_provider_connection_id" class="mt-1 w-full rounded-lg border-slate-200 text-xs"><option value="">No route</option>@foreach($connections as $connection)<option value="{{ $connection->id }}">{{ $connection->name }}</option>@endforeach</select></label>
                                <label class="text-[11px] md:col-span-2">Provider plan ID<input :name="`plans[${index}][route][provider_plan_id]`" x-model="row.route.provider_plan_id" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2"><p class="text-[11px] font-semibold text-slate-600">Reseller prices</p><button type="button" @click="copyFirstPriceToAll(row)" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-[11px] font-semibold text-blue-700">Apply first price to all</button></div>
                            <div class="mt-2 overflow-x-auto rounded-lg border">
                                <table class="w-full min-w-[700px] text-left text-[11px]"><thead class="bg-slate-50 text-slate-500"><tr><th class="px-3 py-2">Level</th><th class="px-3 py-2">Selling price</th><th class="px-3 py-2">Max profit</th></tr></thead><tbody class="divide-y">
                                    <template x-for="(price,priceIndex) in row.prices" :key="price.parent_reseller_level_id">
                                        <tr><td class="px-3 py-2"><span x-text="price.name"></span><input type="hidden" :name="`plans[${index}][prices][${priceIndex}][parent_reseller_level_id]`" :value="price.parent_reseller_level_id"></td><td class="px-3 py-2"><input :name="`plans[${index}][prices][${priceIndex}][selling_price]`" x-model="price.selling_price" type="number" min="0" step=".01" class="w-full rounded-lg border-slate-200 text-xs"></td><td class="px-3 py-2"><input :name="`plans[${index}][prices][${priceIndex}][max_profit]`" x-model="price.max_profit" type="number" min="0" step=".01" class="w-full rounded-lg border-slate-200 text-xs"></td></tr>
                                    </template>
                                </tbody></table>
                            </div>
                        </article>
                    </template>
                </div>
                <div class="flex items-center justify-between border-t bg-white p-4"><p class="text-xs text-slate-500" x-text="`${bulkEditRows.length} plans ready`"></p><button :disabled="submitting" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-40" x-text="submitting ? 'Saving...' : 'Save bulk edits'"></button></div>
            </form>
        </section>
    </div>

    <div x-cloak x-show="switchModalOpen" class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/60 p-4" @click.self="closeSwitchModal()">
        <section class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-label="Switch selected product plan connections">
            <div class="flex items-start justify-between border-b p-5"><div><p class="text-xs font-bold uppercase tracking-wider text-blue-600">Bulk connection switch</p><h2 class="mt-1 text-lg font-semibold">Review selected plans</h2><p class="mt-1 text-sm text-slate-500">Future purchases will use the new route. Prices and affiliate settings remain unchanged.</p></div><button type="button" @click="closeSwitchModal()" class="rounded-lg border px-3 py-2 text-sm">Close</button></div>
            <form method="POST" action="{{ route('parent-admin.product-plans.routes.bulk-switch') }}" class="flex min-h-0 flex-1 flex-col" @submit.prevent="submitSwitch($event)">@csrf @method('PATCH')
                <div class="flex-1 overflow-y-auto p-5">
                    <label class="block text-sm font-semibold">Apply one connection to every row <span class="font-normal text-slate-400">(optional shortcut)</span><select x-model="targetConnectionId" @change="applyConnectionToAll()" class="mt-2 w-full rounded-xl border-slate-200"><option value="">Choose connection</option>@foreach($connections as $connection)<option value="{{ $connection->id }}">{{ $connection->name }} · {{ $connection->providerConnection?->name }}</option>@endforeach</select></label>
                    <div class="mt-5 overflow-x-auto rounded-xl border"><table class="w-full min-w-[850px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="p-3">Plan</th><th class="p-3">Current connection</th><th class="p-3">New connection</th><th class="p-3">New provider plan ID</th><th class="p-3">Status</th></tr></thead><tbody class="divide-y"><template x-for="(row,index) in switchRows" :key="row.id"><tr><td class="p-3"><input type="hidden" :name="`plans[${index}][product_plan_id]`" :value="row.id"><strong class="block text-xs" x-text="row.product_plan_name"></strong><span class="text-[11px] text-slate-400" x-text="row.category_name"></span></td><td class="p-3 text-xs" x-text="row.current_connection || 'No route'"></td><td class="p-3"><select :name="`plans[${index}][parent_provider_connection_id]`" x-model="row.target_connection_id" @change="prefillRow(row)" required class="w-full rounded-lg border-slate-200 text-sm"><option value="">Choose connection</option><template x-for="connection in connections" :key="connection.id"><option :value="String(connection.id)" x-text="connection.label"></option></template></select></td><td class="p-3"><input :name="`plans[${index}][provider_plan_id]`" x-model="row.provider_plan_id" required class="w-full rounded-lg border-slate-200 text-sm" placeholder="Required provider ID"></td><td class="p-3"><span class="rounded-full px-2 py-1 text-[10px] font-semibold" :class="row.target_connection_id && row.provider_plan_id ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'" x-text="row.target_connection_id && row.provider_plan_id ? (row.remembered ? 'Remembered' : 'Ready') : (!row.target_connection_id ? 'Connection required' : 'ID required')"></span></td></tr></template></tbody></table></div>
                </div>
                <div class="flex items-center justify-between border-t bg-slate-50 p-4"><p class="text-xs text-slate-500" x-text="`${switchRows.length} plans selected`"></p><button :disabled="switchRows.some(row => !row.target_connection_id || !row.provider_plan_id)" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-40">Confirm connection switch</button></div>
            </form>
        </section>
    </div>

    <div x-cloak x-show="providerLookup.open" class="fixed inset-0 z-[100] overflow-y-auto bg-slate-950/60 p-3 sm:p-5" @click.self="closeProviderLookup()">
        <section class="mx-auto flex min-h-0 w-full max-w-7xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl sm:max-h-[calc(100vh-2.5rem)]" role="dialog" aria-modal="true" aria-label="Provider API ID plan update">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b p-5"><div><p class="text-xs font-bold uppercase tracking-wider text-emerald-700">Preview and correct</p><h2 class="mt-1 text-lg font-semibold">Provider plan changes</h2><p class="mt-1 text-sm text-slate-500"><strong x-text="providerLookup.matched"></strong> updates · <strong x-text="providerLookup.missing"></strong> new plans. Nothing is saved until you confirm.</p></div><button type="button" @click="closeProviderLookup()" class="rounded-lg border px-3 py-2 text-sm">Close</button></div>
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain bg-slate-50 p-4">
                <template x-for="(row,index) in providerLookup.rows" :key="row.provider_plan_id">
                    <article class="rounded-xl border bg-white p-4">
                        <div class="flex flex-wrap items-center justify-between gap-3"><div class="flex items-center gap-3"><span class="rounded-full px-2.5 py-1 text-[10px] font-bold uppercase" :class="row.status==='create'?'bg-amber-100 text-amber-800':'bg-blue-100 text-blue-700'" x-text="row.status==='create'?'New':'Update'"></span><strong class="font-mono text-sm" x-text="row.provider_plan_id"></strong></div><div class="flex flex-wrap gap-3 text-xs"><label><input type="checkbox" x-model="row.visibility" @change="normalizeVisibility(row)"> Active</label><label><input type="checkbox" x-model="row.affiliate_visibility" :disabled="!row.visibility"> Affiliates</label><label><input type="checkbox" x-model="row.public_visibility" :disabled="!row.visibility"> Public</label></div></div>
                        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <label class="text-[11px]">Plan name<input x-model="row.product_plan_name" required class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                            <label class="text-[11px]">Category<select x-model="row.product_plan_category_id" required class="mt-1 w-full rounded-lg border-slate-200 text-xs"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->product_plan_category_name }} · {{ $category->network?->network_name ?: ($category->product?->product_name ?: 'General') }}</option>@endforeach</select></label>
                            <label class="text-[11px]">Internal reference<input x-model="row.api_id" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                            <label class="text-[11px]">Provider cost<input x-model="row.cost_price" required type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                            <label class="text-[11px]">Admin cost<input x-model="row.admin_cost_price" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                            <label class="text-[11px]">Data size MB<input x-model="row.data_size_in_mb" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                            <label class="text-[11px]">Validity days<input x-model="row.validity_in_days" type="number" min="0" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label>
                            <label class="text-[11px]">Profit mode<select x-model="row.profit_category" class="mt-1 w-full rounded-lg border-slate-200 text-xs"><option value="flat">Flat</option><option value="percent">Percentage</option></select></label>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-2"><p class="text-xs font-semibold text-slate-600">Reseller prices</p><button type="button" @click="copyFirstPriceToAll(row)" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-[11px] font-semibold text-emerald-700">Apply first price to all levels</button></div>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3"><template x-for="price in row.prices" :key="price.parent_reseller_level_id"><div class="grid grid-cols-[1fr_1fr_1fr] items-end gap-2 rounded-lg bg-slate-50 p-2"><strong class="pb-2 text-[11px]" x-text="price.name"></strong><label class="text-[10px]">Selling<input x-model="price.selling_price" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label><label class="text-[10px]">Max profit<input x-model="price.max_profit" type="number" min="0" step=".01" class="mt-1 w-full rounded-lg border-slate-200 text-xs"></label></div></template></div>
                    </article>
                </template>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t bg-white p-4"><p class="text-xs text-slate-500" x-text="`${providerLookup.rows.length} plans ready for validation`"></p><button type="button" @click="saveProviderPlans()" :disabled="providerLookup.saving" class="rounded-xl bg-emerald-600 px-6 py-3 text-sm font-semibold text-white disabled:opacity-50" x-text="providerLookup.saving ? 'Saving plans...' : 'Save all plans'"></button></div>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('alpine:init',()=>{
    Alpine.data('productPlanWorkspace',()=>({
        mode:'single', drawerOpen:false, selectedPlan:null, selectedIds:[], selectionScope:'selected', bulkAction:'', switchModalOpen:false, switchRows:[], targetConnectionId:'', bulkEditOpen:false, bulkEditRows:[], submitting:false, syncingAll:false, notice:'', error:'',
        providerLookup:{mode:'existing',connectionId:'',categoryId:'',apiIds:'',open:false,loading:false,saving:false,rows:[],matched:0,missing:0},
        plans:@json($workspacePlans),
        connections:@json($connections->map(fn($connection)=>['id'=>(string)$connection->id,'label'=>$connection->name.' · '.($connection->providerConnection?->name ?: 'Provider')])->values()),
        openDrawer(id){ this.selectedPlan=JSON.parse(JSON.stringify(this.plans[String(id)])); this.drawerOpen=true },
        closeDrawer(){ this.drawerOpen=false; this.selectedPlan=null },
        closeSwitchModal(){ this.switchModalOpen=false; this.switchRows=[]; this.targetConnectionId='' },
        closeBulkEdit(){ this.bulkEditOpen=false; this.bulkEditRows=[] },
        closeProviderLookup(){ this.providerLookup.open=false; this.providerLookup.rows=[] },
        setProviderMode(mode){ this.providerLookup.mode=mode; this.providerLookup.categoryId=''; this.providerLookup.apiIds=''; this.error='' },
        closeOverlays(){ this.closeDrawer(); this.closeSwitchModal(); this.closeBulkEdit(); this.closeProviderLookup() },
        async lookupProviderPlans(){
            this.error=''; this.notice=''; this.providerLookup.loading=true;
            try{
                const response=await fetch(@js(route('parent-admin.product-plans.provider-ids.lookup')),{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@js(csrf_token())},body:JSON.stringify({mode:this.providerLookup.mode,parent_provider_connection_id:this.providerLookup.connectionId,product_plan_category_id:this.providerLookup.categoryId || null,api_ids:this.providerLookup.apiIds})});
                const data=await response.json().catch(()=>({}));
                if(!response.ok) throw new Error(Object.values(data.errors||{}).flat()[0] || data.message || 'Unable to load provider plans.');
                this.providerLookup.rows=data.rows; this.providerLookup.matched=data.matched_count; this.providerLookup.missing=data.missing_count; this.providerLookup.open=true;
            }catch(error){ this.error=error.message; }
            finally{ this.providerLookup.loading=false; }
        },
        normalizeVisibility(row){ if(!row.visibility){row.affiliate_visibility=false;row.public_visibility=false} },
        async saveProviderPlans(){
            if(!confirm(`Save ${this.providerLookup.rows.length} provider plan changes?`)) return;
            this.error=''; this.notice=''; this.providerLookup.saving=true;
            try{
                const response=await fetch(@js(route('parent-admin.product-plans.provider-ids.upsert')),{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@js(csrf_token())},body:JSON.stringify({parent_provider_connection_id:this.providerLookup.connectionId,plans:this.providerLookup.rows})});
                const data=await response.json().catch(()=>({}));
                if(!response.ok) throw new Error(Object.values(data.errors||{}).flat()[0] || data.message || 'Unable to save provider plans.');
                this.notice=data.message; this.closeProviderLookup();
                window.setTimeout(()=>window.location.reload(),700);
            }catch(error){ this.error=error.message; }
            finally{ this.providerLookup.saving=false; }
        },
        async syncAllAffiliates(){
            if(!confirm('Sync the parent catalogue to every affiliate now?')) return;
            this.syncingAll=true; this.notice=''; this.error='';
            try{
                const response=await fetch(@js(route('parent-admin.product-plans.sync-all-affiliates')),{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':@js(csrf_token())}});
                const data=await response.json().catch(()=>({}));
                if(!response.ok) throw new Error(data.message || 'Unable to sync affiliates.');
                this.notice=data.message;
            }catch(error){ this.error=error.message; }
            finally{ this.syncingAll=false; }
        },
        openBulkEdit(){
            this.notice=''; this.error='';
            if(this.selectionScope !== 'selected'){ this.error='Bulk edit works with explicitly selected plans only.'; return }
            if(this.selectedIds.length === 0){ this.error='Select at least one product plan to edit.'; return }
            if(this.selectedIds.length > 30){ this.error='Bulk edit supports up to 30 product plans at a time.'; return }
            this.bulkEditRows=this.selectedIds.map(id=>JSON.parse(JSON.stringify(this.plans[String(id)]))).filter(Boolean);
            this.bulkEditOpen=true;
        },
        async submitAjax(event){
            this.notice=''; this.error=''; this.submitting=true;
            const form=event.target;
            try{
                const response=await fetch(form.action,{method:form.method || 'POST',body:new FormData(form),headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                const data=await response.json().catch(()=>({}));
                if(!response.ok){
                    const errors=Object.values(data.errors || {}).flat();
                    this.error=errors[0] || data.message || 'Unable to save. Please review the highlighted fields.';
                    return;
                }
                this.notice=data.message || 'Saved successfully.';
                this.applyLocalUpdate(form, data);
            }catch(e){
                this.error='Network error. Please try again.';
            }finally{
                this.submitting=false;
            }
        },
        applyLocalUpdate(form, data){
            const action=form.action || '';
            if(this.selectedPlan && action.includes('/configuration')){
                this.plans[String(this.selectedPlan.id)]=JSON.parse(JSON.stringify(this.selectedPlan));
                this.closeDrawer();
                return;
            }
            if(action.includes('/bulk-configurations')){
                this.bulkEditRows.forEach(row=>{ this.plans[String(row.id)]=JSON.parse(JSON.stringify(row)); });
                this.closeBulkEdit();
                return;
            }
            if(action.includes('/provider-routes/bulk-switch')){
                this.switchRows.forEach(row=>{
                    const plan=this.plans[String(row.id)];
                    if(!plan) return;
                    plan.route.parent_provider_connection_id=row.target_connection_id;
                    plan.route.provider_plan_id=row.provider_plan_id;
                    plan.known_routes=(plan.known_routes || []).map(route=>({...route,current:String(route.connection_id)===String(row.target_connection_id)}));
                });
                this.closeSwitchModal();
                return;
            }
            if(action.includes('/bulk-update')){
                this.applyBulkActionLocally();
                return;
            }
            if(data.plan?.id){
                this.plans[String(data.plan.id)]=data.plan;
                form.reset();
            }
        },
        applyBulkActionLocally(){
            const ids=this.selectionScope==='selected' ? this.selectedIds : Object.keys(this.plans);
            ids.forEach(id=>{
                const plan=this.plans[String(id)];
                if(!plan) return;
                if(this.bulkAction==='activate') plan.visibility=true;
                if(this.bulkAction==='deactivate'){ plan.visibility=false; plan.affiliate_visibility=false; plan.public_visibility=false; }
                if(this.bulkAction==='show_affiliates') plan.affiliate_visibility=true;
                if(this.bulkAction==='hide_affiliates') plan.affiliate_visibility=false;
                if(this.bulkAction==='show_public') plan.public_visibility=true;
                if(this.bulkAction==='hide_public') plan.public_visibility=false;
            });
            this.bulkAction='';
        },
        async submitBulk(event){
            if(this.bulkAction==='switch_connection'){
                event.preventDefault();
                if(this.selectionScope==='all'){ alert('For connection switching, select the plans explicitly so every provider plan ID can be reviewed.'); return }
                this.switchRows=this.selectedIds.map(id=>{const plan=JSON.parse(JSON.stringify(this.plans[String(id)])); const current=plan.known_routes.find(route=>route.current); return {...plan,current_connection:current?.connection_name || '',target_connection_id:'',provider_plan_id:'',remembered:false} });
                if(!this.switchRows.length){ alert('Select at least one product plan.'); return }
                this.switchModalOpen=true; return;
            }
            if(!confirm(this.selectionScope==='all' ? `Apply this action to all {{ $plans->total() }} matching plans?` : `Apply this action to ${this.selectedIds.length} selected plans?`)) return;
            await this.submitAjax(event);
        },
        async submitSwitch(event){
            if(!confirm(`Apply the reviewed connection routes to ${this.switchRows.length} selected plans?`)) return;
            await this.submitAjax(event);
        },
        copyFirstPriceToAll(plan=null){
            const prices=(plan || this.selectedPlan)?.prices || [];
            if(prices.length < 2) return;
            const first=prices[0];
            prices.forEach(price=>{
                price.selling_price=first.selling_price;
                price.max_profit=first.max_profit;
            });
        },
        prefillRow(row){ const remembered=row.known_routes.find(route=>String(route.connection_id)===String(row.target_connection_id)); row.provider_plan_id=remembered?.provider_plan_id || ''; row.remembered=Boolean(remembered) },
        applyConnectionToAll(){ if(!this.targetConnectionId) return; this.switchRows.forEach(row=>{row.target_connection_id=String(this.targetConnectionId); this.prefillRow(row)}) }
    }));
    Alpine.data('bulkProductPlans',(categories,connections,levels)=>({categories,connections,levels,rows:[{id:crypto.randomUUID(),visibility:false,affiliate_visibility:false,public_visibility:false}]}));
});
</script>
@endpush
