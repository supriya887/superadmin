<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Provider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ProviderController extends Controller
{
    public function index(Request $request): JsonResponse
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

    public function plans(Request $request, $provider): JsonResponse
    {
        $providerModel = $provider instanceof Provider
            ? $provider
            : Provider::query()->whereKey((int) $provider)->firstOrFail();

        $query = Plan::query()
            ->with(['category', 'variant.parent'])
            ->where('provider_id', $providerModel->id)
            ->orderBy('sr_no')
            ->orderBy('id');

        if (!$request->boolean('all')) {
            $this->activeOnly($query, 'plans');
        }

        $plans = $query->get();
        $isTizzy = str_contains(
            strtolower(($providerModel->name ?? '') . ' ' . ($providerModel->slug ?? '')),
            'tizzy'
        );

        $variants = collect();
        $selectedVariant = null;

        if (!$isTizzy) {
            $planGroups = $plans->groupBy(function ($plan) {
                return (int) ($plan->variant_id ?: 0);
            });

            $variants = $planGroups->keys()->map(function ($variantId) use ($plans, $providerModel) {
                $variantId = (int) $variantId;
                $plan = $plans->first(function ($row) use ($variantId) {
                    return (int) ($row->variant_id ?: 0) === $variantId;
                });
                $variant = optional($plan)->variant;
                $name = trim((string) optional($variant)->name);
                $parent = trim((string) optional(optional($variant)->parent)->name);

                if ($variantId === 0) {
                    $name = (($providerModel->has_variant ?? 'no') === 'yes')
                        ? 'Other'
                        : (string) $providerModel->name;
                } elseif ($parent !== '' && $name !== '') {
                    $name = $parent . ' / ' . $name;
                } elseif ($name === '') {
                    $name = (string) $providerModel->name;
                }

                return [
                    'id' => $variantId,
                    'name' => $name,
                ];
            })->values();

            if ($variants->count() <= 1) {
                $variants = collect();
            } else {
                $selectedVariant = (int) $request->get('variant', $variants->first()['id'] ?? 0);
                if (!$planGroups->has($selectedVariant)) {
                    $selectedVariant = (int) ($variants->first()['id'] ?? 0);
                }
                $plans = $plans->filter(function ($plan) use ($selectedVariant) {
                    return (int) ($plan->variant_id ?: 0) === $selectedVariant;
                })->values();
            }
        }

        $plansOut = $plans->map(function (Plan $plan) {
            $rate = (float) ($plan->actual_price > 0
                ? $plan->actual_price
                : ($plan->price > 0 ? $plan->price : 0));
            $billingCycle = strtolower(trim((string) ($plan->billing_cycle ?? 'yearly')));
            $quotePeriod = $billingCycle === 'monthly' ? 'Monthly' : 'Yearly';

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
                'billing_cycle' => $billingCycle !== '' ? $billingCycle : 'yearly',
                'quote_period' => $quotePeriod,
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
                'variants' => $variants->values(),
                'selected_variant' => $selectedVariant,
                'plans' => $plansOut,
            ],
        ]);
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
