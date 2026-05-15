<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;

class UploadController extends Controller
{
    public function uploadImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        if ($request->hasFile('image')) {
            // Upload lên Cloudinary
            $uploadedFileUrl = Cloudinary::upload($request->file('image')->getRealPath())->getSecurePath();

            return response()->json([
                'success' => true,
                'message' => 'Image uploaded to Cloudinary successfully',
                'image_url' => $uploadedFileUrl
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'No image file found'
        ], 400);
    }
}
