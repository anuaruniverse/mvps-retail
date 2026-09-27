<?php

namespace App\Http\Controllers;

use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BarcodeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|View
    {
        $data = $request->validate(['barcode' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/D']]);
        $variant = ProductVariant::with('product')->where('barcode', $data['barcode'])->where('status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))->first();
        if ($variant) {
            return redirect()->route('products.show', $variant->product)->with('status', 'Найден вариант: '.$variant->size.' / '.$variant->color.' · '.$variant->sku);
        }

        return view('catalog.barcode', ['barcode' => $data['barcode']]);
    }
}
