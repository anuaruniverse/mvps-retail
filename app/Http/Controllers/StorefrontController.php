<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Category;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\InventoryQueryService;
use App\Services\OnlineOrderService;
use App\Support\IntegerMoney;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StorefrontController extends Controller
{
    private function shop(Request $request)
    {
        return $request->attributes->get('storefront');
    }

    private function cartKey(Request $request): string
    {
        return 'shop.'.$this->shop($request)->id.'.cart';
    }

    private function expire(Request $request): void
    {
        OnlineOrder::where('storefront_id', $this->shop($request)->id)->where('status', 'reserved')->where('expires_at', '<=', now())->limit(100)->get()->each(fn ($order) => app(OnlineOrderService::class)->expire($order));
    }

    public function index(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'integer', 'min:1']]);
        $shop = $this->shop($request);
        $this->expire($request);
        $products = Product::with(['primaryImage', 'variants' => fn ($q) => $q->where('status', 'active')])->where('status', 'active')->whereHas('variants', fn ($q) => $q->where('status', 'active'))
            ->when($data['q'] ?? null, fn ($q, $search) => $q->where('name', 'like', '%'.$search.'%'))->when($data['category'] ?? null, fn ($q, $category) => $q->where('category_id', $category))->latest('id')->paginate(12)->withQueryString();
        $stocks = app(InventoryQueryService::class)->variants($shop->inventory_location_id)->whereIn('product_id', $products->pluck('id'))->get()->keyBy('id');

        return view('shop.index', compact('shop', 'products', 'stocks') + ['categories' => Category::where('status', 'active')->orderBy('name')->get()]);
    }

    public function product(Request $request, string $shop, int $product)
    {
        $shop = $this->shop($request);
        $this->expire($request);
        $product = Product::with('images')->where('status', 'active')->findOrFail($product);
        $variants = app(InventoryQueryService::class)->variants($shop->inventory_location_id)->where('product_id', $product->id)->where('product_variants.status', 'active')->get();

        // Only public fields enter the browser; never serialize whole catalog models.
        $choices = $variants->map(fn ($variant) => ['id' => $variant->id, 'size' => $variant->size, 'color' => $variant->color, 'price' => Money::format($variant->selling_price), 'available' => max(0, (int) $variant->available)])->values()->all();

        return view('shop.product', compact('shop', 'product', 'variants', 'choices'));
    }

    public function image(Request $request, string $shop, int $image)
    {
        $image = ProductImage::whereHas('product', fn ($q) => $q->where('status', 'active'))->findOrFail($image);

        return Storage::disk($image->disk)->response($image->path, null, ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function add(Request $request)
    {
        $data = $request->validate(['variant_id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:1', 'max:100']]);
        $cart = $request->session()->get($this->cartKey($request), []);
        $quantity = ($cart[$data['variant_id']]['quantity'] ?? 0) + (int) $data['quantity'];

        return $this->saveLine($request, (int) $data['variant_id'], $quantity, $cart);
    }

    public function update(Request $request, string $shop, int $variant)
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:100']]);
        $cart = $request->session()->get($this->cartKey($request), []);
        abort_unless(isset($cart[$variant]), 404);

        return $this->saveLine($request, $variant, (int) $data['quantity'], $cart);
    }

    private function saveLine(Request $request, int $id, int $quantity, array $cart)
    {
        if ($quantity === 0) {
            unset($cart[$id]);
        } else {
            $this->expire($request);
            $variant = ProductVariant::where('status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))->findOrFail($id);
            if ($quantity > 100 || app(InventoryQueryService::class)->balance($this->shop($request)->inventory_location_id, $id)['available'] < $quantity) {
                throw ValidationException::withMessages(['cart' => 'Недостаточно товара в наличии. Уменьшите количество.']);
            }
            $cart[$id] = ['quantity' => $quantity, 'unit_price' => $variant->selling_price];
            if (count($cart) > 50) {
                throw ValidationException::withMessages(['cart' => 'В корзине может быть не более 50 вариантов.']);
            }
        }
        $request->session()->put($this->cartKey($request), $cart);
        // Each new revision gets a checkout key, so a later order cannot reuse a previous one.
        $request->session()->put('shop.'.$this->shop($request)->id.'.request_key', (string) Str::uuid());

        return redirect()->route('shop.cart', $this->shop($request)->slug)->with('status', 'Корзина обновлена.');
    }

    private function cartData(Request $request): array
    {
        $shop = $this->shop($request);
        $this->expire($request);
        $cart = $request->session()->get($this->cartKey($request), []);
        $variants = app(InventoryQueryService::class)->variants($shop->inventory_location_id)->whereIn('product_variants.id', array_keys($cart))->get()->keyBy('id');
        $rows = [];
        $total = 0;
        $ready = (bool) $cart;
        foreach ($cart as $id => $line) {
            $variant = $variants->get($id);
            $valid = $variant && $variant->status === 'active' && $variant->product->status === 'active' && $variant->available >= $line['quantity'] && $variant->selling_price === $line['unit_price'];
            $sum = IntegerMoney::multiply($line['unit_price'], $line['quantity']);
            $total = IntegerMoney::add($total, $sum);
            $rows[] = ['id' => $id, 'variant' => $variant, 'quantity' => $line['quantity'], 'price' => $line['unit_price'], 'total' => $sum, 'valid' => $valid];
            $ready = $ready && $valid;
        }

        return compact('shop', 'rows', 'total', 'ready');
    }

    public function cart(Request $request)
    {
        return view('shop.cart', $this->cartData($request));
    }

    public function checkout(Request $request)
    {
        $key = 'shop.'.$this->shop($request)->id.'.request_key';
        if (! $request->session()->has($key)) {
            $request->session()->put($key, (string) Str::uuid());
        }

        return view('shop.checkout', $this->cartData($request) + ['requestKey' => $request->session()->get($key)]);
    }

    public function place(CheckoutRequest $request, OnlineOrderService $orders)
    {
        $shop = $this->shop($request);
        $this->expire($request);
        $key = 'shop.'.$shop->id;
        $ownerKey = 'shop.checkout_owner';
        if (! $request->session()->has($ownerKey)) {
            $request->session()->put($ownerKey, Str::random(64));
        }
        $order = $orders->place($shop, $request->session()->get($this->cartKey($request), []), $request->validated(), hash('sha256', $request->session()->get($ownerKey)), $request->session()->get($key.'.first_touch', []), $request->session()->get($key.'.last_touch', []));
        if ($order->wasRecentlyCreated || $request->session()->get($key.'.request_key') === $order->request_key) {
            $request->session()->forget([$this->cartKey($request), $key.'.request_key']);
        }

        return redirect()->route('shop.order', [$shop->slug, $order->public_token]);
    }

    public function order(Request $request, string $shop, string $token, OnlineOrderService $orders)
    {
        $shop = $this->shop($request);
        $order = OnlineOrder::where('storefront_id', $shop->id)->where('public_token', $token)->firstOrFail();
        $orders->expire($order);
        $order->refresh()->load('items');

        return view('shop.order', compact('shop', 'order'));
    }
}
