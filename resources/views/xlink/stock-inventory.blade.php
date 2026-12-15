<x-app-layout>
@php($filters = $filters ?? request()->query())
<div class="container-fluid px-1"><div class="d-flex justify-content-between align-items-center mb-4"><div><h3 class="mb-1"><i class="bi bi-box-seam me-2"></i>{{ $title ?? 'Stock Inventory' }}</h3><div class="text-muted">Products, stock movements, asset tracking and warranty control.</div></div><span class="badge bg-success-subtle text-success">Live</span></div>
<div class="d-flex flex-wrap gap-2 mb-3">
<a class="btn btn-sm {{($tab??'dashboard')==='dashboard'?'btn-primary':'btn-outline-primary'}}" href="{{route('xlink.stock-inventory')}}">Overview</a>
<a class="btn btn-sm {{($tab??'')==='categories'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.categories')}}">Item Category</a>
<a class="btn btn-sm {{($tab??'')==='products'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.products')}}">Items</a>
<a class="btn btn-sm {{in_array(($tab??''),['movements'])?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.stock')}}">Stock</a>
<a class="btn btn-sm {{($tab??'')==='vendors'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.vendors')}}">Provider</a>
<a class="btn btn-sm {{($tab??'')==='purchases'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.purchases')}}">Purchase Bill</a>
<a class="btn btn-sm {{($tab??'')==='clients'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.clients')}}">Client</a>
<a class="btn btn-sm {{($tab??'')==='sale-invoices'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.sale-invoices')}}">Sale Invoice</a>
<a class="btn btn-sm {{($tab??'')==='vendor-payments'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.vendor-payments')}}">Vendor Payment</a>
<a class="btn btn-sm {{($tab??'')==='assets'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.assets')}}">Network Assets</a>
<a class="btn btn-sm {{($tab??'')==='warranty'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.warranty')}}">Warranty</a>
<a class="btn btn-sm {{($tab??'')==='damaged'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.damaged')}}">Lost & Damaged</a>
<a class="btn btn-sm {{($tab??'')==='reports'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.reports')}}">Reports</a>
<a class="btn btn-sm {{($tab??'')==='settings'?'btn-primary':'btn-outline-primary'}}" href="{{route('stock-inventory.settings')}}">Settings</a>
</div>
@if(session('inventory_message'))<div class="alert alert-success">{{session('inventory_message')}}</div>@endif
@if(($tab??'dashboard')==='dashboard')<div class="row g-3 mb-4">@foreach($stats as $x)<div class="col-md-6 col-xl"><div class="card shadow-sm h-100 border-0"><div class="card-body"><small class="text-muted">{{$x[0]}}</small><div class="fs-3 fw-bold mt-2">{{$x[1]}}</div></div></div></div>@endforeach</div><div class="row g-3 mb-4"><div class="col-md-6 col-xl-3"><a href="{{route('stock-inventory.products',['status'=>'active','stock_alert'=>'low'])}}" class="text-decoration-none"><div class="card shadow-sm h-100 border-0"><div class="card-body"><small class="text-muted">Low Stock</small><div class="fs-3 fw-bold mt-2">{{ $stats[3][1] }}</div><small class="text-muted">Reorder-level items</small></div></div></a></div><div class="col-md-6 col-xl-3"><a href="{{route('stock-inventory.products',['status'=>'active','stock_alert'=>'out'])}}" class="text-decoration-none"><div class="card shadow-sm h-100 border-0"><div class="card-body"><small class="text-muted">Out of Stock</small><div class="fs-3 fw-bold mt-2">{{ $stats[4][1] }}</div><small class="text-muted">Zero-quantity items</small></div></div></a></div><div class="col-md-6 col-xl-3"><a href="{{route('stock-inventory.warranty',['expiring'=>'1'])}}" class="text-decoration-none"><div class="card shadow-sm h-100 border-0"><div class="card-body"><small class="text-muted">Warranty Expiring</small><div class="fs-3 fw-bold mt-2">{{ $warrantyExpiring ?? 0 }}</div><small class="text-muted">Next 30 days</small></div></div></a></div><div class="col-md-6 col-xl-3"><a href="{{route('stock-inventory.damaged',['status'=>'open'])}}" class="text-decoration-none"><div class="card shadow-sm h-100 border-0"><div class="card-body"><small class="text-muted">Open Lost/Damaged</small><div class="fs-3 fw-bold mt-2">{{ $openDamage ?? 0 }}</div><small class="text-muted">Needs review</small></div></div></a></div></div><div class="row g-3"><div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold d-flex justify-content-between"><span>Stock Watchlist</span><a href="{{route('stock-inventory.products')}}" class="btn btn-sm btn-outline-primary">Products</a></div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>SKU</th><th>Product</th><th>Category</th><th>Qty</th><th>Reorder</th><th>Status</th></tr></thead><tbody>@forelse($products as $p)<tr><td><code>{{$p->sku}}</code></td><td class="fw-semibold">{{$p->name}}</td><td>{{$p->category?:'—'}}</td><td>{{$p->quantity}} {{$p->unit}}</td><td>{{$p->reorder_level}}</td><td><span class="badge {{$p->quantity==0?'bg-dark':($p->quantity <= $p->reorder_level?'bg-danger':'bg-success')}}">{{$p->quantity==0?'Out of Stock':($p->quantity <= $p->reorder_level?'Low Stock':'Healthy')}}</span></td></tr>@empty<tr><td colspan="6" class="text-center text-muted py-4">No products configured.</td></tr>@endforelse</tbody></table></div><div class="card-footer">{{$products->links()}}</div></div></div><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Recent Movements</div><div class="list-group list-group-flush">@forelse($recentMovements as $m)<div class="list-group-item px-3"><div class="d-flex justify-content-between"><span class="fw-semibold">{{$m->product->name}}</span><span class="badge bg-light text-dark">{{$m->movement_type}}</span></div><small class="text-muted">{{$m->quantity}} {{$m->product->unit}} · {{$m->created_at->format('d M H:i')}}</small></div>@empty<div class="p-3 text-muted">No stock movements yet.</div>@endforelse</div></div></div></div>
@elseif(($tab??'')==='categories')
<div class="row g-3">
    <div class="col-xl-4">
        <div class="card shadow-sm"><div class="card-header fw-bold">Add Item Category</div><div class="card-body">
            <form method="POST" action="{{route('stock-inventory.categories.store')}}">@csrf
                <label class="form-label">Name</label><input name="name" class="form-control mb-2" required>
                <label class="form-label">Parent Category</label><select name="parent_category_id" class="form-select mb-2"><option value="">No Parent</option>@foreach($categoryParents as $parent)<option value="{{$parent->id}}">{{$parent->name}}</option>@endforeach</select>
                <label class="form-label">Status</label><select name="status" class="form-select mb-2"><option value="active">Active</option><option value="inactive">Inactive</option></select>
                <label class="form-label">Notes</label><textarea name="notes" class="form-control mb-3"></textarea>
                <button class="btn btn-primary w-100">Save Category</button>
            </form>
        </div></div>
    </div>
    <div class="col-xl-8">
        <div class="card shadow-sm"><div class="card-header fw-bold">Item Categories</div><div class="table-responsive">
            <table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Parent Category</th><th>Products</th><th>Status</th><th>Created At</th><th>Actions</th></tr></thead><tbody>
            @forelse($categories as $category)
                <tr>
                    <td class="fw-semibold">{{$category->name}}</td><td>{{$category->parent?->name?:'—'}}</td><td>{{$category->products_count}}</td>
                    <td><span class="badge {{$category->status==='active'?'bg-success':'bg-secondary'}}">{{$category->status}}</span></td><td>{{$category->created_at?->format('d M Y')}}</td>
                    <td><div class="d-flex gap-1">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editInventoryCategory{{$category->id}}">Edit</button>
                        @if($category->products_count===0 && $category->children_count===0)
                        <form method="POST" action="{{route('stock-inventory.categories.delete',$category)}}" onsubmit="return confirm('Delete this category?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>
                        @endif
                    </div></td>
                </tr>
                <div class="modal fade" id="editInventoryCategory{{$category->id}}" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="POST" action="{{route('stock-inventory.categories.update',$category)}}">@csrf @method('PUT')
                    <div class="modal-header"><h5 class="modal-title">Edit Item Category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body"><label class="form-label">Name</label><input name="name" value="{{$category->name}}" class="form-control mb-2" required>
                        <label class="form-label">Parent Category</label><select name="parent_category_id" class="form-select mb-2"><option value="">No Parent</option>@foreach($categoryParents as $parent)@if($parent->id!==$category->id)<option value="{{$parent->id}}" @selected($category->parent_category_id===$parent->id)>{{$parent->name}}</option>@endif @endforeach</select>
                        <label class="form-label">Status</label><select name="status" class="form-select mb-2"><option value="active" @selected($category->status==='active')>Active</option><option value="inactive" @selected($category->status==='inactive')>Inactive</option></select>
                        <label class="form-label">Notes</label><textarea name="notes" class="form-control">{{$category->notes}}</textarea>
                    </div><div class="modal-footer"><button class="btn btn-primary">Save Changes</button></div>
                </form></div></div></div>
            @empty<tr><td colspan="6" class="text-center text-muted py-4">No categories have been created.</td></tr>@endforelse
            </tbody></table>
        </div><div class="card-footer">{{$categories->links()}}</div></div>
    </div>
