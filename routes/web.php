<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\Order;
use App\Models\Product;
use App\Models\Admin;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| Customer Website Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    $latestProducts = Product::where('is_active', true)
        ->latest()
        ->take(4)
        ->get();

    return view('home', compact('latestProducts'));
});

Route::get('/shop', function (Request $request) {

    $query = Product::where('is_active', true);

    $category = $request->category;
    $search = $request->search;
    $sort = $request->sort;

    if ($category) {
        $query->where('category', $category);
    }

    if ($search) {
        $query->where('name', 'like', '%' . $search . '%');
    }

    if ($sort == 'low_high') {
        $query->orderBy('price', 'asc');
    } elseif ($sort == 'high_low') {
        $query->orderBy('price', 'desc');
    } else {
        $query->latest();
    }

    $products = $query->get();

    return view('shop', compact(
        'products',
        'category',
        'search',
        'sort'
    ));
});

Route::get('/product/{id}', function ($id) {
    $product = Product::findOrFail($id);
    return view('product', compact('product'));
});

Route::get('/cart', function () {
    return view('cart');
});

Route::post('/cart/add', function (Request $request) {
    $cart = session()->get('cart', []);

    $cart[] = [
        'id' => $request->id,
        'name' => $request->name,
        'price' => (int) $request->price,
        'quantity' => (int) $request->quantity,
    ];

    session()->put('cart', $cart);

    return redirect('/cart');
});

Route::get('/cart/remove/{index}', function ($index) {
    $cart = session()->get('cart', []);

    if (isset($cart[$index])) {
        unset($cart[$index]);
        $cart = array_values($cart);
        session()->put('cart', $cart);
    }

    return redirect('/cart');
});

Route::get('/checkout', function () {
    return view('checkout');
});

Route::post('/order/place', function (Request $request) {
    $cart = session('cart', []);

    if (count($cart) == 0) {
        return redirect('/shop');
    }

    $order = Order::create([
        'user_id' => session('user_id'),
        'customer_name' => $request->customer_name,
        'phone' => $request->phone,
        'email' => $request->email,
        'address' => $request->address,
        'items' => $cart,
        'total' => $request->total,
        'payment_method' => 'Cash on Delivery',
        'status' => 'Pending',
    ]);

    session()->forget('cart');

    return redirect('/order/success/' . $order->id);
});

Route::get('/order/success/{id}', function ($id) {
    $order = Order::findOrFail($id);
    return view('order-success', compact('order'));
});

Route::get('/contact', function () {
    return view('contact');
});

Route::get('/login', function () {
    return view('auth.login');
});

Route::post('/login', function (Request $request) {
    $user = User::where('email', $request->email)->first();

    if (!$user || !Hash::check($request->password, $user->password)) {
        return back()->with('error', 'Invalid email or password');
    }

    session()->put('user_id', $user->id);
    session()->put('user_name', $user->name);

    return redirect('/');
});

Route::get('/register', function () {
    return view('auth.register');
});

Route::post('/register', function (Request $request) {
    User::create([
        'name' => $request->name,
        'email' => $request->email,
        'password' => bcrypt($request->password),
    ]);

    return redirect('/login')->with('success', 'Registration successful. Please login.');
});

Route::get('/logout', function () {
    session()->forget(['user_id', 'user_name']);
    return redirect('/');
});
/*
|--------------------------------------------------------------------------
| Admin Login Routes
|--------------------------------------------------------------------------
*/

Route::get('/admin/login', function () {
    return view('admin.login');
});

Route::post('/admin/login', function (Request $request) {
    $admin = Admin::where('email', $request->email)->first();

    if (!$admin || !Hash::check($request->password, $admin->password)) {
        return back()->with('error', 'Invalid email or password');
    }

    session()->put('admin_id', $admin->id);
    session()->put('admin_name', $admin->name);

    return redirect('/admin');
});

Route::get('/admin/logout', function () {
    session()->forget(['admin_id', 'admin_name']);
    return redirect('/admin/login');
});


/*
|--------------------------------------------------------------------------
| Protected Admin Routes
|--------------------------------------------------------------------------
*/

Route::get('/admin', function () {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    $productsCount = Product::count();
    $ordersCount = Order::count();
    $pendingOrders = Order::where('status', 'Pending')->count();

    return view('admin.dashboard', compact(
        'productsCount',
        'ordersCount',
        'pendingOrders'
    ));
});

Route::get('/admin/orders', function () {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    $orders = Order::latest()->get();
    return view('admin.orders', compact('orders'));
});

Route::post('/admin/orders/{id}/status', function (Request $request, $id) {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    $order = Order::findOrFail($id);

    $order->update([
        'status' => $request->status,
    ]);

    return redirect('/admin/orders');
});

Route::get('/admin/products', function () {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    $products = Product::latest()->get();
    return view('admin.products', compact('products'));
});

Route::get('/admin/products/create', function () {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    return view('admin.products-create');
});

Route::post('/admin/products/store', function (Request $request) {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    $imagePath = null;

    if ($request->hasFile('image')) {
        $imagePath = $request->file('image')->store('products', 'public');
    }

    Product::create([
        'name' => $request->name,
        'category' => $request->category,
        'price' => $request->price,
        'stock' => $request->stock,
        'description' => $request->description,
        'image' => $imagePath,
        'is_active' => true,
    ]);

    return redirect('/admin/products/create')->with('success', 'Product added successfully!');
});

Route::get('/admin/products/{id}/edit', function ($id) {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    $product = Product::findOrFail($id);
    return view('admin.products-edit', compact('product'));
});

Route::post('/admin/products/{id}/update', function (Request $request, $id) {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    $product = Product::findOrFail($id);

    $imagePath = $product->image;

    if ($request->hasFile('image')) {
        $imagePath = $request->file('image')->store('products', 'public');
    }

    $product->update([
        'name' => $request->name,
        'category' => $request->category,
        'price' => $request->price,
        'stock' => $request->stock,
        'description' => $request->description,
        'image' => $imagePath,
    ]);

    return redirect('/admin/products')->with('success', 'Product updated successfully!');
});

Route::post('/admin/products/{id}/delete', function ($id) {
    if (!session('admin_id')) {
        return redirect('/admin/login');
    }

    $product = Product::findOrFail($id);
    $product->delete();

    return redirect('/admin/products')->with('success', 'Product deleted successfully!');
});

Route::get('/my-orders', function () {
    if (!session('user_id')) {
        return redirect('/login');
    }

    $orders = Order::where('user_id', session('user_id'))
        ->latest()
        ->get();

    return view('my-orders', compact('orders'));
});

Route::post('/my-orders/{id}/cancel', function ($id) {
    if (!session('user_id')) {
        return redirect('/login');
    }

    $order = Order::where('id', $id)
        ->where('user_id', session('user_id'))
        ->firstOrFail();

    if (in_array($order->status, ['Pending', 'Confirmed'])) {
        $order->update([
            'status' => 'Cancelled',
        ]);
    }

    return redirect('/my-orders');
});