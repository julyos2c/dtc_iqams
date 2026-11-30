<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $labels = [
            'admin' => 'Administrators',
            'instructor' => 'Teaching Personnel',
            'staff' => 'Non-Teaching Personnel',
            'student' => 'Students',
        ];
        $order = array_flip(array_keys($labels));
        $roles = Role::withCount('users')->get()->sortBy(fn ($role) => $order[$role->name] ?? PHP_INT_MAX);
        $tabs = $labels;
        unset($tabs['admin']);
        if (User::doesntHave('roles')->exists()) {
            $tabs['unassigned'] = 'Unassigned accounts';
        }
        $group = $request->query('group', 'instructor');
        if ($group === 'admin') {
            return redirect()->route('roles.index');
        }
        abort_unless(is_string($group) && isset($tabs[$group]), 404);
        $query = $group === 'unassigned' ? User::doesntHave('roles')
            : User::whereHas('roles', fn ($query) => $query->where('name', $group));
        $users = $query->orderBy('name')->orderBy('id')->paginate(20, ['name', 'username'])
            ->appends(['group' => $group])->fragment('user-accounts');

        return view('roles.index', compact('roles', 'group', 'labels', 'tabs', 'users'));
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
    }

    /**
     * Display the specified resource.
     */
    public function show(Role $role)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Role $role)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Role $role)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Role $role)
    {
        //
    }
}