</div>
@elseif(($tab??'')==='vendors')
<div class="row g-3">
    <div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Add Provider</div><div class="card-body">
        <form method="POST" enctype="multipart/form-data" action="{{route('stock-inventory.suppliers.store')}}">@csrf
            <label class="form-label">Company Name</label><input name="name" class="form-control mb-2" required>
            <label class="form-label">Contact Person</label><input name="contact_person" class="form-control mb-2">
            <label class="form-label">Mobile</label><input name="phone" class="form-control mb-2">
            <label class="form-label">Email</label><input name="email" type="email" class="form-control mb-2">
            <label class="form-label">Website</label><input name="website" type="url" class="form-control mb-2" placeholder="https://">
            <label class="form-label">Address</label><textarea name="address" class="form-control mb-2"></textarea>
            <label class="form-label">Logo</label><input name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="form-control mb-2">
            <label class="form-label">Status</label><select name="status" class="form-select mb-2"><option value="active">Active</option><option value="inactive">Inactive</option></select>
            <label class="form-label">Notes</label><textarea name="notes" class="form-control mb-3"></textarea>
            <button class="btn btn-primary w-100">Save Provider</button>
        </form>
    </div></div></div>
    <div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold">Provider / Vendor Register</div><div class="table-responsive">
        <table class="table align-middle mb-0"><thead><tr><th>Logo</th><th>Company Name</th><th>Contact Person</th><th>Email</th><th>Mobile</th><th>Website</th><th>Status</th><th>Created At</th><th>Purchases</th><th>Paid</th><th>Outstanding</th><th>Actions</th></tr></thead><tbody>
        @forelse($suppliers as $supplier)
            @php($purchaseTotal=(float)($supplier->purchase_total??0))@php($paidTotal=(float)($supplier->paid_total??0))
            <tr>
                <td>@if($supplier->logo_path)<img src="{{asset('storage/'.$supplier->logo_path)}}" alt="{{$supplier->name}}" style="width:38px;height:38px;object-fit:contain">@else<span class="text-muted">—</span>@endif</td>
                <td class="fw-semibold">{{$supplier->name}}</td><td>{{$supplier->contact_person?:'—'}}</td><td>{{$supplier->email?:'—'}}</td>
                <td>{{$supplier->phone?:'—'}}</td><td>@if($supplier->website)<a href="{{$supplier->website}}" target="_blank" rel="noopener">{{$supplier->website}}</a>@else—@endif</td>
                <td><span class="badge {{$supplier->status==='active'?'bg-success':'bg-secondary'}}">{{$supplier->status}}</span></td><td>{{$supplier->created_at?->format('d M Y')}}</td>
                <td>{{number_format($purchaseTotal,2)}} {{siteUrlSettings('site_currency')}}</td><td>{{number_format($paidTotal,2)}} {{siteUrlSettings('site_currency')}}</td>
                <td class="fw-bold {{$purchaseTotal>$paidTotal?'text-danger':'text-success'}}">{{number_format(abs($purchaseTotal-$paidTotal),2)}} {{siteUrlSettings('site_currency')}} {{$paidTotal>$purchaseTotal?'(Credit)':''}}</td>
                <td><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editProvider{{$supplier->id}}">Edit</button></td>
            </tr>
            <div class="modal fade" id="editProvider{{$supplier->id}}" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="POST" enctype="multipart/form-data" action="{{route('stock-inventory.suppliers.update',$supplier)}}">@csrf @method('PUT')
                <div class="modal-header"><h5 class="modal-title">Edit Provider</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <label class="form-label">Company Name</label><input name="name" value="{{$supplier->name}}" class="form-control mb-2" required>
                    <label class="form-label">Contact Person</label><input name="contact_person" value="{{$supplier->contact_person}}" class="form-control mb-2">
                    <label class="form-label">Mobile</label><input name="phone" value="{{$supplier->phone}}" class="form-control mb-2">
                    <label class="form-label">Email</label><input name="email" value="{{$supplier->email}}" type="email" class="form-control mb-2">
                    <label class="form-label">Website</label><input name="website" value="{{$supplier->website}}" type="url" class="form-control mb-2">
                    <label class="form-label">Address</label><textarea name="address" class="form-control mb-2">{{$supplier->address}}</textarea>
                    <label class="form-label">Replace Logo</label><input name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="form-control mb-2">
                    <label class="form-label">Status</label><select name="status" class="form-select mb-2"><option value="active" @selected($supplier->status==='active')>Active</option><option value="inactive" @selected($supplier->status==='inactive')>Inactive</option></select>
                    <label class="form-label">Notes</label><textarea name="notes" class="form-control">{{$supplier->notes}}</textarea>
                </div><div class="modal-footer"><button class="btn btn-primary">Save Changes</button></div>
            </form></div></div></div>
        @empty<tr><td colspan="12" class="text-center text-muted py-4">No providers registered yet.</td></tr>@endforelse
        </tbody></table>
    </div><div class="card-footer">{{$suppliers->links()}}</div></div></div>
