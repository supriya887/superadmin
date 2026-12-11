<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BlogController extends Controller
{
    // 1. List View
    public function index()
    {
        $pageTitle = 'Blogs & Articles';
        $blogs = Blog::orderBy('id', 'desc')->get();

        return view('superadmin.blogs.index', compact('pageTitle', 'blogs'));
    }

    // 2. Create / Edit Form View
    public function form($id = null)
    {
        $update = $id ? Blog::findOrFail($id) : null;
        $title = $update ? 'Edit Blog' : 'Add New Blog';
        $pageTitle = $update ? 'Edit Blog' : 'Add Blog';

        return view('superadmin.blogs.form', compact('title', 'pageTitle', 'update'));
    }

    // 3. Save (Create & Update via AJAX formSubmit)
    public function save(Request $request)
    {
        $id = $request->input('id');

        $rules = [
            'title'             => 'required|string|max:255',
            'slug'              => 'nullable|string|max:255|unique:pgsql_product.blogs,slug,' . ($id ?: 'NULL') . ',id',
            'category'          => 'nullable|string|max:100',
            'author_name'       => 'nullable|string|max:150',
            'status2'           => 'required|in:active,inactive',
            'short_description' => 'nullable|string',
            'content'           => 'required|string',
            'meta_title'        => 'nullable|string|max:255',
            'meta_description'  => 'nullable|string',
            'featured_image'    => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            // 200 + error flags so shared formSubmit() can paint field errors
            return response()->json(array_merge([
                'status' => false,
                'error'  => true,
                'errors' => $validator->errors(),
            ], $validator->errors()->toArray()));
        }

        $content = trim((string) $request->input('content', ''));
        // Treat empty Summernote placeholder as empty
        if ($content === '' || $content === '<p><br></p>' || $content === '<p></p>') {
            return response()->json([
                'status'  => false,
                'error'   => true,
                'content' => ['Description / content is required.'],
                'errors'  => ['content' => ['Description / content is required.']],
            ]);
        }

        $blog = $id ? Blog::findOrFail($id) : new Blog();

        $slug = $request->filled('slug')
            ? Str::slug($request->input('slug'))
            : Str::slug($request->input('title'));

        // Ensure unique slug when auto-generated
        if (!$id && Blog::where('slug', $slug)->exists()) {
            $slug .= '-' . time();
        }

        $blog->title             = $request->input('title');
        $blog->slug              = $slug;
        $blog->category          = $request->input('category');
        $blog->author_name       = $request->input('author_name') ?: 'Tizzy Cloud Team';
        $blog->status            = $request->input('status2');
        $blog->short_description = $request->input('short_description');
        $blog->content           = $content;
        $blog->meta_title        = $request->input('meta_title');
        $blog->meta_description  = $request->input('meta_description');
        if (!$id && empty($blog->published_at) && $blog->status === 'active') {
            $blog->published_at = now();
        }

        if ($request->hasFile('featured_image')) {
            if ($blog->featured_image && Storage::disk('public')->exists($blog->featured_image)) {
                Storage::disk('public')->delete($blog->featured_image);
            }
            $blog->featured_image = $request->file('featured_image')->store('blogs', 'public');
        }

        $blog->save();

        $message = $id ? 'Blog updated successfully!' : 'Blog created successfully!';

        return response()->json([
            'status'  => true,
            'success' => $message,
            'message' => $message, 
        ]);
    }

    // 4. Delete
    public function destroy($id)
    {
        $blog = Blog::findOrFail($id);

        if ($blog->featured_image && Storage::disk('public')->exists($blog->featured_image)) {
            Storage::disk('public')->delete($blog->featured_image);
        }

        $blog->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Blog deleted successfully!',
        ]);
    }
}