<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Provider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ServicesProviderController extends Controller
{
    public function index()
    {
        $providers = Provider::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        return view('superadmin.crm.providers.index', compact('providers'));
    }

    public function plans(Request $request, Provider $provider)
    {
        $payload = $this->plansPayload($request, $provider);

        return view('superadmin.crm.providers.plans', [
            'provider' => $provider,
            'plans' => $payload['all_plans'],
            'filterMenu' => $payload['filter_menu'],
            'visibleCategories' => collect(['all' => $payload['visible_plans']]),
        ]);
    }

    /**
     * CRM API: GET /api/crm/providers
     */
    public function apiIndex(Request $request): JsonResponse
    {
        $query = Provider::query()->orderBy('name');
        if (!$request->boolean('all')) {
            $this->activeOnly($query, 'providers');
        }

        $providers = $query->get()->map(function (Provider $provider) {
            return [
                'id' => (int) $provider->id,
                'name' => (string) ($provider->name ?? ''),
                'slug' => (string) ($provider->slug ?? ''),
                'description' => $provider->description ?? null,
                'logo' => $provider->logo ?? null,
                'logo_url' => $provider->logo_url,
                'type' => $provider->type ?? null,
                'status' => $provider->status ?? null,
                'has_variant' => $provider->has_variant ?? null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Providers fetched successfully.',
            'data' => [
                'providers' => $providers,
            ],
        ]);
    }

    /**
     * CRM API: GET /api/crm/providers/{provider}/plans
     */
    public function apiPlans(Request $request, $provider): JsonResponse
    {
        $providerModel = $provider instanceof Provider
            ? $provider
            : Provider::query()->whereKey((int) $provider)->firstOrFail();

        $payload = $this->plansPayload($request, $providerModel);

        $plansOut = collect($payload['visible_plans'])->map(function (Plan $plan) {
            $rate = (float) ($plan->actual_price > 0
                ? $plan->actual_price
                : ($plan->price > 0 ? $plan->price : 0));

            $features = array_values(array_filter(array_map('trim', $plan->features_array ?: [])));
            if ($features === [] && !empty($plan->description)) {
                $features = array_values(array_filter(array_map(
                    'trim',
                    preg_split('/\r\n|\n|\|/', (string) $plan->description) ?: []
                )));
            }

            return [
                'id' => (int) $plan->id,
                'provider_id' => (int) $plan->provider_id,
                'name' => (string) ($plan->name ?? ''),
                'title' => (string) ($plan->title ?? ''),
                'sku' => (string) ($plan->slug ?? ''),
                'slug' => (string) ($plan->slug ?? ''),
                'actual_price' => (float) ($plan->actual_price ?? 0),
                'rate' => $rate,
                'variant_id' => (int) ($plan->variant_id ?? 0) ?: null,
                'variant_name' => optional($plan->variant)->name,
                'category_id' => (int) ($plan->category_id ?? 0) ?: null,
                'category_name' => optional($plan->category)->name,
                'features' => $features,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Provider plans fetched successfully.',
            'data' => [
                'provider' => [
                    'id' => (int) $providerModel->id,
                    'name' => (string) ($providerModel->name ?? ''),
                    'slug' => (string) ($providerModel->slug ?? ''),
                    'logo_url' => $providerModel->logo_url,
                    'has_variant' => $providerModel->has_variant ?? null,
                ],
                'variants' => $payload['variants'],
                'selected_variant' => $payload['selected_variant'],
                'plans' => $plansOut,
            ],
        ]);
    }

    protected function plansPayload(Request $request, Provider $provider): array
    {
        $query = Plan::query()
            ->with(['category', 'variant.parent'])
            ->where('provider_id', $provider->id)
            ->orderBy('sr_no')
            ->orderBy('id');

        if (!$request->boolean('all')) {
            $this->activeOnly($query, 'plans');
        }

        $plans = $query->get();
        $isTizzy = str_contains(
            strtolower(($provider->name ?? '') . ' ' . ($provider->slug ?? '')),
            'tizzy'
        );

        if ($isTizzy) {
            return [
                'all_plans' => $plans,
                'visible_plans' => $plans,
                'variants' => collect(),
                'selected_variant' => null,
                'filter_menu' => collect(),
            ];
        }

        $planGroups = $plans->groupBy(function ($plan) {
            return (int) ($plan->variant_id ?: 0);
        });

        $variantMenu = $planGroups->keys()->map(function ($variantId) use ($plans, $provider) {
            $variantId = (int) $variantId;
            $plan = $plans->first(function ($row) use ($variantId) {
                return (int) ($row->variant_id ?: 0) === $variantId;
            });
            $variant = optional($plan)->variant;
            $name = trim((string) optional($variant)->name);
            $parent = trim((string) optional(optional($variant)->parent)->name);
            if ($variantId === 0) {
                $name = (($provider->has_variant ?? 'no') === 'yes') ? 'Other' : $provider->name;
            } elseif ($parent !== '' && $name !== '') {
                $name = $parent . ' / ' . $name;
            } elseif ($name === '') {
                $name = $provider->name;
            }

            return [
                'id' => $variantId,
                'name' => $name,
            ];
        })->values();

        $selectedVariant = (int) $request->get('variant', $variantMenu->first()['id'] ?? 0);
        if (!$planGroups->has($selectedVariant)) {
            $selectedVariant = (int) ($variantMenu->first()['id'] ?? 0);
        }

        $filterMenu = $variantMenu->count() > 1
            ? $variantMenu->map(function ($item) use ($provider, $selectedVariant) {
                return [
                    'key' => (string) $item['id'],
                    'name' => $item['name'],
                    'url' => route('crm.providers.plans', ['provider' => $provider, 'variant' => $item['id']]),
                    'active' => (int) $selectedVariant === (int) $item['id'],
                ];
            })
            : collect();

        $visiblePlans = $filterMenu->isEmpty()
            ? $plans
            : $plans->filter(function ($plan) use ($selectedVariant) {
                return (int) ($plan->variant_id ?: 0) === (int) $selectedVariant;
            })->values();

        return [
            'all_plans' => $plans,
            'visible_plans' => $visiblePlans,
            'variants' => $filterMenu->isEmpty() ? collect() : $variantMenu,
            'selected_variant' => $filterMenu->isEmpty() ? null : $selectedVariant,
            'filter_menu' => $filterMenu,
        ];
    }

    protected function activeOnly($query, string $table)
    {
        $connection = $query->getModel()->getConnectionName();

        if (Schema::connection($connection)->hasColumn($table, 'is_active')) {
            return $query->where('is_active', 1);
        }

        if (Schema::connection($connection)->hasColumn($table, 'status')) {
            return $query->whereIn('status', ['active', 1, true, '1']);
        }

        return $query;
    }
}