</div>
@elseif(($tab??'')==='vendor-payments')
<div class="row g-3"><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Record Vendor Payment</div><div class="card-body">@if($suppliers->isEmpty())<div class="alert alert-warning">Add a vendor first.</div><a class="btn btn-outline-primary w-100" href="{{route('stock-inventory.vendors')}}">Open Vendors</a>@else<form method="POST" action="{{route('stock-inventory.vendor-payments.store')}}">@csrf<label class="form-label">Vendor</label><select name="supplier_id" class="form-select mb-2" required><option value="">Select vendor</option>@foreach($suppliers as $supplier)<option value="{{$supplier->id}}">{{$supplier->name}}</option>@endforeach</select><label class="form-label">Payment Date</label><input name="payment_date" type="date" value="{{date('Y-m-d')}}" class="form-control mb-2" required><label class="form-label">Amount</label><input name="amount" type="number" min="0.01" step="0.01" class="form-control mb-2" required><label class="form-label">Method</label><select name="method" class="form-select mb-2" required>@foreach(['cash'=>'Cash','bank'=>'Bank','bkash'=>'bKash','nagad'=>'Nagad','rocket'=>'Rocket','other'=>'Other'] as $key=>$label)<option value="{{$key}}">{{$label}}</option>@endforeach</select><label class="form-label">Reference</label><input name="reference" class="form-control mb-2"><label class="form-label">Notes</label><textarea name="notes" class="form-control mb-2"></textarea><button class="btn btn-primary w-100">Save Payment</button></form>@endif</div></div></div><div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold">Vendor Payment Ledger</div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Date</th><th>Vendor</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th></tr></thead><tbody>@forelse($supplierPayments as $payment)<tr><td>{{$payment->payment_date?->format('d M Y')}}</td><td class="fw-semibold">{{$payment->supplier?->name?:'Vendor removed'}}</td><td>{{strtoupper($payment->method)}}</td><td>{{$payment->reference?:'—'}}</td><td class="text-end fw-bold">{{number_format((float)$payment->amount,2)}} {{siteUrlSettings('site_currency')}}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted py-4">No vendor payments recorded yet.</td></tr>@endforelse</tbody></table></div><div class="card-footer">{{$supplierPayments->links()}}</div></div></div></div>
@elseif(($tab??'')==='products')<div class="card shadow-sm mb-3"><div class="card-body"><form class="row g-2 align-items-end" method="GET" action="{{route('stock-inventory.products')}}"><div class="col-md-6"><label class="form-label">Search</label><input name="q" value="{{data_get($filters,'q')}}" class="form-control" placeholder="SKU, product or category"></div><div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="active" @selected(data_get($filters,'status')==='active')>Active</option><option value="inactive" @selected(data_get($filters,'status')==='inactive')>Inactive</option></select></div><div class="col-md-3 d-flex gap-2"><button class="btn btn-outline-primary flex-fill">Filter</button><a href="{{route('stock-inventory.products')}}" class="btn btn-outline-secondary">Reset</a></div></form></div></div><div class="row g-3"><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Add Item</div><div class="card-body"><form method="POST" action="{{route('stock-inventory.products.store')}}">@csrf
<div class="mb-2"><label class="form-label">SKU</label><input name="sku" class="form-control" required></div>
<div class="mb-2"><label class="form-label">Product Name</label><input name="name" class="form-control" required></div>
<div class="mb-2"><label class="form-label">Category</label><select name="category" class="form-select"><option value="">Uncategorized</option>@foreach($categories as $category)<option value="{{$category->name}}">{{$category->name}}</option>@endforeach</select></div>
<div class="mb-2"><label class="form-label">Unit</label><input name="unit" class="form-control" value="pcs" required></div>
<div class="mb-2"><label class="form-label">Opening Qty</label><input name="quantity" type="number" min="0" class="form-control" value="0" required></div>
<div class="mb-2"><label class="form-label">Reorder Level</label><input name="reorder_level" type="number" min="0" class="form-control" value="0" required></div>
<div class="mb-2"><label class="form-label">Unit Cost</label><input name="unit_cost" type="number" min="0" step="0.01" class="form-control" value="0" required></div>
<div class="mb-2"><label class="form-label">Selling Price</label><input name="selling_price" type="number" min="0" step="0.01" class="form-control" value="0"></div>
<button class="btn btn-primary w-100 mt-2">Add Product</button></form></div></div></div><div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold">Items & Tracking</div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>SKU</th><th>Name</th><th>Category</th><th>Qty</th><th>Cost</th><th>Status</th><th>Action</th></tr></thead><tbody>@foreach($products as $p)<tr><td><code>{{$p->sku}}</code></td><td class="fw-semibold">{{$p->name}}</td><td>{{$p->category?:'—'}}</td><td>{{$p->quantity}} {{$p->unit}}</td><td>{{number_format((float)$p->unit_cost,2)}} {{siteUrlSettings('site_currency')}}<div class="small text-muted">Sell: {{number_format((float)$p->selling_price,2)}}</div></td><td><span class="badge {{$p->status==='active'?'bg-success':'bg-secondary'}}">{{$p->status}}</span></td><td><div class="d-flex gap-1"><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editStock{{$p->id}}">Edit</button>@if(!$p->movements()->exists())<form method="POST" action="{{route('stock-inventory.products.delete',$p)}}" onsubmit="return confirm('Delete this product?')">@csrf<button class="btn btn-sm btn-outline-danger">Delete</button></form>@endif</div></td></tr><div class="modal fade" id="editStock{{$p->id}}" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="POST" action="{{route('stock-inventory.products.update',$p)}}">@csrf<div class="modal-header"><h5 class="modal-title">Edit Product</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">@foreach([['sku','SKU',$p->sku],['name','Product Name',$p->name],['unit','Unit',$p->unit],['reorder_level','Reorder Level',$p->reorder_level],['unit_cost','Unit Cost',$p->unit_cost],['selling_price','Selling Price',$p->selling_price]] as [$n,$l,$v])<div class="mb-2"><label class="form-label">{{$l}}</label><input name="{{$n}}" value="{{old($n,$v)}}" class="form-control" required></div>@endforeach
<label class="form-label">Category</label><select name="category" class="form-select mb-2"><option value="">Uncategorized</option>@if($p->category && !$categories->contains('name',$p->category))<option value="{{$p->category}}" selected>{{$p->category}} (inactive category)</option>@endif @foreach($categories as $category)<option value="{{$category->name}}" @selected($p->category===$category->name)>{{$category->name}}</option>@endforeach</select><select name="status" class="form-select mb-2"><option value="active" @selected($p->status==='active')>Active</option><option value="inactive" @selected($p->status==='inactive')>Inactive</option></select><textarea name="notes" class="form-control" placeholder="Notes">{{$p->notes}}</textarea></div><div class="modal-footer"><button class="btn btn-primary">Save</button></div></form></div></div></div>@endforeach</tbody></table></div><div class="card-footer">{{$products->links()}}</div></div></div></div>
@elseif(($tab??'')==='purchases')
<div class="row g-3">
    <div class="col-xl-5">
        <div class="card shadow-sm mb-3"><div class="card-header fw-bold">Provider</div><div class="card-body">
            <p class="text-muted mb-2">Select an existing provider for this purchase bill.</p>
            <a class="btn btn-outline-primary w-100" href="{{route('stock-inventory.vendors')}}">Manage Providers</a>
        </div></div>
        <div class="card shadow-sm"><div class="card-header fw-bold">Create Purchase Bill</div><div class="card-body">
            <form method="POST" action="{{route('stock-inventory.purchases.store')}}">@csrf
                <label class="form-label">Provider</label><select name="supplier_id" class="form-select mb-2"><option value="">Select Provider (optional)</option>@foreach($suppliers as $s)<option value="{{$s->id}}">{{$s->name}}</option>@endforeach</select>
                <label class="form-label">Bill / Invoice No</label><input name="invoice_no" class="form-control mb-2">
                <label class="form-label">Purchase Date</label><input name="purchase_date" type="date" value="{{date('Y-m-d')}}" class="form-control mb-3" required>
                <div class="fw-semibold mb-2">Purchase Items</div>
                <div id="purchaseBillLines">
                    <div class="row g-2 mb-2 purchase-bill-line">
                        <div class="col-6"><select name="items[0][product_id]" class="form-select" required><option value="">Product</option>@foreach($products as $p)<option value="{{$p->id}}">{{$p->sku}} — {{$p->name}}</option>@endforeach</select></div>
                        <div class="col-3"><input name="items[0][quantity]" type="number" min="1" value="1" class="form-control" placeholder="Qty" required></div>
                        <div class="col-3"><input name="items[0][unit_cost]" type="number" min="0" step="0.01" class="form-control" placeholder="Unit Cost" required></div>
                    </div>
                </div>
                <button type="button" id="addPurchaseBillLine" class="btn btn-sm btn-outline-primary mb-3">Add Item</button>
                <label class="form-label">Notes</label><textarea name="notes" class="form-control mb-3"></textarea>
                <button class="btn btn-primary w-100">Receive Purchase Bill</button>
            </form>
        </div></div>
    </div>
    <div class="col-xl-7"><div class="card shadow-sm"><div class="card-header fw-bold">Purchase Bill Register</div><div class="table-responsive">
        <table class="table align-middle mb-0"><thead><tr><th>Date</th><th>Provider</th><th>Invoice</th><th>Items</th><th>Total</th></tr></thead><tbody>
        @forelse($purchases as $purchase)
            <tr><td>{{$purchase->purchase_date->format('d M Y')}}</td><td>{{$purchase->supplier->name??'—'}}</td><td>{{$purchase->invoice_no?:'—'}}</td><td>@foreach($purchase->items as $item){{$item->product->name}} × {{$item->quantity}}@if(!$loop->last), @endif @endforeach</td><td>{{number_format((float)$purchase->total_amount,2)}} {{siteUrlSettings('site_currency')}}</td></tr>
        @empty<tr><td colspan="5" class="text-center text-muted py-4">No purchase bills recorded.</td></tr>@endforelse
        </tbody></table>
    </div><div class="card-footer">{{$purchases->links()}}</div></div></div>
