<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use App\Models\Role;
class roleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($request->input('page')) {
            $roles = Role::with('permissions')->paginate(10);
            return response()->json($roles);
        } else {
            $roles = Role::with('permissions')->get();
            return response()->json($roles);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'permissions' => 'required|array',
        ]);
    
        // Tạo role
        $role = Role::create([
            'name' => $request->name,
            'guard_name' => 'web', // nếu bạn dùng sanctum
        ]);
    
        // Lấy danh sách permission theo ID (ép sang int)
        $permissionIds = array_map('intval', $request->permissions);
        $permissions = Permission::whereIn('id', $permissionIds)->get();
    
        // Gán quyền
        $role->syncPermissions($permissions);
    
        return response()->json($role, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
        $role = Role::find($id);
        $role->permissions = $role->permissions;
        return response()->json($role);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //validate the request
        $request->validate([
            'name' => 'required|string|max:255',
            'permissions' => 'required|array',
        ]);

        $role = Role::find($id);
        $role->update($request->all());
        $role->syncPermissions($request->permissions);
        return response()->json($role);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
        $role = Role::find($id);
        $role->delete();
        return response()->json(null, 204);
    }
}   
