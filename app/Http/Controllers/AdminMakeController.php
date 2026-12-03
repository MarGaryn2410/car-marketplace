<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminMakeRequest;
use App\Models\Make;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminMakeController extends Controller
{
    public function index(): View
    {
        return view('listings.admin-makes', ['makes' => Make::withCount('carModels')->orderBy('name')->orderBy('id')->paginate(20)]);
    }

    public function store(AdminMakeRequest $request): RedirectResponse
    {
        $make = Make::create($request->validated());

        return redirect()->route('admin.makes.edit', $make)->with('status', 'Make added. You can now add its models.');
    }

    public function edit(Make $make): View
    {
        return view('listings.admin-make-edit', [
            'make' => $make,
            'carModels' => $make->carModels()->orderBy('name')->orderBy('id')->paginate(20),
        ]);
    }

    public function update(AdminMakeRequest $request, Make $make): RedirectResponse
    {
        $make->update($request->validated());

        return redirect()->route('admin.makes.edit', $make)->with('status', 'Make updated. Existing adverts are retained.');
    }
}