</div>
<script>
document.getElementById('addPurchaseBillLine')?.addEventListener('click', function () {
    const container = document.getElementById('purchaseBillLines');
    const firstLine = container?.querySelector('.purchase-bill-line');
    if (!container || !firstLine) return;
    const index = container.querySelectorAll('.purchase-bill-line').length;
    const row = firstLine.cloneNode(true);
    row.querySelectorAll('[name]').forEach(function (field) {
        field.name = field.name.replace(/items\[\d+\]/, 'items[' + index + ']');
        field.value = field.name.endsWith('[quantity]') ? '1' : '';
    });
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'btn btn-sm btn-outline-danger mt-1 remove-purchase-bill-line';
    remove.textContent = 'Remove';
    row.appendChild(remove);
    container.appendChild(row);
});
document.getElementById('purchaseBillLines')?.addEventListener('click', function (event) {
    if (event.target?.classList?.contains('remove-purchase-bill-line')) {
        event.target.closest('.purchase-bill-line')?.remove();
        this.querySelectorAll('.purchase-bill-line').forEach(function (line, index) {
            line.querySelectorAll('[name]').forEach(function (field) {
                field.name = field.name.replace(/items\[\d+\]/, 'items[' + index + ']');
            });
        });
    }
});
</script>
@elseif(($tab??'')==='clients')
<div class="row g-3">
    <div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Add Client</div><div class="card-body">
        <form method="POST" action="{{route('stock-inventory.clients.store')}}">@csrf
            <label class="form-label">Client Name</label><input name="name" class="form-control mb-2" required>
            <label class="form-label">Contact Person</label><input name="contact_person" class="form-control mb-2">
            <label class="form-label">Mobile</label><input name="phone" class="form-control mb-2">
            <label class="form-label">Email</label><input name="email" type="email" class="form-control mb-2">
            <label class="form-label">Website</label><input name="website" type="url" class="form-control mb-2">
            <label class="form-label">Address</label><textarea name="address" class="form-control mb-2"></textarea>
            <label class="form-label">Status</label><select name="status" class="form-select mb-2"><option value="active">Active</option><option value="inactive">Inactive</option></select>
            <label class="form-label">Notes</label><textarea name="notes" class="form-control mb-3"></textarea>
            <button class="btn btn-primary w-100">Save Client</button>
        </form>
    </div></div></div>
    <div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold">Client Register</div><div class="table-responsive">
        <table class="table align-middle mb-0"><thead><tr><th>Client</th><th>Contact Person</th><th>Mobile</th><th>Email</th><th>Invoices</th><th>Status</th><th>Created At</th><th>Action</th></tr></thead><tbody>
        @forelse($clients as $client)
            <tr><td class="fw-semibold">{{$client->name}}</td><td>{{$client->contact_person?:'—'}}</td><td>{{$client->phone?:'—'}}</td><td>{{$client->email?:'—'}}</td><td>{{$client->sale_invoices_count}}</td>
                <td><span class="badge {{$client->status==='active'?'bg-success':'bg-secondary'}}">{{$client->status}}</span></td><td>{{$client->created_at?->format('d M Y')}}</td>
                <td><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editInventoryClient{{$client->id}}">Edit</button></td></tr>
            <div class="modal fade" id="editInventoryClient{{$client->id}}" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="POST" action="{{route('stock-inventory.clients.update',$client)}}">@csrf @method('PUT')
                <div class="modal-header"><h5 class="modal-title">Edit Client</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <label class="form-label">Client Name</label><input name="name" value="{{$client->name}}" class="form-control mb-2" required>
                    <label class="form-label">Contact Person</label><input name="contact_person" value="{{$client->contact_person}}" class="form-control mb-2">
                    <label class="form-label">Mobile</label><input name="phone" value="{{$client->phone}}" class="form-control mb-2">
                    <label class="form-label">Email</label><input name="email" value="{{$client->email}}" type="email" class="form-control mb-2">
                    <label class="form-label">Website</label><input name="website" value="{{$client->website}}" type="url" class="form-control mb-2">
                    <label class="form-label">Address</label><textarea name="address" class="form-control mb-2">{{$client->address}}</textarea>
                    <label class="form-label">Status</label><select name="status" class="form-select mb-2"><option value="active" @selected($client->status==='active')>Active</option><option value="inactive" @selected($client->status==='inactive')>Inactive</option></select>
                    <label class="form-label">Notes</label><textarea name="notes" class="form-control">{{$client->notes}}</textarea>
                </div><div class="modal-footer"><button class="btn btn-primary">Save Changes</button></div>
            </form></div></div></div>
        @empty<tr><td colspan="8" class="text-center text-muted py-4">No clients registered yet.</td></tr>@endforelse
        </tbody></table>
    </div><div class="card-footer">{{$clients->links()}}</div></div></div>
