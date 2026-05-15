<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\News;
use Illuminate\Http\Request;
use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;
use Illuminate\Support\Str;


class NewsController extends Controller
{
    // GET /api/news
    public function index(Request $request)
    {
        $limit = $request->input('limit', 10);
        $search = $request->input('search');

        $query = News::query();
        // Check if user is super-admin
        if (!auth()->user() || auth()->user()->roles->first()->name !== 'super-admin') {
            $query->where('status', 'published');
        }

        if ($search) {
            $query->where('title', 'like', '%' . $search . '%');
        }

        $news = $query->orderBy('created_at', 'desc')->paginate($limit);

        return response()->json($news);
    }

    // GET /api/news/{slug}
    public function show($slug)
    {
        $news = News::where('slug', $slug)->where('status', 'published')->firstOrFail();
        return response()->json($news);
    }


    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string',
            'content' => 'required|string',
            'thumbnail' => 'required|image|mimes:jpg,jpeg,png|max:2048',
            'status' => 'in:draft,published',
        ]);


        $slug = Str::slug($request->input('title'));


        if (News::where('slug', $slug)->exists()) {
            return response()->json(['message' => 'Đường dẫn đã tồn tại'], 400);
        }

        // Upload ảnh lên Cloudinary
        $uploadedFileUrl = Cloudinary::upload($request->file('thumbnail')->getRealPath())->getSecurePath();

        // Lưu vào DB
        $news = News::create([
            'title' => $request->input('title'),
            'content' => $request->input('content'),
            'slug' => $slug,
            'thumbnail' => $uploadedFileUrl,
            'status' => $request->input('status', 'published'),
        ]);

        return response()->json([
            'message' => 'News created successfully',
            'data' => $news
        ]);
    }


    // Cập nhật tin tức
    public function update(Request $request, $id)
    {
        $news = News::where('slug', $id)->where('status', 'published')->firstOrFail();

        $request->validate([
            'title' => 'sometimes|string',
            'content' => 'sometimes|string',
            'thumbnail' => 'nullable|image|max:2048'
        ]);

        if ($request->hasFile('thumbnail')) {
            $uploaded = Cloudinary::upload($request->file('thumbnail')->getRealPath());
            $news->thumbnail = $uploaded->getSecurePath();
        }

        if ($request->filled('title')) {
            $news->title = $request->input('title');
            $news->slug = Str::slug($request->input('title'));
        }

        if ($request->filled('content')) {
            $news->content = $request->input('content');
        }

        $news->save();

        return response()->json($news);
    }

    // Xoá tin tức
    public function destroy($id)
    {
        $news = News::findOrFail($id);
        $news->delete();

        return response()->json(['message' => 'Deleted successfully']);
    }


    // chuyển bài viết về draft
    public function toDraft($id)
    {
        $news = News::findOrFail($id);
        $news->status = 'draft';
        $news->save();

        return response()->json($news);
    }

    // chuyển bài viết về published
    public function toPublished($id)
    {
        $news = News::findOrFail($id);
        $news->status = 'published';
        $news->save();

        return response()->json($news);
    }
}
