<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminCarModelRequest;
use App\Models\CarModel;
use App\Models\Make;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminCarModelController extends Controller
{
    public function create(Make $make): View
    {
        return view('listings.admin-model-edit', ['make' => $make, 'carModel' => null]);
    }

    public function store(AdminCarModelRequest $request, Make $make): RedirectResponse
    {
        $make->carModels()->create($request->safe()->only(['name', 'is_active']));

        return redirect()->route('admin.makes.edit', $make)->with('status', 'Model added.');
    }

    public function edit(Make $make, CarModel $carModel): View
    {
        return view('listings.admin-model-edit', ['make' => $make, 'carModel' => $carModel]);
    }

    public function update(AdminCarModelRequest $request, Make $make, CarModel $carModel): RedirectResponse
    {
        $carModel->update($request->safe()->only(['name', 'is_active']));

        return redirect()->route('admin.makes.edit', $make)->with('status', 'Model updated. Existing adverts are retained.');
    }
}