</div>
@elseif(($tab??'')==='sale-invoices')
<div class="row g-3">
    <div class="col-xl-5"><div class="card shadow-sm"><div class="card-header fw-bold">Create Sale Invoice</div><div class="card-body">
        <form method="POST" action="{{route('stock-inventory.sale-invoices.store')}}">@csrf
            <label class="form-label">Client</label><select name="client_id" class="form-select mb-2" required><option value="">Select Client</option>@foreach($clients as $client)<option value="{{$client->id}}">{{$client->name}}</option>@endforeach</select>
            <label class="form-label">Invoice Number (optional)</label><input name="invoice_no" class="form-control mb-2">
            <label class="form-label">Invoice Date</label><input name="invoice_date" type="date" value="{{date('Y-m-d')}}" class="form-control mb-3" required>
            <div class="fw-semibold mb-2">Invoice Items</div>
            <div id="saleInvoiceLines"><div class="row g-2 mb-2 sale-invoice-line">
                <div class="col-6"><select name="items[0][product_id]" class="form-select" required><option value="">Product</option>@foreach($products as $product)<option value="{{$product->id}}">{{$product->sku}} — {{$product->name}} (Stock: {{$product->quantity}})</option>@endforeach</select></div>
                <div class="col-3"><input name="items[0][quantity]" type="number" min="1" value="1" class="form-control" placeholder="Qty" required></div>
                <div class="col-3"><input name="items[0][unit_price]" type="number" min="0" step="0.01" class="form-control" placeholder="Price override"></div>
            </div></div>
            <button type="button" id="addSaleInvoiceLine" class="btn btn-sm btn-outline-primary mb-3">Add Item</button>
            <div class="row g-2">
                <div class="col-4"><label class="form-label">Discount</label><input name="discount_amount" type="number" min="0" step="0.01" value="0" class="form-control"></div>
                <div class="col-4"><label class="form-label">Tax</label><input name="tax_amount" type="number" min="0" step="0.01" value="0" class="form-control"></div>
                <div class="col-4"><label class="form-label">Paid</label><input name="paid_amount" type="number" min="0" step="0.01" value="0" class="form-control"></div>
            </div>
            <label class="form-label mt-2">Notes</label><textarea name="notes" class="form-control mb-3"></textarea>
            <button class="btn btn-primary w-100">Create Sale Invoice</button>
        </form>
        <div class="small text-muted mt-2">Leave Price Override blank to use the product Selling Price. Stock is deducted only after the invoice is accepted.</div>
    </div></div></div>
    <div class="col-xl-7"><div class="card shadow-sm"><div class="card-header fw-bold">Sale Invoice Register</div><div class="table-responsive">
        <table class="table align-middle mb-0"><thead><tr><th>Invoice</th><th>Date</th><th>Client</th><th>Items</th><th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th>Action</th></tr></thead><tbody>
        @forelse($invoices as $invoice)
            <tr><td class="fw-semibold">{{$invoice->invoice_no}}</td><td>{{$invoice->invoice_date?->format('d M Y')}}</td><td>{{$invoice->client?->name?:'—'}}</td><td>{{$invoice->items->sum('quantity')}}</td>
                <td>{{number_format((float)$invoice->total_amount,2)}} {{siteUrlSettings('site_currency')}}</td><td>{{number_format((float)$invoice->paid_amount,2)}}</td>
                <td>{{number_format(max(0,(float)$invoice->total_amount-(float)$invoice->paid_amount),2)}}</td>
                <td><span class="badge {{$invoice->status==='paid'?'bg-success':($invoice->status==='partial'?'bg-warning text-dark':'bg-secondary')}}">{{$invoice->status}}</span></td>
                <td><a class="btn btn-sm btn-outline-primary" href="{{route('stock-inventory.sale-invoices.print',$invoice)}}">Print</a></td></tr>
        @empty<tr><td colspan="9" class="text-center text-muted py-4">No sale invoices recorded.</td></tr>@endforelse
        </tbody></table>
    </div><div class="card-footer">{{$invoices->links()}}</div></div></div>
