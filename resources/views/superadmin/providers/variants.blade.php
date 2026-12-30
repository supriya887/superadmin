@extends('superadmin.layouts.app')

@section('content')
    @php
        $childrenByParent = collect($variants ?? [])->groupBy(function ($item) {
            return $item->parent_variant_id ?: 0;
        });
        $variants_plans = $variants_plans ?? [];
        $mainVariants = $childrenByParent[0] ?? collect();
        $plansByVariant = \App\Models\Plan::query()
            ->where('provider_id', $provider->id)
            ->orderBy('sr_no', 'asc')
            ->get()
            ->groupBy('variant_id');

        $firstMain = $mainVariants->first();
        $firstChildren = $firstMain ? ($childrenByParent[$firstMain->id] ?? collect()) : collect();
        $initialLeaf = $firstChildren->isNotEmpty() ? $firstChildren->first() : $firstMain;
        $initialVariantId = $initialLeaf ? (int) $initialLeaf->id : 0;
        $initialHeading = $firstMain
            ? ($firstChildren->isNotEmpty() ? ($firstMain->name . ' — ' . $initialLeaf->name) : $firstMain->name)
            : $pageTitle;

        $leafPanels = collect();
        foreach ($mainVariants as $mv) {
            $subs = $childrenByParent[$mv->id] ?? collect();
            if ($subs->isNotEmpty()) {
                foreach ($subs as $sv) {
                    $leafPanels->push([
                        'variant' => $sv,
                        'heading' => $mv->name . ' — ' . $sv->name,
                    ]);
                }
            } else {
                $leafPanels->push([
                    'variant' => $mv,
                    'heading' => $mv->name,
                ]);
            }
        }
    @endphp

    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <span>Master</span>
                    <span>/</span>
                    <a href="{{ route('superadmin.providers.index') }}">Provider</a>
                    <span>/</span>
                    <span>{{ $provider->name }}</span>
                </p>
            </div>
            <h2>{{ $provider->name }}</h2>
        </div>

        <div class="back">
            <a href="{{ url('superadmin/plans/add-plan/' . $provider->id . '/' . $initialVariantId) . '?source=provider' }}"
               class="add-credit-btn" id="addPlanDynamicBtn">
                <i data-lucide="plus"></i>
                Add Plan
            </a>

            <a href="javascript:void(0)" class="back-btn" id="addNewVariantBtn">
                <i data-lucide="layers-plus"></i>
                <span>Add Variant</span>
            </a>

            <a href="javascript:void(0)" class="back-btn" id="toggleManageVariantsBtn">
                <i data-lucide="sliders-horizontal"></i>
                <span>Manage Variants</span>
            </a>

            <a href="{{ route('superadmin.providers.index') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back</span>
            </a>
        </div>
    </div>

    <style>
        .variant-pills-wrap {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
            margin: 0 auto 22px;
        }
        .variant-pill-btn {
            padding: 11px 24px;
            border-radius: 999px;
            border: 1.5px solid #e5e7eb;
            background: #ffffff;
            color: #4b5563;
            font-size: 14px;
            font-weight: 500;
            font-family: inherit;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
            transition: all 0.2s ease;
        }
        .variant-pill-btn:hover {
            border-color: #93c5fd;
            color: #111827;
        }
        .variant-pill-btn.active {
            border-color: #147bdc;
            color: #111827;
            font-weight: 600;
            box-shadow: 0 6px 18px rgba(20, 123, 220, 0.18);
        }
        .subvariant-radio-wrap {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 24px;
            margin: 0 auto 26px;
        }
        .subvariant-radio-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            font-size: 15px;
            font-weight: 500;
            color: #64748b;
            user-select: none;
        }
        .subvariant-radio-label input[type="radio"] {
            width: 17px;
            height: 17px;
            accent-color: #075db5;
            cursor: pointer;
            margin: 0;
        }
        .subvariant-radio-label input[type="radio"]:checked + span {
            color: #111827;
            font-weight: 600;
        }
    </style>

    <!--========================
        Plans & Variant Selector (same layout as Tizzy & Google)
    =========================-->
    <section class="plan-section">
        <div class="plan-heading">
            <h2>{{ $provider->name }}</h2>
            <h3 id="activeVariantHeading">{{ $initialHeading }}</h3>
            @if(!empty($provider->description))
                <p>{{ $provider->description }}</p>
            @endif
        </div>

        @if ($mainVariants->isNotEmpty())
            <div class="variant-pills-wrap" id="mainVariantPills">
                @foreach ($mainVariants as $mainVar)
                    @php
                        $mainSubs = $childrenByParent[$mainVar->id] ?? collect();
                    @endphp
                    <button type="button"
                        class="variant-pill-btn {{ $loop->first ? 'active' : '' }}"
                        data-main-id="{{ $mainVar->id }}"
                        data-main-name="{{ $mainVar->name }}"
                        data-has-children="{{ $mainSubs->isNotEmpty() ? '1' : '0' }}">
                        {{ $mainVar->name }}
                    </button>
                @endforeach
            </div>

            @foreach ($mainVariants as $mainVar)
                @php
                    $mainSubs = $childrenByParent[$mainVar->id] ?? collect();
                @endphp
                @if ($mainSubs->isNotEmpty())
                    <div class="subvariant-radio-wrap subvariant-group"
                        id="subvariant-group-{{ $mainVar->id }}"
                        data-parent-id="{{ $mainVar->id }}"
                        style="{{ $loop->first ? '' : 'display: none;' }}">
                        @foreach ($mainSubs as $subVar)
                            <label class="subvariant-radio-label">
                                <input type="radio"
                                    class="subvariant-radio"
                                    name="subvariant_for_{{ $mainVar->id }}"
                                    value="{{ $subVar->id }}"
                                    data-parent-id="{{ $mainVar->id }}"
                                    data-heading="{{ $mainVar->name }} — {{ $subVar->name }}"
                                    @if ($loop->first) checked @endif>
                                <span>{{ $subVar->name }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif
            @endforeach

            @foreach ($leafPanels as $panel)
                @php
                    $leafVar = $panel['variant'];
                    $leafPlans = $plansByVariant->get($leafVar->id, collect());
                    $isInitialPanel = ((int) $leafVar->id === $initialVariantId);
                @endphp
                <div class="variant-plan-panel"
                    id="variant-plan-panel-{{ $leafVar->id }}"
                    data-variant-id="{{ $leafVar->id }}"
                    data-heading="{{ $panel['heading'] }}"
                    style="{{ $isInitialPanel ? '' : 'display: none;' }}">
                    @if ($leafPlans->isEmpty())
                        <div class="common-table-card" style="text-align: center; padding: 32px;">
                            <p style="margin-bottom: 14px; color: #64748b;">No plans found for {{ $leafVar->name }}.</p>
                            <a href="{{ url('superadmin/plans/add-plan/' . $provider->id . '/' . $leafVar->id) . '?source=provider' }}"
                               class="add-credit-btn" style="display: inline-flex;">
                                <i data-lucide="plus"></i>
                                Add Plan
                            </a>
                        </div>
                    @else
                        <div class="plan-grid">
                            @foreach ($leafPlans as $plan)
                                @php
                                    $priceVal = (float) ($plan->price ?? 0);
                                    $formattedPrice = fmod($priceVal, 1.0) == 0.0
                                        ? number_format($priceVal, 0)
                                        : number_format($priceVal, 2);
                                    $infoText = (($plan->billing_cycle ?? '') === 'monthly')
                                        ? 'Per User / Per Month'
                                        : 'Per User / Per Year';
                                    $isHighlighted = (($plan->limited_offer ?? '') === 'yes');
                                @endphp

                                <div class="plan-card plan-card-item {{ $isHighlighted ? 'active-plan' : '' }}" data-id="{{ $plan->id }}">
                                    <div class="plan-card-header">
                                        <h3>{{ $plan->name }}</h3>
                                    </div>

                                    <div class="plan-card-body">
                                        <div class="plan-price">
                                            <strong>₹ {{ $formattedPrice }}</strong>
                                            <span>{{ $infoText }}</span>
                                            <small>GST 18% Additional</small>
                                        </div>

                                        <a href="{{ url('superadmin/plans/edit-plan/' . $provider->id . '/' . $leafVar->id . '/' . $plan->id) . '?source=provider' }}"
                                           class="plan-edit-btn">
                                            Edit
                                        </a>

                                        <ul class="plan-features">
                                            @if (!empty($plan->features))
                                                @foreach (explode('|', $plan->features) as $feature)
                                                    @php $feature = trim($feature); @endphp
                                                    @if ($feature !== '')
                                                        <li>{{ $feature }}</li>
                                                    @endif
                                                @endforeach
                                            @else
                                                <li>No features listed.</li>
                                            @endif
                                        </ul>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        @else
            <div class="common-table-card" style="text-align: center; padding: 32px;">
                <p style="margin-bottom: 0; color: #64748b;">No variants found for this provider.</p>
            </div>
        @endif
    </section>

    <section class="common-table-section" id="manageVariantsSection" style="display: none;">
        <div class="common-table-card">

            <div class="common-table-header approval-header">
                <div class="approval-title">
                    <h3>{{ $pageTitle }} for {{ $provider->name }}</h3>
                    <p id="variantDataRefreshLabel">
                        Last refreshed: <span id="variantDataRefreshTime">Never</span>
                    </p>
                </div>
            </div>

            <div class="approvals-table">
                <table id="variantsTable">
                    <thead>
                        <tr class="table-head">
                            <td>Sr. No.</td>
                            <td>Variant Name</td>
                            <td>Hierarchy</td>
                            <td class="status-col">Status</td>
                            <td class="status-col">Actions</td>
                        </tr>
                    </thead>

                    <tbody class="table-body" id="sortableVariants">
                        @if (empty($variants) || $variants->isEmpty())
                            <tr class="approval-row table-row">
                                <td colspan="5"
                                    style="grid-column: 1 / -1; text-align: center; padding: 24px; color: #6b7280;">
                                    No variants found for this provider.
                                </td>
                            </tr>
                        @else
                            @php
                                $mainSrNo = 1;
                            @endphp
                            @foreach ($childrenByParent[0] ?? collect() as $variant)
                                @php
                                    $hasChildren =
                                        !empty($childrenByParent[$variant->id]) &&
                                        count($childrenByParent[$variant->id]) > 0;
                                    $hasPlans =
                                        !empty($variants_plans) &&
                                        !empty($variants_plans[$variant->id]) &&
                                        count($variants_plans[$variant->id]) > 0;
                                @endphp
                                <tr class="variant-row approval-row table-row" data-variant-id="{{ $variant->id }}"
                                    data-main-id="{{ $variant->id }}" data-parent-id=""
                                    data-order="{{ $variant->variant_order ?? 0 }}">

                                    <td class="tx-id">
                                        <span>{{ $mainSrNo }}</span>
                                    </td>

                                    <td class="contact-info">
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <i data-lucide="grip-vertical" class="handle"
                                                style="cursor: move; width: 16px; height: 16px; color: #6b7280; flex-shrink: 0;"></i>
                                            <div>
                                                <h5>{{ $variant->name }}</h5>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="badge open-tab">Main variant</span>
                                    </td>

                                    <td class="status-col">
                                        @if ($variant->status == 'active')
                                            <span class="badge approved">Active</span>
                                        @else
                                            <span class="badge inactive">Inactive</span>
                                        @endif
                                    </td>

                                    <td class="actions">
                                        @if (!$hasChildren)
                                            <a href="{{ url('superadmin/plans/' . $provider->id . '/' . $variant->id) }}"
                                                class="action-btn" title="View Plans">
                                                <i data-lucide="eye"></i>
                                            </a>
                                            @if (!$hasPlans)
                                                <a href="{{ url('superadmin/plans/' . $provider->id . '/' . $variant->id . '/add') }}"
                                                    class="action-btn" title="Add Plan">
                                                    <i data-lucide="plus"></i>
                                                </a>
                                            @else
                                                <a href="javascript:void(0)" class="action-btn disabled"
                                                    aria-disabled="true" tabindex="-1" onclick="return false;"
                                                    title="This variant is already in use by a plan">
                                                    <i data-lucide="plus"></i>
                                                </a>
                                            @endif
                                        @endif

                                        <a href="javascript:void(0)" class="action-btn edit-variant"
                                            data-id="{{ $variant->id }}" data-provider-id="{{ $provider->id }}"
                                            title="Edit Variant">
                                            <i data-lucide="square-pen"></i>
                                        </a>

                                        @if (!$hasPlans && !$hasChildren)
                                            <a href="javascript:void(0)" class="action-btn delete-variant"
                                                data-id="{{ $variant->id }}" title="Delete Variant">
                                                <i data-lucide="trash-2"></i>
                                            </a>
                                        @endif
                                    </td>
                                </tr>

                                @php
                                    $subSrNo = 1;
                                @endphp
                                @foreach ($childrenByParent[$variant->id] ?? collect() as $subVariant)
                                    @php
                                        $subHasPlans =
                                            !empty($variants_plans) &&
                                            !empty($variants_plans[$subVariant->id]) &&
                                            count($variants_plans[$subVariant->id]) > 0;
                                    @endphp
                                    <tr class="variant-row approval-row table-row" data-variant-id="{{ $subVariant->id }}"
                                        data-main-id="{{ $variant->id }}" data-parent-id="{{ $variant->id }}"
                                        data-order="{{ $subVariant->variant_order ?? 0 }}">

                                        <td class="tx-id">
                                            <span>{{ $mainSrNo . '.' . $subSrNo }}</span>
                                        </td>

                                        <td class="contact-info">
                                            <div style="display: flex; align-items: center; gap: 10px; padding-left: 18px;">
                                                <i data-lucide="grip-vertical" class="handle"
                                                    style="cursor: move; width: 16px; height: 16px; color: #6b7280; flex-shrink: 0;"></i>
                                                <div>
                                                    <h5>{{ $subVariant->name }}</h5>
                                                    <p>Under {{ $variant->name }}</p>
                                                </div>
                                            </div>
                                        </td>

                                        <td>
                                            <span class="badge in-progress">Sub-variant of {{ $variant->name }}</span>
                                        </td>

                                        <td class="status-col">
                                            @if ($subVariant->status == 'active')
                                                <span class="badge approved">Active</span>
                                            @else
                                                <span class="badge inactive">Inactive</span>
                                            @endif
                                        </td>

                                        <td class="actions">
                                            <a href="{{ url('superadmin/plans/' . $provider->id . '/' . $subVariant->id) }}"
                                                class="action-btn" title="View Plans">
                                                <i data-lucide="eye"></i>
                                            </a>

                                            @if (!$subHasPlans)
                                                <a href="{{ url('superadmin/plans/' . $provider->id . '/' . $subVariant->id . '/add') }}"
                                                    class="action-btn" title="Add Plan">
                                                    <i data-lucide="plus"></i>
                                                </a>
                                            @else
                                                <a href="javascript:void(0)" class="action-btn disabled"
                                                    aria-disabled="true" tabindex="-1" onclick="return false;"
                                                    title="This sub-variant is already in use by a plan">
                                                    <i data-lucide="plus"></i>
                                                </a>
                                            @endif

                                            <a href="javascript:void(0)" class="action-btn edit-variant"
                                                data-id="{{ $subVariant->id }}" data-provider-id="{{ $provider->id }}"
                                                title="Edit Variant">
                                                <i data-lucide="square-pen"></i>
                                            </a>

                                            @if (!$subHasPlans)
                                                <a href="javascript:void(0)" class="action-btn delete-variant"
                                                    data-id="{{ $subVariant->id }}" title="Delete Variant">
                                                    <i data-lucide="trash-2"></i>
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                    @php
                                        $subSrNo++;
                                    @endphp
                                @endforeach
                                @php
                                    $mainSrNo++;
                                @endphp
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </div>

        </div>
    </section>

    {{-- Variant Modal --}}
    <div class="credit-modal" id="variantModal" aria-hidden="true">
        <div class="credit-modal-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <h2 id="variantModalLabel">Add/Edit Variant</h2>

            <form id="variantForm">
                @csrf
                <input type="hidden" name="id" id="variantId" value="">
                <input type="hidden" name="provider_id" value="{{ $provider->id }}">
                <input type="hidden" name="parent_variant_id" id="parent_variant_id" value="">
                <input type="hidden" id="main_category_id" value="">

                <div class="form-group">
                    <label for="name">Variant Name <span>*</span></label>
                    <input type="text" id="name" name="name" placeholder="Enter variant name" required>
                    <div class="text-danger" id="error-name"></div>
                </div>

                <div class="form-group">
                    <label>Main Category</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <input type="text" id="main_category_label" value="None (Create as Main category)" readonly>
                        <button type="button" class="chip active" id="chooseMainCategoryBtn"
                            style="white-space: nowrap;">Choose</button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="sub_category_id">Sub Category</label>
                    <select id="sub_category_id" disabled>
                        <option value="">Select Main Category first</option>
                    </select>
                    <small class="form-help">If no sub category is selected, the new variant will be created directly under
                        the selected main category.</small>
                    <div class="text-danger" id="error-parent_variant_id"></div>
                </div>

                <div class="form-group">
                    <label for="v_status">Status <span>*</span></label>
                    <select id="v_status" name="v_status" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <div class="text-danger" id="error-v_status"></div>
                </div>

                <div class="submit-wrap">
                    <button type="submit" class="submit-btn" id="saveVariantBtn">
                        <span class="spinner-border spinner-border-sm" role="status" style="display:none;"
                            id="variantSpinner"></span>
                        Save Variant
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Main Category Picker --}}
    <div class="credit-modal" id="mainCategoryModal" aria-hidden="true">
        <div class="credit-modal-box">
            <button class="credit-close" type="button" data-modal-close>&times;</button>
            <h2 id="mainCategoryModalLabel">Choose Main Category</h2>

            <div class="filter-options" id="mainCategoryList" style="flex-direction: column; margin-top: 16px;">
                <button type="button" class="chip main-category-option" style="text-align: left;" data-id=""
                    data-name="None (Create as Main category)">
                    None (Create as Main category)
                </button>
                @foreach ($rootVariants ?? [] as $rootVariant)
                    <button type="button" class="chip main-category-option" style="text-align: left;"
                        data-id="{{ $rootVariant->id }}" data-name="{{ $rootVariant->name }}">
                        {{ $rootVariant->name }}
                    </button>
                @endforeach
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @php
        $variants_plans = $variants_plans ?? [];
        $variantsForJs = ($variants ?? collect())
            ->map(function ($v) use ($variants_plans) {
                return [
                    'id' => (int) $v->id,
                    'sr_no' => (int) $v->sr_no,
                    'name' => (string) $v->name,
                    'parent_variant_id' => $v->parent_variant_id ? (int) $v->parent_variant_id : null,
                    'status' => (string) $v->status,
                    'variant_order' => $v->variant_order ?? 0,
                    'has_plans' => isset($variants_plans[$v->id]) && count($variants_plans[$v->id]) > 0 ? 1 : 0,
                ];
            })
            ->values();
    @endphp

    <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>

    <script>
        (function() {
            'use strict';

            var variantsData = @json($variantsForJs);
            var saveUrl = @json(route('superadmin.providers.variants.save'));
            var editUrlBase = @json(url('superadmin/providers/variants'));
            var updateOrderUrl = @json(route('superadmin.providers.variants.updateOrder'));
            var csrfToken = @json(csrf_token());

            function updateVariantDataRefreshTime(timeValue) {
                var d = timeValue ? new Date(timeValue) : new Date();

                function pad(n) {
                    return n < 10 ? '0' + n : n;
                }
                var text = d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()) + " " +
                    pad(d.getHours()) + ":" + pad(d.getMinutes()) + ":" + pad(d.getSeconds());
                var el = document.getElementById('variantDataRefreshTime');
                if (el) el.textContent = text;
            }
            window.updateVariantDataRefreshTime = updateVariantDataRefreshTime;

            function showThemeModal(el) {
                if (!el) return;
                el.classList.add('active');
                el.setAttribute('aria-hidden', 'false');
            }

            function hideThemeModal(el) {
                if (!el) return;
                el.classList.remove('active');
                el.setAttribute('aria-hidden', 'true');
            }

            function clearVariantErrors() {
                ['error-name', 'error-parent_variant_id', 'error-v_status'].forEach(function(id) {
                    var el = document.getElementById(id);
                    if (el) el.textContent = '';
                });
            }

            function findVariantById(id) {
                id = parseInt(id, 10);
                for (var i = 0; i < variantsData.length; i++) {
                    if (variantsData[i].id === id) return variantsData[i];
                }
                return null;
            }

            function syncParentVariantId() {
                var subId = document.getElementById('sub_category_id').value;
                var mainId = document.getElementById('main_category_id').value;
                var parent = document.getElementById('parent_variant_id');
                parent.value = subId || mainId || '';
            }

            function loadSubCategories(mainId, selectedSubId) {
                var sub = document.getElementById('sub_category_id');
                var variantId = document.getElementById('variantId').value;
                sub.innerHTML = '';
                if (!mainId) {
                    sub.innerHTML = '<option value="">Select Main Category first</option>';
                    sub.disabled = true;
                    syncParentVariantId();
                    return;
                }
                sub.appendChild(new Option('None (use Main Category)', ''));
                variantsData.forEach(function(v) {
                    if (String(v.parent_variant_id) === String(mainId) && String(variantId) !== String(v.id)) {
                        sub.appendChild(new Option(v.name, v.id));
                    }
                });
                sub.disabled = false;
                if (selectedSubId) sub.value = String(selectedSubId);
                syncParentVariantId();
            }

            function setMainCategory(id, name) {
                document.getElementById('main_category_id').value = id || '';
                document.getElementById('main_category_label').value = name || 'None (Create as Main category)';
                loadSubCategories(id || '', null);
            }

            function resetVariantForm() {
                clearVariantErrors();
                document.getElementById('variantId').value = '';
                document.getElementById('name').value = '';
                document.getElementById('v_status').value = 'active';
                setMainCategory('', 'None (Create as Main category)');
                document.getElementById('variantModalLabel').textContent = 'Add Variant';
            }

            function openVariantModal(title) {
                document.getElementById('variantModalLabel').textContent = title || 'Add/Edit Variant';
                showThemeModal(document.getElementById('variantModal'));
            }

            function applyHierarchyFromParent(parentId) {
                if (!parentId) {
                    setMainCategory('', 'None (Create as Main category)');
                    return;
                }
                var parent = findVariantById(parentId);
                if (!parent) {
                    setMainCategory(parentId, 'Variant #' + parentId);
                    return;
                }
                if (!parent.parent_variant_id) {
                    setMainCategory(parent.id, parent.name);
                    return;
                }
                var main = findVariantById(parent.parent_variant_id);
                setMainCategory(
                    parent.parent_variant_id,
                    main ? main.name : ('Variant #' + parent.parent_variant_id)
                );
                loadSubCategories(parent.parent_variant_id, parent.id);
            }

            function notify(type, msg) {
                if (typeof alertify !== 'undefined') {
                    if (type === 'success') alertify.success(msg);
                    else alertify.error(msg);
                } else {
                    alert(msg);
                }
            }

            document.addEventListener('DOMContentLoaded', function() {
                if (window.lucide) {
                    lucide.createIcons();
                }

                document.querySelectorAll('.credit-modal').forEach(function(modalEl) {
                    modalEl.addEventListener('click', function(e) {
                        if (e.target === modalEl) {
                            hideThemeModal(modalEl);
                        }
                    });
                });

                var addBtn = document.getElementById('addNewVariantBtn');
                if (addBtn) {
                    addBtn.addEventListener('click', function(e) {
                        e.preventDefault();
                        resetVariantForm();
                        openVariantModal('Add Variant');
                    });
                }

                var chooseBtn = document.getElementById('chooseMainCategoryBtn');
                if (chooseBtn) {
                    chooseBtn.addEventListener('click', function() {
                        showThemeModal(document.getElementById('mainCategoryModal'));
                    });
                }

                document.addEventListener('click', function(e) {
                    var mainOpt = e.target.closest('.main-category-option');
                    if (mainOpt) {
                        setMainCategory(mainOpt.getAttribute('data-id') || '', mainOpt.getAttribute(
                            'data-name') || '');
                        hideThemeModal(document.getElementById('mainCategoryModal'));
                        return;
                    }

                    var editBtn = e.target.closest('.edit-variant');
                    if (editBtn) {
                        e.preventDefault();
                        e.stopPropagation();
                        var id = editBtn.getAttribute('data-id');
                        clearVariantErrors();
                        var spinner = document.getElementById('variantSpinner');
                        if (spinner) spinner.style.display = 'inline-block';

                        fetch(editUrlBase + '/' + id + '/edit', {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            credentials: 'same-origin'
                        }).then(function(r) {
                            if (!r.ok) throw new Error('Failed to load variant.');
                            return r.json();
                        }).then(function(variant) {
                            document.getElementById('variantId').value = variant.id;
                            document.getElementById('name').value = variant.name || '';
                            document.getElementById('v_status').value = variant.status ||
                                'active';
                            applyHierarchyFromParent(variant.parent_variant_id || null);
                            openVariantModal('Edit Variant');
                        }).catch(function(err) {
                            notify('error', err.message || 'Failed to load variant.');
                        }).finally(function() {
                            if (spinner) spinner.style.display = 'none';
                        });
                        return;
                    }

                    var delBtn = e.target.closest('.delete-variant');
                    if (delBtn) {
                        e.preventDefault();
                        var delId = delBtn.getAttribute('data-id');
                        var doDelete = function() {
                            var body = new FormData();
                            body.append('_token', csrfToken);
                            body.append('id', delId);
                            body.append('status', 'deleted');
                            fetch(saveUrl, {
                                method: 'POST',
                                body: body,
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                credentials: 'same-origin'
                            }).then(function(r) {
                                return r.json();
                            }).then(function(res) {
                                if (res.success) {
                                    notify('success', res.message || 'Deleted.');
                                    setTimeout(function() {
                                        window.location.reload();
                                    }, 500);
                                } else {
                                    notify('error', res.message || 'Delete failed.');
                                }
                            }).catch(function() {
                                notify('error', 'Delete failed.');
                            });
                        };
                        if (window.Swal) {
                            Swal.fire({
                                title: 'Delete variant?',
                                text: 'This cannot be undone.',
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonText: 'Yes, delete'
                            }).then(function(result) {
                                if (result.isConfirmed) doDelete();
                            });
                        } else if (confirm('Delete this variant?')) {
                            doDelete();
                        }
                    }
                });

                var subSelect = document.getElementById('sub_category_id');
                if (subSelect) subSelect.addEventListener('change', syncParentVariantId);

                var form = document.getElementById('variantForm');
                if (form) {
                    form.addEventListener('submit', function(e) {
                        e.preventDefault();
                        clearVariantErrors();
                        syncParentVariantId();

                        var btn = document.getElementById('saveVariantBtn');
                        var spinner = document.getElementById('variantSpinner');
                        if (btn) btn.disabled = true;
                        if (spinner) spinner.style.display = 'inline-block';

                        var body = new FormData(form);
                        if (!document.getElementById('variantId').value) {
                            body.set('id', '');
                        }

                        fetch(saveUrl, {
                            method: 'POST',
                            body: body,
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            credentials: 'same-origin'
                        }).then(function(r) {
                            return r.json();
                        }).then(function(res) {
                            if (res.error) {
                                if (res.name) document.getElementById('error-name')
                                    .textContent = res.name;
                                if (res.parent_variant_id) document.getElementById(
                                        'error-parent_variant_id').textContent = res
                                    .parent_variant_id;
                                if (res.v_status) document.getElementById('error-v_status')
                                    .textContent = res.v_status;
                                if (res.provider_id) notify('error', res.provider_id);
                                return;
                            }
                            if (res.success) {
                                notify('success', res.message || 'Saved successfully.');
                                hideThemeModal(document.getElementById('variantModal'));
                                setTimeout(function() {
                                    window.location.reload();
                                }, 600);
                            } else {
                                notify('error', res.message || 'Save failed.');
                            }
                        }).catch(function() {
                            notify('error', 'Save failed.');
                        }).finally(function() {
                            if (btn) btn.disabled = false;
                            if (spinner) spinner.style.display = 'none';
                        });
                    });
                }

                // Sortable (optional — must not break Add/Edit if jQuery UI fails)
                if (window.jQuery && jQuery.fn && typeof jQuery.fn.sortable === 'function') {
                    try {
                        function getVariantGroup(row) {
                            var rows = row;
                            if (!row.data('parent-id')) {
                                var mainId = row.data('variant-id');
                                row.nextAll('tr.variant-row').each(function() {
                                    var child = jQuery(this);
                                    if (child.data('parent-id') == mainId) {
                                        rows = rows.add(child);
                                    } else if (!child.data('parent-id')) {
                                        return false;
                                    }
                                });
                            }
                            return rows;
                        }

                        function updateVariantOrder() {
                            var orderPayload = [];
                            var mainIndex = 1;
                            var subIndex = 1;
                            var currentMain = null;
                            jQuery('#sortableVariants > tr.variant-row').each(function() {
                                var row = jQuery(this);
                                var id = row.data('variant-id');
                                var parentId = row.data('parent-id');
                                if (!parentId) {
                                    currentMain = id;
                                    subIndex = 1;
                                    orderPayload.push({
                                        id: id,
                                        sr_no: mainIndex,
                                        parent_variant_id: null
                                    });
                                    mainIndex++;
                                } else {
                                    orderPayload.push({
                                        id: id,
                                        sr_no: subIndex,
                                        parent_variant_id: currentMain
                                    });
                                    subIndex++;
                                }
                            });

                            jQuery.ajax({
                                url: updateOrderUrl,
                                type: 'POST',
                                data: {
                                    _token: csrfToken,
                                    variants: orderPayload
                                },
                                dataType: 'json',
                                success: function(res) {
                                    if (res.success) notify('success',
                                    'Order updated successfully');
                                    else notify('error', res.message || 'Order update failed');
                                },
                                error: function() {
                                    notify('error', 'Order update failed');
                                }
                            });
                        }

                        jQuery('#sortableVariants').sortable({
                            handle: '.handle',
                            items: '> tr.variant-row',
                            axis: 'y',
                            helper: function(e, item) {
                                var group = getVariantGroup(item);
                                var helper = jQuery('<tbody />');
                                group.clone().appendTo(helper);
                                return jQuery('<table />').append(helper);
                            },
                            start: function(e, ui) {
                                var group = getVariantGroup(ui.item);
                                ui.item.data('group', group);
                                group.not(ui.item).hide();
                                var height = 0;
                                group.each(function() {
                                    height += jQuery(this).outerHeight();
                                });
                                ui.placeholder.height(height);
                            },
                            sort: function(e, ui) {
                                ui.placeholder.height(ui.helper.outerHeight());
                            },
                            stop: function(e, ui) {
                                var group = ui.item.data('group');
                                if (group && group.length > 1) {
                                    var last = ui.item;
                                    group.not(ui.item).each(function() {
                                        jQuery(this).show();
                                        last.after(jQuery(this));
                                        last = jQuery(this);
                                    });
                                }
                                jQuery('#sortableVariants').sortable('refresh');
                                updateVariantOrder();
                            }
                        });
                    } catch (err) {
                        console.warn('Variant sortable init failed', err);
                    }
                }
                var addPlanBaseUrl = @json(url('superadmin/plans/add-plan/' . $provider->id));

                function activatePlanPanel(variantId, headingText) {
                    jQuery('.variant-plan-panel').hide();
                    jQuery('#variant-plan-panel-' + variantId).show();
                    if (headingText) {
                        jQuery('#activeVariantHeading').text(headingText);
                    }
                    jQuery('#addPlanDynamicBtn').attr('href', addPlanBaseUrl + '/' + variantId + '?source=provider');
                    if (window.lucide) {
                        lucide.createIcons();
                    }
                }

                jQuery(document).on('click', '.variant-pill-btn', function() {
                    var $btn = jQuery(this);
                    var mainId = $btn.data('main-id');
                    var mainName = $btn.data('main-name');
                    var hasChildren = String($btn.data('has-children')) === '1';

                    jQuery('.variant-pill-btn').removeClass('active');
                    $btn.addClass('active');

                    jQuery('.subvariant-group').hide();
                    if (hasChildren) {
                        var $group = jQuery('#subvariant-group-' + mainId);
                        $group.show();
                        var $checked = $group.find('.subvariant-radio:checked');
                        if (!$checked.length) {
                            $checked = $group.find('.subvariant-radio').first().prop('checked', true);
                        }
                        if ($checked.length) {
                            activatePlanPanel($checked.val(), $checked.data('heading'));
                        }
                    } else {
                        activatePlanPanel(mainId, mainName);
                    }
                });

                jQuery(document).on('change', '.subvariant-radio', function() {
                    var $radio = jQuery(this);
                    activatePlanPanel($radio.val(), $radio.data('heading'));
                });

                jQuery('#toggleManageVariantsBtn').on('click', function() {
                    jQuery('#manageVariantsSection').slideToggle(200);
                });
            });
        })();
    </script>
@endpush
