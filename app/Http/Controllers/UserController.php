<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\User;
use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->input('search');

        $query = User::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%$search%")
                    ->orWhere('email', 'like', "%$search%");
            });
        }

        $users = $query->paginate(10);

        foreach ($users as $user) {
            $user->roles = $user->roles->pluck('name');
        };


        return response()->json($users);
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //

    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
        $validator = Validator::make($request->all(), [
            'name' => 'required',
            'email' => 'required|email|unique:users',
            'password' => 'required',
            'confirm_password' => 'required|same:password',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'validation error',
                'errors' => $validator->errors()
            ], 400);
        }
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'avatar' => 'https://png.pngtree.com/png-vector/20220709/ourmid/pngtree-businessman-user-avatar-wearing-suit-with-red-tie-png-image_5809521.png',
        ]);
        $user->assignRole($request->role);
        return response()->json([
            'status' => true,
            'message' => 'User created successfully',
            'data' => $user
        ], 200);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
        $user =  User::find($id);
        $user->roles->first()->name;
        $user->permissions = $user->getAllPermissions()->pluck('name');
        return response()->json([
            'status' => true,
            'message' => 'User found',
            'data' =>  $user
        ]);
    }

    public function showMe()
    {
        $_user = Auth::user();
        $user = User::find($_user->id);
        $user->roles->first()->name;
        $user->permissions = $user->getAllPermissions()->pluck('name');
        return response()->json([
            'status' => true,
            'message' => 'User found',
            'data' =>  $user
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
        $user = User::find($id);

        if (!$user) {
            response()->json([
                'status' => false,
                'message' => 'User not found'
            ], 404);
        }

        $validatedData = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $user->id,
            'phone_number' => 'sometimes|string|max:255',
        ]);
        $user->update($validatedData);

        return response()->json([
            'status' => true,
            'message' => 'User updated successfully',
            'data' => $user
        ]);
    }


    public function updateMe(Request $request)
    {
        $_user = Auth::user();
        $user = User::find($_user->id);
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ], 404);
        }
        if ($request->hasFile('avatar')) {
            $uploadedFileUrl = Cloudinary::upload($request->file('avatar')->getRealPath())->getSecurePath();
            $user->avatar = $uploadedFileUrl;
        }
        $user->update($request->except('avatar'));
        return response()->json([
            'status' => true,
            'message' => 'User updated successfully',
            'data' => $user
        ], 200);
    }



    public function updateUserById(Request $request, string $id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ], 404);
        }
        $user->update($request->all());
        return response()->json([
            'status' => true,
            'message' => 'User updated successfully',
            'data' => $user
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ], 404);
        }
        $user->delete();
        return response()->json([
            'status' => true,
            'message' => 'User deleted successfully'
        ], 200);
    }
    /**
     * Handle Google OAuth login
     */
    public function loginWithGoogle(Request $request)
    {
        try {
            $request->validate([
                'iss' => 'required|string',
                'email' => 'required|email',
                'email_verified' => 'required|boolean',
                'name' => 'required|string',
                'picture' => 'required|string',
                'given_name' => 'required|string',
                'family_name' => 'required|string'
            ]);

            if (!$request->email_verified) {
                return response()->json([
                    'status' => false,
                    'message' => 'Email not verified with Google'
                ], 400);
            }

            // Find or create user
            $user = User::firstOrCreate(
                ['email' => $request->email],
                [
                    'name' => $request->name,
                    'password' => Hash::make($request->email), // Generate random secure password
                    'avatar' => $request->picture
                ]
            );

            // Ensure user has role
            if (!$user->hasRole('User')) {
                $user->assignRole('User');
            }

            // Generate token and get permissions
            $token = $user->createToken("API TOKEN", ['*'], null)->plainTextToken;
            $permissions = $user->getAllPermissions()->pluck('name');

            return response()->json([
                'status' => true,
                'message' => 'User Logged In Successfully',
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => $user,
                'role' => $user->roles->first()->name,
                'permissions' => $permissions
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    public function login(Request $request)
    {
        try {
            $validateUser = Validator::make(
                $request->all(),
                [
                    'email' => 'required|email',
                    'password' => 'required'
                ]
            );



            if ($validateUser->fails()) {
                return response()->json([
                    'status' => false,
                    'message' => 'validation error',
                    'errors' => $validateUser->errors()
                ], 400);
            }

            if (!Auth::attempt($request->only(['email', 'password']))) {
                return response()->json([
                    'status' => false,
                    'message' => 'Email & Password does not match with our record.',
                ], 400);
            }

            $user = User::where('email', $request->email)->first();


            if ($user->is_block) {
                return response()->json([
                    'status' => false,
                    'message' => 'Tài khoản đã bị khóa, vui lòng liên hệ admin để được hỗ trợ',
                ], 400);
            }
            $token = $user->createToken("API TOKEN", ['*'], null)->plainTextToken;
            $user->permissions = $user->getAllPermissions()->pluck('name');
            return response()->json([
                'status' => true,
                'message' => 'User Logged In Successfully',
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => $user,
                'role' => $user->roles->first() ? $user->roles->first()->name : null,
                'permissions' => $user->permissions
            ], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'status' => false,
                'message' => $th->getMessage()
            ], 400);
        }
    }
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required',
            'email' => 'required|email|unique:users',
            'password' => 'required',
            'confirm_password' => 'required|same:password',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'validation error',
                'errors' => $validator->errors()
            ], 400);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'avatar' => 'https://png.pngtree.com/png-vector/20220709/ourmid/pngtree-businessman-user-avatar-wearing-suit-with-red-tie-png-image_5809521.png',
        ]);
        $user->assignRole('user');
        return response()->json([
            'status' => true,
            'message' => 'Tạo tài khoản thành công',
        ], 200);
    }


    // block account
    public function blockAccount(Request $request, $id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ], 404);
        }
        $user->update([
            'is_block' => true
        ]);
        return response()->json([
            'status' => true,
            'message' => 'User blocked successfully',
            'user' => $user
        ], 200);
    }
    // unblock account
    public function unblockAccount(Request $request, $id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ], 404);
        }
        $user->update([
            'is_block' => false
        ]);
        return response()->json([
            'status' => true,
            'message' => 'User unblocked successfully',
            'user' => $user
        ], 200);
    }
}