</div>
<script>
document.getElementById('addSaleInvoiceLine')?.addEventListener('click', function () {
    const container = document.getElementById('saleInvoiceLines');
    const firstLine = container?.querySelector('.sale-invoice-line');
    if (!container || !firstLine) return;
    const index = container.querySelectorAll('.sale-invoice-line').length;
    const row = firstLine.cloneNode(true);
    row.querySelectorAll('[name]').forEach(function (field) {
        field.name = field.name.replace(/items\[\d+\]/, 'items[' + index + ']');
        field.value = field.name.endsWith('[quantity]') ? '1' : '';
    });
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'btn btn-sm btn-outline-danger mt-1 remove-sale-invoice-line';
    remove.textContent = 'Remove';
    row.appendChild(remove);
    container.appendChild(row);
});
document.getElementById('saleInvoiceLines')?.addEventListener('click', function (event) {
    if (event.target?.classList?.contains('remove-sale-invoice-line')) {
        event.target.closest('.sale-invoice-line')?.remove();
        this.querySelectorAll('.sale-invoice-line').forEach(function (line, index) {
            line.querySelectorAll('[name]').forEach(function (field) {
                field.name = field.name.replace(/items\[\d+\]/, 'items[' + index + ']');
            });
        });
    }
});
</script>
@elseif(($tab??'')==='movements')<div class="row g-3"><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Record Movement</div><div class="card-body"><form method="POST" action="{{route('stock-inventory.movements.store')}}">@csrf<select name="product_id" class="form-select mb-2" required><option value="">Product</option>@foreach($products as $p)<option value="{{$p->id}}">{{$p->sku}} — {{$p->name}}</option>@endforeach</select><select name="movement_type" class="form-select mb-2"><option value="stock-in">Stock In</option><option value="issue">Issue</option><option value="sale">Sale</option><option value="return">Return</option><option value="adjustment">Adjustment</option></select><select name="adjustment_direction" class="form-select mb-2"><option value="increase">Adjustment: Increase</option><option value="decrease">Adjustment: Decrease</option></select><input name="quantity" type="number" min="1" class="form-control mb-2" placeholder="Quantity" required><input name="reference" class="form-control mb-2" placeholder="Reference / Invoice"><input name="source" class="form-control mb-2" placeholder="Source / Supplier"><input name="destination" class="form-control mb-2" placeholder="Destination / Customer / Site"><textarea name="notes" class="form-control mb-2" rows="2" placeholder="Notes"></textarea><button class="btn btn-primary w-100">Save Movement</button></form></div></div></div><div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold">Movement & Asset Tracking</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Time</th><th>Product</th><th>Type</th><th>Qty</th><th>Reference</th></tr></thead><tbody>@forelse($movements as $m)<tr><td>{{$m->created_at->format('d M H:i')}}</td><td>{{$m->product->name}}</td><td>{{$m->movement_type}}</td><td>{{$m->quantity}}</td><td>{{$m->reference?:'—'}}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted py-4">No stock movements yet.</td></tr>@endforelse</tbody></table></div><div class="card-footer">{{$movements->links()}}</div></div></div></div>
@elseif(($tab??'')==='reports')<div class="row g-3 mb-3"><div class="col-12"><div class="card shadow-sm"><div class="card-header fw-bold">Report Period</div><div class="card-body"><form class="row g-2" method="GET"><div class="col-md-4"><label class="form-label">From</label><input name="from" type="date" value="{{$from}}" class="form-control"></div><div class="col-md-4"><label class="form-label">To</label><input name="to" type="date" value="{{$to}}" class="form-control"></div><div class="col-md-4 d-flex align-items-end gap-2"><button class="btn btn-primary flex-fill">Generate Report</button><a class="btn btn-outline-secondary" target="_blank" href="{{route('stock-inventory.reports.print',['from'=>$from,'to'=>$to])}}">Print</a><a class="btn btn-outline-success" href="{{route('stock-inventory.export.movements.csv',['from'=>$from,'to'=>$to])}}">CSV</a><a class="btn btn-outline-primary" href="{{route('stock-inventory.export.products.xlsx')}}">Excel</a></div></form></div></div></div></div><div class="row g-3"><div class="col-xl-6"><div class="card shadow-sm"><div class="card-header fw-bold">Movement Summary</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Type</th><th>Entries</th><th>Quantity</th></tr></thead><tbody>@forelse($movementSummary as $type=>$x)<tr><td>{{$type}}</td><td>{{$x['count']}}</td><td>{{$x['qty']}}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-4">No movements in this period.</td></tr>@endforelse</tbody></table></div></div></div><div class="col-xl-6"><div class="card shadow-sm"><div class="card-header fw-bold">Top Movement Products</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Product</th><th>Qty</th></tr></thead><tbody>@forelse($productUsage as $pid=>$qty)<tr><td>{{$usageProducts[$pid]->name??'—'}}</td><td>{{$qty}}</td></tr>@empty<tr><td colspan="2" class="text-center text-muted py-4">No product movement data.</td></tr>@endforelse</tbody></table></div></div></div><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Network Assets</div><div class="card-body">@forelse($assetSummary as $status=>$total)<div class="d-flex justify-content-between border-bottom py-2"><span>{{$status}}</span><strong>{{$total}}</strong></div>@empty<div class="text-muted">No assets registered.</div>@endforelse</div></div></div><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Warranty</div><div class="card-body">@forelse($warrantySummary as $status=>$total)<div class="d-flex justify-content-between border-bottom py-2"><span>{{$status}}</span><strong>{{$total}}</strong></div>@empty<div class="text-muted">No warranty records.</div>@endforelse</div></div></div><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Lost / Damaged</div><div class="card-body">@forelse($damageSummary as $x)<div class="d-flex justify-content-between border-bottom py-2"><span>{{$x->record_type}} / {{$x->status}}</span><strong>{{$x->qty}}</strong></div>@empty<div class="text-muted">No lost/damaged records.</div>@endforelse</div></div></div></div>
@elseif(($tab??'')==='assets')<div class="row g-3"><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Add Network Asset</div><div class="card-body"><form method="POST" action="{{route('stock-inventory.assets.store')}}">@csrf<select name="asset_type" class="form-select mb-2" required><option value="">Asset Type</option>@foreach(['onu'=>'ONU','olt'=>'OLT','router'=>'Router / MikroTik','switch'=>'Switch','access-point'=>'Access Point','sfp'=>'SFP','fiber'=>'Fiber','patch-cord'=>'Patch Cord','power-adapter'=>'Power Adapter','ups'=>'UPS','other'=>'Other'] as $k=>$v)<option value="{{$k}}">{{$v}}</option>@endforeach</select><select name="product_id" class="form-select mb-2"><option value="">Linked Product (optional)</option>@foreach($products as $p)<option value="{{$p->id}}">{{$p->sku}} — {{$p->name}}</option>@endforeach</select><input name="asset_tag" class="form-control mb-2" placeholder="Asset Tag"><input name="serial_no" class="form-control mb-2" placeholder="Serial Number"><input name="mac_address" class="form-control mb-2" placeholder="MAC Address"><div class="row g-2"><div class="col"><input name="vendor" class="form-control" placeholder="Vendor"></div><div class="col"><input name="model" class="form-control" placeholder="Model"></div></div><select name="status" class="form-select my-2"><option value="in-stock">In Stock</option><option value="installed">Installed</option><option value="spare">Spare</option><option value="repair">Repair</option><option value="retired">Retired</option><option value="lost">Lost</option></select><input name="location" class="form-control mb-2" placeholder="Location / POP / Site"><input name="assigned_to" class="form-control mb-2" placeholder="Assigned To / Customer"><div class="row g-2"><div class="col"><input name="purchase_date" type="date" class="form-control"></div><div class="col"><input name="warranty_end" type="date" class="form-control"></div></div><input name="reference" class="form-control my-2" placeholder="Invoice / Reference"><textarea name="notes" class="form-control mb-2" placeholder="Notes"></textarea><button class="btn btn-primary w-100">Save Asset</button></form></div></div></div><div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold">Network Asset Register</div><div class="card-body border-bottom"><form class="row g-2" method="GET"><div class="col-md-5"><input name="q" value="{{request('q')}}" class="form-control" placeholder="Asset, serial, MAC, vendor, model, site"></div><div class="col-md-3"><select name="asset_type" class="form-select"><option value="">All Types</option>@foreach(['onu'=>'ONU','olt'=>'OLT','router'=>'Router','switch'=>'Switch','access-point'=>'Access Point','sfp'=>'SFP','fiber'=>'Fiber','patch-cord'=>'Patch Cord','power-adapter'=>'Power Adapter','ups'=>'UPS','other'=>'Other'] as $k=>$v)<option value="{{$k}}" @selected(request('asset_type')===$k)>{{$v}}</option>@endforeach</select></div><div class="col-md-2"><select name="status" class="form-select"><option value="">All Status</option>@foreach(['in-stock','installed','spare','repair','retired','lost'] as $v)<option value="{{$v}}" @selected(request('status')===$v)>{{$v}}</option>@endforeach</select></div><div class="col-md-2"><button class="btn btn-outline-primary w-100">Filter</button></div></form></div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Type</th><th>Asset</th><th>Serial / MAC</th><th>Vendor / Model</th><th>Status</th><th>Location</th><th>Assigned</th></tr></thead><tbody>@forelse($assets as $a)<tr><td><span class="badge bg-light text-dark">{{$a->asset_type}}</span></td><td><strong>{{$a->asset_tag?:'—'}}</strong><br><small>{{$a->product->name??'—'}}</small></td><td><code>{{$a->serial_no?:'—'}}</code><br><small>{{$a->mac_address?:'—'}}</small></td><td>{{$a->vendor?:'—'}}<br><small>{{$a->model?:'—'}}</small></td><td>{{$a->status}}</td><td>{{$a->location?:'—'}}</td><td>{{$a->assigned_to?:'—'}}</td></tr>@empty<tr><td colspan="7" class="text-center text-muted py-4">No network assets registered yet.</td></tr>@endforelse</tbody></table></div><div class="card-footer">{{$assets->links()}}</div></div></div></div>
@elseif(($tab??'')==='warranty')<div class="row g-3"><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Add Warranty Record</div><div class="card-body"><form method="POST" action="{{route('stock-inventory.warranty.store')}}">@csrf<select name="product_id" class="form-select mb-2" required><option value="">Product</option>@foreach($products as $p)<option value="{{$p->id}}">{{$p->sku}} — {{$p->name}}</option>@endforeach</select><input name="asset_serial" class="form-control mb-2" placeholder="Serial / Asset ID"><input name="asset_mac" class="form-control mb-2" placeholder="MAC Address"><input name="vendor" class="form-control mb-2" placeholder="Vendor / Warranty Provider"><div class="row g-2"><div class="col"><input name="warranty_start" type="date" class="form-control" title="Warranty Start"></div><div class="col"><input name="warranty_end" type="date" class="form-control" title="Warranty End"></div></div><select name="status" class="form-select my-2"><option value="active">Active</option><option value="expired">Expired</option><option value="claimed">Claimed</option><option value="void">Void</option></select><input name="reference" class="form-control mb-2" placeholder="Invoice / Reference"><textarea name="notes" class="form-control mb-2" placeholder="Notes"></textarea><button class="btn btn-primary w-100">Save Warranty</button></form></div></div></div><div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold">Warranty Register</div><div class="card-body border-bottom"><form class="row g-2" method="GET"><div class="col-md-6"><input name="q" value="{{request('q')}}" class="form-control" placeholder="Serial, MAC, vendor or reference"></div><div class="col-md-3"><select name="status" class="form-select"><option value="">All Status</option><option value="active" @selected(request('status')==='active')>Active</option><option value="expired" @selected(request('status')==='expired')>Expired</option><option value="claimed" @selected(request('status')==='claimed')>Claimed</option><option value="void" @selected(request('status')==='void')>Void</option></select></div><div class="col-md-3"><button class="btn btn-outline-primary w-100">Filter</button></div></form></div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Product</th><th>Serial / MAC</th><th>Vendor</th><th>Warranty End</th><th>Status</th><th>Reference</th></tr></thead><tbody>@forelse($warranties as $w)<tr><td class="fw-semibold">{{$w->product->name}}</td><td><code>{{$w->asset_serial?:'—'}}</code><br><small>{{$w->asset_mac?:'—'}}</small></td><td>{{$w->vendor?:'—'}}</td><td>{{$w->warranty_end?$w->warranty_end->format('d M Y'):'—'}}</td><td><span class="badge {{$w->status==='active'?'bg-success':($w->status==='expired'?'bg-secondary':'bg-warning text-dark')}}">{{$w->status}}</span></td><td>{{$w->reference?:'—'}}</td></tr>@empty<tr><td colspan="6" class="text-center text-muted py-4">No warranty records yet.</td></tr>@endforelse</tbody></table></div><div class="card-footer">{{$warranties->links()}}</div></div></div></div>
@elseif(($tab??'')==='damaged')<div class="row g-3"><div class="col-xl-4"><div class="card shadow-sm"><div class="card-header fw-bold">Record Lost / Damaged</div><div class="card-body"><form method="POST" action="{{route('stock-inventory.damaged.store')}}">@csrf<select name="product_id" class="form-select mb-2" required><option value="">Product</option>@foreach($products as $p)<option value="{{$p->id}}">{{$p->sku}} — {{$p->name}}</option>@endforeach</select><input name="quantity" type="number" min="1" value="1" class="form-control mb-2" required><select name="record_type" class="form-select mb-2"><option value="damaged">Damaged</option><option value="lost">Lost</option></select><input name="asset_serial" class="form-control mb-2" placeholder="Serial / Asset ID"><input name="asset_mac" class="form-control mb-2" placeholder="MAC Address"><input name="incident_date" type="date" value="{{date('Y-m-d')}}" class="form-control mb-2" required><input name="reason" class="form-control mb-2" placeholder="Reason"><select name="status" class="form-select mb-2"><option value="open">Open</option><option value="recovered">Recovered</option><option value="resolved">Resolved</option><option value="disposed">Disposed</option></select><input name="reference" class="form-control mb-2" placeholder="Reference / Ticket"><textarea name="notes" class="form-control mb-2" placeholder="Notes"></textarea><button class="btn btn-primary w-100">Save Record</button></form><div class="small text-muted mt-3">This log does not change stock automatically. Record the actual stock movement separately to keep the ledger auditable.</div></div></div></div><div class="col-xl-8"><div class="card shadow-sm"><div class="card-header fw-bold">Lost & Damaged Register</div><div class="card-body border-bottom"><form class="row g-2" method="GET"><div class="col-md-6"><input name="q" value="{{request('q')}}" class="form-control" placeholder="Serial, MAC, reason or reference"></div><div class="col-md-3"><select name="status" class="form-select"><option value="">All Status</option><option value="open" @selected(request('status')==='open')>Open</option><option value="recovered" @selected(request('status')==='recovered')>Recovered</option><option value="resolved" @selected(request('status')==='resolved')>Resolved</option><option value="disposed" @selected(request('status')==='disposed')>Disposed</option></select></div><div class="col-md-3"><button class="btn btn-outline-primary w-100">Filter</button></div></form></div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Date</th><th>Product</th><th>Type</th><th>Qty</th><th>Serial / MAC</th><th>Reason</th><th>Status</th></tr></thead><tbody>@forelse($damageRecords as $d)<tr><td>{{$d->incident_date->format('d M Y')}}</td><td class="fw-semibold">{{$d->product->name}}</td><td><span class="badge {{$d->record_type==='lost'?'bg-dark':'bg-danger'}}">{{$d->record_type}}</span></td><td>{{$d->quantity}}</td><td><code>{{$d->asset_serial?:'—'}}</code><br><small>{{$d->asset_mac?:'—'}}</small></td><td>{{$d->reason?:'—'}}</td><td>{{$d->status}}</td></tr>@empty<tr><td colspan="7" class="text-center text-muted py-4">No lost/damaged records yet.</td></tr>@endforelse</tbody></table></div><div class="card-footer">{{$damageRecords->links()}}</div></div></div></div>
@else<div class="card shadow-sm"><div class="card-body"><h5 class="fw-bold">{{$title}}</h5><p class="text-muted mb-0">Inventory control section is connected to the central product and movement records. Detailed workflow can be extended without changing the inventory data model.</p></div></div>@endif</div></x-app-layout>
