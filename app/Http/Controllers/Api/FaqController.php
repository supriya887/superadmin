<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Models\FaqCategory;
use Illuminate\Http\Request;

class FaqController extends Controller
{
    // 1. GET /api/faqs?audience=partner&category=subscriptions
    public function index(Request $request)
    {
        $audience = $request->query('audience', 'all');
        $categorySlug = $request->query('category');

        $query = Faq::with('category:id,slug,name,display_order')
            ->where('is_active', true)
            ->forAudience($audience);

        if ($categorySlug) {
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug);
            });
        }

        $faqs = $query->orderBy('display_order', 'asc')->get();

        return response()->json([
            'success' => true,
            'count'   => $faqs->count(),
            'data'    => $faqs,
        ]);
    }

    // 2. GET /api/faqs/categories
    public function categories()
    {
        $categories = FaqCategory::where('is_active', true)
            ->orderBy('display_order', 'asc')
            ->get(['id', 'slug', 'name', 'display_order']);

        return response()->json([
            'success' => true,
            'data'    => $categories,
        ]);
    }

    // 3. GET /api/faqs/search?q=google+cancel&audience=partner
    public function search(Request $request)
    {
        $request->validate(['q' => 'required|string|min:1']);

        $term = $request->query('q');
        $audience = $request->query('audience', 'all');

        $faqs = Faq::with('category:id,slug,name')
            ->where('is_active', true)
            ->forAudience($audience)
            ->whereRaw("search_vector @@ websearch_to_tsquery('english', ?)", [$term])
            ->orderByRaw("ts_rank(search_vector, websearch_to_tsquery('english', ?)) DESC", [$term])
            ->get();

        return response()->json([
            'success' => true,
            'count'   => $faqs->count(),
            'data'    => $faqs,
        ]);
    }

    // 4. GET /api/faqs/{id}
    public function show($id)
    {
        $faq = Faq::with('category:id,slug,name')
            ->where('is_active', true)
            ->find($id);

        if (!$faq) {
            return response()->json(['success' => false, 'message' => 'FAQ not found'], 404);
        }

        return response()->json(['success' => true, 'data' => $faq]);
    }
}